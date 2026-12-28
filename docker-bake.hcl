variable "APP_VERSION" { default = "" }
variable "REPOSITORY" { default = "" }
variable "OCP_IMAGE" { default = "" }
variable "CACHE_FROM" { default = "" }
variable "CACHE_TO" { default = "" }

# A non-empty CI override takes precedence over the pinned Debian image.
variable "BASE_IMAGE" { default = "" }

# Leave optional arguments unset to use the defaults in the root Dockerfile.
variable "APT_REPOSITORY" { default = null }
variable "APT_SECURITY_REPOSITORY" { default = null }
variable "D3_TARBALL_URL" { default = null }

group "default" {
  targets = ["voip-cp"]
}

target "voip-cp" {
  context    = "."
  dockerfile = "Dockerfile"

  # voip-cp is the Bake target. Build the final Dockerfile stage.
  tags = REPOSITORY != "" && APP_VERSION != "" ? ["${REPOSITORY}/voip-cp:${APP_VERSION}"] : (OCP_IMAGE != "" ? [OCP_IMAGE] : [])
  cache-from = CACHE_FROM != "" ? [CACHE_FROM] : []
  cache-to   = CACHE_TO != "" ? [CACHE_TO] : []

  args = {
    BASE_IMAGE = trimspace(BASE_IMAGE) != "" ? trimspace(BASE_IMAGE) : "debian:trixie-slim@sha256:faa19aad47c2bab02ff384beff2e98af8a452d6a089015a639b502e123d48979"
    APT_REPOSITORY          = APT_REPOSITORY
    APT_SECURITY_REPOSITORY = APT_SECURITY_REPOSITORY
    D3_TARBALL_URL          = D3_TARBALL_URL
  }
}
