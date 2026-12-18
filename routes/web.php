<?php

use App\Dominios\Calificaciones\Infraestructura\Http\Controllers\Web\CalificacionesController;
use App\Dominios\Calificaciones\Infraestructura\Http\Controllers\Web\SancionesController;
use App\Dominios\Flota\Infraestructura\Http\Controllers\Web\DronesController as DronesFlotaController;
use App\Dominios\Metricas\Infraestructura\Http\Controllers\Web\MetricasController;
use App\Dominios\Negociacion\Infraestructura\Http\Controllers\Web\IntervencionController;
use App\Dominios\Negociacion\Infraestructura\Http\Controllers\Web\ReportesDelChatController;
use App\Dominios\Notificaciones\Infraestructura\Http\Controllers\Web\AvisosController;
use App\Dominios\Notificaciones\Infraestructura\Http\Controllers\Web\NotificacionesController;
use App\Dominios\Proveedores\Infraestructura\Http\Controllers\Web\AprobacionController;
use App\Dominios\Proveedores\Infraestructura\Http\Controllers\Web\DocumentosController as DocumentosPanelController;
use App\Dominios\Proveedores\Infraestructura\Http\Controllers\Web\OperadoresController as OperadoresPanelController;
use App\Dominios\Proveedores\Infraestructura\Http\Controllers\Web\ProveedoresController;
use App\Dominios\Reclamos\Infraestructura\Http\Controllers\Web\ReclamosController;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\BitacoraController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\BusquedaController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\CambiarContrasenaController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\ConfiguracionController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\DashboardController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\OrganizacionController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\PerfilController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\PreferenciasController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\RecuperarContrasenaController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\RestablecerContrasenaController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\RolActivoController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\RolesController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\SesionController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\SolicitudesCambioDatosController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\UsuariosController;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Web\ClientesController;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Web\CultivosController;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Web\InicioMapaController;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Web\SolicitudesController as SolicitudesPanelController;
use App\Dominios\Soporte\Infraestructura\Http\Controllers\Web\TicketsController as TicketsDeSoporteController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web — panel (AdminLTE/Blade), solo para el personal de Agrocom
|--------------------------------------------------------------------------
|
| Este archivo sirve exclusivamente al panel, con sesión (ADR 0008):
| nunca comparte middleware ni guards con routes/api.php (apps de campo).
|
| HU-02 (ADR 0004, extensión 27/8/2026): login por username + password contra
| el guard `interno`, con selección/cambio de rol activo. Las pantallas Blade
| que consumen estos endpoints (login, selector de rol, layout del panel) son
| responsabilidad de otro agente (`frontend`/`design-ui`) — acá solo vive la
| lógica y las rutas que HU-02 necesita del lado de backend.
|
*/

// Inicio: quien no tiene sesión en el panel ve el sitio público de AgroYa
// (`resources/views/sitio/inicio`); el personal con sesión sigue a su panel.
Route::get('/', function (AutorizacionPanelWeb $autorizacion, Request $request) {
    if (! auth('interno')->check()) {
        return view('sitio.inicio');
    }

    // Primer ítem visible del menú del rol activo (tarea 62, fuga 2): un
    // usuario ya logueado que revisita "/" (favorito, refresh) no puede
    // rebotar a un `panel.dashboard` fijo si su rol activo no tiene ese
    // permiso — mismo destino que ya resuelven login y cambio de rol.
    return redirect()->to($autorizacion->primerDestinoVisible($request));
})->name('sitio.inicio');

// Sitio público (sin sesión): soporte y eliminación de cuenta, que exigen las
// fichas de Google Play y App Store (docs/politicas/tiendas-y-privacidad.md).
Route::view('/soporte', 'sitio.soporte')->name('sitio.soporte');
Route::view('/eliminar-cuenta', 'sitio.eliminar-cuenta')->name('sitio.eliminar-cuenta');

// Entrada del panel: solo cuentas de tipo `panel` (ADR 0046). Las cuentas de
// app ingresan por `POST /api/auth/token`, desde su app; el portal web del
// cliente se retiró.
Route::get('/login', function () {
    return view('seguridad::pages.login');
})->name('login.form');

Route::post('/login', [SesionController::class, 'store'])->name('login');

