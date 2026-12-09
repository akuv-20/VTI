{{--
    Recarga sola la pantalla tras un despliegue. Para las pantallas sin
    interacción (muro, mapa TV, monitor de asistencia), que de otro modo
    siguen con el código viejo hasta que alguien las recarga a mano.

    Cada minuto pregunta qué commit está desplegado (ruta `version`) y, si ya
    no es el de cuando se cargó, recarga. Mientras se despliega el sitio está
    en mantenimiento y responde 503: eso se ignora. La recarga llega cuando la
    versión nueva lleva 2,5 min respondiendo, con el servidor ya caliente.
    Mientras tanto, un aviso en la esquina dice que viene la actualización y
    cuánto falta: así se distingue «no la vio» de «todavía no le toca».

    Además, cada 6 h recarga aunque no haya versión nueva (libera memoria en
    la TV), pero solo justo después de que el servidor respondió bien: nunca
    a ciegas, que podría caer en pleno despliegue y quedar en la página de
    mantenimiento. Si igual cae en una, esa página reintenta sola
    (errors/503).

    Una pantalla puede pedir que se espere definiendo window.recargaPermitida()
    (por ejemplo, el muro con un detalle abierto): se reintenta al minuto.
--}}
<script>
(() => {
    const CARGADA = @json(\App\Support\VersionDespliegue::actual());
    // Relativa: siempre al mismo sitio y esquema que la pantalla, aunque se
    // abra por otro nombre o por IP.
    const URL_VERSION = @json(parse_url(route('version'), PHP_URL_PATH));
    const CADA = 60000;
    // La versión nueva tiene que llevar este tiempo respondiendo antes de
    // recargar. Justo al terminar el despliegue las cachés están vacías
    // (optimize:clear) y Apache recién reiniciado: si todas las TV recargan
    // ahí, piden todo en frío y a la vez, y algunos paneles quedan vacíos.
    const ESPERA = 150000;
    const EDAD_MAXIMA = 6 * 3600 * 1000;
    const inicio = Date.now();
    let nueva = null;     // { v, desde }: versión nueva y cuándo se vio por primera vez

    // Aviso discreto en la esquina inferior izquierda, con cuenta regresiva.
    let aviso = null, tAviso = null;
    function mostrarAviso() {
        if (!aviso) {
            aviso = document.createElement('div');
            aviso.setAttribute('role', 'status');
            aviso.style.cssText = 'position:fixed;left:1vw;bottom:1vh;z-index:2147483000;display:flex;align-items:center;gap:.6em;' +
                'padding:.45em .8em;border-radius:.4em;background:rgba(10,20,24,.92);border:1px solid rgba(19,211,137,.6);color:#d7f7ea;' +
                'font:600 max(12px,.72vw)/1.2 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;box-shadow:0 .4em 1.2em rgba(0,0,0,.45);pointer-events:none';
            document.body.appendChild(aviso);
        }
        const pintar = () => {
            if (!nueva) return;
            const falta = Math.max(0, Math.ceil((ESPERA - (Date.now() - nueva.desde)) / 1000));
            aviso.innerHTML = '<span style="width:.6em;height:.6em;border-radius:50%;background:#13d389;box-shadow:0 0 .6em #13d389"></span>' +
                (falta > 0 ? `Nueva versión · se actualiza en ${Math.floor(falta / 60)}:${String(falta % 60).padStart(2, '0')}`
                           : 'Nueva versión · actualizando…');
        };
        pintar();
        clearInterval(tAviso);
        tAviso = setInterval(pintar, 1000);
    }
    function quitarAviso() { clearInterval(tAviso); aviso?.remove(); aviso = null; }

    const puedeRecargar = () => typeof window.recargaPermitida !== 'function' || window.recargaPermitida();

    async function revisar() {
        let v;
        try {
            const r = await fetch(URL_VERSION, { headers: { Accept: 'application/json' }, cache: 'no-store', credentials: 'same-origin' });
            if (!r.ok) return;   // 503 mientras se despliega: esperar al próximo intento
            v = (await r.json()).v;
        } catch (e) { return; }
        if (!v) return;

        if (v === CARGADA) {
            nueva = null; quitarAviso();
            // El servidor acaba de responder bien: buen momento para la recarga de mantención.
            if (Date.now() - inicio > EDAD_MAXIMA && puedeRecargar()) location.reload();
            return;
        }
        // Otro commit encima (despliegues seguidos): la espera parte de nuevo.
        if (!nueva || nueva.v !== v) { nueva = { v, desde: Date.now() }; mostrarAviso(); }
        if (Date.now() - nueva.desde < ESPERA) {
            // Que la última revisión caiga justo al cumplirse la espera, no hasta un minuto después.
            const resta = ESPERA - (Date.now() - nueva.desde);
            if (resta < CADA) { clearTimeout(revisar.t); revisar.t = setTimeout(revisar, resta + 1000); }
            return;
        }
        if (!puedeRecargar()) return;
        location.reload();
    }

    // Desfase al azar: que no recarguen todas las TV en el mismo segundo.
    setTimeout(() => { revisar(); setInterval(revisar, CADA); }, Math.random() * CADA);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) revisar(); });
})();
</script>
