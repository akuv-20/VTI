{{--
    Recarga sola la pantalla tras un despliegue. Para las pantallas sin
    interacción (muro, mapa TV, monitor de asistencia), que de otro modo
    siguen con el código viejo hasta que alguien las recarga a mano.

    Cada minuto pregunta qué commit está desplegado (ruta `version`) y, si ya
    no es el de cuando se cargó, recarga. Mientras se despliega el sitio está
    en mantenimiento y responde 503: eso se ignora. La recarga llega cuando la
    versión nueva lleva 2,5 min respondiendo, con el servidor ya caliente.

    Una pantalla puede pedir que se espere definiendo window.recargaPermitida()
    (por ejemplo, el muro con un detalle abierto): se reintenta al minuto.
--}}
<script>
(() => {
    const CARGADA = @json(\App\Support\VersionDespliegue::actual());
    const URL_VERSION = @json(route('version'));
    const CADA = 60000;
    // La versión nueva tiene que llevar este tiempo respondiendo antes de
    // recargar. Justo al terminar el despliegue las cachés están vacías
    // (optimize:clear) y Apache recién reiniciado: si todas las TV recargan
    // ahí, piden todo en frío y a la vez, y algunos paneles quedan vacíos.
    const ESPERA = 150000;
    let nueva = null;     // { v, desde }: versión nueva y cuándo se vio por primera vez

    async function revisar() {
        let v;
        try {
            const r = await fetch(URL_VERSION, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!r.ok) return;   // 503 mientras se despliega: esperar al próximo intento
            v = (await r.json()).v;
        } catch (e) { return; }
        if (!v || v === CARGADA) { nueva = null; return; }
        // Otro commit encima (despliegues seguidos): la espera parte de nuevo.
        if (!nueva || nueva.v !== v) nueva = { v, desde: Date.now() };
        if (Date.now() - nueva.desde < ESPERA) return;
        if (typeof window.recargaPermitida === 'function' && !window.recargaPermitida()) return;
        location.reload();
    }

    // Desfase al azar: que no recarguen todas las TV en el mismo segundo.
    setTimeout(() => { revisar(); setInterval(revisar, CADA); }, Math.random() * CADA);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) revisar(); });
})();
</script>
