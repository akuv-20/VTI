<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\FacturaController;
use App\Http\Controllers\ServicioController;
use App\Http\Controllers\FamiliaController;
use App\Http\Controllers\EmpresaController;
use App\Http\Controllers\CompaniaController;
use App\Http\Controllers\CuentaContableController;
use App\Http\Controllers\EmisorController;
use App\Http\Controllers\UsuarioTelefonicoController;
use App\Http\Controllers\UbicacionController;
use App\Http\Controllers\MarcaController;
use App\Http\Controllers\AparatoController;
use App\Http\Controllers\LineaTelefonicaController;
use App\Http\Controllers\CentroCostoController;
use App\Http\Controllers\ImportacionEntelController;
use App\Http\Controllers\InformeController;
use App\Http\Controllers\ImportacionMovistarController;
use App\Http\Controllers\ImportacionWomController;
use App\Http\Controllers\EntregaFacturaController;
use App\Http\Controllers\ActaEntregaTelefonoController;
use App\Http\Controllers\ActaEntregaTelefonoLoteController;
use App\Http\Controllers\ActaDevolucionTelefonoController;
use App\Http\Controllers\RoamingController;
use App\Http\Controllers\EquipoController;
use App\Http\Controllers\CreacionRapidaController;
use App\Http\Controllers\Inventario\SelectorController as InvSelectorController;
use App\Http\Controllers\Inventario\CompletitudController as InvCompletitudController;
use App\Http\Controllers\Inventario\UbicacionesHelpdeskController as InvUbicacionesHelpdeskController;
use App\Http\Controllers\Inventario\EquipoController as InvEquipoController;
use App\Http\Controllers\Inventario\DashboardController as InvDashboardController;
use App\Http\Controllers\Inventario\CruceController as InvCruceController;
use App\Http\Controllers\Inventario\ActaController as InvActaController;
use App\Http\Controllers\Inventario\ExcepcionController as InvExcepcionController;
use App\Http\Controllers\Inventario\CargaHelpdeskController as InvCargaHelpdeskController;
use App\Http\Controllers\Inventario\MigracionController as InvMigracionController;
use App\Http\Controllers\Inventario\AsignacionController as InvAsignacionController;
use App\Http\Controllers\Admin\UsuarioController as AdminUsuarioController;
use App\Http\Controllers\Admin\ConfiguracionController as AdminConfiguracionController;
use App\Http\Controllers\Admin\ActiveDirectoryController as AdminADController;
use App\Http\Controllers\Admin\ActiveDirectory2Controller as AdminAD2Controller;
use App\Http\Controllers\Admin\ActiveDirectory3Controller as AdminAD3Controller;
use App\Http\Controllers\Admin\ActiveDirectory4Controller as AdminAD4Controller;
use App\Http\Controllers\Admin\AdConsolidadoController;
use App\Http\Controllers\Admin\EntraIDController as AdminEntraIDController;
use App\Http\Controllers\Admin\MfaController;
use App\Http\Controllers\Admin\ActividadBuzonesController;
use App\Http\Controllers\Admin\KpiDisponibilidadController as AdminKpiDisponibilidadController;
use App\Http\Controllers\Admin\MonitoreoMapaController as AdminMonitoreoMapaController;
use App\Http\Controllers\Admin\MonitoreoMuroController as AdminMonitoreoMuroController;
use App\Http\Controllers\Admin\SitioController as AdminSitioController;
use App\Http\Controllers\Admin\SitioPanelController as AdminSitioPanelController;
use App\Http\Controllers\Admin\InformeController as AdminInformeController;
use App\Http\Controllers\Admin\ZonaController as AdminZonaController;
use App\Http\Controllers\Auth\AzureController;
use App\Http\Controllers\DhcpController;
use App\Http\Controllers\Enlaces\IncidenciaController as EnlaceIncidenciaController;
use App\Http\Controllers\Enlaces\ServicioController as EnlaceServicioController;
use App\Http\Controllers\DhcpIngestController;
use App\Http\Controllers\AsistenciaController;
use App\Http\Controllers\AsignacionController;
use App\Http\Controllers\LicenciaController;

// Route::get('/', function () {
//     return view('home');
// });

Auth::routes();

// ── Azure AD OAuth ───────────────────────────────────────────────────────────
Route::get('auth/azure/redirect',  [AzureController::class, 'redirect'])->name('azure.redirect');
Route::get('auth/azure/callback',  [AzureController::class, 'callback'])->name('azure.callback');

// /home no lleva nombre propio: dos rutas llamadas «home» hacen fallar
// route:cache. Queda como redirección para el login de laravel/ui, que
// manda a /home, y para los enlaces viejos.
Route::redirect('/home', '/');

Route::get('/',[App\Http\Controllers\HomeController::class, 'index'])->name('home');
// Paleta de comandos (Ctrl+K): registros que coinciden, según los módulos del usuario.
Route::get('/buscar', App\Http\Controllers\BuscadorController::class)->middleware('auth')->name('buscar');
// Campana de notificaciones (topbar): cada usuario, las suyas.
Route::middleware('auth')->prefix('notificaciones')->name('notificaciones.')->group(function () {
    Route::get('/',                    [App\Http\Controllers\NotificacionController::class, 'index'])->name('index');
    Route::get('{notificacion}/ir',    [App\Http\Controllers\NotificacionController::class, 'ir'])->whereNumber('notificacion')->name('ir');
    Route::post('leer-todas',          [App\Http\Controllers\NotificacionController::class, 'leerTodas'])->name('leer_todas');
});
// Vistas guardadas de las tablas vivas (<x-vistas>): cada usuario, las suyas.
Route::middleware('auth')->group(function () {
    Route::post('/vistas_guardadas', [App\Http\Controllers\VistaGuardadaController::class, 'store'])->name('vistas_guardadas.store');
    Route::delete('/vistas_guardadas/{vista}', [App\Http\Controllers\VistaGuardadaController::class, 'destroy'])->name('vistas_guardadas.destroy');
});
// Inicio personalizable: orden y paneles ocultos de cada usuario.
Route::post('/preferencias/inicio', [App\Http\Controllers\HomeController::class, 'guardarPreferencias'])
    ->middleware('auth')->name('preferencias.inicio');
Route::get('/inicio/resumen/{bloque}',[App\Http\Controllers\HomeController::class, 'resumen'])->middleware('auth')
    ->where('bloque', '[a-z]+')->name('home.resumen');

Route::get('facturas/pendientes',        [FacturaController::class, 'pendientes'])->name('facturas.pendientes');
Route::get('facturas/resumen',           [FacturaController::class, 'resumen'])->name('facturas.resumen');
Route::get('facturas/resumen-servicios', [FacturaController::class, 'resumenServicios'])->name('facturas.resumen_servicios');
Route::resource('facturas', FacturaController::class);

// ── Entregas de Facturas ─────────────────────────────────────────────────────
Route::get('entregas_facturas/buscar', [EntregaFacturaController::class, 'buscarFacturas'])->name('entregas_facturas.buscar');
Route::get('entregas_facturas/{entrega}/imprimir', [EntregaFacturaController::class, 'imprimir'])->name('entregas_facturas.imprimir');
Route::resource('entregas_facturas', EntregaFacturaController::class)
    ->only(['index', 'create', 'store', 'show', 'edit', 'update', 'destroy'])
    ->parameters(['entregas_facturas' => 'entrega']);

Route::resource('servicios', ServicioController::class);

