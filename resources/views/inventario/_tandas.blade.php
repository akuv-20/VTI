{{--
    Envío por tandas a Helpdesk: cada equipo tarda 1 o 2 segundos en GLPI y un
    solo envío con todos pasaba del minuto de nginx (504). El servidor responde
    con el trait RespondeTandas.

      vtiTandas({ form, cola, tanda, avance(hechos, total), bien(casilla), mal(casilla, motivo) })
      → { listos, malos, faltaron, motivo, sinCatalogo }

    `cola` son las casillas (value = id del equipo); los <select name="ubicacion[…]">
    del formulario van solo en la primera tanda.
--}}
@once
<script>
window.vtiTandas = async function ({ form, cola, tanda, avance, bien, mal }) {
    const total = cola.length;
    const sinCatalogo = new Set();
    let listos = 0, malos = 0, motivo = null, inicio = true;

    async function mandar(casillas) {
        const datos = new FormData();
        datos.append('_token', form.querySelector('[name=_token]').value);
        casillas.forEach(c => datos.append('equipos[]', c.value));
        if (inicio) {
            datos.append('inicio', '1');
            form.querySelectorAll('select[name^="ubicacion"]').forEach(s => datos.append(s.name, s.value));
        }
        const resp = await fetch(form.action, { method: 'POST', body: datos, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        if (resp.status === 401 || resp.status === 419) throw new Error('Tu sesión de VTI venció: recarga la página.');
        if (!resp.ok) throw new Error('El servidor respondió HTTP ' + resp.status + '.');
        return resp.json();
    }

    const avisarSalida = ev => { ev.preventDefault(); ev.returnValue = ''; };
    window.addEventListener('beforeunload', avisarSalida);
    avance(0, total);

    while (cola.length && !motivo) {
        try {
            const r = await mandar(cola.slice(0, tanda));
            inicio = false;
            const antes = cola.length;
            cola = cola.filter(c => {
                if (r.ok.includes(Number(c.value))) { listos++; bien(c); return false; }
                if (r.errores[c.value]) { malos++; mal(c, r.errores[c.value]); return false; }
                return true;   // no alcanzó: va en la próxima
            });
            r.sinCatalogo.forEach(x => sinCatalogo.add(x));
            motivo = r.detener || (cola.length === antes ? 'GLPI no alcanzó a responder.' : null);
        } catch (err) {
            motivo = err instanceof TypeError ? 'Se perdió la conexión con VTI.' : err.message;
        }
        avance(total - cola.length, total);
    }

    window.removeEventListener('beforeunload', avisarSalida);
    return { listos, malos, faltaron: cola.length, motivo, sinCatalogo: Array.from(sinCatalogo) };
};
</script>
@endonce
