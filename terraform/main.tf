# ============================================================
# HRIS monitoring + realtime stack (Terraform)
# ============================================================
# Existing resources keep their original names so your terraform.tfstate still
# matches them. What changed in this version:
#
#   REMOVED   local_file.prometheus_config   (the merge/generate step). The
#             complete Prometheus config now lives in plain, readable files:
#             monitoring/prometheus/prometheus.yml + monitoring/prometheus/rules/
#   ADDED     alertmanager      -> routes alerts (email / Discord / UI)
#             node_exporter     -> CPU, memory, disk, network of the Docker host
#             cadvisor          -> per-container CPU / memory / restarts
#             apache_exporter   -> request rate, busy workers, request time
#
# Data flow (who talks to whom):
#   hris-app (Apache :8081) --> apache-exporter  --\
#   hris-exporter (metrics.php) ------------------- \
#   hris-realtime (/metrics) ------------------------>  PROMETHEUS --> GRAFANA
#   node-exporter / cadvisor -----------------------/        |
#                                                             +--> ALERTMANAGER --> email / Discord
# ============================================================

locals {
  project_dir    = abspath("${path.module}/..")
  realtime_dir   = "${local.project_dir}/realtime"
  monitoring_dir = "${local.project_dir}/monitoring"
  prometheus_dir = "${local.monitoring_dir}/prometheus"

  # Detect changes to realtime source files so Terraform
  # knows when the WebSocket image needs rebuilding.
  realtime_hash = sha1(join("", [
    for f in [
      "Dockerfile",
      "package.json",
      "package-lock.json",
      "server.js"
    ] : filesha1("${local.realtime_dir}/${f}")
  ]))

  # Detect changes to the Prometheus config or any alert rule so the
  # container is recreated on `terraform apply` (you can also just hit
  # POST /-/reload, see prometheus.yml).
  prometheus_hash = sha1(join("", concat(
    [filesha1("${local.prometheus_dir}/prometheus.yml")],
    [for f in sort(tolist(fileset("${local.prometheus_dir}/rules", "*.yml"))) :
      filesha1("${local.prometheus_dir}/rules/${f}")
    ]
  )))
}

# ----------------------------------------------------------
# Generate a shared secret for realtime authentication
# ----------------------------------------------------------
resource "random_password" "realtime_secret" {
  length  = 48
  special = false
}

# ----------------------------------------------------------
# Write realtime configuration for the PHP application
# ----------------------------------------------------------
resource "local_sensitive_file" "realtime_config" {
  filename        = "${local.project_dir}/config/realtime.json"
  file_permission = "0600"

  content = jsonencode({
    secret      = random_password.realtime_secret.result
    ws_port     = var.realtime_port
    publish_url = "http://hris-realtime:8090/publish"
    managed_by  = "terraform/main.tf"
  })
}

# ----------------------------------------------------------
# Render the Alertmanager configuration from the template.
# Contains the SMTP password / webhook URL, so it is a sensitive file
# inside terraform/.generated/ (already git-ignored).
# ----------------------------------------------------------
resource "local_sensitive_file" "alertmanager_config" {
  filename        = "${path.module}/.generated/alertmanager/alertmanager.yml"
  file_permission = "0644" # the container user must be able to read it

  content = templatefile("${local.monitoring_dir}/alertmanager/alertmanager.yml.tftpl", {
    email_to            = var.alert_email_to
    smtp_host           = var.smtp_host
    smtp_port           = var.smtp_port
    smtp_username       = var.smtp_username
    smtp_password       = var.smtp_password
    smtp_from           = var.smtp_from != "" ? var.smtp_from : var.smtp_username
    discord_webhook_url = var.discord_webhook_url
  })
}

# ----------------------------------------------------------
# Shared network
# ----------------------------------------------------------
resource "docker_network" "hris" {
  name = "hris_net"
}

# ----------------------------------------------------------
# Persistent monitoring data
# ----------------------------------------------------------
resource "docker_volume" "prometheus_data" {
  name = "hris_prometheus_data"
}

resource "docker_volume" "grafana_data" {
  name = "hris_grafana_data"
}

resource "docker_volume" "alertmanager_data" {
  name = "hris_alertmanager_data"
}

