<?php

namespace App\Console\Commands;

use App\Models\Compania;
use App\Models\EnlaceIncidencia;
use App\Models\EnlaceServicio;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date as FechaExcel;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Pasa al VTI el Excel «Servicios Entel automatizado»: los servicios (hoja
 * Servicios, con la OTC de la hoja Inventario) y las incidencias (hoja
 * Registro). Las demás hojas son copias antiguas de lo mismo o datos de 2005.
 *
 * Decisiones sobre el histórico:
 * - El servicio se busca por el nombre del sector, no por el código: tres
 *   servicios comparten el 10000013022.
 * - El mismo N° de ticket en el MISMO servicio son reclamos repetidos de una
 *   misma falla: el primero es la incidencia y los demás, seguimientos. En
 *   servicios distintos (una falla masiva) son incidencias separadas.
 * - Sin fecha de término: si tiene más de 30 días se da por cerrada (sin fecha
 *   de cierre); si no, queda abierta. Así no aparecen mil incidencias abiertas.
 * - «Reclama» es el login del técnico: se cruza con los usuarios del VTI por
 *   el correo o por inicial + primer apellido. El texto original se guarda
 *   siempre, para los técnicos que ya no están.
 * - Las horas del Excel son de Chile.
 *
 * Se puede repetir con --reemplazar (borra solo lo importado antes). Los
 * servicios que ya existan no se tocan: pueden haberse editado en el VTI.
 */
class ImportarIncidenciasEntel extends Command
{
    protected $signature = 'enlaces:importar-excel
        {archivo : Ruta del .xlsx}
        {--simular : Muestra lo que haría, sin guardar nada}
        {--reemplazar : Borra las incidencias importadas antes y vuelve a importar}
        {--usuario=* : Fuerza un login → id de usuario, ej. fhenriquez:8}';

    protected $description = 'Importa servicios e incidencias desde el Excel de reclamos a Entel';

    private const ZONA = 'America/Santiago';
    private const DIAS_ABIERTA = 30;

    private const CATEGORIAS = [
        'caida de servicio' => 'caida',
        'intermitencia'     => 'intermitencia',
        'lentitud'          => 'lentitud',
        'corte de fibra'    => 'corte_fibra',
        'telefonia'         => 'telefonia',
        'otro'              => 'otro',
    ];

