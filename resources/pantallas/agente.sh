#!/usr/bin/env bash
#
# Agente de pantallas de VTI.
#
# Mantiene abierto el navegador a pantalla completa. Cada 30 segundos le cuenta
# a VTI cómo está y recibe qué web mostrar. Solo hace eso: no recibe comandos.
# Corre con el usuario de la pantalla, dentro de su sesión gráfica.
#
#   Ver qué hace:  journalctl -t vti-pantalla -f
#
set -u

VERSION='__VERSION__'
CONF="${VTI_PANTALLA_CONF:-/etc/vti-pantalla.conf}"
# shellcheck disable=SC1090
. "$CONF"   # VTI_URL, VTI_TOKEN

NAVEGADOR="${NAVEGADOR:-google-chrome-stable}"
PUERTO="${PUERTO:-9222}"            # solo escucha en el propio equipo
PASO="${PASO:-5}"                   # cada cuántos segundos mira si el navegador sigue abierto
DATOS="${DATOS:-$HOME/.vti-pantalla}"
DRM="${DRM:-/sys/class/drm}"
ESPERA_VOLVER="${ESPERA_VOLVER:-300}"
mkdir -p "$DATOS"

pid=''
abierta=''
web_codigo=''
web_error=''
intervalo=30
aviso=''
reaperturas=0
motivo=''
reabierto=0
volver=''
vuelto=''

anotar() { echo "$*"; }
# Para lo que se repite en cada vuelta: solo se anota cuando cambia.
anotar_cambio() { [ "$1" = "$aviso" ] || { aviso="$1"; [ -z "$1" ] || anotar "$1"; }; }

es_web() { [[ "$1" =~ ^https?://[^[:space:]]+$ ]]; }
vivo()   { [ -n "$pid" ] && kill -0 "$pid" 2>/dev/null; }

cerrar() {
    if vivo; then
        kill "$pid" 2>/dev/null
        for _ in 1 2 3 4 5 6 7 8 9 10; do vivo || break; sleep 0.5; done
        vivo && kill -9 "$pid" 2>/dev/null
        wait "$pid" 2>/dev/null
    fi
    pid=''
}

abrir() {
    cerrar
    # Si el equipo se apagó de golpe o cambió de nombre, Chrome cree que sigue abierto.
    rm -f "$DATOS"/chrome/Singleton* 2>/dev/null
    "$NAVEGADOR" --kiosk --no-first-run --no-default-browser-check \
        --password-store=basic --noerrdialogs \
        --disable-session-crashed-bubble --hide-crash-restore-bubble \
        --disable-features=Translate --autoplay-policy=no-user-gesture-required \
        --user-data-dir="$DATOS/chrome" --remote-debugging-port="$PUERTO" \
        ${OPCIONES_NAVEGADOR:-} "$abierta" >/dev/null 2>&1 &
    pid=$!
}

# Reabrir por algo que no pidió nadie: se cuenta, para verlo en VTI.
reabrir() {
    reaperturas=$((reaperturas + 1))
    motivo="$1"
    reabierto=$SECONDS
    anotar "$1: se reabre"
    abrir
}

# ¿Ubuntu le está mandando imagen a la TV? Vacío si no se puede saber.
estado_video() {
    local s r=''
    for s in "$DRM"/card*-*/status; do
        [ -r "$s" ] || continue
        r="${r:-desconectado}"
        [ "$(cat "$s")" = connected ] || continue
        case "$(cat "${s%status}dpms" 2>/dev/null)" in
            On)  echo encendido; return ;;
            Off) r=apagado ;;
            *)   return ;;
        esac
    done
    echo "$r"
}

