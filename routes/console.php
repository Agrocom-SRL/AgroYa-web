<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Vencimientos de documentos de proveedores (ADR 0032, punto 4): avisa 30 y 7
 * días antes, marca los vencidos y suspende a sus sujetos. Una vez al día, de
 * madrugada; el comando es idempotente.
 */
Schedule::command('proveedores:vencimientos')
    ->dailyAt('03:00')
    ->withoutOverlapping()
    ->onOneServer();

/*
 * Recordatorio de documentos (ADR 0066): a las cuentas que la oficina aprobó sin todos sus documentos les recuerda subirlos, un aviso
 * cada `cuentas.recordatorio_documentos.cada_dias` días con tope, hasta que no les quede nada por subir. Una vez al día; idempotente.
 */
Schedule::command('solicitudes:recordar-documentos')
    ->dailyAt('09:00')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('proveedores:recordar-documentos')
    ->dailyAt('09:05')
    ->withoutOverlapping()
    ->onOneServer();

/*
 * Negociación (`negociacion-contrato.md` §1): cada minuto vence las ofertas sin respuesta, reevalúa
 * las solicitudes que se quedaron sin ofertas (la solicitud no vence). Idempotente;
 * sin solaparse consigo mismo. Cada hora avisa a las partes de un servicio en ejecución sin avance.
 */
Schedule::command('negociacion:procesar')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();

/*
 * Oleadas de avisos (ADR 0099, B): cada minuto avisa al siguiente anillo de operadores de las solicitudes abiertas a ofertas
 * cuando pasó T (Panel › Configuración › Oleadas de avisos) y marca «en visto» los avisos vencidos. Idempotente; con candado por solicitud.
 */
Schedule::command('negociacion:avanzar-oleadas')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();

/*
 * Plazos del trabajo adjudicado (ADR 0058): vence las propuestas de reprogramación y de rescisión de común acuerdo sin
 * respuesta en 48 h y avisa a las dos partes cuando el rango de inicio pasó sin «Trabajo iniciado». Idempotente.
 */
Schedule::command('solicitudes:vigilar-plazos')
    ->everyTenMinutes()
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('seguimiento:avisar-inactividad')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer();

/*
 * Eliminación de cuentas (ADR 0047, punto 5): una vez al día ejecuta las solicitudes cuya gracia de 7 días venció.
 * Idempotente; sin solaparse consigo mismo.
 */
Schedule::command('cuentas:ejecutar-eliminaciones')
    ->dailyAt('02:30')
    ->withoutOverlapping()
    ->onOneServer();

/*
 * Retención (ADR 0047, puntos 6 y 9, enmienda del 2026-12-09): una vez al día borra el chat (mensajes y fotos) y el texto
 * de los reclamos de los servicios cerrados hace más de `retencion.servicio_meses` (12) y sin reclamo abierto. Idempotente.
 * (La purga de la constancia de aceptación de términos se retiró el 2026-12-22 junto con la aceptación por cuenta.)
 */
Schedule::command('servicios:purgar-retencion')
    ->dailyAt('02:45')
    ->withoutOverlapping()
    ->onOneServer();

/*
 * Archivos multimedia: la miniatura y el tamaño medio de cada imagen subida se generan en la cola `medios`
 * para no frenar la subida. No hay un worker permanente en el despliegue, así que cada minuto se vacía esa
 * cola y se sale. Si algo se pierde, `php artisan medios:regenerar` completa lo que falte.
 */
Schedule::command('queue:work --queue=medios --stop-when-empty --max-time=50 --tries=2')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();

/*
 * Soporte (ADR 0057): una vez al día cierra los tickets respondidos a los que la persona no contestó en
 * `soporte.autocierre_dias`. Idempotente.
 */
Schedule::command('soporte:cerrar-sin-respuesta')
    ->dailyAt('03:30')
    ->withoutOverlapping()
    ->onOneServer();

/*
 * Soporte desde la web (ADR 0112): a los 12 meses de cerrar un ticket sin cuenta borra nombre, contacto y mensajes.
 */
Schedule::command('soporte:borrar-datos-web')
    ->dailyAt('03:45')
    ->withoutOverlapping()
    ->onOneServer();

/*
 * Verificación del teléfono (ADR 0071): cada hora borra el teléfono y los hashes de las verificaciones
 * vencidas hace más de un día. Idempotente.
 */
Schedule::command('cuentas:limpiar-verificaciones-telefono')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer();

// Indicador de color (ADR 0111): la inactividad avanza sola y los hechos salen de la ventana.
Schedule::command('indicadores:recalcular')
    ->dailyAt('03:30')
    ->withoutOverlapping()
    ->onOneServer();

/*
 * Correos de avisos al administrador (ADR 0110): cada quince minutos vuelve a encolar lo no enviado de las últimas 24 horas
 * (correo caído o sin destinatarios). No duplica.
 */
Schedule::command('notificaciones:reintentar-correos-administrador')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->onOneServer();

// Las cuentas sin posición (recién desplegado o recién creadas) no esperan al recálculo diario: el listado no calcula.
Schedule::command('indicadores:recalcular --faltantes')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();

// Decisiones manuales sobre cuentas (ADR 0116): lo único que ocurre solo es levantar lo que tenía fecha.
Schedule::command('cuentas:reactivar-suspendidas')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('vetos:purgar')->dailyAt('03:45');
