<?php

use App\Dominios\Calificaciones\Infraestructura\Http\Controllers\Api\CalificacionesDelClienteController;
use App\Dominios\Calificaciones\Infraestructura\Http\Controllers\Api\CalificacionesDelProveedorController;
use App\Dominios\Calificaciones\Infraestructura\Http\Controllers\Api\PenalizacionesController;
use App\Dominios\Compartido\Infraestructura\Http\Controllers\Api\LimitesDeMediosController;
use App\Dominios\Compartido\Infraestructura\Http\Controllers\Api\VersionDeLasAppsController;
use App\Dominios\Flota\Infraestructura\Http\Controllers\Api\DronesController;
use App\Dominios\Flota\Infraestructura\Http\Controllers\Api\EquiposController;
use App\Dominios\Flota\Infraestructura\Http\Controllers\Api\FotosDeDronController;
use App\Dominios\Legal\Infraestructura\Http\Controllers\Api\DocumentosLegalesController;
use App\Dominios\Negociacion\Infraestructura\Http\Controllers\Api\AvisosDeSolicitudController;
use App\Dominios\Negociacion\Infraestructura\Http\Controllers\Api\CanalesEnVivoController;
use App\Dominios\Negociacion\Infraestructura\Http\Controllers\Api\MensajesController;
use App\Dominios\Negociacion\Infraestructura\Http\Controllers\Api\MercadoController;
use App\Dominios\Negociacion\Infraestructura\Http\Controllers\Api\ModeracionDelChatController;
use App\Dominios\Negociacion\Infraestructura\Http\Controllers\Api\OfertasController;
use App\Dominios\Negociacion\Infraestructura\Http\Controllers\Api\PreferenciasController;
use App\Dominios\Negociacion\Infraestructura\Http\Controllers\Api\ProveedorController;
use App\Dominios\Notificaciones\Infraestructura\Http\Controllers\Api\DispositivosPushController;
use App\Dominios\Notificaciones\Infraestructura\Http\Controllers\Api\NotificacionesController;
use App\Dominios\Notificaciones\Infraestructura\Http\Controllers\Api\PreferenciasDeAvisosController;
use App\Dominios\Proveedores\Infraestructura\Http\Controllers\Api\MiProveedorController;
use App\Dominios\Proveedores\Infraestructura\Http\Controllers\Api\OperadoresController;
use App\Dominios\Proveedores\Infraestructura\Http\Controllers\Api\RegistroProveedorPorCelularController;
use App\Dominios\Reclamos\Infraestructura\Http\Controllers\Api\ReclamosController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\AceptacionesDeCuentaController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\ContactoDeRecuperacionController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\ContactosDeReferenciaController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\DatosPersonalesController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\DispositivoController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\EliminacionDeCuentaController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\FotoDePerfilController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\LegalController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\MisDatosController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\PreferenciasDeAppController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\SesionCampoController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\SesionPorCelularController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\VerificacionDeCelularController;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api\AvancesDelTrabajoController;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api\BajaMasivaDeTrabajosController;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api\CatalogosController;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api\ClientesController;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api\RegistroClientePorCelularController;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api\ServiciosDelProveedorController;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api\SolicitudesController;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api\TerrenosController;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api\TrabajoController;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api\VerificacionDeIdentidadController;
use App\Dominios\Soporte\Infraestructura\Http\Controllers\Api\TicketsController as TicketsDeSoporteController;
use App\Dominios\Verificacion\Infraestructura\Http\Controllers\Api\DocumentosController;
use App\Dominios\Verificacion\Infraestructura\Http\Controllers\Api\VerificacionController;
use App\Dominios\Verificacion\Infraestructura\Http\Controllers\Api\VistaDeDocumentoController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API — apps de campo (agroya)
|--------------------------------------------------------------------------
|
| Este archivo sirve exclusivamente a las apps de campo (ADR 0008): nunca
| comparte middleware ni guards con routes/web.php. Los paths siguen la
| espec §8 ("Endpoints principales").
|
| Autenticación por token de dispositivo (HU-03): `auth:sanctum` con el
| guard declarado en config/auth.php sobre el provider `usuarios_internos`, y
| `sanctum.guard` vacío (config/sanctum.php) para que la sesión del panel
| NUNCA autentique acá — que es lo que el ADR 0008 exige y lo que el default
| del paquete (`['web']`) haría si no se lo apagara.
|
*/

// Verificar el correo con un código de un solo uso antes de crear la cuenta o entrar (ADR 0089; la ruta conserva su nombre):
// sin token. El inicio lleva el límite `verificacion-celular-inicio` (por IP y por correo) y la confirmación `verificacion-celular-confirmar` (por IP).
Route::post('/verificacion-celular/iniciar', [VerificacionDeCelularController::class, 'iniciar'])
    ->middleware('throttle:verificacion-celular-inicio')
    ->name('api.verificacion-celular.iniciar');
Route::post('/verificacion-celular/confirmar', [VerificacionDeCelularController::class, 'confirmar'])
    ->middleware('throttle:verificacion-celular-confirmar')
    ->name('api.verificacion-celular.confirmar');