// Documentos legales públicos (docs/politicas/legal.md): sin sesión, porque los
// enlazan las fichas de las tiendas y las apps. Quien ya inició sesión también
// puede abrirlos. Versión, vigencia y aviso de borrador salen de config/legal.php.
Route::view('/terminos', 'legal.documento', ['documento' => 'terminos'])->name('legal.terminos');
Route::view('/privacidad', 'legal.documento', ['documento' => 'privacidad'])->name('legal.privacidad');

// Recuperación de contraseña por correo (tarea 66; ADR 0004, ampliación
// 9/9/2026) — públicas, sin guard: quien las usa todavía no tiene sesión.
// Solo para el personal del panel: las cuentas de app recuperan su acceso desde la app.
// `throttle:6,1` por IP, además del throttle por email que ya aplica el
// broker (`config('auth.passwords.*.throttle')`, 60 s).
Route::post('/recuperar', [RecuperarContrasenaController::class, 'store'])
    ->middleware('throttle:6,1')
    ->name('recuperar.store');

Route::get('/restablecer/{token}', [RestablecerContrasenaController::class, 'create'])
    ->name('restablecer.form');

Route::post('/restablecer', [RestablecerContrasenaController::class, 'store'])
    ->middleware('throttle:6,1')
    ->name('restablecer.store');

