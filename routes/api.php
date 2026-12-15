<?php

use App\Dominios\Calificaciones\Infraestructura\Http\Controllers\Api\CalificacionesDelClienteController;
use App\Dominios\Calificaciones\Infraestructura\Http\Controllers\Api\CalificacionesDelProveedorController;
use App\Dominios\Calificaciones\Infraestructura\Http\Controllers\Api\PenalizacionesController;
use App\Dominios\Compartido\Infraestructura\Http\Controllers\Api\LimitesDeMediosController;
use App\Dominios\Flota\Infraestructura\Http\Controllers\Api\DronesController;
use App\Dominios\Flota\Infraestructura\Http\Controllers\Api\EquiposController;
use App\Dominios\Flota\Infraestructura\Http\Controllers\Api\FotosDeDronController;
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
use App\Dominios\Proveedores\Infraestructura\Http\Controllers\Api\DocumentosController;
use App\Dominios\Proveedores\Infraestructura\Http\Controllers\Api\MiProveedorController;
use App\Dominios\Proveedores\Infraestructura\Http\Controllers\Api\OperadoresController;
use App\Dominios\Proveedores\Infraestructura\Http\Controllers\Api\RegistroProveedorController;
use App\Dominios\Proveedores\Infraestructura\Http\Controllers\Api\RegistroProveedorPorCelularController;
use App\Dominios\Proveedores\Infraestructura\Http\Controllers\Api\VistaDeDocumentoController;
use App\Dominios\Reclamos\Infraestructura\Http\Controllers\Api\ReclamosController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\AceptacionesDeCuentaController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\ContrasenaDeCuentaController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\DispositivoController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\EliminacionDeCuentaController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\FotoDePerfilController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\LegalController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\MisDatosController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\RecuperarAccesoController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\SesionCampoController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\SesionPorCelularController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\VerificacionDeCelularController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\VerificacionDeTelefonoController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\VerificacionDeTelefonoPorWhatsappController;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\WebhookDeWhatsappController;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api\CatalogosController;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api\ClientesController;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api\ContactosController;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api\RegistroClientePorCelularController;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api\ServiciosDelProveedorController;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api\SolicitudesController;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api\TerrenosController;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api\TrabajoController;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api\VerificacionDeIdentidadController;
use App\Dominios\Soporte\Infraestructura\Http\Controllers\Api\TicketsController as TicketsDeSoporteController;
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

// Emisión del token: es el login de la app, así que va sin autenticación —
// pero con throttle, porque un endpoint de credenciales sin límite es un
// oráculo de fuerza bruta. Limitador `login-campo` (SeguridadServiceProvider):
// 6 intentos por minuto por usuario + IP y 60 por IP. No es solo por IP porque
// los dispositivos del lote comparten la IP del enlace satelital.
Route::post('/auth/token', [SesionCampoController::class, 'store'])
    ->middleware('throttle:login-campo')
    ->name('api.auth.token.emitir');

// Recuperar el acceso desde la app (ADR 0046, punto 27): sin token, con un código por WhatsApp, SMS o correo. El limitador
// `codigos-publicos` cuenta por IP y por identificador, exista o no la cuenta, y la respuesta es siempre igual.
Route::get('/auth/recuperar/metodos', [RecuperarAccesoController::class, 'metodos'])
    ->middleware('throttle:60,1')
    ->name('api.auth.recuperar.metodos');
Route::post('/auth/recuperar', [RecuperarAccesoController::class, 'solicitar'])
    ->middleware('throttle:codigos-publicos')
    ->name('api.auth.recuperar');
Route::post('/auth/recuperar/confirmar', [RecuperarAccesoController::class, 'confirmar'])
    ->middleware('throttle:codigos-publicos')
    ->name('api.auth.recuperar.confirmar');

// Verificar el teléfono por WhatsApp «a la inversa» antes de crear la cuenta (ADR 0072): sin token. El inicio lleva
// el límite `verificacion-telefono` (por IP y por teléfono) y el sondeo de la app, `verificacion-telefono-sondeo`.
Route::post('/registro/telefono', [VerificacionDeTelefonoPorWhatsappController::class, 'iniciarRegistro'])
    ->middleware('throttle:verificacion-telefono')
    ->name('api.registro.telefono.iniciar');
Route::get('/registro/telefono/{verificacion_id}', [VerificacionDeTelefonoPorWhatsappController::class, 'consultarRegistro'])
    ->whereUuid('verificacion_id')
    ->middleware('throttle:verificacion-telefono-sondeo')
    ->name('api.registro.telefono.consultar');