// Entrar a una cuenta existente con el celular verificado, sin usuario ni contraseña (ADR 0086, etapa 2). Sin cuenta
// responde `404 sin_cuenta` y no gasta el token, para que la app siga al registro con el mismo. Límite `sesion-por-celular`.
Route::post('/sesion/por-celular', [SesionPorCelularController::class, 'store'])
    ->middleware('throttle:sesion-por-celular')
    ->name('api.sesion.por-celular');

// Marketplace (ADR 0036): registro público de clientes y proveedores, solo por celular verificado desde la etapa 3 del
// ADR 0086 (el registro con usuario y contraseña se retiró). Límite `registro-publico` (SeguridadServiceProvider).
// Registro del cliente por celular verificado, sin usuario ni contraseña (ADR 0086): mismo límite por IP; el 409 no
// necesita `sondeo.cuentas` porque el teléfono ya lo probó la persona con el código de un solo uso.
Route::post('/clientes/registro-por-celular', [RegistroClientePorCelularController::class, 'store'])
    ->middleware('throttle:registro-publico')
    ->name('api.clientes.registro-por-celular');

// Registro del proveedor por celular verificado, sin usuario ni contraseña (ADR 0086): mismo criterio que el del cliente.
Route::post('/proveedores/registro-por-celular', [RegistroProveedorPorCelularController::class, 'store'])
    ->middleware('throttle:registro-publico')
    ->name('api.proveedores.registro-por-celular');

// Versiones vigentes de los términos y la privacidad, con sus páginas (ADR 0046, punto 31): la app las muestra en el
// registro y envía las que la persona aceptó. Solo lectura y sin token.
// Versión mínima y recomendada de las apps (ADR 0099, paso 1). Pública; exenta de la compuerta 426.
Route::get('/apps/version', [VersionDeLasAppsController::class, 'version'])
    ->middleware('throttle:60,1')
    ->name('api.apps.version');

Route::get('/legal/vigentes', [LegalController::class, 'vigentes'])
    ->middleware('throttle:60,1')
    ->name('api.legal.vigentes');

// Documentos legales y de ayuda versionados (ADR 0099 punto 7): la web pública y las apps leen su versión vigente.
// Solo lectura y sin token.
Route::get('/legal/documentos', [DocumentosLegalesController::class, 'index'])
    ->middleware('throttle:60,1')
    ->name('api.legal.documentos.index');

Route::get('/legal/documentos/{clave}', [DocumentosLegalesController::class, 'show'])
    ->middleware('throttle:60,1')
    ->name('api.legal.documentos.show');

// Catálogo oficial de departamentos y provincias de Bolivia (ADR 0045): solo
// lectura y sin token, lo usan las dos apps para ubicar un terreno.
Route::get('/catalogos/ubicaciones', [CatalogosController::class, 'ubicaciones'])
    ->middleware('throttle:60,1')
    ->name('api.catalogos.ubicaciones');

// Catálogos de la solicitud (HU-79 y `negociacion-contrato.md` §3.10): productos por tipo de
// insumo y parámetros de la urgencia. Solo lectura y sin token, como las ubicaciones.
Route::get('/catalogos/productos', [CatalogosController::class, 'productos'])
    ->middleware('throttle:60,1')
    ->name('api.catalogos.productos');
Route::get('/catalogos/urgencia', [CatalogosController::class, 'urgencia'])
    ->middleware('throttle:60,1')
    ->name('api.catalogos.urgencia');

// Cultivos que el administrador mantiene en el panel: la app del cliente los ofrece como
// sugerencias (el cultivo del terreno sigue siendo texto libre). Solo lectura y sin token.
Route::get('/catalogos/cultivos', [CatalogosController::class, 'cultivos'])
    ->middleware('throttle:60,1')
    ->name('api.catalogos.cultivos');

// Foto del estado de un terreno: la URL es firmada y de corta vida (la entregan el terreno del
// cliente dueño y el detalle de la solicitud abierta), así que la imagen carga sin token.
Route::get('/terrenos/fotos/{foto}/archivo', [TerrenosController::class, 'archivoDeFoto'])
    ->middleware(['signed:relative', 'throttle:120,1'])
    ->whereNumber('foto')
    ->name('api.terrenos.fotos.archivo');

// Foto del avance de un trabajo (ADR 0104): URL firmada y de corta vida que solo entrega el listado a las dos partes.
Route::get('/solicitudes/avances/{avance}/archivo', [AvancesDelTrabajoController::class, 'archivo'])
    ->middleware(['signed:relative', 'throttle:120,1'])
    ->whereNumber('avance')
    ->name('api.solicitudes.avances.archivo');

// Foto de perfil de una cuenta: URL firmada y de corta vida que solo emite el servidor
// (la propia sesión y la tarjeta del proveedor que ve el cliente), así que carga sin token.
Route::get('/personas/{usuario}/foto', [FotoDePerfilController::class, 'archivo'])
    ->middleware(['signed:relative', 'throttle:120,1'])
    ->whereNumber('usuario')
    ->name('api.personas.foto');

// Vista previa de un documento de identidad para su dueño (ADR 0073): URL firmada y de corta vida que solo emite el
// resumen de versiones; entrega la miniatura o el tamaño medio, nunca el original.
Route::get('/documentos/{documento}/vista', VistaDeDocumentoController::class)
    ->middleware(['signed:relative', 'throttle:120,1'])
    ->whereNumber('documento')
    ->name('api.documentos.vista');

