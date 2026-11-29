output "grafana_url" {
  description = "Grafana dashboard URL"
  value       = "http://localhost:${var.grafana_port}"
}

output "prometheus_url" {
  description = "Prometheus web interface (Status > Targets, Alerts, Graph)"
  value       = "http://localhost:${var.prometheus_port}"
}

output "alertmanager_url" {
  description = "Alertmanager web interface"
  value       = "http://localhost:${var.alertmanager_port}"
}

output "realtime_url" {
  description = "WebSocket endpoint"
  value       = "ws://localhost:${var.realtime_port}/ws"
}

output "docker_network" {
  description = "Shared Docker network"
  value       = docker_network.hris.name
}

output "alert_delivery" {
  description = "Where alerts are sent"
  value = join(", ", compact([
    "Alertmanager UI",
    var.alert_email_to != "" ? "email -> ${var.alert_email_to}" : "",
    var.discord_webhook_url != "" ? "Discord webhook" : "",
  ]))
  sensitive = true

}
