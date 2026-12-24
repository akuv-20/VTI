# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

Plataforma interna de TI de Unifrutti/Verfrut (Laravel 12, PHP ^8.2, MySQL, Blade).
El código, los comentarios, los nombres de tablas y columnas y la interfaz están
**en español**: mantener esa convención al escribir código nuevo.

## Comandos

```bash
php artisan migrate            # aplicar migraciones
php artisan view:clear         # tras editar Blade, si algo no se refleja
php artisan optimize:clear     # limpiar config/rutas/vistas cacheadas
npm run dev                    # Vite en desarrollo
npm run build                  # compilar assets
```

Pruebas (PHPUnit vía `php artisan test`):

```bash
php artisan test --filter=NombreDelTest
```

Ojo: `tests/` solo contiene los ejemplos que trae Laravel. **No hay suite real**,
así que `artisan test` no protege de regresiones. Para verificar un cambio, lo
que funciona aquí es un script PHP suelto que arranque la aplicación y ejercite
el código o los controladores directamente, ejecutado con `php <archivo>`.

### Entorno de desarrollo (Windows + Herd)

- `php` está en el PATH de **PowerShell**, no en el de la herramienta Bash.
- `php artisan tinker --execute` es poco fiable: PowerShell destroza las `$vars`
  y las comillas. Preferir un script en un archivo.
- Mensajes de commit multilínea: pasarlos con `git commit -F archivo.txt`. Los
  here-strings con comillas dobles o rutas se rompen o disparan guardias.

## Despliegue

```bash
cd /var/www/VTI && bash deploy/update.sh
```

Ver [deploy/update.sh](deploy/update.sh). Actualiza con `git pull` sobre el mismo
directorio — nunca lo reemplaza —, que es lo que mantiene vivos los archivos de
`storage/app/public`. Detecta solo cómo refrescar OPcache (FPM si existe; si no,
reinicia Apache) y devuelve `storage` y `bootstrap/cache` al usuario web.

## Arquitectura

### Configuración viva en la base de datos

Muchas credenciales **no** salen del `.env` sino de la tabla `configuraciones`
(modelo `Configuracion`, pantalla Admin → Configuración). El `.env` es solo el
respaldo. La sobreescritura ocurre en `AppServiceProvider::boot()`, no en los
archivos de `config/`: ahí la base de datos todavía no existe y cualquier
consulta falla en silencio. Aplica a LDAP, LDAP secundario y la conexión GLPI.

Al agregar una integración configurable, seguir ese patrón: valores por defecto
en `config/`, sobreescritura en `boot()`.

### Dos conexiones de base de datos

- `mysql` — la aplicación.
- `glpi` (glpi.verfrut.cl, en retiro) y `glpi_unifrutti` (Helpdesk, el
  principal): bases de GLPI, **solo lectura**, consultadas con el Query Builder
  (no hay modelos Eloquent para sus tablas). Lo que se escribe en GLPI va por
  la API (`GlpiApi`) con el token personal de cada usuario.

### Inventario: un solo inventario, filtrado por dominio

`config/inventario.php` separa dos cosas que antes eran una: `glpis` (dónde
está registrado el equipo; `FuenteGlpi`) y `dominios` (el AD al que pertenece;
`DominioInventario`). Las claves coinciden a propósito (`verfrut`,
`unifrutti`): en una ficha o un acta la clave es el GLPI, en un filtro es el
dominio, y así las URL y la columna `actas_entrega_equipo.dominio` siguen
sirviendo.

`InventarioUnificado` (singleton por petición) lee entero cada GLPI, cachea 5
minutos y los junta: un equipo que ya está en el principal (mismo serial o
UUID) es un migrado y no se repite. El dominio sale del que informa el agente
(`glpi_domains_items`), no del GLPI, y con él se eligen el antivirus exigido,
las excepciones y quién lo ve (gates `acceso_inventario_<clave>`). Listado,
panel, cruce con el AD, excepciones y portada leen todos de ahí; las rutas
únicas llevan el prefijo `inventario.todos.` (en el BYPASS de `CheckModulo`).
El filtro de dominio se recuerda en `users.preferencias['inventario_dominio']`.

El listado de equipos lo arma `ListadoEquipos` (filtros por columna con varios
valores, orden y conteos): lo usan la tabla y el Excel (`ExcelEquipos`), así que
se exporta lo que se ve. Un filtro nuevo es una entrada en `FACETAS` y su valor en
`completar()`.

El cruce AD ↔ GLPI sigue siendo uno por AD, pero compara contra los equipos
de ese dominio estén en el GLPI que estén. Con un GLPI caído el cruce falla
a propósito (si no, sus equipos saldrían como «falta en GLPI»).