Route::middleware('auth:interno')->group(function () {
    Route::post('/logout', [SesionController::class, 'destroy'])->name('logout');

    // Cambio de rol activo sin volver a loguearse (ADR 0004, extensión
    // 27/8/2026, punto 4). Deliberadamente SIN el middleware
    // `ResolverRolActivo`: esta es la ruta de escape para fijar el rol activo
    // la primera vez (selector tras el login con 2+ roles) — si llevara ese
    // middleware, un usuario sin rol activo resuelto nunca podría llegar acá
    // para resolverlo.
    Route::post('/panel/rol-activo', [RolActivoController::class, 'update'])
        ->name('panel.rol-activo.actualizar');

    // Selector de rol (GET): misma vía de escape que la ruta de arriba,
    // deliberadamente sin `rol.activo` — ver RolActivoController::create().
    Route::get('/panel/seleccionar-rol', [RolActivoController::class, 'create'])
        ->name('panel.rol-activo.selector');

    // Persistencia del tema claro/oscuro (quinta vuelta). Sin `rol.activo`:
    // el tema es del usuario, no del rol — y el toggle también vive en la
    // pantalla de selección de rol, que corre sin rol activo resuelto.
    Route::post('/panel/preferencias/tema', [PreferenciasController::class, 'actualizarTema'])
        ->name('panel.preferencias.tema');

    // Zona horaria IANA del usuario (tarea 63), mismo criterio sin
    // `rol.activo` que el tema de arriba: cambia desde el mismo lugar del
    // topbar y también en la pantalla de selección de rol.
    Route::post('/panel/preferencias/zona-horaria', [PreferenciasController::class, 'actualizarZonaHoraria'])
        ->name('panel.preferencias.zona-horaria');

    // Primer ingreso (ADR 0083): la cuenta sin `contrasena_cambiada_en` cambia su contraseña antes de abrir cualquier
    // otra página del panel. Esta pantalla y su POST quedan fuera de `contrasena.cambiada` (si no, nunca se llegaría) y
    // de `rol.activo` (no hace falta un rol para elegir la contraseña).
    Route::get('/panel/cambiar-contrasena', [CambiarContrasenaController::class, 'create'])
        ->name('panel.cambiar-contrasena');

    Route::post('/panel/cambiar-contrasena', [CambiarContrasenaController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('panel.cambiar-contrasena.store');

    Route::middleware(['contrasena.cambiada', 'rol.activo', 'origen.navegacion'])->group(function () {
        Route::get('/panel/dashboard', [DashboardController::class, 'index'])
            ->name('panel.dashboard');

        // Perfil propio (tarea 66): cualquier rol activo, sin permiso de
        // grano fino — el sujeto es siempre quien está logueado, nunca un
        // `{usuario}` de ruta (eso es UsuariosController, cuentas AJENAS).
        Route::get('/panel/perfil', [PerfilController::class, 'edit'])
            ->name('panel.perfil.edit');

        Route::put('/panel/perfil', [PerfilController::class, 'update'])
            ->name('panel.perfil.update');

        // HU-45 (tarea 39): ABM de usuarios internos con sus roles. Permisos
        // `seguridad.usuario.*` verificados DENTRO del controlador (contra
        // el ROL ACTIVO, no la unión) — no hay middleware de permiso
        // genérico todavía, así que se resuelve ahí (ver UsuariosController).
        Route::get('/panel/usuarios', [UsuariosController::class, 'index'])
            ->name('panel.usuarios.index');

        Route::get('/panel/usuarios/crear', [UsuariosController::class, 'create'])
            ->name('panel.usuarios.create');

        Route::post('/panel/usuarios', [UsuariosController::class, 'store'])
            ->name('panel.usuarios.store');

        Route::get('/panel/usuarios/{usuario}', [UsuariosController::class, 'show'])
            ->whereNumber('usuario')
            ->name('panel.usuarios.show');

        Route::get('/panel/usuarios/{usuario}/editar', [UsuariosController::class, 'edit'])
            ->name('panel.usuarios.edit');

        Route::put('/panel/usuarios/{usuario}', [UsuariosController::class, 'update'])
            ->name('panel.usuarios.update');

        Route::delete('/panel/usuarios/{usuario}', [UsuariosController::class, 'destroy'])
            ->name('panel.usuarios.destroy');

        // Toggle de `sec_usuarios.state` (permiso `seguridad.usuario.bloquear`):
        // bloquear NO es una baja, sigue vivo — ver AlternarBloqueoUsuario.
        Route::post('/panel/usuarios/{usuario}/bloqueo', [UsuariosController::class, 'alternarBloqueo'])
            ->name('panel.usuarios.bloqueo');

        // Roles del panel (ADR 0046): el administrador (id 1, del sistema) crea,
        // ve, edita y elimina roles —salvo el suyo— y les reparte permisos en la
        // matriz. Los permisos `seguridad.rol.*` son reservados al administrador,
        // porque quien edita la matriz puede concederse cualquier permiso del
        // panel. Verificados DENTRO del controlador contra el ROL ACTIVO, igual que
        // usuarios; las reglas de protección (el rol 1 no se elimina, un rol con
        // usuarios tampoco) viven en los casos de uso, no en la vista.
        Route::get('/panel/roles', [RolesController::class, 'index'])
            ->name('panel.roles.index');

        Route::get('/panel/roles/crear', [RolesController::class, 'create'])
            ->name('panel.roles.create');

        Route::post('/panel/roles', [RolesController::class, 'store'])
            ->name('panel.roles.store');

        Route::get('/panel/roles/{rol}', [RolesController::class, 'show'])
            ->whereNumber('rol')
            ->name('panel.roles.show');

        Route::get('/panel/roles/{rol}/editar', [RolesController::class, 'edit'])
            ->name('panel.roles.edit');

        Route::put('/panel/roles/{rol}', [RolesController::class, 'update'])
            ->name('panel.roles.update');

        Route::delete('/panel/roles/{rol}', [RolesController::class, 'destroy'])
            ->name('panel.roles.destroy');

        // Tarea 63 (invariante 9 de CLAUDE.md): pantalla de bitácora de
        // auditoría, solo lectura — sin POST/PUT/DELETE, es un libro de
        // solo-inserción que escribe únicamente `BitacoraObserver` (ADR
        // 0007). Permiso `seguridad.bitacora.ver` verificado DENTRO del
        // controlador contra el ROL ACTIVO, mismo criterio que el resto.
        Route::get('/panel/bitacora', [BitacoraController::class, 'index'])
            ->name('panel.bitacora.index');

        // Buscador global del header (9/9/2026). SIN permiso propio: buscar no
        // es una capacidad que se conceda — lo que se concede es ver cada
        // cosa, y eso lo decide `BuscarEnElPanel` bloque por bloque contra el
        // rol activo. Un rol sin `comercial.cliente.ver` escribe en el
        // buscador y no le aparece ningún cliente.
        Route::get('/panel/buscar', [BusquedaController::class, 'index'])
            ->name('panel.buscar');

        // Campana del header (tarea 141, ADR 0025): los avisos del motor de
        // notificaciones. SIN permiso propio, mismo criterio que el perfil: el
        // sujeto es siempre la cuenta autenticada, nunca un id de la petición
        // — `abrir` busca el aviso ENTRE LOS DE ESA CUENTA (404 si es de otra)
        // y resuelve el destino contra el rol activo.
        Route::get('/panel/notificaciones', [NotificacionesController::class, 'index'])
            ->name('panel.notificaciones.index');

        Route::get('/panel/notificaciones/{notificacion}/abrir', [NotificacionesController::class, 'abrir'])
            // Hasta 18 dígitos: un id más largo no cabe en un bigint ni en el `int` del controlador y daría 500.
            ->where('notificacion', '[0-9]{1,18}')
            ->name('panel.notificaciones.abrir');

        Route::post('/panel/notificaciones/marcar-todas', [NotificacionesController::class, 'marcarTodas'])
            ->name('panel.notificaciones.marcar-todas');

        Route::post('/panel/notificaciones/limpiar', [NotificacionesController::class, 'limpiar'])
            ->name('panel.notificaciones.limpiar');

        // La matriz vive en su propia URL y no como pestaña del formulario:
        // son dos operaciones con permisos distintos (`editar` cambia el
        // nombre; `asignar_permiso` reparte poder) y mezclarlas en un submit
        // obligaría a exigir los dos para cualquiera de las dos.
        Route::get('/panel/roles/{rol}/permisos', [RolesController::class, 'editarPermisos'])
            ->name('panel.roles.permisos.edit');

        Route::put('/panel/roles/{rol}/permisos', [RolesController::class, 'actualizarPermisos'])
            ->name('panel.roles.permisos.update');

        // "Registro de la compañía": datos de empresa, contacto, facturación y sitio.
        Route::get('/panel/organizacion', [OrganizacionController::class, 'index'])
            ->name('panel.organizacion.index');

        // El logo se entrega por aquí y no por `public/storage`: ese enlace simbólico
        // no se versiona (.gitignore) ni lo crea ningún despliegue, y sin él la imagen
        // guardada daba 404 y el logo parecía no guardarse.
        Route::get('/panel/organizacion/logo', [OrganizacionController::class, 'logo'])
            ->name('panel.organizacion.logo');

        Route::post('/panel/organizacion/empresa', [OrganizacionController::class, 'actualizarEmpresa'])
            ->name('panel.organizacion.empresa.actualizar');

        // Pestaña «Sitio público»: WhatsApp, ciudad, dominio y fichas de tienda. Lo demás
        // que muestra el sitio se lee de las otras dos pestañas (DatosPublicosDeLaEmpresa).
        Route::post('/panel/organizacion/sitio', [OrganizacionController::class, 'actualizarSitio'])
            ->name('panel.organizacion.sitio.actualizar');

        // Tarea 78 (HU-55): configuración del sistema (llaves y tokens),
        // exclusiva del dueño — separada de "Organización" de arriba (datos
        // de la empresa). `{grupo}` restringido a los tres sectores del
        // catálogo (`config/configuracion.php`): fuera de esa lista, 404.
        Route::get('/panel/configuracion', [ConfiguracionController::class, 'index'])
            ->name('panel.configuracion.index');

        // Correo de prueba (solo con permiso de editar; 5 por minuto por cuenta).
        Route::post('/panel/configuracion/correo/prueba', [ConfiguracionController::class, 'probarCorreo'])
            ->middleware('throttle:5,1')
            ->name('panel.configuracion.correo.prueba');

        // Cuentas de revisión de las tiendas (ADR 0097).
        Route::post('/panel/configuracion/revision/interruptor', [ConfiguracionController::class, 'interruptorRevision'])
            ->name('panel.configuracion.revision.interruptor');
        Route::post('/panel/configuracion/revision', [ConfiguracionController::class, 'agregarRevision'])
            ->name('panel.configuracion.revision.agregar');
        Route::post('/panel/configuracion/revision/{id}/codigo', [ConfiguracionController::class, 'regenerarRevision'])
            ->whereNumber('id')
            ->name('panel.configuracion.revision.regenerar');
        Route::delete('/panel/configuracion/revision/{id}', [ConfiguracionController::class, 'quitarRevision'])
            ->whereNumber('id')
            ->name('panel.configuracion.revision.quitar');

        Route::post('/panel/configuracion/{grupo}', [ConfiguracionController::class, 'actualizar'])
            ->where('grupo', 'mapas|correo')
            ->name('panel.configuracion.actualizar');

        // «Quitar» de un solo campo (con confirmación): el controlador valida que la clave sea del grupo.
        Route::delete('/panel/configuracion/{grupo}/{clave}', [ConfiguracionController::class, 'eliminar'])
            ->where('grupo', 'mapas|correo')
            ->where('clave', '[a-z0-9_.]+')
            ->name('panel.configuracion.eliminar');

        // Solicitudes de servicio (ADR 0027): el administrador las consulta y, con
        // el permiso de cancelar, las cancela con motivo. El cliente las crea
        // desde la app; el panel no crea ni edita solicitudes.
        Route::get('/panel/solicitudes', [SolicitudesPanelController::class, 'index'])
            ->name('panel.solicitudes.index');

        Route::get('/panel/solicitudes/{solicitud}', [SolicitudesPanelController::class, 'show'])
            ->whereNumber('solicitud')
            ->name('panel.solicitudes.show');

        // El chat de las partes (ADR 0047, enmienda del 2026-12-09): solo con un reclamo o un ticket abierto
        // sobre ese servicio; cada lectura queda en la bitácora.
        Route::get('/panel/solicitudes/{solicitud}/chat', [SolicitudesPanelController::class, 'chat'])
            ->whereNumber('solicitud')
            ->name('panel.solicitudes.chat');

        Route::post('/panel/solicitudes/{solicitud}/cancelar', [SolicitudesPanelController::class, 'cancelar'])
            ->whereNumber('solicitud')
            ->name('panel.solicitudes.cancelar');

        // Inicio › Mapas (ADR 0080, reemplaza el mapa de la 0069): solicitudes y propiedades de todos los clientes.
        // Mismo permiso del listado de solicitudes; el JSON es del panel, no de `/api`.
        Route::get('/panel/inicio/mapa', [InicioMapaController::class, 'index'])
            ->name('panel.inicio.mapa.index');

        Route::get('/panel/inicio/mapa/datos', [InicioMapaController::class, 'datos'])
            ->name('panel.inicio.mapa.datos');

        // Calificaciones (ADR 0031 y 0039): la cola de moderación; ocultar con causa y
        // motivo o dejar visible. Ocultar no borra: deja de contar para el promedio.
        Route::post('/panel/solicitudes/{solicitud}/proveedores/{proveedor}/cerrar-negociacion', [IntervencionController::class, 'cerrar'])
            ->whereNumber(['solicitud', 'proveedor'])
            ->name('panel.solicitudes.cerrar-negociacion');

        Route::get('/panel/clientes', [ClientesController::class, 'index'])
            ->name('panel.clientes.index');

        // Alta a mano para quien llega a la oficina (mismo caso de uso que el registro de la app).
        Route::get('/panel/clientes/crear', [ClientesController::class, 'create'])
            ->name('panel.clientes.create');

        Route::post('/panel/clientes', [ClientesController::class, 'store'])
            ->name('panel.clientes.store');

        Route::get('/panel/clientes/{cliente}', [ClientesController::class, 'show'])
            ->whereNumber('cliente')
            ->name('panel.clientes.show');

        Route::post('/panel/clientes/{cliente}/aprobar', [ClientesController::class, 'aprobar'])
            ->whereNumber('cliente')
            ->name('panel.clientes.aprobar');

        Route::post('/panel/clientes/{cliente}/rechazar', [ClientesController::class, 'rechazar'])
            ->whereNumber('cliente')
            ->name('panel.clientes.rechazar');

        Route::post('/panel/clientes/{cliente}/suspender', [ClientesController::class, 'suspender'])
            ->whereNumber('cliente')
            ->name('panel.clientes.suspender');

        Route::post('/panel/clientes/{cliente}/espera', [ClientesController::class, 'espera'])
            ->whereNumber('cliente')
            ->name('panel.clientes.espera');

        Route::post('/panel/clientes/{cliente}/reactivar', [ClientesController::class, 'reactivar'])
            ->whereNumber('cliente')
            ->name('panel.clientes.reactivar');

        // La oficina carga o corrige el celular con el que el cliente entra a su app (ADR 0086, enmienda del 2026-12-16).
        Route::post('/panel/clientes/{cliente}/celular', [ClientesController::class, 'cambiarCelular'])
            ->whereNumber('cliente')
            ->name('panel.clientes.celular');

        // La oficina carga o corrige el correo con el que entra a su app: el acceso es solo con el código por correo (ADR 0089).
        Route::post('/panel/clientes/{cliente}/correo', [ClientesController::class, 'cambiarCorreo'])
            ->whereNumber('cliente')
            ->name('panel.clientes.correo');

        // Avisos que el sistema envió a clientes, proveedores y administradores
        // (`notificaciones.aviso.ver`). Solo lectura.
        Route::get('/panel/avisos', [AvisosController::class, 'index'])
            ->name('panel.avisos.index');

        // Cultivos que la app del cliente sugiere al describir un terreno: el administrador los mantiene
        // (`solicitudes.cultivo.ver` / `.gestionar`). Eliminar es borrado lógico.
        Route::get('/panel/cultivos', [CultivosController::class, 'index'])
            ->name('panel.cultivos.index');

        Route::get('/panel/cultivos/crear', [CultivosController::class, 'create'])
            ->name('panel.cultivos.create');

        Route::post('/panel/cultivos', [CultivosController::class, 'store'])
            ->name('panel.cultivos.store');

        Route::get('/panel/cultivos/{cultivo}/editar', [CultivosController::class, 'edit'])
            ->whereNumber('cultivo')
            ->name('panel.cultivos.edit');

        Route::put('/panel/cultivos/{cultivo}', [CultivosController::class, 'update'])
            ->whereNumber('cultivo')
            ->name('panel.cultivos.update');

        Route::post('/panel/cultivos/{cultivo}/activo', [CultivosController::class, 'alternarActivo'])
            ->whereNumber('cultivo')
            ->name('panel.cultivos.activo');

        Route::delete('/panel/cultivos/{cultivo}', [CultivosController::class, 'destroy'])
            ->whereNumber('cultivo')
            ->name('panel.cultivos.destroy');

        Route::get('/panel/calificaciones', [CalificacionesController::class, 'index'])
            ->name('panel.calificaciones.index');

        Route::post('/panel/calificaciones/{calificacion}/ocultar', [CalificacionesController::class, 'ocultar'])
            ->whereNumber('calificacion')
            ->name('panel.calificaciones.ocultar');

        Route::post('/panel/calificaciones/{calificacion}/restablecer', [CalificacionesController::class, 'restablecer'])
            ->whereNumber('calificacion')
            ->name('panel.calificaciones.restablecer');

        // Penalizaciones por rescisión y restricciones de cuenta (ADR 0058).
        Route::get('/panel/sanciones', [SancionesController::class, 'index'])
            ->name('panel.sanciones.index');

        Route::post('/panel/sanciones/penalizaciones/{penalizacion}', [SancionesController::class, 'resolverPenalizacion'])
            ->whereNumber('penalizacion')
            ->name('panel.sanciones.penalizaciones.resolver');

        Route::post('/panel/sanciones/restricciones/{restriccion}', [SancionesController::class, 'resolverRestriccion'])
            ->whereNumber('restriccion')
            ->name('panel.sanciones.restricciones.resolver');

        // Reclamos (ADR 0033 y 0039): la cola, la ficha con la conversación, la
        // mediación de soporte y la resolución con resultado, reembolso y motivo.
        Route::get('/panel/reclamos', [ReclamosController::class, 'index'])
            ->name('panel.reclamos.index');

        Route::get('/panel/reclamos/{reclamo}', [ReclamosController::class, 'show'])
            ->whereNumber('reclamo')
            ->name('panel.reclamos.show');

        Route::post('/panel/reclamos/{reclamo}/tomar', [ReclamosController::class, 'tomar'])
            ->whereNumber('reclamo')
            ->name('panel.reclamos.tomar');

        Route::post('/panel/reclamos/{reclamo}/mensajes', [ReclamosController::class, 'mensaje'])
            ->whereNumber('reclamo')
            ->name('panel.reclamos.mensaje');

        Route::post('/panel/reclamos/{reclamo}/resolver', [ReclamosController::class, 'resolver'])
            ->whereNumber('reclamo')
            ->name('panel.reclamos.resolver');

        // Reportes del chat (ADR 0047, puntos 15 a 17): la cola, la ficha con lo reportado, la foto y resolver.
        Route::get('/panel/reportes-chat', [ReportesDelChatController::class, 'index'])
            ->name('panel.reportes-chat.index');

        Route::get('/panel/reportes-chat/{reporte}', [ReportesDelChatController::class, 'show'])
            ->whereNumber('reporte')
            ->name('panel.reportes-chat.show');

        Route::get('/panel/reportes-chat/{reporte}/fotos/{mensaje}', [ReportesDelChatController::class, 'foto'])
            ->whereNumber(['reporte', 'mensaje'])
            ->name('panel.reportes-chat.foto');

        Route::post('/panel/reportes-chat/{reporte}/resolver', [ReportesDelChatController::class, 'resolver'])
            ->whereNumber('reporte')
            ->name('panel.reportes-chat.resolver');

        // Solicitudes de cambio de datos personales (ADR 0088, segundo paso): la cola, la ficha con el antes y el después,
        // aprobar (aplica los datos) y rechazar con motivo. Permisos `seguridad.solicitud_datos.*`, en el controlador.
        Route::get('/panel/solicitudes-datos', [SolicitudesCambioDatosController::class, 'index'])
            ->name('panel.solicitudes-datos.index');

        Route::get('/panel/solicitudes-datos/{solicitud}', [SolicitudesCambioDatosController::class, 'show'])
            ->whereNumber('solicitud')
            ->name('panel.solicitudes-datos.show');

        Route::post('/panel/solicitudes-datos/{solicitud}/aprobar', [SolicitudesCambioDatosController::class, 'aprobar'])
            ->whereNumber('solicitud')
            ->name('panel.solicitudes-datos.aprobar');

        Route::post('/panel/solicitudes-datos/{solicitud}/rechazar', [SolicitudesCambioDatosController::class, 'rechazar'])
            ->whereNumber('solicitud')
            ->name('panel.solicitudes-datos.rechazar');

        // Tickets de soporte (ADR 0057): la bandeja, la ficha con el hilo y las capturas, atender,
        // responder, cerrar y reabrir. Las capturas se sirven del disco privado, nunca por una URL pública.
        Route::get('/panel/soporte', [TicketsDeSoporteController::class, 'index'])
            ->name('panel.soporte.index');

        Route::get('/panel/soporte/adjuntos/{adjunto}/archivo', [TicketsDeSoporteController::class, 'archivo'])
            ->whereNumber('adjunto')
            ->name('panel.soporte.archivo');

        Route::get('/panel/soporte/{ticket}', [TicketsDeSoporteController::class, 'show'])
            ->whereNumber('ticket')
            ->name('panel.soporte.show');

        Route::post('/panel/soporte/{ticket}/tomar', [TicketsDeSoporteController::class, 'tomar'])
            ->whereNumber('ticket')
            ->name('panel.soporte.tomar');

        Route::post('/panel/soporte/{ticket}/mensajes', [TicketsDeSoporteController::class, 'mensaje'])
            ->whereNumber('ticket')
            ->name('panel.soporte.mensaje');

        Route::post('/panel/soporte/{ticket}/cerrar', [TicketsDeSoporteController::class, 'cerrar'])
            ->whereNumber('ticket')
            ->name('panel.soporte.cerrar');

        Route::post('/panel/soporte/{ticket}/reabrir', [TicketsDeSoporteController::class, 'reabrir'])
            ->whereNumber('ticket')
            ->name('panel.soporte.reabrir');

        // Métricas del mercado (especificación §14): solicitudes, asignación, aceptación,
        // calificación, reclamos, tiempos e ingreso. Solo lectura.
        Route::get('/panel/metricas', [MetricasController::class, 'index'])
            ->name('panel.metricas.index');

        // Marketplace (ADR 0028, 0029, 0032): cola de aprobación de proveedores,
        // operadores, drones y documentos. Los permisos son de grano
        // fino por entidad y por acción (`proveedores.proveedor.ver`/`.aprobar`/
        // `.suspender`/`.dar_baja`, y sus pares de operador y
        // `flota.dron.*`), verificados DENTRO de cada controlador contra el ROL
        // ACTIVO. La ficha de cada uno ofrece las acciones que el rol puede hacer.
        Route::get('/panel/proveedores', [ProveedoresController::class, 'index'])
            ->name('panel.proveedores.index');

        // Alta a mano de proveedores, operadores y drones (pendientes de aprobación, como el registro de la app).
        Route::get('/panel/proveedores/crear', [ProveedoresController::class, 'create'])
            ->name('panel.proveedores.create');

        Route::post('/panel/proveedores', [ProveedoresController::class, 'store'])
            ->name('panel.proveedores.store');

        Route::get('/panel/proveedores/{proveedor}', [ProveedoresController::class, 'show'])
            ->whereNumber('proveedor')
            ->name('panel.proveedores.show');

        Route::post('/panel/proveedores/{proveedor}/celular', [ProveedoresController::class, 'cambiarCelular'])
            ->whereNumber('proveedor')
            ->name('panel.proveedores.celular');

        // La oficina carga o corrige el correo con el que entra a su app: el acceso es solo con el código por correo (ADR 0089).
        Route::post('/panel/proveedores/{proveedor}/correo', [ProveedoresController::class, 'cambiarCorreo'])
            ->whereNumber('proveedor')
            ->name('panel.proveedores.correo');

        Route::post('/panel/proveedores/{id}/espera', [AprobacionController::class, 'esperaProveedor'])
            ->whereNumber('id')
            ->name('panel.proveedores.espera');

        Route::post('/panel/proveedores/{id}/resolver', [AprobacionController::class, 'proveedor'])
            ->whereNumber('id')
            ->name('panel.proveedores.resolver');

        Route::get('/panel/operadores', [OperadoresPanelController::class, 'index'])
            ->name('panel.operadores.index');

        Route::get('/panel/operadores/crear', [OperadoresPanelController::class, 'create'])
            ->name('panel.operadores.create');

        Route::post('/panel/operadores', [OperadoresPanelController::class, 'store'])
            ->name('panel.operadores.store');

        Route::get('/panel/operadores/{operador}', [OperadoresPanelController::class, 'show'])
            ->whereNumber('operador')
            ->name('panel.operadores.show');

        Route::post('/panel/operadores/{operador}/celular', [OperadoresPanelController::class, 'cambiarCelular'])
            ->whereNumber('operador')
            ->name('panel.operadores.celular');

        // La oficina carga o corrige el correo con el que entra a su app: el acceso es solo con el código por correo (ADR 0089).
        Route::post('/panel/operadores/{operador}/correo', [OperadoresPanelController::class, 'cambiarCorreo'])
            ->whereNumber('operador')
            ->name('panel.operadores.correo');

        Route::post('/panel/operadores/{id}/espera', [AprobacionController::class, 'esperaOperador'])
            ->whereNumber('id')
            ->name('panel.operadores.espera');

        Route::post('/panel/operadores/{id}/resolver', [AprobacionController::class, 'operador'])
            ->whereNumber('id')
            ->name('panel.operadores.resolver');

        Route::get('/panel/drones-flota', [DronesFlotaController::class, 'index'])
            ->name('panel.drones-flota.index');

        Route::get('/panel/drones-flota/fotos/{foto}/archivo', [DronesFlotaController::class, 'foto'])
            ->whereNumber('foto')
            ->name('panel.drones-flota.foto');

        Route::post('/panel/drones-flota/fotos/{foto}/revisar', [DronesFlotaController::class, 'revisarFoto'])
            ->whereNumber('foto')
            ->name('panel.drones-flota.foto-revisar');

        Route::get('/panel/drones-flota/crear', [DronesFlotaController::class, 'create'])
            ->name('panel.drones-flota.create');

        Route::post('/panel/drones-flota', [DronesFlotaController::class, 'store'])
            ->name('panel.drones-flota.store');

        Route::get('/panel/drones-flota/{dron}', [DronesFlotaController::class, 'show'])
            ->whereNumber('dron')
            ->name('panel.drones-flota.show');

        Route::post('/panel/drones-flota/{dron}/resolver', [DronesFlotaController::class, 'resolver'])
            ->whereNumber('dron')
            ->name('panel.drones-flota.resolver');

        Route::get('/panel/documentos', [DocumentosPanelController::class, 'index'])
            ->name('panel.documentos.index');

        Route::get('/panel/documentos/{documento}/archivo', [DocumentosPanelController::class, 'archivo'])
            ->whereNumber('documento')
            ->name('panel.documentos.archivo');

        Route::get('/panel/documentos/{documento}/descargar', [DocumentosPanelController::class, 'descargar'])
            ->whereNumber('documento')
            ->middleware('throttle:30,1')
            ->name('panel.documentos.descargar');

        Route::delete('/panel/documentos/{documento}', [DocumentosPanelController::class, 'destroy'])
            ->whereNumber('documento')
            ->name('panel.documentos.destroy');

        Route::post('/panel/documentos/subir', [DocumentosPanelController::class, 'subir'])
            ->middleware('throttle:120,1')
            ->name('panel.documentos.subir');

        Route::post('/panel/documentos/{documento}/revisar', [DocumentosPanelController::class, 'revisar'])
            ->whereNumber('documento')
            ->name('panel.documentos.revisar');
    });
});
