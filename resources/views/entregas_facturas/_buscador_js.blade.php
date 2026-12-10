{{--
    Buscador de facturas compartido por crear y editar entrega. Se incluye
    dentro del IIFE de cada vista, que define antes: buscador, resultadoDiv,
    spinner, seleccionadas, debounceTimer, agregarFactura, renderResultados
    y urlBuscar(q).
--}}
    const avisoBuscador = document.getElementById('aviso-buscador');
    const AVISO_BASE    = avisoBuscador.textContent;
    let ultimaConsulta  = 0;   // descarta las respuestas que llegan tarde

    function avisar(texto, tipo) {
        avisoBuscador.textContent = texto || AVISO_BASE;
        avisoBuscador.className   = 'form-text mt-1' + (tipo ? ' text-' + tipo : '');
    }

    function limpiarBusqueda() {
        ultimaConsulta++;
        window._ultimoResultado = [];
        window._ultimaQ         = null;
        resultadoDiv.innerHTML  = '';
        spinner.classList.remove('activo');
    }

    const mismoNumero = (f, q) => String(f.factura ?? '').trim().toLowerCase() === q.toLowerCase();

    buscador.addEventListener('input', function () {
        clearTimeout(debounceTimer);
        avisar();
        const q = this.value.trim();
        if (q.length < 2) {
            limpiarBusqueda();
            return;
        }
        debounceTimer = setTimeout(() => buscar(q), 350);
    });

    // Enter: si queda una sola factura por agregar (o una con el número
    // exacto), se agrega y el campo queda vacío para digitar la siguiente.
    // Nunca envía el formulario.
    buscador.addEventListener('keydown', async function (e) {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        const q = this.value.trim();
        if (!q) return;

        clearTimeout(debounceTimer);
        const data = q === window._ultimaQ ? (window._ultimoResultado || []) : await buscar(q);
        if (data === null || buscador.value.trim() !== q) return;   // falló, o siguió escribiendo

        const libres  = data.filter(f => seleccionadas[f.id] === undefined);
        const exactas = libres.filter(f => mismoNumero(f, q));
        const elegida = exactas.length === 1 ? exactas[0] : (libres.length === 1 ? libres[0] : null);

        if (elegida) {
            agregarFactura(elegida);
            buscador.value = '';
            limpiarBusqueda();
            avisar('Agregada la factura N° ' + elegida.factura + '. Digita la siguiente.', 'success');
            buscador.focus();
        } else if (data.some(f => mismoNumero(f, q))) {
            avisar('La factura N° ' + q + ' ya está en esta entrega.', 'warning');
        } else if (libres.length === 0) {
            avisar('No hay facturas disponibles con «' + q + '».', 'danger');
        } else {
            avisar('Hay ' + libres.length + ' coincidencias: sigue digitando o elige una con «Agregar».', 'warning');
        }
    });

    async function buscar(q) {
        const n = ++ultimaConsulta;
        spinner.classList.add('activo');
        resultadoDiv.innerHTML = '';
        try {
            const res  = await fetch(urlBuscar(q), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const data = await res.json();
            if (n === ultimaConsulta) {
                window._ultimoResultado = data;
                window._ultimaQ         = q;
                renderResultados(data);
            }
            return data;
        } catch (e) {
            if (n === ultimaConsulta) {
                resultadoDiv.innerHTML = '<p class="text-danger small mt-2">Error al buscar. Intenta nuevamente.</p>';
            }
            return null;
        } finally {
            if (n === ultimaConsulta) spinner.classList.remove('activo');
        }
    }
