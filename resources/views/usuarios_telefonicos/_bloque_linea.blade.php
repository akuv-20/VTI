{{-- Bloque diferido de la ficha 360°: lo local más sus tickets de GLPI, en orden. --}}
<x-panel titulo="Línea de tiempo" icono="bi-clock-history">
    <x-linea-tiempo :eventos="$d['eventos']" :max="14" />
</x-panel>
