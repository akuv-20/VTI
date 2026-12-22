{{-- Una hoja del acta de entrega de teléfono. Espera $acta y $appLogo. --}}
<div class="page-wrap">
    <div class="acta-band"></div>
    <div class="acta">

        @php
            $tipo       = $acta->tipo_acta ?? 'equipo_sim';
            $conEquipo  = $tipo === 'equipo_sim' || $tipo === 'solo_equipo';
            $conSim     = $tipo === 'equipo_sim' || $tipo === 'solo_sim';
            $soloEquipo = $tipo === 'solo_equipo';
            $soloSim    = $tipo === 'solo_sim';
        @endphp

        {{-- Header --}}
        <div class="acta-header">
            @if(!empty($appLogo))
                <img src="{{ $appLogo }}" alt="Logo">
            @else
                <div class="acta-logo-fallback">VTI</div>
            @endif
            <div class="acta-title-block">
                <div class="acta-title">Acta de Entrega{{ $soloSim ? ' de SIM' : ($soloEquipo ? ' de Equipo' : '') }}<br>{{ $soloEquipo ? 'Equipo Telefónico' : 'Teléfono Móvil / Banda Ancha' }}</div>
                <div class="acta-num">N° {{ str_pad($acta->id, 6, '0', STR_PAD_LEFT) }} &nbsp;·&nbsp; Emitida el {{ $acta->fecha_emision->format('d/m/Y') }}</div>
            </div>
        </div>

        {{-- Datos generales + equipo en grid --}}
        <div class="datos-grid">
            <div class="dato-cell">
                <div class="dato-label">Nombre del Empleado</div>
                <div class="dato-value">{{ $acta->nombre_receptor ?? '—' }}</div>
            </div>
            <div class="dato-cell">
                <div class="dato-label">Fecha de Entrega</div>
                <div class="dato-value">{{ $acta->fecha_emision->format('d-m-Y') }}</div>
            </div>
            <div class="dato-cell">
                <div class="dato-label">Zona</div>
                <div class="dato-value">{{ $acta->zona ?? '—' }}</div>
            </div>
            @if($conEquipo)
            <div class="dato-cell">
                <div class="dato-label">Marca</div>
                <div class="dato-value">{{ $acta->marca ?? '—' }}</div>
            </div>
            <div class="dato-cell">
                <div class="dato-label">Modelo</div>
                <div class="dato-value">{{ $acta->modelo ?? '—' }}</div>
            </div>
            @if($acta->propiedad)
            <div class="dato-cell">
                <div class="dato-label">Propiedad</div>
                <div class="dato-value">{{ $acta->propiedad }}</div>
            </div>
            @endif
            @endif
            @if($conSim)
            <div class="dato-cell">
                <div class="dato-label">Compañía</div>
                <div class="dato-value">{{ $acta->compania ?? '—' }}</div>
            </div>
            <div class="dato-cell">
                <div class="dato-label">N° Teléfono</div>
                <div class="dato-value">{{ $acta->numero_telefono ?? '—' }}</div>
            </div>
            @endif
            @if($conEquipo && $acta->imei_equipo)
            <div class="dato-cell">
                <div class="dato-label">IMEI Equipo</div>
                <div class="dato-value mono">{{ $acta->imei_equipo }}</div>
            </div>
            @endif
            @if($conEquipo && $acta->mac_wifi)
            <div class="dato-cell">
                <div class="dato-label">MAC WiFi</div>
                <div class="dato-value mono">{{ $acta->mac_wifi }}</div>
            </div>
            @endif
            @if($conSim && $acta->imei_sim)
            <div class="dato-cell">
                <div class="dato-label">IMEI SIM</div>
                <div class="dato-value mono">{{ $acta->imei_sim }}</div>
            </div>
            @endif
        </div>

        @if($conEquipo)
        {{-- Condición --}}
        <div class="section-title">Condición del Equipo</div>
        <div class="condicion-row">
            <div class="condicion-item">
                <div class="check-square {{ $acta->condicion === 'Nuevo' ? 'marked' : '' }}">
                    {{ $acta->condicion === 'Nuevo' ? '✓' : '' }}
                </div>
                <span>Nuevo</span>
            </div>
            <div class="condicion-item">
                <div class="check-square {{ $acta->condicion === 'Usado' ? 'marked' : '' }}">
                    {{ $acta->condicion === 'Usado' ? '✓' : '' }}
                </div>
                <span>Usado</span>
            </div>
        </div>

        {{-- Accesorios --}}
        @php $acc = $acta->accesorios ?? []; $doc = $acta->documentacion ?? []; @endphp

        <div class="section-title">Accesorios</div>
        <table class="check-table">
            <thead>
                <tr>
                    <th>Ítem</th>
                    <th style="width:80px">Sí</th>
                    <th style="width:80px">No</th>
                </tr>
            </thead>
            <tbody>
                @foreach([
                    'cargador_usb'   => 'Cargador (Cable USB C)',
                    'cargador_auto'  => 'Cargador de automóvil',
                    'manos_libres'   => 'Manos libres (auricular)',
                    'cd_informacion' => 'Cd de información',
                ] as $key => $label)
                <tr>
                    <td>{{ $label }}</td>
                    <td><span class="check-dot {{ ($acc[$key] ?? '') === 'SI' ? 'si' : '' }}">{{ ($acc[$key] ?? '') === 'SI' ? '✓' : '' }}</span></td>
                    <td><span class="check-dot {{ ($acc[$key] ?? '') === 'NO' ? 'no' : '' }}">{{ ($acc[$key] ?? '') === 'NO' ? '✗' : '' }}</span></td>
                </tr>
                @endforeach
            </tbody>
        </table>

        {{-- Documentación --}}
        <div class="section-title">Documentación</div>
        <table class="check-table">
            <thead>
                <tr>
                    <th>Ítem</th>
                    <th style="width:80px">Sí</th>
                    <th style="width:80px">No</th>
                </tr>
            </thead>
            <tbody>
                @foreach([
                    'manual_propietario' => 'Manual del Propietario',
                    'procedimiento_uso'  => 'Procedimiento uso de teléfono móvil',
                ] as $key => $label)
                <tr>
                    <td>{{ $label }}</td>
                    <td><span class="check-dot {{ ($doc[$key] ?? '') === 'SI' ? 'si' : '' }}">{{ ($doc[$key] ?? '') === 'SI' ? '✓' : '' }}</span></td>
                    <td><span class="check-dot {{ ($doc[$key] ?? '') === 'NO' ? 'no' : '' }}">{{ ($doc[$key] ?? '') === 'NO' ? '✗' : '' }}</span></td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @endif

        {{-- Observación --}}
        <div class="section-title">Observación</div>
        <div class="obs-box">{{ $acta->observacion ?? '' }}</div>

        {{-- Importante --}}
        <div class="importante">
            @if($soloSim)
                <strong>Importante:</strong> Se hace entrega de la tarjeta SIM asociada al número indicado,
                de uso exclusivo laboral. El empleado es responsable de su resguardo y del uso adecuado del
                plan asociado. En caso de pérdida o robo de la SIM, informe de inmediato al área de TI para
                el bloqueo correspondiente.
            @else
                <strong>Importante:</strong> El equipo entregado es de uso exclusivo laboral y debe ser
                tratado con cuidado. Evite exponerlo a golpes, humedad o temperaturas extremas. No instale
                aplicaciones no autorizadas ni lo use para fines personales fuera de la política de la empresa.
                En caso de pérdida, robo o daño, informe de inmediato al área de TI. El empleado es responsable
                del buen estado y custodia del equipo durante toda su vigencia de uso.
            @endif
        </div>

        {{-- Firmas --}}
        <div class="firmas">
            <div class="firma-bloque">
                <div class="firma-linea"></div>
                <div class="firma-nombre">{{ $acta->impreso_por }}</div>
                <div class="firma-rol">Entrega Conforme</div>
            </div>
            <div class="firma-bloque">
                <div class="firma-linea"></div>
                <div class="firma-nombre">{{ $acta->nombre_receptor ?? '—' }}</div>
                <div class="firma-rol">Recibe Conforme</div>
            </div>
        </div>

    </div>
</div>
