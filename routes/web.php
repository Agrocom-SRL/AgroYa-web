<?php

use App\Dominios\Compartido\Infraestructura\Http\Controllers\Web\RedireccionDeRutaMovida;
use App\Dominios\Legal\Infraestructura\Http\Controllers\Web\DocumentoPublicoController;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\CambiarContrasenaController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\PreferenciasController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\RecuperarContrasenaController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\RestablecerContrasenaController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\RolActivoController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web\SesionController;
use App\Dominios\Soporte\Infraestructura\Http\Controllers\Web\FormularioDeSoporteController;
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
// Leen la versión vigente de sus documentos del módulo `Legal` (ADR 0099 punto 7).
Route::get('/soporte', [DocumentoPublicoController::class, 'soporte'])->name('sitio.soporte');
// Formulario público de soporte (ADR 0112): los límites por IP y por contacto los aplica el controlador.
Route::post('/soporte', [FormularioDeSoporteController::class, 'store'])->name('sitio.soporte.enviar');
Route::get('/eliminar-cuenta', [DocumentoPublicoController::class, 'eliminarCuenta'])->name('sitio.eliminar-cuenta');

// Entrada del panel: solo cuentas de tipo `panel` (ADR 0046). Las cuentas de
// app ingresan por `POST /api/auth/token`, desde su app; el portal web del
// cliente se retiró.
Route::get('/login', function () {
    return view('seguridad::pages.login');
})->name('login.form');

Route::post('/login', [SesionController::class, 'store'])->name('login');

// Documentos legales públicos (ADR 0099 punto 7, `docs/politicas/legal.md`): sin sesión, porque los enlazan las
// fichas de las tiendas y las apps. Quien ya inició sesión también puede abrirlos. Versión, vigencia y texto salen
// de la versión vigente (= la última publicada) del módulo `Legal` (`leg_documentos`/`leg_versiones`).
Route::get('/terminos', [DocumentoPublicoController::class, 'mostrar'])->defaults('documento', 'terminos')->name('legal.terminos');
Route::get('/privacidad', [DocumentoPublicoController::class, 'mostrar'])->defaults('documento', 'privacidad')->name('legal.privacidad');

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

// Reorganización del panel, fase 1 (`docs/diseno/reorganizacion-panel.md` §3.2): las URL viejas de `GET` de las cuentas y
// de la cola de documentos responden 301 a las nuevas, con el mismo resto del camino y la misma query string, durante al
// menos un release. Van antes de la autenticación: la URL nueva vuelve a pedirla.
foreach ([
    '/panel/clientes' => '/panel/cuentas/clientes',
    '/panel/proveedores' => '/panel/cuentas/proveedores',
    '/panel/operadores' => '/panel/cuentas/operadores',
    '/panel/drones-flota' => '/panel/cuentas/drones',
    '/panel/documentos' => '/panel/verificacion/documentos',
    '/panel/solicitudes-datos' => '/panel/verificacion/cambios-de-datos',
] as $viejo => $nuevo) {
    Route::get($viejo.'/{resto?}', RedireccionDeRutaMovida::class)
        ->where('resto', '.*')
        ->defaults('destino', $nuevo)
        ->name('redireccion.'.trim(str_replace(['/panel/', '-'], ['', '_'], $viejo), '/'));
}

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
        // Resto de las rutas del panel: cada módulo declara las suyas en su `Infraestructura/Http/rutas-panel.php`.
        // Dentro de cada archivo, las rutas fijas van antes que las de comodín.
        require app_path('Dominios/Seguridad/Infraestructura/Http/rutas-panel.php');
        require app_path('Dominios/Notificaciones/Infraestructura/Http/rutas-panel.php');
        require app_path('Dominios/Solicitudes/Infraestructura/Http/rutas-panel.php');
        require app_path('Dominios/Negociacion/Infraestructura/Http/rutas-panel.php');
        require app_path('Dominios/Calificaciones/Infraestructura/Http/rutas-panel.php');
        require app_path('Dominios/Indicadores/Infraestructura/Http/rutas-panel.php');
        require app_path('Dominios/Reclamos/Infraestructura/Http/rutas-panel.php');
        require app_path('Dominios/Soporte/Infraestructura/Http/rutas-panel.php');
        require app_path('Dominios/Metricas/Infraestructura/Http/rutas-panel.php');
        require app_path('Dominios/Proveedores/Infraestructura/Http/rutas-panel.php');
        require app_path('Dominios/Flota/Infraestructura/Http/rutas-panel.php');
        require app_path('Dominios/Verificacion/Infraestructura/Http/rutas-panel.php');
        require app_path('Dominios/Legal/Infraestructura/Http/rutas-panel.php');
    });
});