// Verificar el celular con un código de WhatsApp antes de crear la cuenta (ADR 0082): sin token. El inicio lleva el límite
// `verificacion-celular-inicio` (por IP y por teléfono) y la confirmación `verificacion-celular-confirmar` (por IP).
Route::post('/verificacion-celular/iniciar', [VerificacionDeCelularController::class, 'iniciar'])
    ->middleware('throttle:verificacion-celular-inicio')
    ->name('api.verificacion-celular.iniciar');
Route::post('/verificacion-celular/confirmar', [VerificacionDeCelularController::class, 'confirmar'])
    ->middleware('throttle:verificacion-celular-confirmar')
    ->name('api.verificacion-celular.confirmar');

// Entrar a una cuenta existente con el celular verificado, sin usuario ni contraseña (ADR 0082, etapa 2). Sin cuenta
// responde `404 sin_cuenta` y no gasta el token, para que la app siga al registro con el mismo. Límite `sesion-por-celular`.
Route::post('/sesion/por-celular', [SesionPorCelularController::class, 'store'])
    ->middleware('throttle:sesion-por-celular')
    ->name('api.sesion.por-celular');

// Webhook de la Cloud API de WhatsApp (ADR 0072): lo llama Meta, no la app. El GET verifica el webhook con `hub.verify_token`
// y el POST exige la firma `X-Hub-Signature-256`; encola y responde 200.
Route::get('/webhooks/whatsapp', [WebhookDeWhatsappController::class, 'verificar'])
    ->middleware('throttle:60,1')
    ->name('api.webhooks.whatsapp.verificar');
Route::post('/webhooks/whatsapp', [WebhookDeWhatsappController::class, 'recibir'])
    ->middleware('throttle:600,1')
    ->name('api.webhooks.whatsapp.recibir');

// Marketplace (ADR 0036): registro público de clientes y proveedores. Crean
// cuentas sin autenticación, así que llevan el límite `registro-publico`
// (SeguridadServiceProvider): 5 por minuto y 20 por hora por IP. `sondeo.cuentas`
// corta además el sondeo de teléfonos y documentos por el `409 cuenta_ya_registrada`
// (5 por hora por IP, por teléfono y por documento consultados).
Route::post('/clientes/registro', [ClientesController::class, 'store'])
    ->middleware(['throttle:registro-publico', 'sondeo.cuentas'])
    ->name('api.clientes.registro');

// Registro del cliente por celular verificado, sin usuario ni contraseña (ADR 0082): mismo límite por IP; el 409 no
// necesita `sondeo.cuentas` porque el teléfono ya lo probó la persona con el código de WhatsApp.
Route::post('/clientes/registro-por-celular', [RegistroClientePorCelularController::class, 'store'])
    ->middleware('throttle:registro-publico')
    ->name('api.clientes.registro-por-celular');

// Registro del proveedor por celular verificado, sin usuario ni contraseña (ADR 0082): mismo criterio que el del cliente.
Route::post('/proveedores/registro-por-celular', [RegistroProveedorPorCelularController::class, 'store'])
    ->middleware('throttle:registro-publico')
    ->name('api.proveedores.registro-por-celular');

Route::post('/proveedores/registro', [RegistroProveedorController::class, 'store'])
    ->middleware(['throttle:registro-publico', 'sondeo.cuentas'])
    ->name('api.proveedores.registro');

