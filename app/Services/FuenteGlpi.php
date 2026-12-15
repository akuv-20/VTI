<?php

namespace App\Services;

use Illuminate\Support\Collection;

/**
 * Un GLPI de donde sale el inventario (config/inventario.php → glpis).
 *
 * No confundir con DominioInventario: el GLPI dice de DÓNDE viene el dato y
 * el dominio, a qué AD pertenece el equipo. Durante la migración de
 * glpi.verfrut.cl a helpdesk.unifrutti.com hay dos; al terminar, uno.
 */
class FuenteGlpi
{
    private function __construct(
        public readonly string $clave,
        public readonly array $config,
    ) {}

    public static function de(?string $clave): ?self
    {
        if (!$clave) return null;

        $config = config("inventario.glpis.{$clave}");

        return $config ? new self($clave, $config) : null;
    }

    public static function oFalla(?string $clave): self
    {
        $fuente = self::de($clave);
        abort_if(!$fuente, 404);

        return $fuente;
    }

    /** Todos, el principal primero (es el orden de config). */
    public static function todas(): Collection
    {
        return collect(array_keys(config('inventario.glpis', [])))->map(fn($c) => self::de($c));
    }

    /** El GLPI que queda: gana cuando un equipo está en dos. */
    public static function principal(): self
    {
        return self::todas()->first();
    }

    /** El que se está migrando al principal, o null si ya no hay ninguno. */
    public static function enRetiro(): ?self
    {
        return self::todas()->first(fn(self $f) => $f->retirandose());
    }

    public function label(): string      { return $this->config['label']; }
    public function host(): string       { return $this->config['host']; }
    public function conexion(): string   { return $this->config['conexion']; }
    public function retirandose(): bool  { return (bool) ($this->config['en_retiro'] ?? false); }
    public function esPrincipal(): bool  { return $this->clave === self::principal()->clave; }

    /** Usuario de GLPI que no cuenta como asignado («etiquetas»), o null. */
    public function excluirUser(): ?int
    {
        $v = $this->config['excluir_user'] ?? null;

        return $v === null ? null : (int) $v;
    }

    /** Raíz web, para enlazar la ficha del equipo en GLPI. */
    public function urlWeb(): string
    {
        return rtrim($this->config['url'] ?? GlpiApi::urlWeb(), '/');
    }

    public function urlEquipo(int $id): string
    {
        return $this->urlWeb() . "/front/computer.form.php?id={$id}";
    }
}
