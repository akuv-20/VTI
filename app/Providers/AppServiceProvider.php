<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Storage;
use App\Models\Configuracion;
use LdapRecord\Container as LdapContainer;
use LdapRecord\Connection  as LdapConnection;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Uno por petición: el listado, el panel, el cruce y la portada leen
        // el mismo inventario ya armado en vez de juntar los GLPI cada vez.
        $this->app->singleton(\App\Services\InventarioUnificado::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        // ── LDAP: deshabilitar verificación de cert SSL (CA interna no confiable) ──
        // Aplica globalmente ANTES de cualquier conexión LDAP.
        // En producción con cert público válido se puede cambiar a LDAP_OPT_X_TLS_DEMAND.
        if (extension_loaded('ldap')) {
            ldap_set_option(null, LDAP_OPT_X_TLS_REQUIRE_CERT, LDAP_OPT_X_TLS_NEVER);
        }

        // ── Conexión LDAP dinámica desde BD ──────────────────────────────────
        // Si existen credenciales guardadas en configuraciones, reemplazan las de .env
        try {
            $ldapHost = Configuracion::get('ldap_host');
            $ldapUser = Configuracion::get('ldap_username');
            $ldapPass = Configuracion::get('ldap_password');
            $ldapBase = Configuracion::get('ldap_base_dn', env('LDAP_BASE_DN', 'DC=verfrut,DC=cl'));
            $ldapPort = (int)(Configuracion::get('ldap_port') ?: env('LDAP_PORT', 389));

            if ($ldapHost && $ldapUser && $ldapPass) {
                $hosts = array_values(array_filter(array_map('trim', explode(',', $ldapHost))));
                LdapContainer::addConnection(
                    new LdapConnection([
                        'hosts'        => $hosts,
                        'username'     => $ldapUser,
                        'password'     => $ldapPass,
                        'base_dn'      => $ldapBase,
                        'port'         => $ldapPort,
                        'timeout'      => 5,
                        'use_tls'      => $ldapPort === 636,
                        'use_starttls' => false,
                    ])
                );
            }
        } catch (\Throwable) {
            // BD no disponible (ej: primera migración) — usa .env como fallback
        }

        // ── Conexión LDAP secundaria (Grupo Verfrut Perú) ────────────────────
        try {
            $ldap2Host = Configuracion::get('ldap2_host');
            $ldap2User = Configuracion::get('ldap2_username');
            $ldap2Pass = Configuracion::get('ldap2_password');
            $ldap2Base = Configuracion::get('ldap2_base_dn', '');
            $ldap2Port = (int)(Configuracion::get('ldap2_port') ?: 389);

            if ($ldap2Host && $ldap2User && $ldap2Pass) {
                $hosts2 = array_values(array_filter(array_map('trim', explode(',', $ldap2Host))));
                LdapContainer::addConnection(
                    new LdapConnection([
                        'hosts'        => $hosts2,
                        'username'     => $ldap2User,
                        'password'     => $ldap2Pass,
                        'base_dn'      => $ldap2Base,
                        'port'         => $ldap2Port,
                        'timeout'      => 5,
                        'use_tls'      => $ldap2Port === 636,
                        'use_starttls' => false,
                    ]),
                    'secondary'
                );
            }
        } catch (\Throwable) {
            // Segunda conexión no configurada aún
        }

        // ── Conexión LDAP terciaria (Unifrutti) ──────────────────────────────
        try {
            $ldap3Host = Configuracion::get('ldap3_host');
            $ldap3User = Configuracion::get('ldap3_username');
            $ldap3Pass = Configuracion::get('ldap3_password');
            $ldap3Base = Configuracion::get('ldap3_base_dn', '');
            $ldap3Port = (int)(Configuracion::get('ldap3_port') ?: 389);

            if ($ldap3Host && $ldap3User && $ldap3Pass) {
                $hosts3 = array_values(array_filter(array_map('trim', explode(',', $ldap3Host))));
                LdapContainer::addConnection(
                    new LdapConnection([
                        'hosts'        => $hosts3,
                        'username'     => $ldap3User,
                        'password'     => $ldap3Pass,
                        'base_dn'      => $ldap3Base,
                        'port'         => $ldap3Port,
                        'timeout'      => 5,
                        'use_tls'      => $ldap3Port === 636,
                        'use_starttls' => false,
                    ]),
                    'tertiary'
                );
            }
        } catch (\Throwable) {
            // Tercera conexión no configurada aún
        }

        // ── Conexión LDAP cuaternaria (Unistgont) ────────────────────────────
        try {
            $ldap4Host = Configuracion::get('ldap4_host');
            $ldap4User = Configuracion::get('ldap4_username');
            $ldap4Pass = Configuracion::get('ldap4_password');
            $ldap4Base = Configuracion::get('ldap4_base_dn', '');
            $ldap4Port = (int)(Configuracion::get('ldap4_port') ?: 389);

            if ($ldap4Host && $ldap4User && $ldap4Pass) {
                $hosts4 = array_values(array_filter(array_map('trim', explode(',', $ldap4Host))));
                LdapContainer::addConnection(
                    new LdapConnection([
                        'hosts'        => $hosts4,
                        'username'     => $ldap4User,
                        'password'     => $ldap4Pass,
                        'base_dn'      => $ldap4Base,
                        'port'         => $ldap4Port,
                        'timeout'      => 5,
                        'use_tls'      => $ldap4Port === 636,
                        'use_starttls' => false,
                    ]),
                    'quaternary'
                );
            }
        } catch (\Throwable) {
            // Cuarta conexión no configurada aún
        }

        // ── Conexión a la base de GLPI desde BD ──────────────────────────────
        // Lo guardado en Admin → Configuración manda sobre el .env.
        // Va aquí y no en config/database.php porque allá la base de datos
        // todavía no existe: el cierre fallaba siempre y caía al .env en
        // silencio, así que lo que se grababa en la pantalla nunca se aplicaba.
        try {
            $glpi = Configuracion::whereIn('clave', [
                'glpi_db_host', 'glpi_db_port', 'glpi_db_database',
                'glpi_db_username', 'glpi_db_password',
            ])->pluck('valor', 'clave');

            $campos = [
                'glpi_db_host'     => 'host',
                'glpi_db_port'     => 'port',
                'glpi_db_database' => 'database',
                'glpi_db_username' => 'username',
                'glpi_db_password' => 'password',
            ];

            $aplicados = 0;
            foreach ($campos as $clave => $campo) {
                $valor = $glpi[$clave] ?? null;
                if ($valor === null || $valor === '') continue;  // sin valor guardado, queda el del .env
                config(["database.connections.glpi.{$campo}" => $valor]);
                $aplicados++;
            }

            // Si la conexión ya se había abierto con los valores viejos, se descarta.
            if ($aplicados) {
                DB::purge('glpi');
            }
        } catch (\Throwable) {
            // BD no disponible (ej: primera migración) — usa .env como fallback
        }

        // ── Conexión a la base del GLPI Unifrutti (Helpdesk) desde BD ────────
        try {
            $glpiUni = Configuracion::whereIn('clave', [
                'glpiuni_db_host', 'glpiuni_db_port', 'glpiuni_db_database',
                'glpiuni_db_username', 'glpiuni_db_password',
            ])->pluck('valor', 'clave');

            $camposUni = [
                'glpiuni_db_host'     => 'host',
                'glpiuni_db_port'     => 'port',
                'glpiuni_db_database' => 'database',
                'glpiuni_db_username' => 'username',
                'glpiuni_db_password' => 'password',
            ];

            $aplicadosUni = 0;
            foreach ($camposUni as $clave => $campo) {
                $valor = $glpiUni[$clave] ?? null;
                if ($valor === null || $valor === '') continue;
                config(["database.connections.glpi_unifrutti.{$campo}" => $valor]);
                $aplicadosUni++;
            }

            if ($aplicadosUni) {
                DB::purge('glpi_unifrutti');
            }
        } catch (\Throwable) {
            // BD no disponible (ej: primera migración) — usa .env como fallback
        }

        // Registrar provider de Azure AD para Socialite
        Event::listen(function (\SocialiteProviders\Manager\SocialiteWasCalled $event) {
            $event->extendSocialite('azure', \SocialiteProviders\Azure\Provider::class);
        });

        // Gate para rutas de administración
        Gate::define('admin', fn($user) => $user->es_admin && $user->activo);

        // Gates para Active Directory: admins + usuarios con el módulo asignado
        Gate::define('acceso_ad', function ($user) {
            if (!$user->activo) return false;
            return $user->tieneAcceso('admin.active_directory.index');
        });

        Gate::define('acceso_ad2', function ($user) {
            if (!$user->activo) return false;
            return $user->tieneAcceso('admin.active_directory2.index');
        });

        Gate::define('acceso_ad3', function ($user) {
            if (!$user->activo) return false;
            return $user->tieneAcceso('admin.active_directory3.index');
        });

        Gate::define('acceso_ad4', function ($user) {
            if (!$user->activo) return false;
            return $user->tieneAcceso('admin.active_directory4.index');
        });

        Gate::define('acceso_ad_consolidado', function ($user) {
            if (!$user->activo) return false;
            return $user->tieneAcceso('admin.ad_consolidado.index');
        });

        // ── Inventario: un permiso por dominio ───────────────────────────
        //
        // El inventario es uno solo, pero el acceso se da por dominio: cada
        // usuario ve los equipos de los dominios que tiene permitidos, y el
        // filtro de dominio solo ofrece esos.
        //
        // Cada dominio declara su gate en config/inventario.php y las rutas
        // por dominio llevan la clave en el nombre (`inventario.verfrut.*`),
        // que es lo que permite a tieneAcceso() distinguirlos por prefijo.
        foreach (config('inventario.dominios', []) as $clave => $cfg) {
            Gate::define($cfg['gate'], function ($user) use ($clave) {
                if (!$user->activo) return false;
                return $user->tieneAcceso("inventario.{$clave}.equipos");
            });
        }

        // Cualquier dominio habilita la entrada del menú.
        Gate::define('acceso_inventario', function ($user) {
            if (!$user->activo) return false;
            foreach (array_keys(config('inventario.dominios', [])) as $clave) {
                if ($user->tieneAcceso("inventario.{$clave}.equipos")) return true;
            }
            return false;
        });

        // Módulos de Inventario con permiso propio.
        Gate::define('acceso_inventario_migracion', function ($user) {
            if (!$user->activo) return false;
            return $user->tieneAcceso('inventario.migracion.index');
        });

        Gate::define('acceso_inventario_asignacion', function ($user) {
            if (!$user->activo) return false;
            return $user->tieneAcceso('inventario.asignacion.index');
        });

        Gate::define('acceso_licencias', function ($user) {
            if (!$user->activo) return false;
            return $user->tieneAcceso('licencias.index');
        });

        Gate::define('acceso_entra', function ($user) {
            if (!$user->activo) return false;
            return $user->tieneAcceso('admin.entra_id.index');
        });

        Gate::define('acceso_kpi', function ($user) {
            if (!$user->activo) return false;
            return $user->tieneAcceso('admin.kpi.disponibilidad.dashboard');
        });

        Gate::define('acceso_monitoreo', function ($user) {
            if (!$user->activo) return false;
            return $user->tieneAcceso('admin.monitoreo.mapas.index');
        });

        Gate::define('acceso_sitios', function ($user) {
            if (!$user->activo) return false;
            return $user->tieneAcceso('admin.sitios.index');
        });

        Gate::define('acceso_enlaces', function ($user) {
            if (!$user->activo) return false;
            return $user->tieneAcceso('enlaces.incidencias.index');
        });

        Gate::define('acceso_pantallas', function ($user) {
            if (!$user->activo) return false;
            return $user->tieneAcceso('pantallas.index');
        });

        Gate::define('acceso_informes', function ($user) {
            if (!$user->activo) return false;
            return $user->tieneAcceso('admin.informes.sitios');
        });

        Gate::define('acceso_asistencia', function ($user) {
            if (!$user->activo) return false;
            return $user->tieneAcceso('asistencia.ranking');
        });

        // Compartir configuraciones globales con todas las vistas
        View::composer('*', function ($view) {
            try {
                $appNombre = Configuracion::get('app_nombre') ?: config('app.name');

                $logoPath = Configuracion::get('app_logo');
                $appLogo  = ($logoPath && Storage::disk('public')->exists($logoPath))
                    ? Storage::url($logoPath)
                    : null;

                $bgPath        = Configuracion::get('login_background');
                $loginBackground = ($bgPath && Storage::disk('public')->exists($bgPath))
                    ? Storage::url($bgPath)
                    : null;

                $azureEnabled = (bool) Configuracion::get('azure_enabled', false);

                $faviconPath = Configuracion::get('favicon');
                $favicon     = ($faviconPath && Storage::disk('public')->exists($faviconPath))
                    ? Storage::url($faviconPath)
                    : null;
            } catch (\Throwable) {
                $appNombre       = config('app.name');
                $appLogo         = null;
                $loginBackground = null;
                $azureEnabled    = false;
                $favicon         = null;
            }
            $view->with(compact('appNombre', 'appLogo', 'loginBackground', 'azureEnabled', 'favicon'));
        });
    }
}
