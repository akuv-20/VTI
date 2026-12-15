<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Un dominio del módulo de Inventario: el Active Directory al que pertenece
 * un equipo (verfrut.cl, unifrutti.com), con su antivirus y su permiso.
 *
 * Ya no es «un GLPI»: de dónde sale el dato lo dice FuenteGlpi, y el
 * inventario es uno solo que se filtra por dominio (InventarioUnificado).
 * El dominio de cada equipo sale del que informa su agente.
 */
class DominioInventario
{
    private function __construct(
        public readonly string $clave,
        public readonly array $config,
    ) {}

    /* ── Construcción ───────────────────────────────────────────────────── */

    /** Devuelve el dominio de esa clave, o null si no existe. */
    public static function de(?string $clave): ?self
    {
        if (!$clave) return null;

        $config = config("inventario.dominios.{$clave}");

        return $config ? new self($clave, $config) : null;
    }

    /** Igual que de(), pero aborta con 404 si la clave no existe. */
    public static function oFalla(?string $clave): self
    {
        $dominio = self::de($clave);
        abort_if(!$dominio, 404);

        return $dominio;
    }

    /** Todos los dominios declarados. */
    public static function todos(): Collection
    {
        return collect(array_keys(config('inventario.dominios', [])))
            ->map(fn($clave) => new self($clave, config("inventario.dominios.{$clave}")));
    }

    /**
     * Los dominios que el usuario puede ver.
     *
     * De esto depende toda la navegación: si tiene uno solo se entra directo
     * sin pasar por el selector, y si no tiene ninguno el módulo no aparece.
     */
    public static function permitidos(): Collection
    {
        return self::todos()->filter(fn(self $d) => Gate::allows($d->gate()))->values();
    }

    /* ── Accesores ──────────────────────────────────────────────────────── */

    public function label(): string   { return $this->config['label']; }
    public function dominio(): string { return $this->config['dominio']; }
    public function gate(): string    { return $this->config['gate']; }
    public function color(): string   { return $this->config['color'] ?? '#2563eb'; }
    public function icono(): string   { return $this->config['icono'] ?? 'bi-building'; }

    /**
     * Conexión del GLPI que lleva la misma clave que el dominio.
     *
     * Solo para los servicios de tickets, que preguntan por el GLPI de
     * «unifrutti» (Helpdesk). El inventario no la usa: recorre FuenteGlpi.
     */
    public function glpi(): string { return FuenteGlpi::oFalla($this->clave)->conexion(); }

    /** Nombre de la conexión LDAP, o null si usa la de por defecto. */
    public function ad(): ?string { return $this->config['ad'] ?? null; }

    /**
     * Antivirus corporativo del dominio (Bitdefender, ESET…). No es cosmético:
     * cada dominio despliega el suyo, y buscar el equivocado daría «sin
     * antivirus» en el 100 % de los equipos.
     *
     * Nombres de antivirus corporativo a validar, ya normalizados a lista.
     *
     * Un dominio puede aceptar varios durante una transición: Verfrut migra de
     * Bitdefender a ESET, así que mientras convivan los dos, un equipo con
     * cualquiera de ellos cuenta como protegido. En config puede venir como
     * string ('ESET') o como arreglo (['Bitdefender', 'ESET']).
     */
    public function antivirusLista(): array
    {
        $av = $this->config['antivirus'] ?? null;

        if ($av === null || $av === '') return [];

        return array_values(array_filter(array_map('trim', (array) $av)));
    }

    /** Etiqueta para mostrar: los nombres unidos con « / » (o null si no hay). */
    public function antivirus(): ?string
    {
        $lista = $this->antivirusLista();

        return $lista ? implode(' / ', $lista) : null;
    }

    /** Dominio cuyo nombre (verfrut.cl) coincide con alguno de los dados, o null. */
    public static function porNombre(iterable $nombres): ?self
    {
        $mapa = self::todos()->keyBy(fn(self $d) => strtolower($d->dominio()));
        foreach ($nombres as $n) {
            if ($d = $mapa->get(strtolower(trim((string) $n)))) return $d;
        }
        return null;
    }

    /** Todos los antivirus corporativos de todos los dominios, sin repetir. */
    public static function antivirusDeTodos(): array
    {
        return self::todos()->flatMap(fn(self $d) => $d->antivirusLista())->unique()->values()->all();
    }

    /** Si el usuario actual tiene acceso a este dominio. */
    public function permitido(): bool
    {
        return Gate::allows($this->gate());
    }
}
