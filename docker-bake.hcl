variable "APP_VERSION" { default = "" }
variable "REPOSITORY" { default = "" }
variable "DOCKERFILE" { default = "Dockerfile" }
variable "CI_HARBOR_URL" { default = "" }
variable "CACHE_FROM" { default = "" }
variable "CACHE_TO" { default = "" }

variable "BASE_IMAGE" {
  default = ""
  validation {
    condition = trimspace(BASE_IMAGE) != "" || length(regexall("^(https?://)?[a-zA-Z0-9_-]+[.:][a-zA-Z0-9_.:-]+/?$", trimspace(CI_HARBOR_URL))) > 0
    error_message = "Set CI_HARBOR_URL (registry.example.org or host:port) or provide a pinned BASE_IMAGE."
  }
}

HARBOR_HOST = trimsuffix(trimprefix(trimprefix(trimspace(CI_HARBOR_URL), "https://"), "http://"), "/")

group "default" {
  targets = ["voip-cp"]
}

target "default" {
  context = "."
  dockerfile = "${DOCKERFILE}"
  cache-to = [
    "${CACHE_TO}"
  ]
  cache-from = [
    "${CACHE_FROM}"
  ]
  args       = {
    CI_HARBOR_URL = "${CI_HARBOR_URL}"
    BASE_IMAGE = trimspace(BASE_IMAGE) != "" ? trimspace(BASE_IMAGE) : "${HARBOR_HOST}/dockerhub/library/debian:trixie-slim@sha256:faa19aad47c2bab02ff384beff2e98af8a452d6a089015a639b502e123d48979"
  }
}

target "voip-cp" {
  inherits = ["default"]
  tags = [
    "${REPOSITORY}/voip-cp:${APP_VERSION}"
  ]
  target = "voip-cp"
}
