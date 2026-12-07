{{-- Bloque diferido de la ficha 360°: su cuenta de Entra ID (Microsoft Graph). --}}
@php
    $z = \App\Support\ZonaHoraria::actual();
    $f = fn($iso) => $iso ? \Illuminate\Support\Carbon::parse($iso)->setTimezone($z) : null;
    $u = $d['usuario'] ?? null;
    $metodos = ['microsoftAuthenticatorPush' => 'Authenticator', 'microsoftAuthenticatorPasswordless' => 'Authenticator sin clave',
                'softwareOneTimePasscode' => 'Código (app)', 'mobilePhone' => 'SMS / llamada', 'alternateMobilePhone' => 'Teléfono alterno',
                'officePhone' => 'Teléfono oficina', 'email' => 'Correo', 'fido2' => 'Llave FIDO2', 'windowsHelloForBusiness' => 'Windows Hello',
                'temporaryAccessPass' => 'Pase temporal', 'passKeySynced' => 'Passkey', 'passKeyDeviceBound' => 'Passkey (dispositivo)'];
@endphp
<x-panel titulo="Entra ID · Microsoft 365" icono="bi-microsoft">
    @if(!$d['ok'])
        <x-vacio icono="bi-plug">No se pudo consultar Entra ID: {{ \Illuminate\Support\Str::limit($d['error'] ?? '', 120) }}</x-vacio>
    @elseif(!$u)
        <x-vacio icono="bi-person-dash">No hay una cuenta de Entra ID con ese correo.</x-vacio>
    @else
        <div class="d-flex flex-wrap gap-2 mb-3">
            <span class="vx-chip vx-chip-{{ $u['habilitada'] ? 'exito' : 'peligro' }}"><i class="bi {{ $u['habilitada'] ? 'bi-person-check-fill' : 'bi-person-x-fill' }}"></i>{{ $u['habilitada'] ? 'Habilitada' : 'Deshabilitada' }}</span>
            @if($u['mfa'] === true)
                <span class="vx-chip vx-chip-exito"><i class="bi bi-shield-check"></i>MFA registrado</span>
            @elseif($u['mfa'] === false)
                <span class="vx-chip vx-chip-peligro"><i class="bi bi-shield-exclamation"></i>Sin MFA</span>
            @endif
            @if($u['admin'])<span class="vx-chip vx-chip-aviso"><i class="bi bi-star-fill"></i>Rol de administrador</span>@endif
            <span class="vx-chip"><i class="bi {{ $u['sincronizada'] ? 'bi-arrow-repeat' : 'bi-cloud' }}"></i>{{ $u['sincronizada'] ? 'Sincronizada desde AD' : 'Solo en la nube' }}</span>
        </div>
        <x-datos>
            <x-dato etiqueta="Inicio de sesión (UPN)">{{ $u['upn'] }}</x-dato>
            <x-dato etiqueta="Cargo">{{ $u['cargo'] }}</x-dato>
            <x-dato etiqueta="Área">{{ $u['area'] }}</x-dato>
            <x-dato etiqueta="Oficina">{{ $u['oficina'] }}</x-dato>
            <x-dato etiqueta="Último inicio de sesión">
                @if($x = $f($u['ultimo_ok'] ?? $u['ultimo']))
                    <span title="{{ $x->format('d-m-Y H:i') }}">{{ $x->locale('es')->diffForHumans() }}</span>
                @endif
            </x-dato>
            <x-dato etiqueta="Contraseña cambiada">{{ $f($u['clave'])?->format('d-m-Y') }}</x-dato>
            <x-dato etiqueta="Licencias" ancho="completo">
                @forelse($u['licencias'] as $l)
                    <span class="vx-chip vx-chip-info me-1">{{ $l }}</span>
                @empty
                    <span class="vx-nada">Sin licencias asignadas</span>
                @endforelse
            </x-dato>
            @if($u['metodos'])
            <x-dato etiqueta="Métodos de autenticación" ancho="completo">
                {{ collect($u['metodos'])->map(fn($m) => $metodos[$m] ?? $m)->implode(' · ') }}
            </x-dato>
            @endif
        </x-datos>
    @endif
</x-panel>