# ----------------------------------------------------------
# Build the WebSocket image
# ----------------------------------------------------------
resource "docker_image" "realtime" {
  name         = "hris-realtime:latest"
  keep_locally = true

  build {
    context = local.realtime_dir
  }

  triggers = {
    source = local.realtime_hash
  }
}

# ----------------------------------------------------------
# WebSocket server
# ----------------------------------------------------------
resource "docker_container" "realtime" {
  name    = "terraform-hris-realtime"
  image   = docker_image.realtime.image_id
  restart = "unless-stopped"

  env = [
    "HRIS_REALTIME_SECRET=${random_password.realtime_secret.result}",
    "PORT=8090",
  ]

  ports {
    internal = 8090
    external = var.realtime_port
    ip       = "127.0.0.1"
  }

  networks_advanced {
    name    = docker_network.hris.name
    aliases = ["hris-realtime"]
  }

  depends_on = [
    local_sensitive_file.realtime_config
  ]
}

# ==========================================================
# NEW: exporters (they only *expose* numbers; Prometheus pulls them)
# ==========================================================

# ----------------------------------------------------------
# node_exporter: host CPU / memory / disk / network.
# NOTE: on Docker Desktop (Windows/macOS) this measures the Linux VM that
# Docker runs in, which is what your containers actually live on.
# ----------------------------------------------------------
resource "docker_image" "node_exporter" {
  name         = "prom/node-exporter:v1.9.1"
  keep_locally = true
}

resource "docker_container" "node_exporter" {
  name    = "terraform-hris-node-exporter"
  image   = docker_image.node_exporter.image_id
  restart = "unless-stopped"

  command = [
    "--path.rootfs=/host",
    "--collector.filesystem.mount-points-exclude=^/(sys|proc|dev|host|etc)($|/)",
  ]

  volumes {
    host_path      = "/"
    container_path = "/host"
    read_only      = true
  }

  networks_advanced {
    name    = docker_network.hris.name
    aliases = ["node-exporter"]
  }
}

# ----------------------------------------------------------
# cAdvisor: per-container CPU / memory / network / restarts.
# It needs read access to Docker internals, hence the mounts + privileged.
# Best-effort on Docker Desktop: if the `name` label is missing in Grafana,
# see MONITORING-GUIDE.md > Troubleshooting.
# ----------------------------------------------------------
resource "docker_image" "cadvisor" {
  name         = "gcr.io/cadvisor/cadvisor:v0.52.1"
  keep_locally = true
}

resource "docker_container" "cadvisor" {
  name       = "terraform-hris-cadvisor"
  image      = docker_image.cadvisor.image_id
  restart    = "unless-stopped"
  privileged = true

  command = [
    "--housekeeping_interval=15s",
    "--docker_only=true",
  ]

  volumes {
    host_path      = "/"
    container_path = "/rootfs"
    read_only      = true
  }
  volumes {
    host_path      = "/var/run"
    container_path = "/var/run"
    read_only      = true
  }
  volumes {
    host_path      = "/sys"
    container_path = "/sys"
    read_only      = true
  }
  volumes {
    host_path      = "/var/lib/docker"
    container_path = "/var/lib/docker"
    read_only      = true
  }

  networks_advanced {
    name    = docker_network.hris.name
    aliases = ["cadvisor"]
  }
}

# ----------------------------------------------------------
# apache_exporter: turns Apache's mod_status page into metrics.
# The status page is served on port 8081 INSIDE hris-app only (see
# monitoring/apache-vhost.conf); it is never published to your host.
# ----------------------------------------------------------
resource "docker_image" "apache_exporter" {
  name         = "lusotycoon/apache-exporter:v1.1.1"
  keep_locally = true
}

resource "docker_container" "apache_exporter" {
  name    = "terraform-hris-apache-exporter"
  image   = docker_image.apache_exporter.image_id
  restart = "unless-stopped"

  command = [
    "--scrape_uri=http://hris-app:8081/server-status?auto",
  ]

  networks_advanced {
    name    = docker_network.hris.name
    aliases = ["apache-exporter"]
  }
}

# ==========================================================
# Alertmanager
# ==========================================================
resource "docker_image" "alertmanager" {
  name         = "prom/alertmanager:v0.28.1"
  keep_locally = true
}