Route::resource('familias', FamiliaController::class);

Route::resource('empresas', EmpresaController::class);

Route::resource('companias', CompaniaController::class);

Route::resource('cuentas_contables', CuentaContableController::class); // ¡Añade esta línea!

Route::resource('emisores', EmisorController::class)->parameters(['emisores' => 'emisor']);
// Vinculación en lote con AD (antes del resource: si no, «vincular-lote» se tomaría por un id).
Route::get('usuarios_telefonicos/vincular-lote', [UsuarioTelefonicoController::class, 'vincularLote'])->name('usuarios_telefonicos.vincular_lote');
Route::post('usuarios_telefonicos/vincular-lote', [UsuarioTelefonicoController::class, 'vincularLoteGuardar'])->name('usuarios_telefonicos.vincular_lote.guardar');
// Ficha 360° de la persona: bloques externos (AD, Entra, GLPI) y vínculo con sus cuentas.
Route::get('usuarios_telefonicos/{usuarios_telefonico}/bloque/{bloque}', [UsuarioTelefonicoController::class, 'bloque'])
    ->whereIn('bloque', ['ad', 'sugerencias', 'entra', 'glpi', 'linea'])->name('usuarios_telefonicos.bloque');
Route::post('usuarios_telefonicos/{usuarios_telefonico}/vincular', [UsuarioTelefonicoController::class, 'vincular'])
    ->name('usuarios_telefonicos.vincular');
Route::resource('usuarios_telefonicos', UsuarioTelefonicoController::class);
Route::resource('ubicaciones', UbicacionController::class)->parameters(['ubicaciones' => 'ubicacion']);
Route::resource('marcas', MarcaController::class);
Route::resource('aparatos', AparatoController::class);
Route::get('centros_costo/buscar', [CentroCostoController::class, 'buscar'])->name('centros_costo.buscar');
Route::resource('centros_costo', CentroCostoController::class);
Route::post('lineas_telefonicas/reprocesar_ccosto', [LineaTelefonicaController::class, 'reprocesarCentroCosto'])->name('lineas_telefonicas.reprocesar_ccosto');
Route::get('lineas_telefonicas/export', [LineaTelefonicaController::class, 'export'])->name('lineas_telefonicas.export');
Route::resource('lineas_telefonicas', LineaTelefonicaController::class);
Route::resource('equipos', EquipoController::class);

// ── Creación rápida (inline "+") ──────────────────────────────────────────────
Route::post('creacion-rapida/usuario',   [CreacionRapidaController::class, 'usuario'])->name('creacion_rapida.usuario');
Route::post('creacion-rapida/ubicacion', [CreacionRapidaController::class, 'ubicacion'])->name('creacion_rapida.ubicacion');
Route::post('creacion-rapida/marca',     [CreacionRapidaController::class, 'marca'])->name('creacion_rapida.marca');
Route::post('creacion-rapida/aparato',   [CreacionRapidaController::class, 'aparato'])->name('creacion_rapida.aparato');
Route::get('informes/telefonia', [InformeController::class, 'telefonia'])->name('informes.telefonia');

// ── Roamings ─────────────────────────────────────────────────────────────────
Route::get('roamings/buscar-lineas',        [RoamingController::class, 'buscarLineas'])->name('roamings.buscar_lineas');
Route::get('roamings',                      [RoamingController::class, 'index'])->name('roamings.index');
Route::post('roamings/linea/{linea}',       [RoamingController::class, 'store'])->name('roamings.store');
Route::patch('roamings/{roaming}',          [RoamingController::class, 'update'])->name('roamings.update');
Route::patch('roamings/{roaming}/cerrar',   [RoamingController::class, 'cerrar'])->name('roamings.cerrar');
Route::patch('roamings/{roaming}/archivar', [RoamingController::class, 'archivar'])->name('roamings.archivar');
Route::delete('roamings/{roaming}',         [RoamingController::class, 'destroy'])->name('roamings.destroy');

// ── Actas de Entrega Teléfono ────────────────────────────────────────────────
Route::get('actas_entrega_telefono/buscar-lineas', [ActaEntregaTelefonoController::class, 'buscarLineas'])->name('actas_entrega_telefono.buscar_lineas');
// Varias actas para una misma persona, una por teléfono, e impresión conjunta.
Route::get('actas_entrega_telefono/lote', [ActaEntregaTelefonoLoteController::class, 'create'])->name('actas_entrega_telefono.lote');
Route::get('actas_entrega_telefono/lote/equipos', [ActaEntregaTelefonoLoteController::class, 'equipos'])->name('actas_entrega_telefono.lote.equipos');
Route::post('actas_entrega_telefono/lote/revisar', [ActaEntregaTelefonoLoteController::class, 'revisar'])->name('actas_entrega_telefono.lote.revisar');
Route::post('actas_entrega_telefono/lote', [ActaEntregaTelefonoLoteController::class, 'store'])->name('actas_entrega_telefono.lote.store');
Route::get('actas_entrega_telefono/imprimir-varias', [ActaEntregaTelefonoController::class, 'imprimirVarias'])->name('actas_entrega_telefono.imprimir_varias');
Route::get('actas_entrega_telefono/{acta}/imprimir', [ActaEntregaTelefonoController::class, 'imprimir'])->name('actas_entrega_telefono.imprimir');
Route::get('actas_entrega_telefono/{acta}/editar', [ActaEntregaTelefonoController::class, 'edit'])->name('actas_entrega_telefono.edit');
Route::put('actas_entrega_telefono/{acta}', [ActaEntregaTelefonoController::class, 'update'])->name('actas_entrega_telefono.update');
Route::post('actas_entrega_telefono/linea/{linea}', [ActaEntregaTelefonoController::class, 'store'])->name('actas_entrega_telefono.store');
Route::post('actas_entrega_telefono/equipo/{equipo}', [ActaEntregaTelefonoController::class, 'storeEquipo'])->name('actas_entrega_telefono.store_equipo');
Route::delete('actas_entrega_telefono/{acta}', [ActaEntregaTelefonoController::class, 'destroy'])->name('actas_entrega_telefono.destroy');
Route::get('actas_entrega_telefono', [ActaEntregaTelefonoController::class, 'index'])->name('actas_entrega_telefono.index');

// ── Actas de Devolución Teléfono ─────────────────────────────────────────────
Route::get('actas_devolucion_telefono/buscar-lineas', [ActaDevolucionTelefonoController::class, 'buscarLineas'])->name('actas_devolucion_telefono.buscar_lineas');
Route::get('actas_devolucion_telefono/{acta}/imprimir', [ActaDevolucionTelefonoController::class, 'imprimir'])->name('actas_devolucion_telefono.imprimir');
Route::get('actas_devolucion_telefono/{acta}/editar', [ActaDevolucionTelefonoController::class, 'edit'])->name('actas_devolucion_telefono.edit');
Route::put('actas_devolucion_telefono/{acta}', [ActaDevolucionTelefonoController::class, 'update'])->name('actas_devolucion_telefono.update');
Route::post('actas_devolucion_telefono/linea/{linea}', [ActaDevolucionTelefonoController::class, 'store'])->name('actas_devolucion_telefono.store');
Route::delete('actas_devolucion_telefono/{acta}', [ActaDevolucionTelefonoController::class, 'destroy'])->name('actas_devolucion_telefono.destroy');
Route::get('actas_devolucion_telefono', [ActaDevolucionTelefonoController::class, 'index'])->name('actas_devolucion_telefono.index');

