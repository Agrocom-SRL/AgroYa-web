<?php

use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\BitacoraController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\BusquedaController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\ConfiguracionController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\DashboardController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\OrganizacionController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\PerfilController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\RolesController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\SolicitudesCambioDatosController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\UsuariosController;
use Illuminate\Support\Facades\Route;

/*
| Rutas del panel del módulo Seguridad: las carga `routes/web.php` dentro del grupo
| `auth:interno` + `contrasena.cambiada`, `rol.activo`, `origen.navegacion`.
*/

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
    ->where('grupo', 'mapas|correo|apps')
    ->name('panel.configuracion.actualizar');

// «Quitar» de un solo campo (con confirmación): el controlador valida que la clave sea del grupo.
Route::delete('/panel/configuracion/{grupo}/{clave}', [ConfiguracionController::class, 'eliminar'])
    ->where('grupo', 'mapas|correo|apps')
    ->where('clave', '[a-z0-9_.]+')
    ->name('panel.configuracion.eliminar');

// Solicitudes de cambio de datos personales (ADR 0088, segundo paso): la cola, la ficha con el antes y el después,
// aprobar (aplica los datos) y rechazar con motivo. Permisos `seguridad.solicitud_datos.*`, en el controlador.
Route::get('/panel/verificacion/cambios-de-datos', [SolicitudesCambioDatosController::class, 'index'])
    ->name('panel.verificacion.cambios-de-datos.index');

Route::get('/panel/verificacion/cambios-de-datos/{solicitud}', [SolicitudesCambioDatosController::class, 'show'])
    ->whereNumber('solicitud')
    ->name('panel.verificacion.cambios-de-datos.show');

Route::post('/panel/verificacion/cambios-de-datos/{solicitud}/aprobar', [SolicitudesCambioDatosController::class, 'aprobar'])
    ->whereNumber('solicitud')
    ->name('panel.verificacion.cambios-de-datos.aprobar');

Route::post('/panel/verificacion/cambios-de-datos/{solicitud}/rechazar', [SolicitudesCambioDatosController::class, 'rechazar'])
    ->whereNumber('solicitud')
    ->name('panel.verificacion.cambios-de-datos.rechazar');