// Versiones vigentes de los términos y la privacidad, con sus páginas (ADR 0046, punto 31): la app las muestra en el
// registro y envía las que la persona aceptó. Solo lectura y sin token.
Route::get('/legal/vigentes', [LegalController::class, 'vigentes'])
    ->middleware('throttle:60,1')
    ->name('api.legal.vigentes');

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
Route::middleware(['auth:sanctum', 'cuenta.sin-eliminacion'])->group(function () {
    Route::get('/auth/sesion', [SesionCampoController::class, 'show'])->name('api.auth.sesion');

    // Cuántos archivos multimedia admite cada entidad (config/medios.php): las apps avisan antes de subir.
    Route::get('/medios/limites', [LimitesDeMediosController::class, 'index'])->name('api.medios.limites');

    // Renueva el token de ESTE dispositivo antes de que caduque (sesión por biometría: el desbloqueo es local, ADR 0046, punto 32).
    Route::post('/auth/renovar', [SesionCampoController::class, 'renovar'])->middleware('throttle:10,1')->name('api.auth.renovar');

    // Cierra la sesión de ESTE dispositivo (el del token que firma el
    // request). Revocar el de otro es cosa del panel, con permiso propio.
    Route::delete('/auth/token', [SesionCampoController::class, 'destroy'])->name('api.auth.token.revocar');

    // Códigos de un solo uso con la sesión iniciada (ADR 0046, puntos 27 y 29): cambiar la contraseña y verificar el teléfono.
    Route::post('/cuenta/contrasena/codigo', [ContrasenaDeCuentaController::class, 'codigo'])->name('api.cuenta.contrasena.codigo');
    Route::put('/cuenta/contrasena', [ContrasenaDeCuentaController::class, 'update'])->name('api.cuenta.contrasena.update');
    Route::post('/cuenta/telefono/verificacion', [VerificacionDeTelefonoController::class, 'solicitar'])->name('api.cuenta.telefono.verificacion');
    Route::post('/cuenta/telefono/verificacion/confirmar', [VerificacionDeTelefonoController::class, 'confirmar'])->name('api.cuenta.telefono.verificacion.confirmar');
    // La misma verificación por WhatsApp «a la inversa» del registro, para la cuenta que ya existe (ADR 0072).
    Route::post('/cuenta/telefono/verificacion/whatsapp', [VerificacionDeTelefonoPorWhatsappController::class, 'iniciarCuenta'])->middleware('throttle:verificacion-telefono-cuenta')->name('api.cuenta.telefono.verificacion.whatsapp');
    Route::get('/cuenta/telefono/verificacion/whatsapp/{verificacion_id}', [VerificacionDeTelefonoPorWhatsappController::class, 'consultarCuenta'])->whereUuid('verificacion_id')->middleware('throttle:verificacion-telefono-sondeo')->name('api.cuenta.telefono.verificacion.whatsapp.consultar');

    // Re-aceptación de los términos y la privacidad cuando cambia su versión (ADR 0077); la sesión trae `legal_pendiente`.
    Route::post('/cuenta/aceptaciones', [AceptacionesDeCuentaController::class, 'store'])->middleware('throttle:10,1')->name('api.cuenta.aceptaciones');

    // «Mis datos»: lectura y edición parcial de los datos propios de la cuenta (valen sin aprobar).
    Route::get('/cuenta/mis-datos', [MisDatosController::class, 'show'])->name('api.cuenta.mis-datos');
    Route::patch('/cuenta/mis-datos', [MisDatosController::class, 'update'])->middleware('throttle:10,1')->name('api.cuenta.mis-datos.editar');

    // Eliminar mi cuenta (ADR 0047): estado e impedimentos, código por el canal elegido, solicitud con contraseña o código y cancelación en la gracia.
    Route::get('/cuenta/eliminacion', [EliminacionDeCuentaController::class, 'estado'])->name('api.cuenta.eliminacion.estado');
    Route::post('/cuenta/eliminacion/codigo', [EliminacionDeCuentaController::class, 'codigo'])->name('api.cuenta.eliminacion.codigo');
    Route::post('/cuenta/eliminacion', [EliminacionDeCuentaController::class, 'store'])->middleware('throttle:5,1')->name('api.cuenta.eliminacion.solicitar');
    Route::post('/cuenta/eliminacion/cancelar', [EliminacionDeCuentaController::class, 'cancelar'])->name('api.cuenta.eliminacion.cancelar');

    // Foto de perfil de la propia cuenta (cliente, proveedor o operador).
    Route::put('/perfil/foto', [FotoDePerfilController::class, 'update'])->name('api.perfil.foto.update');
    Route::delete('/perfil/foto', [FotoDePerfilController::class, 'destroy'])->name('api.perfil.foto.destroy');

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
    Route::post('/proveedores/operadores', [OperadoresController::class, 'store'])->middleware('sondeo.cuentas')->name('api.proveedores.operadores.store');
    Route::put('/proveedores/operadores/{id}/disponibilidad', [OperadoresController::class, 'cambiarDisponibilidad'])
        ->whereNumber('id')
        ->name('api.proveedores.operadores.disponibilidad');
    Route::post('/proveedores/operadores/{id}/reenviar', [OperadoresController::class, 'reenviar'])
        ->whereNumber('id')
        ->name('api.proveedores.operadores.reenviar');

    Route::get('/proveedores/documentos', [DocumentosController::class, 'index'])->name('api.proveedores.documentos.index');
    Route::post('/proveedores/documentos', [DocumentosController::class, 'store'])->name('api.proveedores.documentos.store');
    // Versiones por requisito (ADR 0073): la vigente, el reemplazo pendiente y las acciones que el servidor permite.
    Route::get('/proveedores/documentos/resumen', [DocumentosController::class, 'resumen'])->name('api.proveedores.documentos.resumen');
    Route::delete('/proveedores/documentos/{id}', [DocumentosController::class, 'anular'])->whereNumber('id')->name('api.proveedores.documentos.anular');

    Route::get('/proveedores/drones', [DronesController::class, 'index'])->name('api.proveedores.drones.index');
    Route::post('/proveedores/drones', [DronesController::class, 'store'])->name('api.proveedores.drones.store');
    Route::put('/proveedores/drones/{id}', [DronesController::class, 'update'])
        ->whereNumber('id')
        ->name('api.proveedores.drones.update');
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
    // Su verificación de identidad (ADR 0046, puntos 13 a 16): estado, selfie con la cámara y documento. Las ve solo quien revisa, en el panel.
    Route::get('/verificacion', [VerificacionDeIdentidadController::class, 'show'])->name('api.verificacion.show');
    Route::put('/verificacion/selfie', [VerificacionDeIdentidadController::class, 'selfie'])->middleware('throttle:20,1')->name('api.verificacion.selfie');
    Route::put('/verificacion/documento', [VerificacionDeIdentidadController::class, 'documento'])->middleware('throttle:20,1')->name('api.verificacion.documento');
    Route::delete('/verificacion/documentos/{id}', [VerificacionDeIdentidadController::class, 'anular'])->whereNumber('id')->name('api.verificacion.documentos.anular');

    // Su reputación como cliente: solo cifras; lo que cada proveedor escribió es privado (ADR 0031).
    Route::get('/clientes/mi/calificaciones', [CalificacionesDelClienteController::class, 'resumen'])->name('api.clientes.calificaciones');

    // Contactos de referencia del cliente: las personas con quienes el proveedor coordina el servicio.
    Route::get('/clientes/mi/contactos', [ContactosController::class, 'index'])->name('api.clientes.contactos.index');
    Route::post('/clientes/mi/contactos', [ContactosController::class, 'store'])->name('api.clientes.contactos.store');
    Route::put('/clientes/mi/contactos/{id}', [ContactosController::class, 'update'])
        ->whereNumber('id')
        ->name('api.clientes.contactos.update');
    Route::delete('/clientes/mi/contactos/{id}', [ContactosController::class, 'destroy'])
        ->whereNumber('id')
        ->name('api.clientes.contactos.destroy');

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
    Route::post('/solicitudes', [SolicitudesController::class, 'store'])->name('api.solicitudes.store');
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
        ->name('api.solicitudes.publicar');
    Route::post('/solicitudes/{id}/republicar', [SolicitudesController::class, 'republicar'])
        ->whereNumber('id')
        ->name('api.solicitudes.republicar');
    Route::post('/solicitudes/{id}/cancelar', [SolicitudesController::class, 'cancelar'])
        ->whereNumber('id')
        ->name('api.solicitudes.cancelar');
    Route::post('/solicitudes/{id}/precio', [SolicitudesController::class, 'precio'])
        ->whereNumber('id')
        ->name('api.solicitudes.precio');
    // ADR 0052: el cliente finaliza el servicio; cualquiera de las dos partes lo rescinde (con penalización).
    Route::post('/solicitudes/{id}/finalizar', [SolicitudesController::class, 'finalizar'])
        ->whereNumber('id')
        ->name('api.solicitudes.finalizar');
    Route::post('/solicitudes/{id}/rescindir', [SolicitudesController::class, 'rescindir'])
        ->whereNumber('id')
        ->name('api.solicitudes.rescindir');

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
        ->middleware('throttle:soporte-tickets')
        ->name('api.soporte.tickets.store');
    Route::get('/soporte/tickets', [TicketsDeSoporteController::class, 'index'])->name('api.soporte.tickets.index');
    Route::get('/soporte/tickets/{id}', [TicketsDeSoporteController::class, 'show'])
        ->whereNumber('id')
        ->name('api.soporte.tickets.show');
    Route::post('/soporte/tickets/{id}/mensajes', [TicketsDeSoporteController::class, 'mensaje'])
        ->middleware('throttle:30,1')
        ->whereNumber('id')
        ->name('api.soporte.tickets.mensajes');
    Route::post('/soporte/tickets/{id}/cerrar', [TicketsDeSoporteController::class, 'cerrar'])
        ->whereNumber('id')
        ->name('api.soporte.tickets.cerrar');
    Route::post('/soporte/tickets/{id}/reabrir', [TicketsDeSoporteController::class, 'reabrir'])
        ->whereNumber('id')
        ->name('api.soporte.tickets.reabrir');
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
