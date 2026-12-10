@extends('layouts.app')

@php
    $porGrupo = $modulos->groupBy(fn($m) => $m->grupo ?: 'Otros');
    $activos  = $usuarios->where('activo', true)->count();
@endphp

@section('content')
<style>
    .um-grid { display:grid; grid-template-columns:280px 1fr; gap:1rem; align-items:start; }
    @media (max-width: 900px) { .um-grid { grid-template-columns:1fr; } }

    .um-mods { background:var(--vti-superficie, #fff); border:1px solid var(--vti-borde, #e2e8f0); border-radius:10px; overflow:hidden; position:sticky; top:1rem; max-height:calc(100vh - 2rem); overflow-y:auto; }
    .um-grupo { font-size:.68rem; font-weight:700; text-transform:uppercase; letter-spacing:.04em; color:var(--vti-suave, #64748b); padding:.6rem .9rem .3rem; }
    .um-mod { display:flex; align-items:center; gap:.5rem; padding:.42rem .9rem; font-size:.84rem; color:var(--vti-tinta, #1e293b); text-decoration:none; border-left:3px solid transparent; }
    .um-mod:hover { background:var(--vti-superficie-2, #f8fafc); }
    .um-mod.activo { background:var(--vti-marca-suave, #e6f2f0); border-left-color:var(--vti-marca, #00695a); font-weight:600; }
    .um-mod .um-n { margin-left:auto; font-size:.72rem; color:var(--vti-suave, #64748b); background:var(--vti-superficie-2, #f1f5f9); border-radius:20px; padding:0 .45rem; min-width:1.6rem; text-align:center; }
    .um-mod .um-n.cero { opacity:.5; }

    .um-panel { background:var(--vti-superficie, #fff); border:1px solid var(--vti-borde, #e2e8f0); border-radius:10px; }
    .um-cab { padding:1rem 1.1rem .8rem; border-bottom:1px solid var(--vti-borde, #e2e8f0); }
    .um-cab h5 { margin:0; font-weight:700; }
    .um-prefijos code { font-size:.72rem; background:var(--vti-superficie-2, #f1f5f9); padding:1px 5px; border-radius:4px; margin-right:.25rem; }
    .um-barra { display:flex; flex-wrap:wrap; gap:.5rem; align-items:center; padding:.7rem 1.1rem; border-bottom:1px solid var(--vti-borde, #e2e8f0); }

    .um-lista { display:grid; grid-template-columns:repeat(auto-fill, minmax(260px, 1fr)); gap:.4rem; padding:.9rem 1.1rem; }
    .um-u { display:flex; align-items:center; gap:.6rem; padding:.45rem .6rem; border:1px solid var(--vti-borde, #e2e8f0); border-radius:8px; cursor:pointer; margin:0; }
    .um-u:hover { border-color:var(--vti-marca-borde, #99c9c1); }
    .um-u:has(input:checked) { background:var(--vti-marca-suave, #e6f2f0); border-color:var(--vti-marca-borde, #99c9c1); }
    .um-u.inactivo { opacity:.6; }
    .um-u .um-nom { font-size:.84rem; font-weight:600; line-height:1.2; }
    .um-u .um-mail { font-size:.72rem; color:var(--vti-suave, #64748b); overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .um-u input { flex-shrink:0; margin:0; }
    .um-u > div { min-width:0; }

    .um-pie { display:flex; flex-wrap:wrap; gap:.6rem; align-items:center; padding:.8rem 1.1rem; border-top:1px solid var(--vti-borde, #e2e8f0); position:sticky; bottom:0; background:var(--vti-superficie, #fff); border-radius:0 0 10px 10px; }
    .um-sucio { color:var(--vti-coral, #e8590c); font-size:.8rem; font-weight:600; }
    .um-admins { padding:.2rem 1.1rem .9rem; font-size:.78rem; color:var(--vti-suave, #64748b); }
    .um-admins .badge { font-weight:500; }
</style>

<div class="container-fluid vti-page">
    <x-encabezado titulo="Usuarios por módulo" icono="bi-grid-3x3-gap" />

    @if(!$modulo)
        <x-vacio icono="bi-grid">No hay módulos activos.</x-vacio>
    @else
    <div class="um-grid">

        {{-- Módulos --}}
        <nav class="um-mods" aria-label="Módulos">
            @foreach($porGrupo as $grupo => $mods)
                <div class="um-grupo">{{ $grupo }}</div>
                @foreach($mods as $m)
                    <a href="{{ route('admin.usuarios.modulos', ['modulo' => $m->id]) }}"
                       class="um-mod {{ $m->id === $modulo->id ? 'activo' : '' }}" title="{{ $m->descripcion }}">
                        <span>{{ $m->label }}</span>
                        <span class="um-n {{ $m->users_count ? '' : 'cero' }}">{{ $m->users_count }}</span>
                    </a>
                @endforeach
            @endforeach
        </nav>

        {{-- Usuarios del módulo elegido --}}
        <form method="POST" action="{{ route('admin.usuarios.modulos.guardar', $modulo) }}" class="um-panel" id="umForm">
            @csrf @method('PUT')

            <div class="um-cab">
                <div class="text-muted" style="font-size:.75rem">{{ $modulo->grupo ?: 'Otros' }}</div>
                <h5>{{ $modulo->label }}</h5>
                @if($modulo->descripcion)
                    <div class="text-muted" style="font-size:.82rem">{{ $modulo->descripcion }}</div>
                @endif
                <div class="um-prefijos mt-1" title="Rutas que abre este módulo">
                    @foreach($modulo->route_prefixes ?? [] as $p)<code>{{ $p }}</code>@endforeach
                </div>
            </div>

            <div class="um-barra">
                <div class="input-group input-group-sm" style="max-width:280px">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="text" class="form-control" id="umBuscar" placeholder="Filtrar por nombre o correo…" autocomplete="off">
                </div>
                <select class="form-select form-select-sm" id="umVer" style="width:auto">
                    <option value="todos">Todos</option>
                    <option value="con">Con el módulo</option>
                    <option value="sin">Sin el módulo</option>
                </select>
                <div class="form-check form-switch mb-0 ms-1">
                    <input class="form-check-input" type="checkbox" id="umInactivos">
                    <label class="form-check-label small" for="umInactivos">Mostrar inactivos</label>
                </div>
                <div class="ms-auto d-flex gap-1">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-um-marcar="1"><i class="bi bi-check2-all me-1"></i>Marcar visibles</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-um-marcar="0"><i class="bi bi-x-lg me-1"></i>Desmarcar visibles</button>
                </div>
            </div>

            <div class="um-lista" id="umLista">
                @foreach($usuarios as $u)
                    @php $tiene = in_array($u->id, $asignados); @endphp
                    <label class="um-u {{ $u->activo ? '' : 'inactivo' }}"
                           data-texto="{{ Str::lower($u->name . ' ' . $u->email) }}" data-activo="{{ $u->activo ? 1 : 0 }}"
                           @if(!$u->activo && !$tiene) hidden @endif>
                        <input type="checkbox" class="form-check-input" name="usuarios[]" value="{{ $u->id }}" @checked($tiene) data-inicial="{{ $tiene ? 1 : 0 }}">
                        <div>
                            <div class="um-nom">
                                {{ $u->name }}
                                @unless($u->activo)<span class="badge bg-secondary-subtle text-secondary border ms-1" style="font-size:.62rem">Inactivo</span>@endunless
                            </div>
                            <div class="um-mail">{{ $u->email }}</div>
                        </div>
                    </label>
                @endforeach
            </div>
            <div class="text-muted px-3 pb-3" id="umVacio" style="display:none;font-size:.85rem">
                <i class="bi bi-search me-1"></i>Nadie coincide con el filtro.
            </div>

            @if($admins->isNotEmpty())
                <div class="um-admins">
                    <i class="bi bi-shield-lock me-1"></i>Con acceso por ser administradores:
                    @foreach($admins as $a)
                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle">{{ $a->name }}</span>
                    @endforeach
                </div>
            @endif

            <div class="um-pie">
                <span style="font-size:.85rem"><strong id="umCuenta">{{ count(array_intersect($asignados, $usuarios->pluck('id')->all())) }}</strong> de {{ $usuarios->count() }} usuarios con el módulo
                    <span class="text-muted">({{ $activos }} activos)</span></span>
                <span class="um-sucio" id="umSucio" hidden><i class="bi bi-exclamation-circle me-1"></i>Cambios sin guardar</span>
                <button class="btn btn-primary btn-sm ms-auto"><i class="bi bi-check-lg me-1"></i>Guardar</button>
            </div>
        </form>
    </div>
    @endif
</div>

<script>
(function () {
    const form = document.getElementById('umForm');
    if (!form) return;
    const filas     = Array.from(form.querySelectorAll('.um-u'));
    const buscar    = document.getElementById('umBuscar');
    const ver       = document.getElementById('umVer');
    const inactivos = document.getElementById('umInactivos');
    const cuenta    = document.getElementById('umCuenta');
    const sucio     = document.getElementById('umSucio');
    const vacio     = document.getElementById('umVacio');
    let enviando = false;

    function aplicar() {
        const q = buscar.value.trim().toLowerCase();
        let visibles = 0;
        filas.forEach(f => {
            const chk = f.querySelector('input').checked;
            // Un inactivo que tiene el módulo se ve siempre: si no, no habría cómo quitárselo.
            const ok = (!q || f.dataset.texto.includes(q))
                && (ver.value === 'todos' || (ver.value === 'con') === chk)
                && (inactivos.checked || f.dataset.activo === '1' || f.querySelector('input').dataset.inicial === '1');
            f.hidden = !ok;
            if (ok) visibles++;
        });
        vacio.style.display = visibles ? 'none' : 'block';
    }

    function contar() {
        const marcados = filas.filter(f => f.querySelector('input').checked).length;
        cuenta.textContent = marcados;
        sucio.hidden = !filas.some(f => {
            const i = f.querySelector('input');
            return i.checked !== (i.dataset.inicial === '1');
        });
    }

    form.querySelectorAll('[data-um-marcar]').forEach(b => b.addEventListener('click', () => {
        const valor = b.dataset.umMarcar === '1';
        filas.filter(f => !f.hidden).forEach(f => { f.querySelector('input').checked = valor; });
        contar();
    }));
    form.addEventListener('change', contar);
    buscar.addEventListener('input', aplicar);
    ver.addEventListener('change', aplicar);
    inactivos.addEventListener('change', aplicar);

    // Avisar antes de cambiar de módulo con cambios pendientes.
    form.addEventListener('submit', () => { enviando = true; });
    window.addEventListener('beforeunload', e => {
        if (!enviando && !sucio.hidden) { e.preventDefault(); e.returnValue = ''; }
    });

    contar();
})();
</script>
@endsection
