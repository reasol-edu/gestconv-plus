#!/usr/bin/env bash
# =============================================================================
# setup-update-timer.sh — Activa el despliegue continuo por sondeo periódico
# (sin webhooks) en una instalación de GestConv+ en Ubuntu Server
# (systemd + FrankenPHP + PostgreSQL, ver install-ubuntu.sh).
#
# Uso (en el servidor):
#   sudo bash setup-update-timer.sh
#
# Uso (descarga y ejecución directa):
#   curl -fsSL https://raw.githubusercontent.com/reasol-edu/gestconv-plus/main/dist/setup-update-timer.sh \
#     | sudo bash
#
# Qué hace:
#   1. Descarga update-ubuntu.sh a /opt/gestconv-plus/gestconv-update.sh.
#   2. Crea el servicio systemd gestconv-update.service, que lo ejecuta.
#   3. Crea el timer systemd gestconv-update.timer, que dispara ese servicio
#      cada 15 minutos (con un margen aleatorio de hasta 60s) y también a los
#      2 minutos de cada arranque del servidor.
#   4. Activa el timer con «systemctl enable --now».
#
# Es idempotente: puede volver a ejecutarse (p. ej. para refrescar
# gestconv-update.sh a su última versión) sin duplicar nada.
#
# Es la opción de despliegue continuo que NO requiere abrir ningún puerto
# adicional ni configurar un webhook en GitHub — ver la guía completa:
# https://reasol-edu.github.io/gestconv-plus/20-despliegue-continuo.html
# =============================================================================
set -euo pipefail

# ── colores y helpers ──────────────────────────────────────────────────────────
RED='\033[0;31m'; GREEN='\033[0;32m'; YELLOW='\033[1;33m'
CYAN='\033[0;36m'; BOLD='\033[1m'; NC='\033[0m'

step() { echo -e "\n${CYAN}${BOLD}▶  $*${NC}"; }
ok()   { echo -e "   ${GREEN}✔${NC}  $*"; }
warn() { echo -e "   ${YELLOW}⚠${NC}   $*"; }
die()  { echo -e "\n${RED}✘  Error: $*${NC}" >&2; exit 1; }

# ── verificaciones previas ────────────────────────────────────────────────────
[[ $EUID -eq 0 ]] || die "Ejecuta el script como root:  sudo bash $0"

INSTALL_DIR="/opt/gestconv-plus"
UPDATE_SCRIPT="${INSTALL_DIR}/gestconv-update.sh"

[[ -f "${INSTALL_DIR}/frankenphp" ]] \
    || die "No se encuentra ${INSTALL_DIR}/frankenphp. ¿Está instalado GestConv+? Para una instalación nueva usa install-ubuntu.sh."
id gestconvplus &> /dev/null \
    || die "No existe el usuario del sistema 'gestconvplus'. ¿Está instalado GestConv+? Para una instalación nueva usa install-ubuntu.sh."

# ── descargar el script de actualización ──────────────────────────────────────
step "Descargando gestconv-update.sh"

# Del script publicado con la última release (no de la rama main), comprobado contra el
# SHA256SUMS de esa misma release antes de dejarlo en su sitio. Las releases anteriores a la
# que empezó a publicarlo no lo traen: entonces se toma de la rama main, avisando; la copia
# local se renueva sola, comprobada, en cuanto haya una release que lo publique.
REPO="reasol-edu/gestconv-plus"
TAG="$(curl -fsSL --max-time 30 "https://api.github.com/repos/${REPO}/releases/latest" \
    | grep '"tag_name"' | head -1 | sed 's/.*"tag_name": *"\([^"]*\)".*/\1/')"
[[ -n "$TAG" ]] || die "No se pudo obtener la última versión desde GitHub."
RELEASE_URL="https://github.com/${REPO}/releases/download/${TAG}"
SCRIPT_TMP="$(mktemp)"
SUMS_TMP="$(mktemp)"
trap 'rm -f "$SCRIPT_TMP" "$SUMS_TMP"' EXIT
if curl -fsSL "${RELEASE_URL}/update-ubuntu.sh" -o "$SCRIPT_TMP" 2> /dev/null; then
    curl -fsSL "${RELEASE_URL}/SHA256SUMS" -o "$SUMS_TMP" || die "No se pudo descargar SHA256SUMS de ${TAG}."
    EXPECTED_SUM="$(awk '{ n = $2; sub(/^\*/, "", n); if (n == "update-ubuntu.sh") { print $1; exit } }' "$SUMS_TMP")"
    [[ -n "$EXPECTED_SUM" && "$(sha256sum "$SCRIPT_TMP" | awk '{ print $1 }')" == "$EXPECTED_SUM" ]] \
        || die "La suma de verificación de update-ubuntu.sh no coincide con SHA256SUMS (o no figura)."
    ok "Script de la release ${TAG}, suma de verificación correcta"
else
    warn "La release ${TAG} no publica update-ubuntu.sh: se toma de la rama main, sin comprobar."
    curl -fsSL "https://raw.githubusercontent.com/${REPO}/main/dist/update-ubuntu.sh" -o "$SCRIPT_TMP" \
        || die "No se pudo descargar update-ubuntu.sh."
fi
install -m 0755 "$SCRIPT_TMP" "$UPDATE_SCRIPT"
ok "Guardado en ${UPDATE_SCRIPT}"

# ── crear el servicio y el timer de systemd ───────────────────────────────────
step "Creando el servicio y el timer de systemd"

tee /etc/systemd/system/gestconv-update.service > /dev/null << UNIT
[Unit]
Description=GestConv+ — actualización automática
After=network-online.target
Wants=network-online.target

[Service]
Type=oneshot
# update-ubuntu.sh para y arranca los servicios systemd y escribe en
# ${INSTALL_DIR} (propiedad de gestconvplus), así que necesita root — igual
# que al ejecutarlo a mano con «sudo bash».
User=root
ExecStart=${UPDATE_SCRIPT}
StandardOutput=journal
StandardError=journal
UNIT

tee /etc/systemd/system/gestconv-update.timer > /dev/null << 'UNIT'
[Unit]
Description=GestConv+ — comprueba actualizaciones cada 15 minutos

[Timer]
OnBootSec=2min
OnUnitActiveSec=15min
RandomizedDelaySec=60

[Install]
WantedBy=timers.target
UNIT

ok "Unidades creadas"

# ── activar el timer ──────────────────────────────────────────────────────────
step "Activando el timer"

systemctl daemon-reload
systemctl enable --now gestconv-update.timer
ok "Timer activo"

echo -e "
${GREEN}${BOLD}✔  Despliegue continuo activado${NC}

  El servidor comprobará si hay una versión nueva cada 15 minutos (y 2
  minutos después de cada arranque) y se actualizará solo si la hay.

  Ver el timer:          systemctl list-timers gestconv-update.timer
  Forzar una comprobación ahora mismo:
                          sudo systemctl start gestconv-update.service
                          journalctl -u gestconv-update.service -n 20
"