// ── DHCP / Reservas ──────────────────────────────────────────────────────────
// Endpoint de ingesta: token propio, sin sesión (excluido de CSRF en bootstrap/app.php)
Route::post('api/dhcp/importar', [DhcpIngestController::class, 'store'])->name('dhcp.importar');

Route::middleware('auth')->prefix('dhcp')->name('dhcp.')->group(function () {
    Route::get('/',              [DhcpController::class, 'dashboard'])->name('dashboard');
    Route::get('reservas',       [DhcpController::class, 'reservas'])->name('reservas');
    Route::get('configuracion',  [DhcpController::class, 'configuracion'])->name('configuracion');
    Route::post('configuracion', [DhcpController::class, 'guardarConfig'])->name('configuracion.guardar');
});

// ── Asistencia GLPI (tickets) ────────────────────────────────────────────────
Route::middleware(['auth', 'can:acceso_asistencia'])->prefix('asistencia')->name('asistencia.')->group(function () {
    Route::get('/',                [AsistenciaController::class, 'ranking'])->name('ranking');
    Route::post('actualizar',      [AsistenciaController::class, 'actualizar'])->name('ranking.actualizar');
    Route::get('monitor',          [AsistenciaController::class, 'monitor'])->name('monitor');
    Route::get('monitor/estado',   [AsistenciaController::class, 'monitorEstado'])->name('monitor.estado');

    // Mesa de asignación. Además del módulo, exige perfil de GLPI que permita
    // asignar; eso lo revisa el controlador, porque vive en GLPI y no en VTI.
    Route::prefix('asignacion')->name('asignacion')->group(function () {
        Route::get('/',                         [AsignacionController::class, 'index']);
        Route::post('token',                    [AsignacionController::class, 'guardarToken'])->name('.token');
        Route::delete('token',                  [AsignacionController::class, 'olvidarToken'])->name('.token.olvidar');
        Route::get('nuevos',                    [AsignacionController::class, 'nuevos'])->name('.nuevos');
        Route::get('asignados',                 [AsignacionController::class, 'asignados'])->name('.asignados');
        Route::get('tecnicos',                  [AsignacionController::class, 'tecnicos'])->name('.tecnicos');
        Route::get('ticket/{ticket}',           [AsignacionController::class, 'detalle'])->whereNumber('ticket')->name('.detalle');
        Route::post('ticket/{ticket}/asignar',  [AsignacionController::class, 'asignar'])->whereNumber('ticket')->name('.asignar');
        Route::post('tecnico/{tecnico}/pais',   [AsignacionController::class, 'paisTecnico'])->whereNumber('tecnico')->name('.pais');
    });
});

// ── Licencias (Inventario TI) ────────────────────────────────────────────────
// Se guardan en el GLPI de Unifrutti: se leen de su base y se escriben por su
// API con el token personal de quien opera (ver LicenciaController).
Route::middleware(['auth', 'can:acceso_licencias'])->prefix('licencias')->name('licencias.')->group(function () {
    Route::get('/',                     [LicenciaController::class, 'index'])->name('index');
    Route::get('nueva',                 [LicenciaController::class, 'create'])->name('create');
    Route::post('/',                    [LicenciaController::class, 'store'])->name('store');
    Route::get('productos',             [LicenciaController::class, 'productos'])->name('productos');
    Route::post('token',                [LicenciaController::class, 'guardarToken'])->name('token');
    Route::get('{licencia}',            [LicenciaController::class, 'show'])->whereNumber('licencia')->name('show');
    Route::get('{licencia}/editar',     [LicenciaController::class, 'edit'])->whereNumber('licencia')->name('edit');
    Route::put('{licencia}',            [LicenciaController::class, 'update'])->whereNumber('licencia')->name('update');
    Route::post('{licencia}/documento', [LicenciaController::class, 'documento'])->whereNumber('licencia')->name('documento');
    Route::delete('{licencia}',         [LicenciaController::class, 'destroy'])->whereNumber('licencia')->name('destroy');
});

// ── Incidencias de enlaces (Red y monitoreo) ─────────────────────────────────
// Reclamos al proveedor (Entel) por fallas de los servicios contratados, con el
// mantenedor de esos servicios. Reemplaza al Excel «Servicios Entel».
Route::middleware(['auth', 'can:acceso_enlaces'])->prefix('enlaces')->name('enlaces.')->group(function () {
    Route::controller(EnlaceIncidenciaController::class)->prefix('incidencias')->name('incidencias.')->group(function () {
        Route::get('/',                       'index')->name('index');
        Route::get('nueva',                   'create')->name('create');
        Route::post('/',                      'store')->name('store');
        Route::get('{incidencia}',            'show')->whereNumber('incidencia')->name('show');
        Route::get('{incidencia}/editar',     'edit')->whereNumber('incidencia')->name('edit');
        Route::put('{incidencia}',            'update')->whereNumber('incidencia')->name('update');
        Route::post('{incidencia}/cerrar',    'cerrar')->whereNumber('incidencia')->name('cerrar');
        Route::post('{incidencia}/reabrir',   'reabrir')->whereNumber('incidencia')->name('reabrir');
        Route::post('{incidencia}/seguimiento', 'seguimiento')->whereNumber('incidencia')->name('seguimiento');
        Route::delete('{incidencia}',         'destroy')->whereNumber('incidencia')->name('destroy');
    });
    Route::resource('servicios', EnlaceServicioController::class)->except('show')
        ->parameters(['servicios' => 'servicio'])->names('servicios');
    // Ficha de contacto con Entel: la ven todos los del módulo, la editan los admin.
    Route::put('informacion', [\App\Http\Controllers\Enlaces\InformacionController::class, 'guardar'])
        ->middleware('can:admin')->name('informacion.guardar');
});

// ── Pantallas (Red y monitoreo) ──────────────────────────────────────────────
// Equipos con Ubuntu que muestran una web a pantalla completa. Lo de cada equipo
// va fuera del grupo web: se identifica con su propia clave, sin sesión ni CSRF.
Route::controller(\App\Http\Controllers\Pantallas\AgenteController::class)
    ->withoutMiddleware('web')->prefix('pantallas')->name('pantallas.agente.')->group(function () {
        Route::get('instalar/{codigo}', 'instalar')->middleware('throttle:20,1,pantallas-alta')->name('instalar');
        Route::post('registrar',        'registrar')->middleware('throttle:20,1,pantallas-alta')->name('registrar');
        Route::post('estado',           'estado')->middleware('throttle:300,1,pantallas-estado')->name('estado');
        Route::get('fondo',             'fondo')->middleware('throttle:60,1,pantallas-fondo')->name('fondo');
    });
Route::middleware(['auth', 'can:acceso_pantallas'])->controller(\App\Http\Controllers\Pantallas\PantallaController::class)
    ->prefix('pantallas')->name('pantallas.')->group(function () {
        Route::get('/',                       'index')->name('index');
        Route::get('lista',                   'lista')->name('lista');
        Route::get('nueva',                   'create')->name('create');
        Route::post('/',                      'store')->name('store');
        Route::get('fondo/ver',               'verFondo')->name('fondo.ver');
        Route::post('fondo',                  'subirFondo')->name('fondo.subir');
        Route::delete('fondo',                'quitarFondo')->name('fondo.quitar');
        Route::get('{pantalla}/editar',       'edit')->whereNumber('pantalla')->name('edit');
        Route::put('{pantalla}',              'update')->whereNumber('pantalla')->name('update');
        Route::delete('{pantalla}',           'destroy')->whereNumber('pantalla')->name('destroy');
        Route::get('{pantalla}/instalacion',  'instalacion')->whereNumber('pantalla')->name('instalacion');
        Route::post('{pantalla}/codigo',      'codigo')->whereNumber('pantalla')->name('codigo');
    });