**Migración GLPI** (`inventario.migracion.*`, servicio `MigracionGlpi`, tabla
`migracion_glpi_equipos`) es **provisoria**: congela la lista del GLPI en
retiro y mide cuántos llegaron a Helpdesk. Los registros viejos de lo ya
migrado (por serial o UUID) se mandan a la papelera de glpi.verfrut.cl por su
API: `GlpiApi` acepta el destino `verfrut`, con App-Token en Configuración
(`glpiver_api_*`) y token personal en `users.glpi_viejo_api_token`, todo
provisorio. **Cargar a Helpdesk** (`inventario.migracion.cargar`,
`CargaHelpdesk`) crea allá, por la API, la ficha de lo que no llegará pronto o
nunca tendrá agente, en tandas de 5 por `fetch` (todo junto pasaba el minuto de
nginx: 504); queda «Cargado, falta agente» (`is_dynamic = 0`) hasta que
el agente la adopte. **Copiar
ubicaciones** (`UbicacionesHelpdesk`) pone en Helpdesk la que el equipo tenía
allá, solo a los que no tienen; ambas comparten la tabla de equivalencias y el
envío por tandas (`inventario/_tandas`, trait `RespondeTandas`). Los seriales y UUID de relleno van vacíos: las reglas de
importación de GLPI cruzan por ellos. Al terminar la migración se quita
`en_retiro`/el GLPI viejo de la configuración y se borran módulo, tabla y
código. **Asignación rápida** (`inventario.asignacion.*`,
`AsignacionEquipos`) asigna personas de Entra ID a equipos de Helpdesk con
sugerencias por el `contact` del equipo; si la persona no tiene usuario en
GLPI, lo crea por la API (nombre = UPN). **Completitud** (`inventario.todos.completitud`)
cuenta lo que le falta a cada equipo (usuario, ubicación, usuario alternativo,
agente hace 60 días) y mira solo Helpdesk, sin los de etiquetado.

### Permisos

Dos capas que conviven:

1. **Módulos** (`modulos` + pivote `modulo_user`): cada módulo declara
   `route_prefixes`, y `User::tieneAcceso('nombre.de.ruta')` compara por
   prefijo. `es_admin` pasa por encima de todo.
2. **Gates** definidos en `AppServiceProvider::boot()` (`acceso_kpi`,
   `acceso_monitoreo`, `acceso_sitios`, `acceso_ad`, `acceso_entra`, `admin`),
   que casi siempre delegan en `tieneAcceso()`.

Las rutas nuevas se protegen con `middleware(['auth', 'can:...'])`, y el menú de
`layouts/app.blade.php` usa el helper `$ta('ruta.index')` para mostrar u ocultar
cada entrada. Un módulo nuevo necesita: migración que lo inserte en `modulos`,
Gate, rutas con middleware y entrada en el menú.

**Menú con pestañas.** Las pantallas hermanas son una sola entrada del menú y
adentro se recorren con pestañas, definidas en `config/pestanas.php` (clase
`App\Support\Pestanas`). Antes de agregar otra entrada al menú, ver si encaja
como pestaña de una sección existente: basta con sumarla ahí. Cada pestaña se
ve solo si el usuario tiene acceso (gate o `tieneAcceso`), la barra aparece con
dos o más, y Ctrl+K las encuentra aunque el menú no las nombre. Active
Directory entra por `admin.ad.elegir`, que muestra solo los dominios permitidos.

### Integraciones externas

| Servicio | Dónde | Nota |
|---|---|---|
| CheckMK 2.3 (REST) | `App\Services\CheckMkClient` | La disponibilidad histórica no está en la API; se obtiene exportando la vista `view.py`. |
| CheckMK ↔ fichas | `SitiosCheckMk`, `ReferenciasCheckMk` | Descubrimiento de hosts sin ficha y detección de enlaces rotos. |
| GLPI | conexiones `glpi` y `glpi_unifrutti`, API `GlpiApi` | Inventario de equipos (`InventarioUnificado`), tickets y licencias en Helpdesk. |
| AD / Entra ID | LdapRecord, Microsoft Graph | `config/ldap.php` solo declara `default`; la segunda conexión (`secondary`, Perú) se registra en caliente desde `AppServiceProvider::boot()` si hay credenciales guardadas. |

Todo lo que dependa de un sistema externo va **cacheado y dentro de `try/catch`**,
y el fallo se cachea igual que el éxito: un `null` no se distingue de una caché
vacía y haría reintentar la consulta en cada carga. Ver `HomeController`.

### Importaciones de facturas