# ¿Se puede llegar a la web desde este equipo? Si vuelve tras una caída, se
# reabre: Chrome se queda pegado en la página de error.
revisar_web() {
    local antes="$web_codigo"
    web_codigo=$(curl -sL -o /dev/null -m 15 -w '%{http_code}' "$abierta" 2>/dev/null)
    web_error=$?
    web_codigo=$((10#${web_codigo:-0}))
    if [ -n "$antes" ] && con_falla "$antes" && ! con_falla "$web_codigo"; then
        reabrir 'La web volvió a responder'
    fi
}
con_falla() { [ "$1" -eq 0 ] || [ "$1" -ge 500 ]; }

# Le cuenta a VTI cómo está. Deja en $nueva la web que debe mostrar.
consultar() {
    local navegador=0 paginas='' respuesta codigo
    nueva=''
    volver=''
    if vivo; then
        navegador=1
        paginas=$(curl -s -m 3 "http://127.0.0.1:$PUERTO/json/list" 2>/dev/null)
        [ "${#paginas}" -le 60000 ] || paginas=''
    fi

    # La clave va por la entrada estándar: así no aparece en la lista de procesos.
    respuesta=$(printf 'header = "X-Pantalla-Token: %s"\n' "$VTI_TOKEN" | curl -sS -m 15 -K - \
        --data-urlencode "version=$VERSION" \
        --data-urlencode "equipo=$(hostname 2>/dev/null)" \
        --data-urlencode "sistema=$(. /etc/os-release 2>/dev/null; echo "${PRETTY_NAME:-}")" \
        --data-urlencode "encendido=$(cut -d. -f1 /proc/uptime 2>/dev/null)" \
        --data-urlencode "navegador=$navegador" \
        --data-urlencode "abierta=$abierta" \
        --data-urlencode "web_codigo=$web_codigo" \
        --data-urlencode "web_error=$web_error" \
        --data-urlencode "video=$(estado_video)" \
        --data-urlencode "reaperturas=$reaperturas" \
        --data-urlencode "motivo=$motivo" \
        --data-urlencode "reabierto=$((SECONDS - reabierto))" \
        --data-urlencode "paginas=$paginas" \
        -w '\n%{http_code}' "$VTI_URL/pantallas/estado" 2>&1)
    codigo="${respuesta##*$'\n'}"

    case "$codigo" in
        200) ;;
        401) anotar_cambio 'VTI no reconoce la clave de este equipo: hay que reinstalarlo desde VTI'; return 1 ;;
        *)   anotar_cambio "VTI no respondió ($codigo): se sigue con la última web"; return 1 ;;
    esac
    anotar_cambio ''

    nueva=$(sed -n 's/^url=//p' <<<"$respuesta" | head -n 1)
    volver=$(sed -n 's/^volver=//p' <<<"$respuesta" | head -n 1)
    local i; i=$(sed -n 's/^intervalo=//p' <<<"$respuesta" | head -n 1)
    [[ "$i" =~ ^[0-9]+$ ]] && [ "$i" -ge 10 ] && [ "$i" -le 600 ] && intervalo=$i
    return 0
}

# Sin bloqueo, sin apagar la pantalla y sin avisos encima de la web.
preparar_escritorio() {
    command -v gsettings >/dev/null 2>&1 || return 0
    gsettings set org.gnome.desktop.session idle-delay 0
    gsettings set org.gnome.desktop.screensaver lock-enabled false
    gsettings set org.gnome.desktop.screensaver idle-activation-enabled false
    gsettings set org.gnome.desktop.notifications show-banners false
    gsettings set org.gnome.settings-daemon.plugins.power sleep-inactive-ac-type nothing
    gsettings set org.gnome.settings-daemon.plugins.power idle-dim false
} 2>/dev/null

trap cerrar EXIT
trap 'exit 0' TERM INT

anotar "Agente $VERSION en marcha con $VTI_URL"
preparar_escritorio

# Sin red al encender, parte con lo último que mostró.
ultima=$(head -n 1 "$DATOS/url" 2>/dev/null)
vuelta=0

while :; do
    pausa=$intervalo
    if consultar; then
        if es_web "$nueva" && [ "$nueva" != "$abierta" ]; then
            anotar 'Web nueva: se abre'
            abierta="$nueva"; web_codigo=''; vuelta=0; pausa=$PASO
            (umask 077; echo "$abierta" > "$DATOS/url")
            abrir
        elif [ "$volver" = 1 ] && [ -n "$abierta" ] && { [ -z "$vuelto" ] || [ $((SECONDS - vuelto)) -ge "$ESPERA_VOLVER" ]; }; then
            # Alguien apretó F1 o abrió otra pestaña. Con pausa entre una vez y otra:
            # si algo la desvía siempre, que no quede pestañeando.
            vuelto=$SECONDS
            reabrir 'Estaba en otra página'
        fi
    elif [ -z "$abierta" ] && es_web "$ultima"; then
        abierta="$ultima"
        abrir
    fi
    [ -n "$abierta" ] || pausa=$PASO    # todavía no hay nada en pantalla: insistir

    if [ -n "$abierta" ]; then
        # Con la web sana basta mirar cada cuatro vueltas (unos 2 minutos).
        if [ $((vuelta % 4)) -eq 0 ] || con_falla "${web_codigo:-0}"; then revisar_web; fi
        vuelta=$((vuelta + 1))
    fi

    # La espera va en pasos cortos para reabrir pronto si alguien cierra el navegador.
    for ((s = 0; s < pausa; s += PASO)); do
        sleep "$PASO"
        if [ -n "$abierta" ] && ! vivo; then
            wait "$pid" 2>/dev/null
            reabrir "Chrome se cerró solo (código $?)"
        fi
    done
done