resource "docker_container" "alertmanager" {
  name    = "terraform-hris-alertmanager"
  image   = docker_image.alertmanager.image_id
  restart = "unless-stopped"

  command = [
    "--config.file=/etc/alertmanager/alertmanager.yml",
    "--storage.path=/alertmanager",
  ]

  volumes {
    host_path      = abspath("${path.module}/.generated/alertmanager")
    container_path = "/etc/alertmanager"
    read_only      = true
  }

  volumes {
    volume_name    = docker_volume.alertmanager_data.name
    container_path = "/alertmanager"
  }

  ports {
    internal = 9093
    external = var.alertmanager_port
    ip       = "127.0.0.1"
  }

  networks_advanced {
    name    = docker_network.hris.name
    aliases = ["alertmanager"]
  }

  labels {
    label = "hris.alertmanager-config-sha1"
    value = local_sensitive_file.alertmanager_config.content_sha1
  }

  depends_on = [
    local_sensitive_file.alertmanager_config
  ]
}

# ----------------------------------------------------------
# Prometheus image
# ----------------------------------------------------------
resource "docker_image" "prometheus" {
  name         = "prom/prometheus:v3.15.0"
  keep_locally = true
}

# ----------------------------------------------------------
# Prometheus container
# ----------------------------------------------------------
resource "docker_container" "prometheus" {
  name    = "terraform-hris-prometheus"
  image   = docker_image.prometheus.image_id
  restart = "unless-stopped"

  command = [
    "--config.file=/etc/prometheus/prometheus.yml",
    "--storage.tsdb.path=/prometheus",
    "--storage.tsdb.retention.time=30d",
    "--storage.tsdb.retention.size=5GB", # whichever limit is hit first wins
    "--web.enable-lifecycle",            # allows POST /-/reload
  ]

  # The whole directory (config + rules/) is mounted, so editing a rule file
  # and calling /-/reload is enough: no container restart needed.
  volumes {
    host_path      = abspath(local.prometheus_dir)
    container_path = "/etc/prometheus"
    read_only      = true
  }

  volumes {
    volume_name    = docker_volume.prometheus_data.name
    container_path = "/prometheus"
  }

  ports {
    internal = 9090
    external = var.prometheus_port
    ip       = "127.0.0.1"
  }

  networks_advanced {
    name    = docker_network.hris.name
    aliases = ["prometheus"]
  }

  labels {
    label = "hris.prometheus-config-sha1"
    value = local.prometheus_hash
  }

  depends_on = [
    docker_container.realtime,
    docker_container.alertmanager,
  ]
}

# ----------------------------------------------------------
# Grafana image
# ----------------------------------------------------------
resource "docker_image" "grafana" {
  name         = "grafana/grafana:13.2.4"
  keep_locally = true
}

# ----------------------------------------------------------
# Grafana container
# ----------------------------------------------------------
resource "docker_container" "grafana" {
  name    = "terraform-hris-grafana"
  image   = docker_image.grafana.image_id
  restart = "unless-stopped"

  env = [
    "GF_SECURITY_ADMIN_USER=admin",
    "GF_SECURITY_ADMIN_PASSWORD=${var.grafana_admin_password}",
    "GF_USERS_ALLOW_SIGN_UP=false",
    "GF_SERVER_DOMAIN=localhost",
    "GF_ANALYTICS_REPORTING_ENABLED=false",
    "GF_SECURITY_DISABLE_GRAVATAR=true",
    # Open Grafana straight on the "Operations Overview" dashboard.
    "GF_DASHBOARDS_DEFAULT_HOME_DASHBOARD_PATH=/etc/grafana/provisioning/dashboards/hris_ops_overview.json",
  ]

  volumes {
    volume_name    = docker_volume.grafana_data.name
    container_path = "/var/lib/grafana"
  }

  volumes {
    host_path      = "${local.monitoring_dir}/grafana/provisioning"
    container_path = "/etc/grafana/provisioning"
    read_only      = true
  }

  ports {
    internal = 3000
    external = var.grafana_port
    ip       = "127.0.0.1"
  }

  networks_advanced {
    name = docker_network.hris.name
  }

  depends_on = [
    docker_container.prometheus
  ]
}