Entel y Movistar se importan con un asistente de tres pasos
(`importaciones/_asistente`): el archivo se sube a `…/previsualizar`, queda
en `storage/app/private/importaciones_tmp` con un token de la sesión, y al
confirmar el servidor lo **vuelve a leer** con el mismo lector
(`App\Services\Importaciones\LectorEntel`/`LectorMovistar`). El formato de
cada proveedor vive solo en su lector. WOM no tiene archivo: se arma a mano
desde una plantilla.

### Incidencias de enlaces (Entel)

Reclamos al proveedor por fallas de los servicios contratados (`enlaces.*`,
gate `acceso_enlaces`): `enlaces_servicios` es el mantenedor, cada
`enlaces_incidencias` tiene seguimientos y se cierra con la solución.
«Reiterada» no se guarda: se calcula (`scopeConReiterada`, otra del mismo
servicio en 30 días). El código de servicio y el N° de ticket **no son
únicos** (servicios que comparten código, fallas masivas con un solo ticket).
El histórico vino del Excel con `enlaces:importar-excel` (`--simular`,
`--reemplazar`); lo importado lleva `origen = excel`. El botón «Información
Entel» (teléfono, RUT, pasos) abre `enlaces/_info`, que se incluye fuera de la
`.vti-page`; se guarda como JSON en `configuraciones` (`App\Support\InformacionEntel`)
y solo lo editan los admin.

### Pantallas (equipos con Ubuntu que muestran una web)

`pantallas.*` (gate `acceso_pantallas`): qué web muestra cada equipo y si se ve.
VTI **nunca entra al equipo** (sin SSH, por decisión): el agente
`resources/pantallas/agente.sh` consulta cada 30 s `pantallas.agente.estado`,
informa cómo está y recibe la URL, nada más (con los muros de VTI, también
`volver=1` si quedó en otra página o pestaña, p. ej. por F1). Esas rutas van fuera del grupo
`web` y responden texto `clave=valor`. El alta es con un código de un uso que
el instalador (`instalar.sh`) cambia por la clave del equipo; de ambos se guarda
solo el hash. Los muros de VTI se guardan por nombre (`Pantalla::DESTINOS`), no
por URL, para que sigan al token de TV si se regenera. Al cambiar el agente,
subir `Pantalla::VERSION_AGENTE`: los equipos no se actualizan solos.
El fondo de escritorio (`FondoPantallas`) es un archivo en
`storage/app/private/pantallas` llamado por su SHA-256, sin nada en la base: el
agente recibe ese nombre (`fondo=`) y lo baja si no lo tiene.

### Módulos funcionales

Agrupados como en el menú lateral: Facturación y Telefonía (el núcleo original,
con importaciones de Entel/Movistar/WOM), Inventario TI, AD/EntraID, Monitoreo
(mapa de red y fichas de sitios) y KPIs. El detalle del módulo KPI —metas,
escalas y qué está construido— está en [contexto_kpi_proyecto.md](contexto_kpi_proyecto.md).

### Frontend

Blade + Bootstrap 5. Los estilos propios van en un `<style>` al inicio de cada
vista con prefijo corto por pantalla; no hay sistema de componentes. Vite compila
`resources/sass/app.scss` y `resources/js/app.js`; Bootstrap Icons, Chart.js,
select2 y tom-select se cargan por CDN donde se usan.

**Paleta y letra.** Verde profundo como marca, lima para lo activo y coral para
lo urgente; letra Inter (títulos en Inter Tight, por `<link>` en ambos layouts).
En CSS usar los tokens del layout (`--vti-marca`, `--vti-marca-fuerte`,
`--vti-marca-suave`, `--vti-marca-borde`, `--vti-coral`, `--vti-fondo`,
`--vti-superficie`, `--vti-borde`, `--vti-tinta`, `--vti-texto`, `--vti-suave`)
en vez de hex: se adaptan solos al tema oscuro. En Chart.js `var()` no sirve:
ahí va `#00695a`. El primario de Bootstrap se define en
`resources/sass/_variables.scss`; al tocar el SCSS hay que correr
`npm run build` y versionar `public/build`: si el servidor no tiene npm,
`deploy/update.sh` usa esos assets del repo.

**Tema oscuro en las vistas.** Un `#fff` o un pastel dentro del `<style>` de
una vista queda claro en oscuro (la red de seguridad del layout solo alcanza
los `style="…"`). Escribirlos como token con respaldo:
`background:var(--vti-superficie, #fff)`, `color:var(--vti-tinta, #1e293b)`.
Para pasteles: `var(--vti-p-<familia>, #hex)` en el fondo, `-tx` en el texto y
`-bd` en el borde (familias: verde, ambar, rojo, azul, violeta, naranja). Esas
variables solo existen en oscuro, así que en claro manda el hex. Un fondo
verde con letra blanca va en `#00695a` fijo, no en `--vti-marca`, que en oscuro
se aclara.

