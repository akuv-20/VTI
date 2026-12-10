{{-- Ficha de contacto con Entel (App\Support\InformacionEntel). Va FUERA de la
     .vti-page: las tablas vivas reemplazan esa zona y se llevarían el modal.
     El botón que la abre es enlaces._info_boton. --}}
@php
    $info  = \App\Support\InformacionEntel::leer();
    $pasos = \App\Support\InformacionEntel::pasos($info['pasos']);
    $datosConValor = collect($info['datos'])->filter(fn($d) => $d['valor'] !== '');
    $puedeEditar = auth()->user()?->can('admin');
@endphp
<style>
    .ein-dato { display:flex; align-items:center; gap:.6rem; padding:.55rem 0; border-bottom:1px dashed var(--vti-borde, #e2e8f0); }
    .ein-dato:last-child { border-bottom:0; }
    .ein-et  { font-size:.75rem; color:var(--vti-suave, #64748b); min-width:150px; }
    .ein-val { font-weight:600; font-size:.95rem; color:var(--vti-tinta, #1e293b); word-break:break-word; }
    .ein-val a { text-decoration:none; }
    .ein-copiar { margin-left:auto; flex-shrink:0; }
    .ein-titulo { font-size:.72rem; font-weight:700; text-transform:uppercase; letter-spacing:.04em; color:var(--vti-suave, #64748b); margin:1.1rem 0 .4rem; }
    .ein-pasos { padding-left:1.3rem; margin:0; }
    .ein-pasos li { padding:.2rem 0; font-size:.88rem; }
    .ein-notas { font-size:.86rem; white-space:pre-line; background:var(--vti-superficie-2, #f8fafc); border-radius:8px; padding:.6rem .8rem; }
    .ein-fila { display:grid; grid-template-columns:1fr 1.4fr auto; gap:.4rem; margin-bottom:.4rem; }
</style>

<div class="modal fade" id="modalInfoEntel" tabindex="-1" aria-labelledby="modalInfoEntelTitulo" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalInfoEntelTitulo"><i class="bi bi-info-circle me-2"></i>Información para reclamar a Entel</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            {{-- Lectura --}}
            <div class="modal-body" data-ein-modo="ver">
                @if($datosConValor->isEmpty() && !$pasos && $info['notas'] === '')
                    <x-vacio icono="bi-info-circle">
                        Todavía no hay información cargada.
                        @if($puedeEditar) Usa «Editar» para agregar el teléfono, el RUT y los pasos. @else Pídele a un administrador que la complete. @endif
                    </x-vacio>
                @endif

                @foreach($datosConValor as $d)
                    @php $enlace = \App\Support\InformacionEntel::enlace($d['valor']); @endphp
                    <div class="ein-dato">
                        <div class="ein-et">{{ $d['etiqueta'] ?: '—' }}</div>
                        <div class="ein-val">
                            @if($enlace)
                                <a href="{{ $enlace }}" @if(str_starts_with($enlace, 'http')) target="_blank" rel="noopener" @endif>
                                    @if(str_starts_with($enlace, 'tel:'))<i class="bi bi-telephone-fill me-1"></i>@endif{{ $d['valor'] }}
                                </a>
                            @else
                                {{ $d['valor'] }}
                            @endif
                        </div>
                        <button type="button" class="btn btn-outline-secondary btn-sm ein-copiar" data-ein-copiar="{{ $d['valor'] }}" title="Copiar">
                            <i class="bi bi-clipboard"></i>
                        </button>
                    </div>
                @endforeach

                @if($pasos)
                    <div class="ein-titulo">Pasos</div>
                    <ol class="ein-pasos">
                        @foreach($pasos as $p)<li>{{ $p }}</li>@endforeach
                    </ol>
                @endif

                @if($info['notas'] !== '')
                    <div class="ein-titulo">Notas</div>
                    <div class="ein-notas">{{ $info['notas'] }}</div>
                @endif

                @if($info['actualizado_por'])
                    <div class="text-muted mt-3" style="font-size:.72rem">
                        Actualizado por {{ $info['actualizado_por'] }}
                        @if($info['actualizado_at']) el {{ \Illuminate\Support\Carbon::parse($info['actualizado_at'])->setTimezone(\App\Support\ZonaHoraria::actual())->format('d/m/Y H:i') }}@endif
                    </div>
                @endif
            </div>

            @if($puedeEditar)
            {{-- Edición (solo admin) --}}
            <form method="POST" action="{{ route('enlaces.informacion.guardar') }}" class="modal-body" data-ein-modo="editar" hidden>
                @csrf @method('PUT')
                <div class="ein-titulo mt-0">Datos</div>
                <div class="text-muted mb-2" style="font-size:.76rem">
                    Un teléfono, correo o enlace queda clicable. Deja una fila en blanco para quitarla.
                </div>
                <div id="einFilas">
                    @foreach($info['datos'] as $n => $d)
                        <div class="ein-fila">
                            <input type="text" class="form-control form-control-sm" name="datos[{{ $n }}][etiqueta]" value="{{ $d['etiqueta'] }}" placeholder="Etiqueta (ej. RUT de la empresa)" maxlength="80">
                            <input type="text" class="form-control form-control-sm" name="datos[{{ $n }}][valor]" value="{{ $d['valor'] }}" placeholder="Valor" maxlength="300">
                            <button type="button" class="btn btn-outline-danger btn-sm" data-ein-quitar title="Quitar"><i class="bi bi-x-lg"></i></button>
                        </div>
                    @endforeach
                </div>
                <button type="button" class="btn btn-outline-secondary btn-sm" data-ein-agregar><i class="bi bi-plus-lg me-1"></i>Agregar dato</button>

                <div class="ein-titulo">Pasos <span class="text-muted fw-normal text-lowercase">(uno por línea; se numeran solos)</span></div>
                <textarea name="pasos" class="form-control form-control-sm" rows="6" maxlength="5000"
                          placeholder="Llamar a la mesa de ayuda&#10;Dar el RUT de la empresa y el código de servicio&#10;Anotar el N° de ticket en la incidencia">{{ $info['pasos'] }}</textarea>

                <div class="ein-titulo">Notas</div>
                <textarea name="notas" class="form-control form-control-sm" rows="3" maxlength="5000"
                          placeholder="Horarios, escalamiento, ejecutivo comercial…">{{ $info['notas'] }}</textarea>
            </form>
            @endif

            <div class="modal-footer">
                @if($puedeEditar)
                    <button type="button" class="btn btn-outline-primary btn-sm me-auto" data-ein-cambiar="editar" data-ein-modo="ver"><i class="bi bi-pencil me-1"></i>Editar</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm me-auto" data-ein-cambiar="ver" data-ein-modo="editar" hidden>Cancelar</button>
                    <button type="button" class="btn btn-primary btn-sm" data-ein-guardar data-ein-modo="editar" hidden><i class="bi bi-check-lg me-1"></i>Guardar</button>
                @endif
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal" data-ein-modo="ver">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    // Delegado en el documento y una sola vez: la vista puede volver a pintarse.
    if (window.__einListo) return;
    window.__einListo = true;

    document.addEventListener('click', function (e) {
        const modal = document.getElementById('modalInfoEntel');
        if (!modal) return;

        const copiar = e.target.closest('[data-ein-copiar]');
        if (copiar) {
            navigator.clipboard?.writeText(copiar.dataset.einCopiar).then(() => {
                const i = copiar.querySelector('i');
                i.className = 'bi bi-check-lg text-success';
                setTimeout(() => { i.className = 'bi bi-clipboard'; }, 1200);
            });
            return;
        }

        const cambiar = e.target.closest('[data-ein-cambiar]');
        if (cambiar) {
            modal.querySelectorAll('[data-ein-modo]').forEach(el => { el.hidden = el.dataset.einModo !== cambiar.dataset.einCambiar; });
            return;
        }

        if (e.target.closest('[data-ein-guardar]')) {
            modal.querySelector('form[data-ein-modo="editar"]').requestSubmit();
            return;
        }

        if (e.target.closest('[data-ein-quitar]')) {
            e.target.closest('.ein-fila').remove();
            return;
        }

        if (e.target.closest('[data-ein-agregar]')) {
            const filas = document.getElementById('einFilas');
            const n = Date.now();
            const fila = document.createElement('div');
            fila.className = 'ein-fila';
            fila.innerHTML =
                '<input type="text" class="form-control form-control-sm" name="datos[' + n + '][etiqueta]" placeholder="Etiqueta" maxlength="80">' +
                '<input type="text" class="form-control form-control-sm" name="datos[' + n + '][valor]" placeholder="Valor" maxlength="300">' +
                '<button type="button" class="btn btn-outline-danger btn-sm" data-ein-quitar title="Quitar"><i class="bi bi-x-lg"></i></button>';
            filas.appendChild(fila);
            fila.querySelector('input').focus();
        }
    });

    // Al cerrar, vuelve a la lectura.
    document.addEventListener('hidden.bs.modal', function (e) {
        if (e.target.id !== 'modalInfoEntel') return;
        e.target.querySelectorAll('[data-ein-modo]').forEach(el => { el.hidden = el.dataset.einModo !== 'ver'; });
    });
})();
</script>