// ── Inventario ───────────────────────────────────────────────────────────────
//
// Un solo inventario para todos los GLPI y dominios (InventarioUnificado),
// filtrado por dominio dentro de la pantalla: listado, panel, ficha y acta.
// Van con el prefijo de nombre `inventario.todos.`, que CheckModulo deja
// pasar: el permiso es can:acceso_inventario (algún dominio) y cada
// controlador muestra solo los equipos de los dominios permitidos.
//
// La ficha lleva la clave del GLPI ({fuente}), no la del dominio: el id es de
// esa base. Como las claves coinciden, las URL viejas siguen sirviendo.
Route::middleware(['auth', 'can:acceso_inventario'])->name('inventario.todos.')->group(function () {
    Route::get('inventario/dashboard',                    [InvDashboardController::class, 'index'])->name('dashboard');
    Route::get('inventario/equipos',                      [InvEquipoController::class, 'index'])->name('equipos');
    Route::get('inventario/completitud',                  [InvCompletitudController::class, 'index'])->name('completitud');
    Route::get('inventario/equipos/exportar',             [InvEquipoController::class, 'exportar'])->name('equipos.exportar');
    Route::post('inventario/equipos/actualizar',          [InvEquipoController::class, 'refrescar'])->name('refrescar');
    Route::get('inventario/equipos/{fuente}/{id}',        [InvEquipoController::class, 'show'])->whereNumber('id')->name('equipos.show');
    Route::post('inventario/equipos/{fuente}/{id}/acta',  [InvActaController::class, 'store'])->whereNumber('id')->name('actas.store');
});

// Selector: el cruce es por AD (uno por dominio) y las actas, por GLPI.
Route::middleware(['auth', 'can:acceso_inventario'])->name('inventario.elegir.')->group(function () {
    Route::get('inventario/cruce', [InvSelectorController::class, 'cruce'])->name('cruce');
    Route::get('inventario/actas', [InvSelectorController::class, 'actas'])->name('actas');
});

// Por dominio: cada uno recibe su grupo, con la clave en el NOMBRE
// (`inventario.verfrut.cruce`) para que tieneAcceso() los distinga por prefijo.
// La clave viaja al controlador con ->defaults(). Si agregas un dominio con
// las rutas cacheadas, hay que correr `php artisan route:clear`.
foreach (array_keys(config('inventario.dominios', [])) as $claveDominio) {
    $gate = config("inventario.dominios.{$claveDominio}.gate");

    Route::middleware(['auth', "can:{$gate}"])
        ->name("inventario.{$claveDominio}.")
        ->group(function () use ($claveDominio) {
            $d = fn($ruta) => $ruta->defaults('dominio', $claveDominio);

            // Antes eran pantallas por dominio: ahora el inventario es uno y se filtra.
            Route::get("inventario/dashboard/{$claveDominio}", fn() => redirect()->route('inventario.todos.dashboard', ['dominio' => $claveDominio]))->name('dashboard');
            Route::get("inventario/equipos/{$claveDominio}",   fn() => redirect()->route('inventario.todos.equipos', ['dominio' => $claveDominio]))->name('equipos');

            $d(Route::get("inventario/cruce/{$claveDominio}",            [InvCruceController::class, 'index']))->name('cruce');
            $d(Route::post("inventario/cruce/{$claveDominio}/ajustes",   [InvCruceController::class, 'ajustes']))->name('cruce.ajustes');
            $d(Route::post("inventario/cruce/{$claveDominio}/refrescar", [InvCruceController::class, 'refrescar']))->name('cruce.refrescar');

            $d(Route::get("inventario/excepciones/{$claveDominio}",                  [InvExcepcionController::class, 'index']))->name('excepciones');
            $d(Route::post("inventario/excepciones/{$claveDominio}",                 [InvExcepcionController::class, 'store']))->name('excepciones.store');
            $d(Route::post("inventario/excepciones/{$claveDominio}/previsualizar",   [InvExcepcionController::class, 'previsualizar']))->name('excepciones.preview');
            $d(Route::put("inventario/excepciones/{$claveDominio}/{excepcion}",      [InvExcepcionController::class, 'update']))->name('excepciones.update');
            $d(Route::post("inventario/excepciones/{$claveDominio}/{excepcion}/toggle", [InvExcepcionController::class, 'toggle']))->name('excepciones.toggle');
            $d(Route::delete("inventario/excepciones/{$claveDominio}/{excepcion}",   [InvExcepcionController::class, 'destroy']))->name('excepciones.destroy');

            // Actas: la clave es la del GLPI del equipo (coincide con la del dominio).
            $d(Route::get("inventario/actas/{$claveDominio}",                    [InvActaController::class, 'index']))->name('actas');
            $d(Route::get("inventario/actas/{$claveDominio}/{acta}/imprimir",    [InvActaController::class, 'imprimir']))->name('actas.imprimir');
            $d(Route::get("inventario/actas/{$claveDominio}/{acta}/editar",      [InvActaController::class, 'edit']))->name('actas.edit');
            $d(Route::put("inventario/actas/{$claveDominio}/{acta}",             [InvActaController::class, 'update']))->name('actas.update');
            $d(Route::delete("inventario/actas/{$claveDominio}/{acta}",          [InvActaController::class, 'destroy']))->name('actas.destroy');
        });
}

// Migración de glpi.verfrut.cl a Helpdesk: módulo provisorio, se borra al terminar.
Route::middleware(['auth', 'can:acceso_inventario_migracion'])->prefix('inventario/migracion')->name('inventario.migracion.')->group(function () {
    Route::get('/',                   [InvMigracionController::class, 'index'])->name('index');
    Route::post('sincronizar',        [InvMigracionController::class, 'sincronizar'])->name('sincronizar');
    Route::post('{equipo}/decision',  [InvMigracionController::class, 'decision'])->whereNumber('equipo')->name('decision');
    Route::post('papelera',           [InvMigracionController::class, 'papelera'])->name('papelera');
    Route::post('token',              [InvMigracionController::class, 'guardarToken'])->name('token');
    Route::get('cargar',              [InvCargaHelpdeskController::class, 'index'])->name('cargar');
    Route::post('cargar',             [InvCargaHelpdeskController::class, 'cargar'])->name('cargar.enviar');
    Route::get('ubicaciones',         [InvUbicacionesHelpdeskController::class, 'index'])->name('ubicaciones');
    Route::post('ubicaciones',        [InvUbicacionesHelpdeskController::class, 'copiar'])->name('ubicaciones.copiar');
});

// Asignación rápida de usuarios de Entra ID a los equipos de Helpdesk.
Route::middleware(['auth', 'can:acceso_inventario_asignacion'])->prefix('inventario/asignacion')->name('inventario.asignacion.')->group(function () {
    Route::get('/',         [InvAsignacionController::class, 'index'])->name('index');
    Route::get('usuarios',  [InvAsignacionController::class, 'usuarios'])->name('usuarios');
    Route::post('token',    [InvAsignacionController::class, 'guardarToken'])->name('token');
    Route::post('{id}',     [InvAsignacionController::class, 'asignar'])->whereNumber('id')->name('asignar');
});

