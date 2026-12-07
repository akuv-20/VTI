{{-- Bloque diferido de la ficha 360° del sitio: caídas de la semana (CheckMK) e hitos de la ficha. --}}
<x-panel titulo="Línea de tiempo" icono="bi-clock-history">
    @unless($d['cmk_ok'])
        <div class="small mb-2" style="color:var(--vti-suave)"><i class="bi bi-plug me-1"></i>Sin el historial de CheckMK: solo los hitos de la ficha.</div>
    @endunless
    <x-linea-tiempo :eventos="$d['linea']" :max="14" vacio="Sin movimientos registrados." />
</x-panel>
