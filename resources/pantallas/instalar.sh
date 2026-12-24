#!/usr/bin/env bash
#
# Instalador de una pantalla de VTI (Ubuntu Desktop, 64 bits).
# Lo entrega VTI con su dirección y un código de un solo uso ya puestos.
#
# Qué hace en este equipo:
#   1. Instala Google Chrome (si falta) y curl.
#   2. Crea el usuario «pantalla», sin contraseña ni permisos de administrador.
#   3. Hace que Ubuntu inicie sesión solo con ese usuario.
#   4. Desactiva la suspensión.
#   5. Instala el agente que consulta a VTI qué web mostrar.
#   6. Pone el fondo de escritorio elegido en VTI, si hay uno.
#
# Se puede volver a ejecutar para actualizar el agente.

set -euo pipefail

VTI_URL='__VTI_URL__'
CODIGO='__CODIGO__'
FONDO='__FONDO__'
USUARIO='pantalla'

paso()  { printf '\n==> %s\n' "$*"; }
error() { printf '\nERROR: %s\n' "$*" >&2; exit 1; }

revisar() {
    [ "$(id -u)" -eq 0 ] || error 'Ejecútalo con sudo.'
    command -v apt-get >/dev/null || error 'Este instalador es para Ubuntu.'
    [ "$(dpkg --print-architecture)" = amd64 ] || error 'Google Chrome para Linux exige un equipo de 64 bits (amd64).'
    [ -f /etc/gdm3/custom.conf ] || error 'No está el escritorio de Ubuntu (GDM). Se necesita Ubuntu Desktop.'
}

instalar_programas() {
    export DEBIAN_FRONTEND=noninteractive
    if ! command -v curl >/dev/null; then
        paso 'Instalando curl'
        apt-get update -qq
        apt-get install -y -qq curl
    fi
    if ! command -v google-chrome-stable >/dev/null; then
        paso 'Instalando Google Chrome'
        local carpeta; carpeta=$(mktemp -d)
        chmod 755 "$carpeta"
        curl -fsSL -o "$carpeta/chrome.deb" https://dl.google.com/linux/direct/google-chrome-stable_current_amd64.deb \
            || error 'No se pudo descargar Google Chrome. ¿El equipo sale a internet?'
        apt-get update -qq
        apt-get install -y -qq "$carpeta/chrome.deb"
        rm -rf "$carpeta"
    fi
}

crear_usuario() {
    if ! id "$USUARIO" >/dev/null 2>&1; then
        paso "Creando el usuario «$USUARIO»"
        adduser --disabled-password --gecos 'Pantalla' "$USUARIO"
    fi
    # Sin la bienvenida de Ubuntu ni la ventana de actualizaciones.
    local casa; casa=$(getent passwd "$USUARIO" | cut -d: -f6)
    install -d -o "$USUARIO" -g "$USUARIO" "$casa/.config" "$casa/.config/autostart"
    echo yes > "$casa/.config/gnome-initial-setup-done"
    printf '[Desktop Entry]\nType=Application\nName=update-notifier\nHidden=true\n' > "$casa/.config/autostart/update-notifier.desktop"
    chown "$USUARIO:$USUARIO" "$casa/.config/gnome-initial-setup-done" "$casa/.config/autostart/update-notifier.desktop"
}

inicio_automatico() {
    paso 'Activando el inicio de sesión automático'
    local f=/etc/gdm3/custom.conf
    [ -f "$f.antes-de-vti" ] || cp "$f" "$f.antes-de-vti"
    sed -i -E '/^[[:space:]]*#?[[:space:]]*AutomaticLogin(Enable)?[[:space:]]*=/d' "$f"
    grep -q '^\[daemon\]' "$f" || printf '\n[daemon]\n' >> "$f"
    sed -i "s/^\[daemon\].*/[daemon]\nAutomaticLoginEnable=true\nAutomaticLogin=$USUARIO/" "$f"
}

sin_suspension() {
    paso 'Desactivando la suspensión'
    systemctl mask sleep.target suspend.target hibernate.target hybrid-sleep.target >/dev/null 2>&1
}

instalar_agente() {
    paso 'Instalando el agente'
    cat > /usr/local/bin/vti-pantalla <<'FIN_DEL_AGENTE'
__AGENTE__
FIN_DEL_AGENTE
    chmod 755 /usr/local/bin/vti-pantalla

    cat > /etc/systemd/user/vti-pantalla.service <<FIN_DEL_SERVICIO
[Unit]
Description=Pantalla de VTI
ConditionUser=$USUARIO
PartOf=graphical-session.target
After=graphical-session.target

[Service]
ExecStart=/usr/local/bin/vti-pantalla
SyslogIdentifier=vti-pantalla
Restart=always
RestartSec=5

[Install]
WantedBy=graphical-session.target
FIN_DEL_SERVICIO
    systemctl --global enable vti-pantalla.service >/dev/null 2>&1
}

# Va al final: gasta el código, y si algo de arriba falla se puede reintentar con el mismo.
registrar() {
    paso 'Registrando el equipo en VTI'
    local respuesta token
    respuesta=$(curl -sS -m 30 --data-urlencode "codigo=$CODIGO" "$VTI_URL/pantallas/registrar") \
        || error "No se pudo conectar a $VTI_URL"
    token=$(sed -n 's/^token=//p' <<<"$respuesta")
    [[ "$token" =~ ^[0-9a-f]{64}$ ]] || error "VTI no aceptó el registro: $(sed -n 's/^error=//p' <<<"$respuesta")"

    # Solo root y el usuario de la pantalla pueden leer la clave.
    (umask 077; printf "VTI_URL='%s'\nVTI_TOKEN='%s'\n" "$VTI_URL" "$token" > /etc/vti-pantalla.conf)
    chown "root:$USUARIO" /etc/vti-pantalla.conf
    chmod 640 /etc/vti-pantalla.conf
}

# Lo pone el mismo agente, con el usuario de la pantalla, para que ya esté en el
# primer arranque. Si algo falla no importa: lo vuelve a intentar al encender.
poner_fondo() {
    [ -n "$FONDO" ] || return 0
    paso 'Poniendo el fondo de escritorio'
    local casa; casa=$(getent passwd "$USUARIO" | cut -d: -f6)
    (cd / && runuser -u "$USUARIO" -- env -i HOME="$casa" USER="$USUARIO" PATH=/usr/local/bin:/usr/bin:/bin \
        dbus-run-session -- /usr/local/bin/vti-pantalla fondo "$FONDO" 2>/dev/null) \
        || printf 'No se pudo ahora: el agente lo pondrá al encender.\n'
}

# Todo en una función: con «wget | bash», nada corre hasta tener el script completo.
principal() {
    revisar
    instalar_programas
    crear_usuario
    inicio_automatico
    sin_suspension
    instalar_agente
    registrar
    poner_fondo
    printf '\nListo. Reinicia el equipo:  sudo reboot\n'
    printf 'Al encender mostrará la web elegida en VTI.\n'
}

principal </dev/null