// ── Rutas viejas de Inventario TI ────────────────────────────────────────────
// Se conservan como redirecciones para no romper los favoritos ni los enlaces
// que ya circulan. Todas apuntan al dominio Verfrut, que es lo que servían.
Route::middleware('auth')->group(function () {
    Route::get('inventario_ti/dashboard', fn() => redirect()->route('inventario.todos.dashboard', ['dominio' => 'verfrut']))->name('inventario_ti.dashboard');
    Route::get('inventario_ti/actas',     fn() => redirect()->route('inventario.verfrut.actas'))->name('inventario_ti.actas');
    Route::get('inventario_ti',           fn() => redirect()->route('inventario.todos.equipos', ['dominio' => 'verfrut']))->name('inventario_ti.index');
    Route::get('inventario_ti/{id}',      fn($id) => redirect()->route('inventario.todos.equipos.show', ['verfrut', $id]))
        ->whereNumber('id')->name('inventario_ti.show');
});

Route::post('importaciones_entel/previsualizar', [ImportacionEntelController::class, 'previsualizar'])->name('importaciones_entel.previsualizar');
Route::resource('importaciones_entel', ImportacionEntelController::class)->only(['index', 'create', 'store', 'show', 'destroy']);
Route::post('importaciones_entel/{importaciones_entel}/recruzar', [ImportacionEntelController::class, 'recruzar'])->name('importaciones_entel.recruzar');
Route::post('importaciones_movistar/previsualizar', [ImportacionMovistarController::class, 'previsualizar'])->name('importaciones_movistar.previsualizar');
Route::resource('importaciones_movistar', ImportacionMovistarController::class)->only(['index', 'create', 'store', 'show', 'destroy']);
Route::post('importaciones_movistar/{importaciones_movistar}/recruzar', [ImportacionMovistarController::class, 'recruzar'])->name('importaciones_movistar.recruzar');
Route::get('importaciones_wom/buscar-lineas',     [ImportacionWomController::class, 'buscarLineas'])->name('importaciones_wom.buscar_lineas');
Route::get('importaciones_wom/plantilla',          [ImportacionWomController::class, 'plantilla'])->name('importaciones_wom.plantilla');
Route::get('importaciones_wom/plantilla/lineas',   [ImportacionWomController::class, 'plantillaLineas'])->name('importaciones_wom.plantilla_lineas');
Route::post('importaciones_wom/plantilla/agregar', [ImportacionWomController::class, 'plantillaAgregar'])->name('importaciones_wom.plantilla_agregar');
Route::delete('importaciones_wom/plantilla/{plantilla}/quitar',  [ImportacionWomController::class, 'plantillaQuitar'])->name('importaciones_wom.plantilla_quitar');
Route::patch('importaciones_wom/plantilla/{plantilla}/monto',   [ImportacionWomController::class, 'plantillaActualizarMonto'])->name('importaciones_wom.plantilla_monto');
Route::get('importaciones_wom/{importaciones_wom}/imprimir', [ImportacionWomController::class, 'imprimir'])->name('importaciones_wom.imprimir');
Route::resource('importaciones_wom', ImportacionWomController::class)->only(['index', 'create', 'store', 'show', 'destroy']);

// ── Administración (solo admins) ─────────────────────────────────────────────
Route::middleware(['auth', 'can:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('usuarios/buscar-entra',   [AdminUsuarioController::class, 'buscarEntra'])->name('usuarios.buscar_entra');
    Route::post('usuarios/importar-entra', [AdminUsuarioController::class, 'importarEntra'])->name('usuarios.importar_entra');
    Route::post('usuarios/{usuario}/sincronizar-azure', [AdminUsuarioController::class, 'sincronizarAzure'])->name('usuarios.sincronizar_azure');
    // La vista inversa: quién tiene cada módulo. Antes del resource, que si no
    // se queda con «por-modulo» como si fuera un {usuario}.
    Route::get('usuarios/por-modulo',            [AdminUsuarioController::class, 'porModulo'])->name('usuarios.modulos');
    Route::put('usuarios/por-modulo/{modulo}',   [AdminUsuarioController::class, 'porModuloGuardar'])->name('usuarios.modulos.guardar');
    Route::resource('usuarios', AdminUsuarioController::class);
    Route::get('configuracion',            [AdminConfiguracionController::class, 'index'])->name('configuracion.index');
    Route::post('configuracion',           [AdminConfiguracionController::class, 'update'])->name('configuracion.update');
    Route::post('configuracion/test-ldap', [AdminConfiguracionController::class, 'testLdap'])->name('configuracion.test-ldap');
    Route::post('configuracion/test-glpi', [AdminConfiguracionController::class, 'testGlpi'])->name('configuracion.test-glpi');
    Route::post('configuracion/test-glpiuni', [AdminConfiguracionController::class, 'testGlpiuni'])->name('configuracion.test-glpiuni');
    Route::post('configuracion/test-checkmk', [AdminConfiguracionController::class, 'testCheckmk'])->name('configuracion.test-checkmk');
    Route::post('configuracion/test-veeam',   [AdminConfiguracionController::class, 'testVeeam'])->name('configuracion.test-veeam');
    Route::post('configuracion/test-azure',   [AdminConfiguracionController::class, 'testAzure'])->name('configuracion.test-azure');
});

// ── Active Directory: entrada del menú que elige el dominio ──────────────────
// Sin gate en la ruta: el controlador muestra solo los dominios permitidos
// (y da 403 si no hay ninguno).
Route::middleware('auth')->get('admin/active-directory/elegir', \App\Http\Controllers\Admin\SelectorAdController::class)->name('admin.ad.elegir');

// ── Active Directory (admins + usuarios con permiso AD) ───────────────────────
Route::middleware(['auth', 'can:acceso_ad'])->prefix('admin')->name('admin.')->group(function () {
    Route::prefix('active-directory')->name('active_directory.')->group(function () {
        Route::get('/',                           [AdminADController::class, 'index'])->name('index');
        Route::get('/importar-correos',           [AdminADController::class, 'importarCorreos'])->name('importar_correos');
        Route::post('/importar-correos',          [AdminADController::class, 'procesarImportacion'])->name('procesar_importacion');
        Route::get('/{username}/editar',          [AdminADController::class, 'edit'])->name('edit');
        Route::put('/{username}',                 [AdminADController::class, 'update'])->name('update');
        Route::post('/{username}/toggle',         [AdminADController::class, 'toggleEnabled'])->name('toggle');
        Route::post('/{username}/desbloquear',    [AdminADController::class, 'desbloquear'])->name('desbloquear');
        Route::post('/{username}/reset-password', [AdminADController::class, 'resetPassword'])->name('reset-password');
    });

});

