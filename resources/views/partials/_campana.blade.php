{{-- Campana de notificaciones del topbar (App\Services\Notificaciones).
     Consulta cada 45 s mientras la pestaña está a la vista; lo nuevo aparece
     además como aviso flotante y el número va en el título de la pestaña. --}}
<style>
    .vnt { position:relative; margin-left:8px; }
    .vnt-btn { position:relative; width:34px; height:34px; border-radius:9px; border:1px solid var(--vti-borde); background:var(--vti-superficie-2); color:var(--vti-suave);
               display:inline-flex; align-items:center; justify-content:center; cursor:pointer; transition:background .15s, color .15s; }
    .vnt-btn:hover, .vnt-btn[aria-expanded=true] { background:var(--vti-superficie); color:var(--vti-tinta); border-color:var(--vti-marca-borde); }
    .vnt-btn i { font-size:1rem; }
    .vnt-btn.timbra i { animation:vntTimbre .9s ease; transform-origin:50% 0; }
    @keyframes vntTimbre { 0%,100% { transform:rotate(0); } 15% { transform:rotate(16deg); } 30% { transform:rotate(-14deg); } 45% { transform:rotate(10deg); } 60% { transform:rotate(-6deg); } 75% { transform:rotate(3deg); } }
    .vnt-num { position:absolute; top:-6px; right:-6px; min-width:18px; height:18px; padding:0 5px; border-radius:9px; background:var(--vti-coral); color:#fff;
               font-size:.66rem; font-weight:800; line-height:18px; text-align:center; box-shadow:0 0 0 2px #fff; }
    .vnt-panel { position:absolute; right:0; top:calc(100% + 8px); z-index:1055; width:min(400px, calc(100vw - 24px)); max-height:min(560px, calc(100vh - 90px));
                 display:flex; flex-direction:column; background:var(--vti-superficie, #fff); border:1px solid var(--vti-borde, var(--vti-borde, #e2e8f0)); border-radius:14px;
                 box-shadow:0 18px 40px -12px rgba(15,23,42,.35); opacity:0; transform:translateY(-6px); pointer-events:none; transition:opacity .15s, transform .15s; }
    .vnt-panel.abierto { opacity:1; transform:none; pointer-events:auto; }
    .vnt-cab { display:flex; align-items:center; gap:.5rem; padding:.7rem .9rem; border-bottom:1px solid var(--vti-borde, var(--vti-borde, #e2e8f0)); }
    .vnt-cab b { flex:1; font-size:.9rem; color:var(--vti-tinta, #0f172a); }
    .vnt-cab button { border:0; background:none; color:var(--vti-marca); font-size:.76rem; font-weight:600; padding:0; cursor:pointer; }
    .vnt-cab button:disabled { color:var(--vti-suave, #94a3b8); cursor:default; }
    .vnt-lista { overflow:auto; flex:1; }
    .vnt-item { display:flex; gap:.65rem; padding:.65rem .9rem; text-decoration:none; color:inherit; border-bottom:1px solid var(--vti-borde, var(--vti-borde, #f1f5f9)); position:relative; }
    .vnt-item:hover { background:var(--vti-superficie-2, #f8fafc); color:inherit; }
    .vnt-item.nueva { background:rgba(0,105,90,.05); }
    .vnt-item.nueva::after { content:''; position:absolute; right:.8rem; top:1rem; width:8px; height:8px; border-radius:50%; background:var(--vti-marca); }
    .vnt-ico { width:32px; height:32px; border-radius:9px; flex-shrink:0; display:flex; align-items:center; justify-content:center; font-size:.95rem;
               color:var(--t); background:color-mix(in srgb, var(--t) 13%, transparent); }
    .vnt-txt { min-width:0; flex:1; padding-right:.9rem; }
    .vnt-tit { font-size:.83rem; font-weight:600; color:var(--vti-tinta, #0f172a); line-height:1.3; }
    .vnt-item:not(.nueva) .vnt-tit { font-weight:500; }
    .vnt-det { font-size:.75rem; color:var(--vti-suave, #64748b); line-height:1.3; margin-top:.1rem; overflow:hidden; text-overflow:ellipsis; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; }
    .vnt-hace { font-size:.68rem; color:var(--vti-suave, #94a3b8); margin-top:.2rem; }
    .vnt-vacio { padding:2.2rem 1rem; text-align:center; color:var(--vti-suave, #94a3b8); font-size:.85rem; }
    .vnt-vacio i { font-size:1.8rem; display:block; margin-bottom:.4rem; opacity:.6; }
    .vnt-peligro { --t:#dc2626; } .vnt-aviso { --t:#d97706; } .vnt-exito { --t:#16a34a; } .vnt-info { --t:var(--vti-marca); }
    [data-bs-theme=dark] .vnt-btn { background:var(--vti-superficie-2); border-color:var(--vti-borde); color:var(--vti-suave); }
    [data-bs-theme=dark] .vnt-btn:hover, [data-bs-theme=dark] .vnt-btn[aria-expanded=true] { background:var(--vti-superficie); color:var(--vti-tinta); }
    [data-bs-theme=dark] .vnt-num { box-shadow:0 0 0 2px var(--vti-superficie); }
    @media (prefers-reduced-motion: reduce) { .vnt-btn.timbra i { animation:none; } }
</style>

<div class="vnt" id="vnt" data-url="{{ route('notificaciones.index') }}" data-leer="{{ route('notificaciones.leer_todas') }}">
    <button type="button" class="vnt-btn" id="vntBtn" title="Notificaciones" aria-label="Notificaciones" aria-haspopup="true" aria-expanded="false">
        <i class="bi bi-bell"></i><span class="vnt-num" id="vntNum" hidden></span>
    </button>
    <div class="vnt-panel" id="vntPanel" role="dialog" aria-label="Notificaciones">
        <div class="vnt-cab"><b>Notificaciones</b><button type="button" id="vntLeer" disabled>Marcar todo como leído</button></div>
        <div class="vnt-lista" id="vntLista"><div class="vnt-vacio"><i class="bi bi-hourglass-split"></i>Cargando…</div></div>
    </div>
</div>

<script>
(() => {
    const caja = document.getElementById('vnt'), btn = document.getElementById('vntBtn'), panel = document.getElementById('vntPanel');
    const num = document.getElementById('vntNum'), lista = document.getElementById('vntLista'), leer = document.getElementById('vntLeer');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }[c]));
    const TONO_AVISO = { peligro: 'error', aviso: 'aviso', exito: 'exito', info: 'info' };
    const titulo0 = document.title.replace(/^\(\d+\+?\)\s*/, '');
    let ultimoId = null, temporizador = null, pidiendo = false;

    function pintar(d) {
        const n = d.no_leidas;
        num.hidden = !n;
        num.textContent = n > 99 ? '99+' : n;
        document.title = (n ? `(${n > 99 ? '99+' : n}) ` : '') + titulo0;
        leer.disabled = !n;
        lista.innerHTML = d.items.length ? d.items.map(it => `
            <a class="vnt-item vnt-${esc(it.tono)}${it.leida ? '' : ' nueva'}" ${it.url ? `href="${esc(it.url)}"` : 'role="listitem"'} data-id="${it.id}">
                <span class="vnt-ico"><i class="bi ${esc(it.icono)}"></i></span>
                <span class="vnt-txt"><div class="vnt-tit">${esc(it.titulo)}</div>${it.detalle ? `<div class="vnt-det">${esc(it.detalle)}</div>` : ''}<div class="vnt-hace">${esc(it.hace)}</div></span>
            </a>`).join('')
            : '<div class="vnt-vacio"><i class="bi bi-bell-slash"></i>No tienes notificaciones.</div>';
    }

    async function consultar() {
        if (pidiendo) return;
        pidiendo = true;
        try {
            const r = await fetch(caja.dataset.url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!r.ok) return;
            const d = await r.json();
            // Lo llegado desde la consulta anterior: aviso flotante (como mucho tres).
            if (ultimoId !== null) {
                const nuevas = d.items.filter(it => it.id > ultimoId && !it.leida);
                if (nuevas.length) {
                    btn.classList.remove('timbra'); void btn.offsetWidth; btn.classList.add('timbra');
                    if (nuevas.length > 3) window.vtiAviso?.(`${nuevas.length} notificaciones nuevas: abre la campana para verlas.`, 'info', { titulo: 'Notificaciones' });
                    else nuevas.reverse().forEach(it => window.vtiAviso?.(it.detalle || '', TONO_AVISO[it.tono] || 'info', { titulo: it.titulo }));
                }
            }
            ultimoId = Math.max(ultimoId ?? 0, ...d.items.map(it => it.id));
            pintar(d);
        } catch (e) {
            // Sin conexión: se reintenta en la próxima vuelta.
        } finally {
            pidiendo = false;
        }
    }

    function programar() {
        clearInterval(temporizador);
        if (document.visibilityState === 'visible') temporizador = setInterval(consultar, 45000);
    }
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') consultar(); programar(); });

    function abrir(si) {
        panel.classList.toggle('abierto', si);
        btn.setAttribute('aria-expanded', si);
        if (si) consultar();
    }
    btn.addEventListener('click', e => { e.stopPropagation(); abrir(!panel.classList.contains('abierto')); });
    document.addEventListener('click', e => { if (!caja.contains(e.target)) abrir(false); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && panel.classList.contains('abierto')) { abrir(false); btn.focus(); } });

    leer.addEventListener('click', async () => {
        leer.disabled = true;
        await fetch(caja.dataset.leer, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' }, credentials: 'same-origin' }).catch(() => {});
        consultar();
    });

    consultar();
    programar();
})();
</script>
