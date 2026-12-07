<?php

namespace App\Console\Commands;

use App\Services\Notificaciones;
use Illuminate\Console\Command;

/** Una vuelta por las fuentes de la campana y limpieza de avisos viejos. */
class RevisarNotificaciones extends Command
{
    protected $signature = 'notificaciones:revisar';

    protected $description = 'Busca eventos nuevos (CheckMK, licencias, tickets) y crea las notificaciones de la campana';

    public function handle(): int
    {
        foreach (Notificaciones::revisar() as $fuente => $resultado) {
            $this->line(str_pad($fuente, 10) . ' ' . (is_bool($resultado) ? 'omitida (otra vuelta en curso)' : $resultado));
        }
        $borradas = Notificaciones::limpiar();
        if ($borradas) $this->line("limpieza  {$borradas} borradas");

        return self::SUCCESS;
    }
}