// ── Entra ID / Microsoft 365 ──────────────────────────────────────────────────
Route::middleware(['auth', 'can:acceso_entra'])->prefix('admin')->name('admin.')->group(function () {
    Route::prefix('entra-id')->name('entra_id.')->group(function () {
        Route::get('/',                          [AdminEntraIDController::class, 'index'])->name('index');
        Route::get('/datos',                     [AdminEntraIDController::class, 'datos'])->name('datos');
        Route::get('/dashboard',                 [AdminEntraIDController::class, 'dashboard'])->name('dashboard');
        Route::get('/hallazgos/{regla}',         [AdminEntraIDController::class, 'hallazgos'])->name('hallazgos');
        Route::get('/reglas',                    [AdminEntraIDController::class, 'reglas'])->name('reglas');
        Route::post('/reglas',                   [AdminEntraIDController::class, 'reglaStore'])->name('reglas.store');
        Route::put('/reglas/{regla}',            [AdminEntraIDController::class, 'reglaUpdate'])->name('reglas.update');
        Route::post('/reglas/{regla}/toggle',    [AdminEntraIDController::class, 'reglaToggle'])->name('reglas.toggle');
        Route::delete('/reglas/{regla}',         [AdminEntraIDController::class, 'reglaDestroy'])->name('reglas.destroy');
        Route::get('/inspector',                 [AdminEntraIDController::class, 'inspector'])->name('inspector');
        Route::get('/inspector/{campo}',         [AdminEntraIDController::class, 'inspectorDetalle'])->name('inspector.detalle');

        Route::prefix('mfa')->name('mfa.')->group(function () {
            Route::get('/',           [MfaController::class, 'dashboard'])->name('dashboard');
            Route::get('/listado',    [MfaController::class, 'index'])->name('index');
            Route::get('/excel',      [MfaController::class, 'excel'])->name('excel');
            Route::post('/refrescar', [MfaController::class, 'refrescar'])->name('refrescar');
        });
    });

    // Actividad de buzones: mismo tenant y mismo permiso que Entra ID.
    Route::prefix('buzones')->name('buzones.')->group(function () {
        Route::get('/',                    [ActividadBuzonesController::class, 'dashboard'])->name('dashboard');
        Route::get('/listado',             [ActividadBuzonesController::class, 'index'])->name('index');
        Route::get('/excel',               [ActividadBuzonesController::class, 'excel'])->name('excel');
        Route::get('/pdf',                 [ActividadBuzonesController::class, 'pdf'])->name('pdf');
        Route::post('/refrescar',          [ActividadBuzonesController::class, 'refrescar'])->name('refrescar');
        Route::post('/excluir',            [ActividadBuzonesController::class, 'excluir'])->name('excluir');
        Route::delete('/excluir/{excluido}', [ActividadBuzonesController::class, 'incluir'])->name('incluir');
        Route::post('/excluir/{id}/restaurar', [ActividadBuzonesController::class, 'restaurar'])->name('restaurar');
    });
});

// ── KPI Disponibilidad (CheckMK) ─────────────────────────────────────────────
Route::middleware(['auth', 'can:acceso_kpi'])->prefix('admin')->name('admin.')->group(function () {
    Route::prefix('kpi/disponibilidad')->name('kpi.disponibilidad.')->group(function () {
        Route::get('/',                              [AdminKpiDisponibilidadController::class, 'dashboard'])->name('dashboard');
        Route::get('/servicios',                     [AdminKpiDisponibilidadController::class, 'servicios'])->name('servicios');
        Route::post('/servicios',                    [AdminKpiDisponibilidadController::class, 'servicioStore'])->name('servicios.store');
        Route::put('/servicios/{servicio}',          [AdminKpiDisponibilidadController::class, 'servicioUpdate'])->name('servicios.update');
        Route::post('/servicios/{servicio}/toggle',  [AdminKpiDisponibilidadController::class, 'servicioToggle'])->name('servicios.toggle');
        Route::delete('/servicios/{servicio}',       [AdminKpiDisponibilidadController::class, 'servicioDestroy'])->name('servicios.destroy');
        Route::get('/explorar',                      [AdminKpiDisponibilidadController::class, 'explorar'])->name('explorar');
        Route::get('/excepciones',                   [AdminKpiDisponibilidadController::class, 'excepciones'])->name('excepciones');
        Route::post('/excepciones',                  [AdminKpiDisponibilidadController::class, 'excepcionStore'])->name('excepciones.store');
        Route::put('/excepciones/{excepcion}',       [AdminKpiDisponibilidadController::class, 'excepcionUpdate'])->name('excepciones.update');
        Route::post('/excepciones/{excepcion}/toggle', [AdminKpiDisponibilidadController::class, 'excepcionToggle'])->name('excepciones.toggle');
        Route::delete('/excepciones/{excepcion}',    [AdminKpiDisponibilidadController::class, 'excepcionDestroy'])->name('excepciones.destroy');
        Route::post('/capturar',                     [AdminKpiDisponibilidadController::class, 'capturar'])->name('capturar');
        Route::put('/snapshot/{snapshot}',           [AdminKpiDisponibilidadController::class, 'snapshotUpdate'])->name('snapshot.update');
        Route::get('/informe',                       [AdminKpiDisponibilidadController::class, 'informe'])->name('informe');
    });
});

// ── Monitoreo: mapa de red en vivo (CheckMK) ─────────────────────────────────
Route::middleware(['auth', 'can:acceso_monitoreo'])->prefix('admin')->name('admin.')->group(function () {
    Route::prefix('monitoreo')->name('monitoreo.')->group(function () {
        Route::get('muro',                      [AdminMonitoreoMuroController::class, 'index'])->name('muro');
        Route::get('muro/estado',               [AdminMonitoreoMuroController::class, 'estado'])->name('muro.estado');
        Route::get('muro/graficos',             [AdminMonitoreoMuroController::class, 'graficos'])->name('muro.graficos');
        Route::get('muro/ranking',              [AdminMonitoreoMuroController::class, 'ranking'])->name('muro.ranking');
        Route::get('muro/servicios',            [AdminMonitoreoMuroController::class, 'servicios'])->name('muro.servicios');
        Route::get('muro/carpeta',              [AdminMonitoreoMuroController::class, 'carpeta'])->name('muro.carpeta');
        Route::get('muro/enlaces',              [AdminMonitoreoMuroController::class, 'enlaces'])->name('muro.enlaces');
        Route::get('muro/mesa',                 [AdminMonitoreoMuroController::class, 'mesa'])->name('muro.mesa');
        Route::get('muro/enlace',               [AdminMonitoreoMuroController::class, 'enlace'])->name('muro.enlace');
        Route::get('muro/host',                 [AdminMonitoreoMuroController::class, 'host'])->name('muro.host');
        Route::get('muro/linea',                [AdminMonitoreoMuroController::class, 'linea'])->name('muro.linea');
        Route::get('mapas',                     [AdminMonitoreoMapaController::class, 'index'])->name('mapas.index');
        Route::post('mapas',                    [AdminMonitoreoMapaController::class, 'store'])->name('mapas.store');
        Route::get('mapas/hosts',               [AdminMonitoreoMapaController::class, 'hosts'])->name('mapas.hosts');
        Route::post('mapas/tv-token',           [AdminMonitoreoMapaController::class, 'tvTokenRegenerar'])->name('mapas.tv_token');
        Route::get('mapas/{mapa}',              [AdminMonitoreoMapaController::class, 'show'])->name('mapas.show');
        Route::post('mapas/{mapa}/tecnicos',    [AdminMonitoreoMapaController::class, 'tecnicos'])->name('mapas.tecnicos');
        Route::post('mapas/{mapa}/tv-token',    [AdminMonitoreoMapaController::class, 'tvTokenMapa'])->name('mapas.tv_token_mapa');
        Route::put('mapas/{mapa}',              [AdminMonitoreoMapaController::class, 'update'])->name('mapas.update');
        Route::delete('mapas/{mapa}',           [AdminMonitoreoMapaController::class, 'destroy'])->name('mapas.destroy');
        Route::get('mapas/{mapa}/estado',       [AdminMonitoreoMapaController::class, 'estado'])->name('mapas.estado');
        Route::get('mapas/{mapa}/preview',      [AdminMonitoreoMapaController::class, 'preview'])->name('mapas.preview');
        Route::post('mapas/{mapa}/nodos',       [AdminMonitoreoMapaController::class, 'nodoStore'])->name('mapas.nodos.store');
        Route::put('nodos/{nodo}',              [AdminMonitoreoMapaController::class, 'nodoUpdate'])->name('mapas.nodos.update');
        Route::delete('nodos/{nodo}',           [AdminMonitoreoMapaController::class, 'nodoDestroy'])->name('mapas.nodos.destroy');
        Route::post('mapas/{mapa}/enlaces',     [AdminMonitoreoMapaController::class, 'enlaceStore'])->name('mapas.enlaces.store');
        Route::put('enlaces/{enlace}',          [AdminMonitoreoMapaController::class, 'enlaceUpdate'])->name('mapas.enlaces.update');
        Route::delete('enlaces/{enlace}',       [AdminMonitoreoMapaController::class, 'enlaceDestroy'])->name('mapas.enlaces.destroy');
    });
});

