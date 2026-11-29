variable "realtime_port" {
  description = "Windows host port for the realtime WebSocket server"
  type        = number
  default     = 8090
}

variable "prometheus_port" {
  description = "Windows host port for Prometheus"
  type        = number
  default     = 9090
}

variable "grafana_port" {
  description = "Windows host port for Grafana"
  type        = number
  default     = 3000
}

variable "alertmanager_port" {
  description = "Windows host port for the Alertmanager web UI"
  type        = number
  default     = 9093
}

variable "grafana_admin_password" {
  description = "Grafana administrator password (put it in terraform.tfvars, never in git)"
  type        = string
  sensitive   = true
}

# ----------------------------------------------------------
# Alert delivery. ALL OPTIONAL: with the defaults below, alerts are still
# visible in Alertmanager (:9093), Prometheus (:9090/alerts) and Grafana.
# ----------------------------------------------------------
variable "alert_email_to" {
  description = "Email address that receives alerts. Empty = email disabled."
  type        = string
  default     = ""
}

variable "smtp_host" {
  description = "SMTP server used to send alert emails"
  type        = string
  default     = "smtp.gmail.com"
}

variable "smtp_port" {
  description = "SMTP port (587 = STARTTLS)"
  type        = number
  default     = 587
}

variable "smtp_username" {
  description = "SMTP login, e.g. your Gmail address (same as MAIL_USERNAME in monitoring/.env)"
  type        = string
  default     = ""
}

variable "smtp_password" {
  description = "SMTP password / Google App Password (same as MAIL_PASSWORD in monitoring/.env)"
  type        = string
  default     = ""
  sensitive   = true
}

variable "smtp_from" {
  description = "From address for alert emails. Empty = use smtp_username."
  type        = string
  default     = ""
}

variable "discord_webhook_url" {
  description = "Discord channel webhook URL. Empty = Discord disabled."
  type        = string
  default     = ""
  sensitive   = true
}