// Una cuenta con la eliminación pedida solo ve su estado, la cancela y cierra sesión (`cuenta.sin-eliminacion`, ADR 0047).
// Una cuenta creada por la oficina no publica ni sube contenido hasta su aceptación única (`legal.aceptado`, ADR 0108).
Route::middleware(['auth:sanctum', 'cuenta.sin-eliminacion', 'legal.aceptado'])->group(function () {
    Route::get('/auth/sesion', [SesionCampoController::class, 'show'])->name('api.auth.sesion');

    // Cuántos archivos multimedia admite cada entidad (config/medios.php): las apps avisan antes de subir.
    Route::get('/medios/limites', [LimitesDeMediosController::class, 'index'])->name('api.medios.limites');

    // Renueva el token de ESTE dispositivo antes de que caduque (sesión por biometría: el desbloqueo es local, ADR 0046, punto 32).
    Route::post('/auth/renovar', [SesionCampoController::class, 'renovar'])->middleware('throttle:10,1')->name('api.auth.renovar');

    // Cierra la sesión de ESTE dispositivo (el del token que firma el
    // request). Revocar el de otro es cosa del panel, con permiso propio.
    Route::delete('/auth/token', [SesionCampoController::class, 'destroy'])->name('api.auth.token.revocar');

    // Correo desde el perfil (ADR 0087, paso 4, y 0089): código del servidor. El celular ya no se verifica.
    Route::post('/cuenta/correo/verificacion', [ContactoDeRecuperacionController::class, 'pedirCodigoDeCorreo'])->middleware('throttle:contacto-de-recuperacion')->name('api.cuenta.correo.verificacion');
    Route::post('/cuenta/correo/verificacion/confirmar', [ContactoDeRecuperacionController::class, 'confirmarCorreo'])->middleware('throttle:10,1')->name('api.cuenta.correo.verificacion.confirmar');

    // Re-aceptación de los términos y la privacidad cuando cambia su versión (ADR 0077); la sesión trae `legal_pendiente`.
    Route::post('/cuenta/aceptaciones', [AceptacionesDeCuentaController::class, 'store'])->middleware('throttle:10,1')->name('api.cuenta.aceptaciones');

    // «Mis datos»: lectura y edición parcial de los datos propios de la cuenta (valen sin aprobar).
    // Contactos de referencia propios, en las dos apps (ADR 0109).
    Route::get('/cuenta/contactos', [ContactosDeReferenciaController::class, 'index'])->name('api.cuenta.contactos.index');
    Route::post('/cuenta/contactos', [ContactosDeReferenciaController::class, 'store'])->middleware('throttle:20,1')->name('api.cuenta.contactos.store');
    Route::put('/cuenta/contactos/{id}', [ContactosDeReferenciaController::class, 'update'])->middleware('throttle:20,1')->whereNumber('id')->name('api.cuenta.contactos.update');
    Route::delete('/cuenta/contactos/{id}', [ContactosDeReferenciaController::class, 'destroy'])->whereNumber('id')->name('api.cuenta.contactos.destroy');
    Route::get('/cuenta/mis-datos', [MisDatosController::class, 'show'])->name('api.cuenta.mis-datos');
    Route::patch('/cuenta/mis-datos', [MisDatosController::class, 'update'])->middleware('throttle:10,1')->name('api.cuenta.mis-datos.editar');

    // Datos personales (ADR 0088): una edición única y, después, solicitudes de cambio que aprueba un administrador. No exige la
    // cuenta aprobada: la revisión solo bloquea publicar u operar.
    Route::get('/cuenta/datos', [DatosPersonalesController::class, 'show'])->name('api.cuenta.datos');
    Route::put('/cuenta/datos', [DatosPersonalesController::class, 'update'])->middleware('throttle:10,1')->name('api.cuenta.datos.editar');
    Route::post('/cuenta/datos/solicitudes', [DatosPersonalesController::class, 'store'])->middleware('throttle:5,1')->name('api.cuenta.datos.solicitudes');

    // Eliminar mi cuenta (ADR 0047): estado e impedimentos, código por el canal elegido, solicitud con el código y cancelación en la gracia.
    Route::get('/cuenta/eliminacion', [EliminacionDeCuentaController::class, 'estado'])->name('api.cuenta.eliminacion.estado');
    Route::post('/cuenta/eliminacion/codigo', [EliminacionDeCuentaController::class, 'codigo'])->name('api.cuenta.eliminacion.codigo');
    Route::post('/cuenta/eliminacion', [EliminacionDeCuentaController::class, 'store'])->middleware('throttle:5,1')->name('api.cuenta.eliminacion.solicitar');
    Route::post('/cuenta/eliminacion/cancelar', [EliminacionDeCuentaController::class, 'cancelar'])->name('api.cuenta.eliminacion.cancelar');

    // «Dar de baja todos mis trabajos» (ADR 0047 y 0099 §D): vista previa y ejecución, todo o nada.
    Route::get('/cuenta/trabajos-en-curso/baja', [BajaMasivaDeTrabajosController::class, 'vistaPrevia'])->name('api.cuenta.trabajos_en_curso.baja.vista_previa');
    Route::post('/cuenta/trabajos-en-curso/baja', [BajaMasivaDeTrabajosController::class, 'ejecutar'])->middleware('throttle:5,1')->name('api.cuenta.trabajos_en_curso.baja.ejecutar');

    // Foto de perfil de la propia cuenta (cliente, proveedor o operador).
    Route::put('/perfil/foto', [FotoDePerfilController::class, 'update'])->name('api.perfil.foto.update');
    Route::delete('/perfil/foto', [FotoDePerfilController::class, 'destroy'])->name('api.perfil.foto.destroy');

    // Tema e idioma de la app, guardados en el servidor (ADR 0099 §C).
    Route::get('/preferencias/app', [PreferenciasDeAppController::class, 'show'])->name('api.preferencias.app.show');
    Route::put('/preferencias/app', [PreferenciasDeAppController::class, 'update'])->middleware('throttle:30,1')->name('api.preferencias.app.update');

    // Dispositivos del propio operario. El scoping vive en los casos de uso
    // (consultan desde la relación del usuario del token, nunca desde la
    // tabla global): un id ajeno devuelve 404, igual que en el portal del
    // cliente (invariante 5 de CLAUDE.md).
    Route::get('/dispositivos', [DispositivoController::class, 'index'])->name('api.dispositivos.index');
    // Token de push del aparato (`negociacion-contrato.md` §7): se registra al iniciar sesión y se retira al cerrarla.
    Route::post('/dispositivos', [DispositivosPushController::class, 'store'])->name('api.dispositivos.push.store');
    Route::delete('/dispositivos/{token}', [DispositivosPushController::class, 'destroy'])
        ->where('token', '.+')
        ->name('api.dispositivos.push.destroy');
    Route::get('/dispositivos/{id}', [DispositivoController::class, 'show'])
        ->whereNumber('id')
        ->name('api.dispositivos.show');

    // Marketplace (ADR 0036): el proveedor gestiona lo SUYO. El permiso del rol
    // del token es la puerta; el alcance (solo sus registros, un id ajeno es
    // 404) lo hacen los casos de uso.
    Route::get('/proveedores/mi', [MiProveedorController::class, 'show'])->name('api.proveedores.mi');
    // Los servicios adjudicados a la cuenta (titular o operador del equipo), con su terreno y el contacto del cliente (ADR 0052).
    Route::get('/proveedores/mi/servicios', [ServiciosDelProveedorController::class, 'index'])->name('api.proveedores.mi.servicios');
    Route::get('/proveedores/mi/servicios/{id}', [ServiciosDelProveedorController::class, 'show'])->whereNumber('id')->name('api.proveedores.mi.servicios.show');
    Route::put('/proveedores/mi/disponibilidad', [MiProveedorController::class, 'cambiarDisponibilidad'])->name('api.proveedores.mi.disponibilidad');
    Route::post('/proveedores/mi/reenviar', [MiProveedorController::class, 'reenviar'])->name('api.proveedores.mi.reenviar');

    Route::get('/proveedores/operadores', [OperadoresController::class, 'index'])->name('api.proveedores.operadores.index');
    // Ruta retirada (ADR 0101, decisión del dueño del 2026-12-21): el operador es siempre la unidad, ya no nacen
    // empresas con varios operadores por aquí. Sigue registrada para responder 410 `ruta_retirada` a una app vieja.
    Route::post('/proveedores/operadores', [OperadoresController::class, 'store'])->name('api.proveedores.operadores.store');
    Route::put('/proveedores/operadores/{id}/disponibilidad', [OperadoresController::class, 'cambiarDisponibilidad'])
        ->whereNumber('id')
        ->name('api.proveedores.operadores.disponibilidad');
    Route::post('/proveedores/operadores/{id}/reenviar', [OperadoresController::class, 'reenviar'])
        ->whereNumber('id')
        ->name('api.proveedores.operadores.reenviar');

    // Adaptadores obsoletos (ADR 0100, puntos E.2/E.3 y fase F-D): delegan en los casos de uso de
    // `Verificacion` sin cambiar su forma de respuesta; `ruta.obsoleta` agrega `Deprecation`/`Link` hacia
    // `/api/verificacion`. Se retiran junto con `POST /api/proveedores/mi/reenviar` cuando la versión mínima
    // de la app deje de admitir la versión instalada que todavía las llama (punto 18, fase F-F).
    Route::get('/proveedores/documentos', [DocumentosController::class, 'index'])->middleware('ruta.obsoleta:/api/verificacion')->name('api.proveedores.documentos.index');
    Route::post('/proveedores/documentos', [DocumentosController::class, 'store'])->middleware('ruta.obsoleta:/api/verificacion/documentos')->name('api.proveedores.documentos.store');
    // Versiones por requisito (ADR 0073): la vigente, el reemplazo pendiente y las acciones que el servidor permite.
    Route::get('/proveedores/documentos/resumen', [DocumentosController::class, 'resumen'])->middleware('ruta.obsoleta:/api/verificacion')->name('api.proveedores.documentos.resumen');
    Route::delete('/proveedores/documentos/{id}', [DocumentosController::class, 'anular'])->whereNumber('id')->middleware('ruta.obsoleta:/api/verificacion/documentos/{id}')->name('api.proveedores.documentos.anular');

    Route::get('/proveedores/drones', [DronesController::class, 'index'])->name('api.proveedores.drones.index');
    Route::post('/proveedores/drones', [DronesController::class, 'store'])->name('api.proveedores.drones.store');
    Route::put('/proveedores/drones/{id}', [DronesController::class, 'update'])
        ->whereNumber('id')
        ->name('api.proveedores.drones.update');
    // El dron con el que oferta por defecto (ADR 0105).
    Route::put('/proveedores/drones/{id}/principal', [DronesController::class, 'principal'])
        ->whereNumber('id')
        ->name('api.proveedores.drones.principal');
    Route::post('/proveedores/drones/{id}/reenviar', [DronesController::class, 'reenviar'])
        ->whereNumber('id')
        ->name('api.proveedores.drones.reenviar');

    Route::post('/proveedores/drones/{id}/fotos', [FotosDeDronController::class, 'store'])
        ->whereNumber('id')
        ->name('api.proveedores.drones.fotos.store');
    Route::get('/proveedores/drones/{id}/fotos', [FotosDeDronController::class, 'index'])
        ->whereNumber('id')
        ->name('api.proveedores.drones.fotos.index');
    Route::delete('/proveedores/drones/{id}/fotos/{foto}', [FotosDeDronController::class, 'destroy'])
        ->whereNumber(['id', 'foto'])
        ->name('api.proveedores.drones.fotos.destroy');
    Route::get('/drones/fotos/{foto}/archivo', [FotosDeDronController::class, 'archivo'])
        ->whereNumber('foto')
        ->name('api.drones.fotos.archivo');

    Route::get('/proveedores/equipos', [EquiposController::class, 'index'])->name('api.proveedores.equipos.index');
    Route::post('/proveedores/equipos', [EquiposController::class, 'store'])->name('api.proveedores.equipos.store');
    Route::put('/proveedores/equipos/{id}', [EquiposController::class, 'update'])
        ->whereNumber('id')
        ->name('api.proveedores.equipos.update');

    // Negociación oferta-demanda (`negociacion-contrato.md`): el operador ve el mapa de solicitudes
    // abiertas, ofrece su precio por hectárea y negocia por rondas con el cliente, que elige. Requieren
    // red (no pasan por el outbox). El permiso del rol del token es la puerta; el alcance (solo lo
    // propio, un id ajeno es 404) lo hacen los casos de uso.
    Route::get('/solicitudes-abiertas', [MercadoController::class, 'index'])->name('api.solicitudes-abiertas.index');
    Route::get('/solicitudes-abiertas/{id}', [MercadoController::class, 'show'])
        ->whereNumber('id')
        ->name('api.solicitudes-abiertas.show');

    Route::get('/ofertas', [OfertasController::class, 'index'])->name('api.ofertas.index');
    Route::get('/ofertas/{id}', [OfertasController::class, 'show'])
        ->whereNumber('id')
        ->name('api.ofertas.show');
    Route::post('/ofertas/{id}/contraofertar', [OfertasController::class, 'contraofertar'])
        ->whereNumber('id')
        ->name('api.ofertas.contraofertar');
    Route::post('/ofertas/{id}/aceptar', [OfertasController::class, 'aceptar'])
        ->whereNumber('id')
        ->name('api.ofertas.aceptar');
    Route::post('/ofertas/{id}/rechazar', [OfertasController::class, 'rechazar'])
        ->whereNumber('id')
        ->name('api.ofertas.rechazar');
    Route::post('/ofertas/{id}/retirar', [OfertasController::class, 'retirar'])
        ->whereNumber('id')
        ->name('api.ofertas.retirar');
    Route::post('/solicitudes/{id}/ofertas', [OfertasController::class, 'store'])
        ->whereNumber('id')
        ->name('api.solicitudes.ofertas.store');
    Route::get('/solicitudes/{id}/ofertas', [OfertasController::class, 'deLaSolicitud'])
        ->whereNumber('id')
        ->name('api.solicitudes.ofertas.index');

    // Registro del aviso de nueva solicitud (ADR 0099, B): acuse de entrega y de visto, y «Omitir».
    Route::post('/solicitudes/{id}/aviso/entregado', [AvisosDeSolicitudController::class, 'entregado'])->whereNumber('id')->name('api.solicitudes.aviso.entregado');
    Route::post('/solicitudes/{id}/aviso/visto', [AvisosDeSolicitudController::class, 'visto'])->whereNumber('id')->name('api.solicitudes.aviso.visto');
    Route::post('/solicitudes/{id}/aviso/omitir', [AvisosDeSolicitudController::class, 'omitir'])->whereNumber('id')->name('api.solicitudes.aviso.omitir');

    // Tras adjudicar la única salida del proveedor es rescindir (ADR 0052): este camino solo responde `usar_rescindir`.
    Route::post('/solicitudes/{id}/cancelar-proveedor', [ProveedorController::class, 'cancelarProveedor'])
        ->whereNumber('id')
        ->name('api.solicitudes.cancelar-proveedor');
    Route::get('/reputacion', [ProveedorController::class, 'reputacion'])->name('api.reputacion.show');

    // Chat sencillo entre el cliente y el proveedor adjudicado: consulta incremental por cursor.
    Route::get('/solicitudes/{id}/mensajes', [MensajesController::class, 'index'])
        ->whereNumber('id')
        ->name('api.solicitudes.mensajes.index');
    Route::post('/solicitudes/{id}/mensajes', [MensajesController::class, 'store'])
        ->whereNumber('id')
        ->name('api.solicitudes.mensajes.store');
    Route::post('/solicitudes/{id}/mensajes/fotos', [MensajesController::class, 'foto'])
        ->whereNumber('id')
        ->name('api.solicitudes.mensajes.fotos');
    Route::get('/mensajes/{id}/archivo', [MensajesController::class, 'archivo'])
        ->whereNumber('id')
        ->name('api.mensajes.archivo');
    Route::post('/solicitudes/{id}/mensajes/leidos', [MensajesController::class, 'leidos'])
        ->whereNumber('id')
        ->name('api.solicitudes.mensajes.leidos');

    // Reportar y bloquear en el chat (ADR 0047, puntos 15 a 18): lo exigen Apple 1.2 y Google (contenido de usuarios).
    Route::post('/mensajes/{id}/reportar', [ModeracionDelChatController::class, 'reportarMensaje'])
        ->whereNumber('id')
        ->middleware('throttle:30,1')
        ->name('api.mensajes.reportar');
    Route::post('/solicitudes/{id}/chat/reportar', [ModeracionDelChatController::class, 'reportarConversacion'])
        ->whereNumber('id')
        ->middleware('throttle:30,1')
        ->name('api.solicitudes.chat.reportar');
    Route::post('/solicitudes/{id}/bloquear', [ModeracionDelChatController::class, 'bloquear'])
        ->whereNumber('id')
        ->middleware('throttle:30,1')
        ->name('api.solicitudes.bloquear');
    Route::get('/bloqueos', [ModeracionDelChatController::class, 'bloqueos'])->name('api.bloqueos.index');
    Route::post('/bloqueos/{id}/desbloquear', [ModeracionDelChatController::class, 'desbloquear'])
        ->whereNumber('id')
        ->name('api.bloqueos.desbloquear');

    // Firma de los canales privados del socket (Reverb); la regla vive en `AutorizarCanalEnVivo`.
    Route::post('/broadcasting/auth', [CanalesEnVivoController::class, 'autorizar'])
        ->middleware('throttle:60,1')
        ->name('api.broadcasting.auth');

    // Preferencias de aviso: el operador activa o desactiva las nuevas solicitudes.
    Route::get('/notificaciones/preferencias', [PreferenciasController::class, 'show'])->name('api.notificaciones.preferencias.show');
    Route::put('/notificaciones/preferencias', [PreferenciasController::class, 'update'])->name('api.notificaciones.preferencias.update');

    // Cliente: su propio perfil (el alta es pública, arriba).
    Route::get('/clientes/mi', [ClientesController::class, 'show'])->name('api.clientes.mi');
    // Su verificación de identidad (ADR 0100, F-C): una sola fachada para cliente, proveedor y operador, sobre
    // `Verificacion\Infraestructura\Http\Controllers\Api\VerificacionController`. Las rutas viejas de carga del
    // cliente (`PUT /selfie` y `/documento`) siguen en `Solicitudes\...\VerificacionDeIdentidadController` (ADR
    // 0100, punto E.1: mismo cuerpo, llamando a los casos de uso de `Verificacion`). Las ve solo quien revisa, en el panel.
    Route::get('/verificacion', [VerificacionController::class, 'show'])->name('api.verificacion.show');
    Route::post('/verificacion/documentos', [VerificacionController::class, 'store'])->middleware('throttle:20,1')->name('api.verificacion.documentos.store');
    Route::put('/verificacion/selfie', [VerificacionDeIdentidadController::class, 'selfie'])->middleware('throttle:20,1')->name('api.verificacion.selfie');
    Route::put('/verificacion/documento', [VerificacionDeIdentidadController::class, 'documento'])->middleware('throttle:20,1')->name('api.verificacion.documento');
    Route::delete('/verificacion/documentos/{id}', [VerificacionController::class, 'destroy'])->whereNumber('id')->name('api.verificacion.documentos.anular');

    // Su reputación como cliente: solo cifras; lo que cada proveedor escribió es privado (ADR 0031).
    Route::get('/clientes/mi/calificaciones', [CalificacionesDelClienteController::class, 'resumen'])->name('api.clientes.calificaciones');

    // Marketplace (ADR 0027): el cliente registra sus terrenos y pide servicios.
    // Superficie online, sin outbox (ADR 0028). El alcance (solo lo propio, un
    // id ajeno es 404) lo hacen los casos de uso; el permiso del rol del token
    // es la puerta.
    Route::get('/terrenos', [TerrenosController::class, 'index'])->name('api.terrenos.index');
    Route::post('/terrenos', [TerrenosController::class, 'store'])->name('api.terrenos.store');
    Route::get('/terrenos/{id}', [TerrenosController::class, 'show'])
        ->whereNumber('id')
        ->name('api.terrenos.show');
    Route::post('/terrenos/{id}/fotos', [TerrenosController::class, 'subirFoto'])
        ->whereNumber('id')
        ->name('api.terrenos.fotos.store');
    Route::delete('/terrenos/{id}/fotos/{foto}', [TerrenosController::class, 'borrarFoto'])
        ->whereNumber(['id', 'foto'])
        ->name('api.terrenos.fotos.destroy');
    Route::put('/terrenos/{id}', [TerrenosController::class, 'update'])
        ->whereNumber('id')
        ->name('api.terrenos.update');

    Route::get('/solicitudes', [SolicitudesController::class, 'index'])->name('api.solicitudes.index');
    Route::post('/solicitudes', [SolicitudesController::class, 'store'])->middleware('cuenta.vigente')->name('api.solicitudes.store');
    Route::get('/solicitudes/{id}', [SolicitudesController::class, 'show'])
        ->whereNumber('id')
        ->name('api.solicitudes.show');
    Route::patch('/solicitudes/{id}', [SolicitudesController::class, 'update'])
        ->whereNumber('id')
        ->name('api.solicitudes.update');
    Route::get('/solicitudes/{id}/estimacion', [SolicitudesController::class, 'estimacion'])
        ->whereNumber('id')
        ->name('api.solicitudes.estimacion');
    Route::post('/solicitudes/{id}/publicar', [SolicitudesController::class, 'publicar'])
        ->whereNumber('id')
        ->middleware('cuenta.vigente')->name('api.solicitudes.publicar');
    Route::post('/solicitudes/{id}/republicar', [SolicitudesController::class, 'republicar'])
        ->whereNumber('id')
        ->middleware('cuenta.vigente')->name('api.solicitudes.republicar');
    Route::post('/solicitudes/{id}/cancelar', [SolicitudesController::class, 'cancelar'])
        ->whereNumber('id')
        ->name('api.solicitudes.cancelar');
    Route::post('/solicitudes/{id}/precio', [SolicitudesController::class, 'precio'])
        ->whereNumber('id')
        ->name('api.solicitudes.precio');
    // ADR 0102: el operador finaliza el trabajo (el cliente, solo desde las apps 1.0.2). ADR 0052: cualquiera de las dos partes lo rescinde (con penalización).
    Route::post('/solicitudes/{id}/finalizar', [SolicitudesController::class, 'finalizar'])
        ->whereNumber('id')
        ->name('api.solicitudes.finalizar');
    Route::post('/solicitudes/{id}/rescindir', [SolicitudesController::class, 'rescindir'])
        ->whereNumber('id')
        ->name('api.solicitudes.rescindir');

    // ADR 0104: fotos del avance; las sube el operador y las ven las dos partes.
    Route::get('/solicitudes/{id}/avances', [AvancesDelTrabajoController::class, 'index'])
        ->whereNumber('id')
        ->name('api.solicitudes.avances.index');
    Route::post('/solicitudes/{id}/avances', [AvancesDelTrabajoController::class, 'store'])
        ->whereNumber('id')
        ->name('api.solicitudes.avances.store');
    Route::delete('/solicitudes/{id}/avances/{avance}', [AvancesDelTrabajoController::class, 'destroy'])
        ->whereNumber(['id', 'avance'])
        ->name('api.solicitudes.avances.destroy');

    // ADR 0058: la consecuencia exacta de rescindir, «Trabajo iniciado», reprogramar el inicio y terminar de común acuerdo.
    Route::get('/solicitudes/{id}/rescision/consecuencia', [TrabajoController::class, 'consecuencia'])
        ->whereNumber('id')
        ->name('api.solicitudes.rescision.consecuencia');
    Route::post('/solicitudes/{id}/iniciado', [TrabajoController::class, 'iniciado'])
        ->whereNumber('id')
        ->name('api.solicitudes.iniciado');
    Route::post('/solicitudes/{id}/reprogramar', [TrabajoController::class, 'reprogramar'])
        ->whereNumber('id')
        ->name('api.solicitudes.reprogramar');
    Route::post('/solicitudes/{id}/reprogramacion/aceptar', [TrabajoController::class, 'aceptarReprogramacion'])
        ->whereNumber('id')
        ->name('api.solicitudes.reprogramacion.aceptar');
    Route::post('/solicitudes/{id}/reprogramacion/rechazar', [TrabajoController::class, 'rechazarReprogramacion'])
        ->whereNumber('id')
        ->name('api.solicitudes.reprogramacion.rechazar');
    Route::post('/solicitudes/{id}/rescision/evidencias', [PenalizacionesController::class, 'evidencia'])
        ->whereNumber('id')
        ->name('api.solicitudes.rescision.evidencias');
    Route::post('/restricciones/{id}/apelar', [PenalizacionesController::class, 'apelar'])
        ->whereNumber('id')
        ->name('api.restricciones.apelar');
    Route::post('/solicitudes/{id}/rescision-mutua', [TrabajoController::class, 'proponerMutua'])
        ->whereNumber('id')
        ->name('api.solicitudes.rescision-mutua');
    Route::post('/solicitudes/{id}/rescision-mutua/aceptar', [TrabajoController::class, 'aceptarMutua'])
        ->whereNumber('id')
        ->name('api.solicitudes.rescision-mutua.aceptar');
    Route::post('/solicitudes/{id}/rescision-mutua/rechazar', [TrabajoController::class, 'rechazarMutua'])
        ->whereNumber('id')
        ->name('api.solicitudes.rescision-mutua.rechazar');

    // Calificaciones (ADR 0031 y 0039): el cliente califica al proveedor y al operador
    // de un servicio completado; el proveedor califica al cliente en
    // privado, ve lo que recibe y reporta lo abusivo. Requieren red; el alcance lo
    // hacen los casos de uso (un id ajeno es 404).
    Route::get('/solicitudes/{id}/calificaciones', [CalificacionesDelClienteController::class, 'show'])
        ->whereNumber('id')
        ->name('api.solicitudes.calificaciones.show');
    Route::post('/solicitudes/{id}/calificaciones', [CalificacionesDelClienteController::class, 'store'])
        ->whereNumber('id')
        ->name('api.solicitudes.calificaciones.store');
    Route::get('/solicitudes/{id}/calificar-cliente', [CalificacionesDelProveedorController::class, 'show'])
        ->whereNumber('id')
        ->name('api.solicitudes.calificar-cliente.show');
    Route::post('/solicitudes/{id}/calificar-cliente', [CalificacionesDelProveedorController::class, 'store'])
        ->whereNumber('id')
        ->name('api.solicitudes.calificar-cliente.store');
    Route::get('/calificaciones/recibidas', [CalificacionesDelProveedorController::class, 'recibidas'])->name('api.calificaciones.recibidas');
    Route::post('/calificaciones/{id}/reportar', [CalificacionesDelProveedorController::class, 'reportar'])
        ->whereNumber('id')
        ->name('api.calificaciones.reportar');

    // Reclamos (ADR 0033 y 0039): el cliente o el proveedor abren un reclamo por
    // servicio, la argumentan, la retiran o apelan la resolución. Ambas apps comparten
    // la superficie; el lado lo decide el permiso del rol del token. Requieren red; el
    // alcance lo hacen los casos de uso (un reclamo ajeno es 404).
    Route::post('/solicitudes/{id}/reclamos', [ReclamosController::class, 'store'])
        ->whereNumber('id')
        ->name('api.solicitudes.reclamos.store');
    Route::get('/solicitudes/{id}/reclamo', [ReclamosController::class, 'deLaSolicitud'])
        ->whereNumber('id')
        ->name('api.solicitudes.reclamo.show');
    Route::get('/reclamos', [ReclamosController::class, 'index'])->name('api.reclamos.index');
    Route::get('/reclamos/{id}', [ReclamosController::class, 'show'])
        ->whereNumber('id')
        ->name('api.reclamos.show');
    Route::post('/reclamos/{id}/mensajes', [ReclamosController::class, 'mensaje'])
        ->whereNumber('id')
        ->name('api.reclamos.mensajes');
    Route::post('/reclamos/{id}/retirar', [ReclamosController::class, 'retirar'])
        ->whereNumber('id')
        ->name('api.reclamos.retirar');
    Route::post('/reclamos/{id}/apelar', [ReclamosController::class, 'apelar'])
        ->whereNumber('id')
        ->name('api.reclamos.apelar');

    // Soporte (ADR 0057): el cliente o el proveedor le escriben a soporte desde su app, siguen el hilo y responden.
    // Ambas apps comparten la superficie; el alcance (solo lo suyo, un ticket ajeno es 404) lo hacen los casos de uso.
    Route::post('/soporte/tickets', [TicketsDeSoporteController::class, 'store'])
        ->middleware(['throttle:soporte-tickets', 'cuenta.vigente'])
        ->name('api.soporte.tickets.store');
    Route::get('/soporte/tickets', [TicketsDeSoporteController::class, 'index'])->name('api.soporte.tickets.index');
    Route::get('/soporte/tickets/{id}', [TicketsDeSoporteController::class, 'show'])
        ->whereNumber('id')
        ->name('api.soporte.tickets.show');
    Route::post('/soporte/tickets/{id}/mensajes', [TicketsDeSoporteController::class, 'mensaje'])
        ->middleware(['throttle:30,1', 'cuenta.vigente'])
        ->whereNumber('id')
        ->name('api.soporte.tickets.mensajes');
    Route::post('/soporte/tickets/{id}/cerrar', [TicketsDeSoporteController::class, 'cerrar'])
        ->whereNumber('id')
        ->name('api.soporte.tickets.cerrar');
    Route::post('/soporte/tickets/{id}/reabrir', [TicketsDeSoporteController::class, 'reabrir'])
        ->whereNumber('id')
        ->middleware('cuenta.vigente')->name('api.soporte.tickets.reabrir');
    Route::get('/soporte/adjuntos/{id}/archivo', [TicketsDeSoporteController::class, 'archivo'])
        ->whereNumber('id')
        ->name('api.soporte.adjuntos.archivo');

    // Avisos in-app de la cuenta (ADR 0025): las apps no tienen campana de panel.
    Route::get('/notificaciones', [NotificacionesController::class, 'index'])->name('api.notificaciones.index');
    Route::post('/notificaciones/leidas', [NotificacionesController::class, 'leerTodas'])->name('api.notificaciones.leidas');
    // Preferencias de aviso por categoría y el interruptor general (ADR 0072): solo callan el push.
    Route::get('/preferencias/avisos', [PreferenciasDeAvisosController::class, 'show'])->name('api.preferencias.avisos.show');
    Route::put('/preferencias/avisos', [PreferenciasDeAvisosController::class, 'update'])->name('api.preferencias.avisos.update');
    Route::post('/notificaciones/{id}/leida', [NotificacionesController::class, 'leer'])
        ->whereNumber('id')
        ->name('api.notificaciones.leida');
});