// ── Informes ─────────────────────────────────────────────────────────────────
Route::middleware(['auth', 'can:acceso_informes'])->prefix('admin')->name('admin.')->group(function () {
    Route::prefix('informes')->name('informes.')->group(function () {
        Route::get('/sitios',       [AdminInformeController::class, 'sitios'])->name('sitios');
        Route::get('/sitios/excel', [AdminInformeController::class, 'sitiosExcel'])->name('sitios.excel');
        Route::get('/sitios/pdf',   [AdminInformeController::class, 'sitiosPdf'])->name('sitios.pdf');
    });
});

// ── Monitoreo: fichas de sitios (plantas, campos, datacenter, oficinas) ──────
Route::middleware(['auth', 'can:acceso_sitios'])->prefix('admin')->name('admin.')->group(function () {
    // Mantenedor de zonas. Vive fuera de /sitios porque no cuelga de ninguna
    // ficha: se usa desde el listado y desde la edición, siempre por JSON.
    Route::prefix('zonas')->name('zonas.')->group(function () {
        Route::get('/',           [AdminZonaController::class, 'index'])->name('index');
        Route::post('/',          [AdminZonaController::class, 'store'])->name('store');
        Route::put('/{zona}',     [AdminZonaController::class, 'update'])->name('update');
        Route::delete('/{zona}',  [AdminZonaController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('sitios')->name('sitios.')->group(function () {
        // Panel de levantamiento (antes del {sitio} para no chocar con el binding)
        Route::get('/dashboard',            [AdminSitioPanelController::class, 'dashboard'])->name('dashboard');
        Route::get('/descubrimiento',       [AdminSitioPanelController::class, 'descubrimiento'])->name('descubrimiento');
        Route::post('/descubrimiento/sitio', [AdminSitioPanelController::class, 'descubrimientoSitio'])->name('descubrimiento.sitio');
        Route::post('/descubrimiento/equipo', [AdminSitioPanelController::class, 'descubrimientoEquipo'])->name('descubrimiento.equipo');
        Route::post('/descubrimiento/host', [AdminSitioPanelController::class, 'descubrimientoHost'])->name('descubrimiento.host');
        Route::get('/importar',             [AdminSitioPanelController::class, 'importar'])->name('importar');
        Route::get('/importar/plantilla',   [AdminSitioPanelController::class, 'importarPlantilla'])->name('importar.plantilla');
        Route::post('/importar',            [AdminSitioPanelController::class, 'importarProcesar'])->name('importar.procesar');
        Route::get('/enlaces',              [AdminSitioPanelController::class, 'enlaces'])->name('enlaces');
        Route::post('/enlaces/remapear',    [AdminSitioPanelController::class, 'enlacesRemapear'])->name('enlaces.remapear');
        Route::post('/enlaces/desenlazar',  [AdminSitioPanelController::class, 'enlacesDesenlazar'])->name('enlaces.desenlazar');
        Route::get('/dpa',                  [AdminSitioPanelController::class, 'dpa'])->name('dpa');
        Route::get('/geocodificar',         [AdminSitioPanelController::class, 'geocodificar'])->name('geocodificar');
        Route::get('/terreno',              [AdminSitioPanelController::class, 'terreno'])->name('terreno');
        // Antes de /terreno/{sitio}: si no, «ping» se tomaría por un id de sitio.
        Route::get('/terreno/ping',         [AdminSitioPanelController::class, 'terrenoPing'])->name('terreno.ping');
        Route::get('/terreno/{sitio}',      [AdminSitioPanelController::class, 'terrenoFicha'])->name('terreno.ficha');
        Route::post('/terreno/{sitio}',     [AdminSitioPanelController::class, 'terrenoGuardar'])->name('terreno.guardar');

        // Fotos (fuera del scope de {sitio} porque sirven a sitios y equipos)
        Route::post('/fotos',               [AdminSitioController::class, 'fotoStore'])->name('fotos.store');
        Route::put('/fotos/{foto}',         [AdminSitioController::class, 'fotoUpdate'])->name('fotos.update');
        Route::delete('/fotos/{foto}',      [AdminSitioController::class, 'fotoDestroy'])->name('fotos.destroy');

        // Equipos y hosts
        Route::put('/equipos/{equipo}',     [AdminSitioController::class, 'equipoUpdate'])->name('equipos.update');
        Route::delete('/equipos/{equipo}',  [AdminSitioController::class, 'equipoDestroy'])->name('equipos.destroy');
        Route::delete('/hosts/{host}',      [AdminSitioController::class, 'hostDestroy'])->name('hosts.destroy');

        // Estado en vivo del listado. Antes de /{sitio}: si no, «live» se
        // tomaria por un id de sitio, igual que pasaba con «ping» en terreno.
        Route::get('/live',                 [AdminSitioController::class, 'live'])->name('live');

        // Fichas
        Route::get('/',                     [AdminSitioController::class, 'index'])->name('index');
        Route::post('/',                    [AdminSitioController::class, 'store'])->name('store');
        Route::get('/{sitio}',              [AdminSitioController::class, 'show'])->name('show');
        // Ficha 360° (solo lectura) y sus bloques diferidos de CheckMK.
        Route::get('/{sitio}/resumen',      [AdminSitioController::class, 'resumen'])->name('resumen');
        Route::get('/{sitio}/resumen/{bloque}', [AdminSitioController::class, 'bloque'])->whereIn('bloque', ['vivo', 'linea'])->name('resumen.bloque');
        Route::put('/{sitio}',              [AdminSitioController::class, 'update'])->name('update');
        Route::delete('/{sitio}',           [AdminSitioController::class, 'destroy'])->name('destroy');
        Route::post('/{sitio}/clonar',      [AdminSitioController::class, 'clonar'])->name('clonar');
        Route::post('/{sitio}/hosts',       [AdminSitioController::class, 'hostStore'])->name('hosts.store');
        Route::post('/{sitio}/equipos',     [AdminSitioController::class, 'equipoStore'])->name('equipos.store');
    });
});

// Plano de fondo de un mapa. Sin login, igual que cuando salía de
// storage/public: el modo TV es público y necesita poder mostrarlo.
Route::get('monitoreo/mapas/{mapa}/fondo', [AdminMonitoreoMapaController::class, 'fondo'])->name('monitoreo.mapas.fondo');

// Commit desplegado: las pantallas sin interacción lo consultan y se recargan
// solas cuando cambia (partials/recarga_version). Público, como el modo TV.
Route::get('version', \App\Http\Controllers\VersionController::class)->name('version');

// Modo TV público (sin login; autenticado por token largo regenerable)
Route::get('monitoreo/tv/{token}/muro',          [AdminMonitoreoMuroController::class, 'tv'])->name('monitoreo.tv.muro');
Route::get('monitoreo/tv/{token}/muro/estado',   [AdminMonitoreoMuroController::class, 'tvEstado'])->name('monitoreo.tv.muro.estado');
Route::get('monitoreo/tv/{token}/muro/graficos', [AdminMonitoreoMuroController::class, 'tvGraficos'])->name('monitoreo.tv.muro.graficos');
Route::get('monitoreo/tv/{token}/muro/ranking',  [AdminMonitoreoMuroController::class, 'tvRanking'])->name('monitoreo.tv.muro.ranking');
Route::get('monitoreo/tv/{token}/muro/servicios', [AdminMonitoreoMuroController::class, 'tvServicios'])->name('monitoreo.tv.muro.servicios');
Route::get('monitoreo/tv/{token}/muro/carpeta',   [AdminMonitoreoMuroController::class, 'tvCarpeta'])->name('monitoreo.tv.muro.carpeta');
Route::get('monitoreo/tv/{token}/muro/enlaces',   [AdminMonitoreoMuroController::class, 'tvEnlaces'])->name('monitoreo.tv.muro.enlaces');
Route::get('monitoreo/tv/{token}/muro/mesa',      [AdminMonitoreoMuroController::class, 'tvMesa'])->name('monitoreo.tv.muro.mesa');
Route::get('monitoreo/tv/{token}/muro/enlace',    [AdminMonitoreoMuroController::class, 'tvEnlace'])->name('monitoreo.tv.muro.enlace');
Route::get('monitoreo/tv/{token}/muro/host',      [AdminMonitoreoMuroController::class, 'tvHost'])->name('monitoreo.tv.muro.host');
Route::get('monitoreo/tv/{token}/muro/linea',     [AdminMonitoreoMuroController::class, 'tvLinea'])->name('monitoreo.tv.muro.linea');
// Monitor de asistencia en modo TV: mismo token global que el muro.
Route::get('asistencia/tv/{token}',        [AsistenciaController::class, 'tv'])->name('asistencia.tv');
Route::get('asistencia/tv/{token}/estado', [AsistenciaController::class, 'tvEstado'])->name('asistencia.tv.estado');
Route::get('monitoreo/tv/{token}',               [AdminMonitoreoMapaController::class, 'tv'])->name('monitoreo.tv');
Route::get('monitoreo/tv/{token}/estado/{mapa}', [AdminMonitoreoMapaController::class, 'tvEstado'])->name('monitoreo.tv.estado');

// ── Active Directory Grupo Verfrut Perú (admins + usuarios con permiso AD2) ──
Route::middleware(['auth', 'can:acceso_ad2'])->prefix('admin')->name('admin.')->group(function () {
    Route::prefix('active-directory-2')->name('active_directory2.')->group(function () {
        Route::get('/',                           [AdminAD2Controller::class, 'index'])->name('index');
        Route::get('/importar-correos',           [AdminAD2Controller::class, 'importarCorreos'])->name('importar_correos');
        Route::post('/importar-correos',          [AdminAD2Controller::class, 'procesarImportacion'])->name('procesar_importacion');
        Route::get('/{username}/editar',          [AdminAD2Controller::class, 'edit'])->name('edit');
        Route::put('/{username}',                 [AdminAD2Controller::class, 'update'])->name('update');
        Route::post('/{username}/toggle',         [AdminAD2Controller::class, 'toggleEnabled'])->name('toggle');
        Route::post('/{username}/desbloquear',    [AdminAD2Controller::class, 'desbloquear'])->name('desbloquear');
        Route::post('/{username}/reset-password', [AdminAD2Controller::class, 'resetPassword'])->name('reset-password');
    });
});

// ── Active Directory Unifrutti (admins + usuarios con permiso AD3) ───────────
Route::middleware(['auth', 'can:acceso_ad3'])->prefix('admin')->name('admin.')->group(function () {
    Route::prefix('active-directory-3')->name('active_directory3.')->group(function () {
        Route::get('/',                           [AdminAD3Controller::class, 'index'])->name('index');
        Route::get('/importar-correos',           [AdminAD3Controller::class, 'importarCorreos'])->name('importar_correos');
        Route::post('/importar-correos',          [AdminAD3Controller::class, 'procesarImportacion'])->name('procesar_importacion');
        Route::get('/{username}/editar',          [AdminAD3Controller::class, 'edit'])->name('edit');
        Route::put('/{username}',                 [AdminAD3Controller::class, 'update'])->name('update');
        Route::post('/{username}/toggle',         [AdminAD3Controller::class, 'toggleEnabled'])->name('toggle');
        Route::post('/{username}/desbloquear',    [AdminAD3Controller::class, 'desbloquear'])->name('desbloquear');
        Route::post('/{username}/reset-password', [AdminAD3Controller::class, 'resetPassword'])->name('reset-password');
    });
});

// ── Active Directory Unistgont (admins + usuarios con permiso AD4) ───────────
Route::middleware(['auth', 'can:acceso_ad4'])->prefix('admin')->name('admin.')->group(function () {
    Route::prefix('active-directory-4')->name('active_directory4.')->group(function () {
        Route::get('/',                           [AdminAD4Controller::class, 'index'])->name('index');
        Route::get('/importar-correos',           [AdminAD4Controller::class, 'importarCorreos'])->name('importar_correos');
        Route::post('/importar-correos',          [AdminAD4Controller::class, 'procesarImportacion'])->name('procesar_importacion');
        Route::get('/{username}/editar',          [AdminAD4Controller::class, 'edit'])->name('edit');
        Route::put('/{username}',                 [AdminAD4Controller::class, 'update'])->name('update');
        Route::post('/{username}/toggle',         [AdminAD4Controller::class, 'toggleEnabled'])->name('toggle');
        Route::post('/{username}/desbloquear',    [AdminAD4Controller::class, 'desbloquear'])->name('desbloquear');
        Route::post('/{username}/reset-password', [AdminAD4Controller::class, 'resetPassword'])->name('reset-password');
    });
});

// ── Consolidado AD: entorno y cuentas de todos los dominios ─────────────────
Route::middleware(['auth', 'can:acceso_ad_consolidado'])->prefix('admin/ad-consolidado')->name('admin.ad_consolidado.')->group(function () {
    Route::get('/',                  [AdConsolidadoController::class, 'index'])->name('index');
    Route::get('/datos/{conexion}',  [AdConsolidadoController::class, 'datos'])->name('datos');
    Route::post('/actualizar',       [AdConsolidadoController::class, 'actualizar'])->name('actualizar');
});

// Test LDAP secundario (también admin)
Route::middleware(['auth', 'can:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::post('configuracion/test-ldap2', [AdminConfiguracionController::class, 'testLdap2'])->name('configuracion.test-ldap2');
    Route::post('configuracion/test-ldap3', [AdminConfiguracionController::class, 'testLdap3'])->name('configuracion.test-ldap3');
    Route::post('configuracion/test-ldap4', [AdminConfiguracionController::class, 'testLdap4'])->name('configuracion.test-ldap4');
});