    public function handle(): int
    {
        $archivo = $this->argument('archivo');
        if (!is_file($archivo)) {
            $this->error("No existe el archivo: {$archivo}");
            return self::FAILURE;
        }

        $previas = EnlaceIncidencia::where('origen', 'excel')->count();
        if ($previas && !$this->option('reemplazar') && !$this->option('simular')) {
            $this->error("Ya hay {$previas} incidencias importadas del Excel. Usa --reemplazar para volver a importarlas.");
            return self::FAILURE;
        }

        $this->info('Leyendo el Excel…');
        $libro = IOFactory::load($archivo);
        foreach (['Registro', 'Servicios'] as $hoja) {
            if (!$libro->getSheetByName($hoja)) {
                $this->error("Al archivo le falta la hoja «{$hoja}».");
                return self::FAILURE;
            }
        }

        DB::beginTransaction();
        try {
            if ($previas && $this->option('reemplazar')) {
                EnlaceIncidencia::where('origen', 'excel')->delete();
                $this->line("Borradas {$previas} incidencias importadas antes.");
            }

            [$servicios, $creados] = $this->servicios($libro->getSheetByName('Servicios'), $libro->getSheetByName('Inventario (Hoja1)'));
            $resumen = $this->incidencias($libro->getSheetByName('Registro'), $servicios);
            $resumen['servicios_creados'] = $creados;

            $this->informe($resumen, count($servicios));

            if ($this->option('simular')) {
                DB::rollBack();
                $this->warn('Simulación: no se guardó nada.');
            } else {
                DB::commit();
                $this->info('Importación guardada.');
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error('Falló, no se guardó nada: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /** @return array{0: array<string, EnlaceServicio>, 1: string[]} servicios por nombre normalizado y los creados */
    private function servicios(Worksheet $hoja, ?Worksheet $inventario): array
    {
        // OTC por nombre, de la hoja Inventario (tiene varias tablas con encabezados repetidos).
        $otc = [];
        if ($inventario) {
            for ($f = 1; $f <= $inventario->getHighestDataRow(); $f++) {
                $nombre = $this->texto($inventario, "A{$f}");
                $valor  = $this->texto($inventario, "D{$f}");
                if ($nombre && $valor && $valor !== 'OTC') $otc[$this->clave($nombre)] ??= rtrim($valor, '.');
            }
        }

        $entel = Compania::where('nombre', 'like', 'Entel%Fijo%')->value('id') ?? Compania::where('nombre', 'like', 'Entel%')->value('id');

        $porNombre = [];
        $creados = [];
        for ($f = 2; $f <= $hoja->getHighestDataRow(); $f++) {
            $nombre = $this->texto($hoja, "A{$f}");
            if (!$nombre) continue;

            $servicio = EnlaceServicio::firstOrCreate(['nombre' => $nombre], [
                'codigo_servicio' => $this->texto($hoja, "B{$f}"),
                'tipo'            => $this->texto($hoja, "C{$f}"),
                'velocidad'       => $this->texto($hoja, "D{$f}"),
                'otc'             => $otc[$this->clave($nombre)] ?? null,
                'compania_id'     => $entel,
                'activo'          => true,
            ]);
            if ($servicio->wasRecentlyCreated) $creados[] = $nombre;
            $porNombre[$this->clave($nombre)] = $servicio;
        }

        return [$porNombre, $creados];
    }

    private function incidencias(Worksheet $hoja, array $servicios): array
    {
        $usuarios = $this->mapaUsuarios();
        $limiteAbierta = now(self::ZONA)->subDays(self::DIAS_ABIERTA);

        $r = [
            'incidencias' => 0, 'seguimientos' => 0, 'abiertas' => 0, 'cerradas_con_fecha' => 0, 'cerradas_sin_fecha' => 0,
            'sin_fecha' => 0, 'sin_categoria' => 0, 'omitidas' => [], 'logins' => [], 'servicios_nuevos' => [],
        ];
        $porTicket = [];   // "servicio|ticket" => EnlaceIncidencia

        $ultima = $hoja->getHighestDataRow();
        for ($f = 5; $f <= $ultima; $f++) {
            $sector = $this->texto($hoja, "C{$f}");
            $ticket = $this->texto($hoja, "E{$f}");
            $fecha  = $hoja->getCell("A{$f}")->getValue();

            if (!$sector && !$ticket && !$fecha) continue;   // fila vacía de la tabla
            if (!$sector) {
                $r['omitidas'][] = "fila {$f}: sin sector" . ($ticket ? " (ticket {$ticket})" : '');
                continue;
            }

            $servicio = $servicios[$this->clave($sector)] ?? null;
            if (!$servicio) {
                // Un sector que no está en la hoja Servicios: se crea inactivo.
                $servicio = EnlaceServicio::firstOrCreate(['nombre' => $sector], ['activo' => false]);
                $servicios[$this->clave($sector)] = $servicio;
                $r['servicios_nuevos'][] = $sector;
            }

            [$abierta, $sinHora] = $this->fechaHora($fecha, $hoja->getCell("B{$f}")->getValue());
            [$cerrada, $cierreSinHora] = $this->fechaHora($hoja->getCell("K{$f}")->getValue(), $hoja->getCell("L{$f}")->getValue());
            if ($cerrada && $abierta && $cerrada->lt($abierta)) $cerrada = null;   // dato inconsistente: mejor sin cierre

            $login  = $this->texto($hoja, "F{$f}");
            $userId = $login ? ($usuarios[Str::lower($login)] ?? null) : null;
            if ($login) {
                $r['logins'][$login] ??= ['n' => 0, 'usuario' => $userId ? User::find($userId)?->name : null];
                $r['logins'][$login]['n']++;
            }

            $motivo   = $this->texto($hoja, "H{$f}");
            $solucion = $this->texto($hoja, "J{$f}");
            $catTexto = $this->texto($hoja, "I{$f}");
            $categoria = $catTexto ? (self::CATEGORIAS[$this->clave($catTexto)] ?? 'otro') : null;

            // «falla masiva», «-»: no son números de ticket.
            $esTicket = $ticket && preg_match('/\d/', $ticket);
            if ($ticket && !$esTicket && !$motivo && Str::lower($ticket) !== '-') $motivo = Str::ucfirst($ticket);
            $ticket = $esTicket ? $ticket : null;

            // Reclamo repetido del mismo ticket en el mismo servicio → seguimiento.
            $llave = $ticket ? $servicio->id . '|' . $ticket : null;
            if ($llave && isset($porTicket[$llave])) {
                $madre = $porTicket[$llave];
                $texto = trim('Se volvió a reclamar por el mismo ticket' . ($motivo ? ': ' . $motivo : '') . '.' . ($solucion ? ' ' . $solucion : ''));
                $madre->seguimientos()->create([
                    'user_id'     => $userId,
                    'autor_texto' => $login,
                    'fecha_at'    => $abierta ?? $madre->abierta_at ?? now(),
                    'texto'       => Str::limit($texto, 5000),
                ]);
                $r['seguimientos']++;
                // Si el reclamo repetido trae el cierre, el cierre es de la incidencia.
                if ($cerrada && (!$madre->cerrada_at || $cerrada->gt($madre->cerrada_at))) {
                    if ($madre->estado === 'abierta') { $r['abiertas']--; } elseif (!$madre->cerrada_at) { $r['cerradas_sin_fecha']--; } else { $r['cerradas_con_fecha']--; }
                    $madre->update(['estado' => 'cerrada', 'cerrada_at' => $cerrada, 'cierre_hora_desconocida' => $cierreSinHora,
                                    'solucion' => $madre->solucion ?: $solucion]);
                    $r['cerradas_con_fecha']++;
                }
                continue;
            }

            $estado = $cerrada ? 'cerrada' : (($abierta && $abierta->gte($limiteAbierta)) ? 'abierta' : 'cerrada');

            $incidencia = EnlaceIncidencia::create([
                'enlace_servicio_id'      => $servicio->id,
                'numero_ticket'           => $ticket ? Str::limit($ticket, 40, '') : null,
                'abierta_at'              => $abierta,
                'hora_desconocida'        => $abierta ? $sinHora : false,
                'estado'                  => $estado,
                'categoria'               => $categoria,
                'motivo'                  => $motivo ? Str::limit($motivo, 255, '…') : null,
                'reportado_por_id'        => $userId,
                'reportado_por_texto'     => $login ? Str::limit($login, 60, '') : null,
                'tecnico_proveedor'       => ($t = $this->texto($hoja, "G{$f}")) ? Str::limit($t, 80, '') : null,
                'tecnico_terreno'         => ($t = $this->texto($hoja, "R{$f}")) ? Str::limit($t, 80, '') : null,
                'cerrada_at'              => $cerrada,
                'cierre_hora_desconocida' => $cerrada ? $cierreSinHora : false,
                'solucion'                => $solucion,
                'referencia_anterior'     => ($t = $this->texto($hoja, "Q{$f}")) ? Str::limit($t, 120, '') : null,
                'origen'                  => 'excel',
                'excel_fila'              => $f,
            ]);
            if ($llave) $porTicket[$llave] = $incidencia;

            $r['incidencias']++;
            if (!$abierta) $r['sin_fecha']++;
            if (!$categoria) $r['sin_categoria']++;
            if ($estado === 'abierta') $r['abiertas']++;
            elseif ($cerrada) $r['cerradas_con_fecha']++;
            else $r['cerradas_sin_fecha']++;
        }

        return $r;
    }

    private function informe(array $r, int $totalServicios): void
    {
        $this->newLine();
        $this->line("<info>Servicios:</info> {$totalServicios} en la hoja · " . count($r['servicios_creados']) . ' creados'
            . (count($r['servicios_creados']) < $totalServicios ? ' (los demás ya existían y no se tocaron)' : ''));
        if ($r['servicios_nuevos']) $this->line('  Sectores del Registro que no estaban en Servicios (creados inactivos): ' . implode(', ', array_unique($r['servicios_nuevos'])));

        $this->line("<info>Incidencias:</info> {$r['incidencias']} · seguimientos (reclamos repetidos del mismo ticket): {$r['seguimientos']}");
        $this->line("  Abiertas: {$r['abiertas']} · cerradas con fecha: {$r['cerradas_con_fecha']} · cerradas sin fecha de cierre: {$r['cerradas_sin_fecha']}");
        $this->line("  Sin fecha de apertura: {$r['sin_fecha']} · sin categoría: {$r['sin_categoria']}");

        $this->line('<info>Quién reportó:</info>');
        uasort($r['logins'], fn ($a, $b) => $b['n'] <=> $a['n']);
        foreach ($r['logins'] as $login => $d) {
            $this->line(sprintf('  %-18s %4d  → %s', $login, $d['n'], $d['usuario'] ?? '(sin usuario en el VTI: queda como texto)'));
        }

        if ($r['omitidas']) {
            $this->line('<comment>Filas omitidas:</comment>');
            foreach ($r['omitidas'] as $o) $this->line('  ' . $o);
        }
    }

    /**
     * login → id de usuario. Por el correo (fhenriquez@…) o por inicial del
     * nombre + primer apellido (Ricardo Javier Alvarado Duran → ralvarado).
     * Si un login calza con varios usuarios gana el activo que entra con
     * Microsoft 365 y, entre iguales, el más nuevo. --usuario manda sobre todo.
     */
    private function mapaUsuarios(): array
    {
        $candidatos = [];
        foreach (User::orderBy('id')->get(['id', 'name', 'email', 'activo', 'provider']) as $u) {
            $alias = [];
            $local = Str::lower(Str::before((string) $u->email, '@'));
            if ($local && !str_contains($local, '.')) $alias[] = $local;

            $palabras = preg_split('/\s+/', Str::lower(Str::ascii(trim((string) $u->name))), -1, PREG_SPLIT_NO_EMPTY);
            if (count($palabras) >= 2) {
                $apellido = $palabras[count($palabras) >= 4 ? 2 : 1];
                $alias[] = $palabras[0][0] . $apellido;
            }
            if (str_contains($local, '.')) {
                [$n, $a] = explode('.', $local, 2);
                if ($n !== '' && $a !== '') $alias[] = $n[0] . $a;
            }

            $peso = ($u->activo ? 4 : 0) + ($u->provider ? 2 : 0);
            foreach (array_unique($alias) as $a) $candidatos[$a][] = ['id' => $u->id, 'peso' => $peso];
        }

        $mapa = [];
        foreach ($candidatos as $alias => $lista) {
            usort($lista, fn ($x, $y) => [$y['peso'], $y['id']] <=> [$x['peso'], $x['id']]);
            $mapa[$alias] = $lista[0]['id'];
        }

        foreach ((array) $this->option('usuario') as $par) {
            [$login, $id] = array_pad(explode(':', $par, 2), 2, null);
            if ($login && ctype_digit((string) $id)) $mapa[Str::lower($login)] = (int) $id;
        }

        return $mapa;
    }

    /** @return array{0: ?Carbon, 1: bool} fecha y hora en Chile, y si faltaba la hora */
    private function fechaHora($fecha, $hora): array
    {
        if (!is_numeric($fecha) || $fecha <= 0) return [null, false];

        $sinHora = !is_numeric($hora);
        $serial  = floor((float) $fecha) + ($sinHora ? 0 : fmod((float) $hora, 1));
        $f = Carbon::instance(FechaExcel::excelToDateTimeObject($serial, self::ZONA))->shiftTimezone(self::ZONA);

        return [$f->addSeconds(30)->startOfMinute(), $sinHora];
    }

    private function texto(Worksheet $hoja, string $celda): ?string
    {
        $c = $hoja->getCell($celda);
        $v = $c->getValue();
        if (is_string($v) && str_starts_with($v, '=')) {
            $v = $c->getOldCalculatedValue();
        }
        if ($v instanceof RichText) $v = $v->getPlainText();
        if (is_float($v) && floor($v) === $v) $v = (string) (int) $v;   // códigos y tickets numéricos
        $v = trim(preg_replace('/\s+/u', ' ', (string) $v));

        return in_array($v, ['', '-', '–', '—'], true) ? null : $v;
    }

    private function clave(string $s): string
    {
        return Str::lower(Str::ascii(trim(preg_replace('/\s+/u', ' ', $s))));
    }
}