**Trampa de Blade que ya mordió varias veces:** `@json()` no admite funciones
flecha ni closures dentro (`@json(collect(...)->map(fn(...)))` explota al
compilar). Armar el arreglo en un bloque `@php` y pasar solo datos planos.
Tampoco se reconoce `@if` pegado a una letra (`texto@if(...)`), pero sí se
compila el `@endif`, lo que produce un error de sintaxis desconcertante.
Y Blade compila `<x-algo>` **en cualquier parte**, también dentro de un
comentario de JS o CSS: nombrar un componente ahí rompe la vista (en los
comentarios `{{-- --}}` sí es seguro).

### Componentes y tablas vivas

`resources/views/components`: `x-encabezado`, `x-panel`, `x-datos`/`x-dato`,
`x-kpi`, `x-vacio` y `x-vistas`, con estilos `vx-` en el layout (ya
preparados para el tema oscuro). Usarlos al tocar una vista en vez de otro
`<style>` propio; `equipos/show` es el ejemplo.

Un formulario GET con `data-vti-vivo` filtra sin recargar (script «Tablas
vivas» del layout): reemplaza solo la `.vti-page` (o el `[data-vti-vivo-zona]`
que lo contenga), así que los scripts de esa zona deben ir delegados en el
documento. `<x-vistas ruta="…">` agrega las vistas guardadas por usuario
(tabla `vistas_guardadas`). Los enlaces con `data-vti-panel` abren el detalle
en el panel lateral.

Lo que depende de un sistema externo dentro de una página va en un bloque
diferido: `<div data-vti-carga="URL">…esqueleto…</div>` se reemplaza por el
HTML que devuelve URL (script del layout; funciona también en el panel lateral
y en las tablas vivas, que avisan con el evento `vti:contenido`).

### Fichas 360° e inicio personalizable

- **Persona** (`usuarios_telefonicos.show`, servicio `FichaPersona`): líneas,
  equipos y actas locales; AD, Entra ID, GLPI y la línea de tiempo por bloques
  diferidos (`usuarios_telefonicos.bloque`), cada uno con su gate. La llave
  hacia afuera es `usuarios_telefonicos.correo`: la cuenta de AD se vuelve a
  buscar por ese correo en todos los dominios, así que sobrevive a la futura
  unificación de los AD y los GLPI. `ad_sam` + `ad_conexion` es solo el
  respaldo para quien no tiene correo. Sin vínculo, la ficha sugiere cuentas de
  AD por nombre; `usuarios_telefonicos.vincular_lote` (servicio
  `VinculoCuentas`) propone el correo de todos de una vez sobre `ConsolidadoAd`.
  Las actas se cruzan por `nombre_receptor` (no guardan a la persona).
- **Sitio** (`admin.sitios.resumen`, servicio `FichaSitio`): solo lectura; la
  edición sigue en `admin.sitios.show`. La disponibilidad sale de las alertas
  de CheckMK de 7 días (`eventosHost`, una consulta cacheada para todos).
- **Inicio**: cada panel de `home` lleva `$pz('clave', 'Nombre')`; orden y
  ocultos se guardan por usuario en `users.preferencias` (JSON) vía
  `preferencias.inicio`. Un bloque oculto se sigue pidiendo: sus alertas suman.
- Componente `<x-linea-tiempo :eventos>` para las líneas de tiempo.

### Tarea programada

`kpi:capturar-disponibilidad` corre el día 1 de cada mes a las 03:00
(America/Santiago) y congela el snapshot mensual del KPI de disponibilidad.
Requiere que el scheduler de Laravel esté activo en el servidor.

`notificaciones:revisar` corre cada minuto y alimenta la campana del topbar
(`App\Services\Notificaciones`): hosts de CheckMK que caen o vuelven,
licencias a 30/7/1 día de vencer y tickets de GLPI recién asignados (por
correo). Las importaciones avisan solas al guardarse. Cada fuente compara con
la vuelta anterior guardada en caché; la primera vuelta solo anota la base.
Si el scheduler se detiene, la campana revisa sola cada 3 minutos.
Desde el pie de la campana cada persona activa los avisos de Windows (API
`Notification` del navegador): llegan mientras haya una pestaña de VTI
abierta, aunque esté oculta; sin pestaña no llega nada (eso sería Web Push). Las URLs
internas se guardan relativas: en consola `route()` usa el APP_URL.
