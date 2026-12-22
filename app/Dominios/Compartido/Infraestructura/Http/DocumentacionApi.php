<?php

namespace App\Dominios\Compartido\Infraestructura\Http;

use OpenApi\Attributes as OA;

/**
 * Raíz del documento OpenAPI (ADR 0014). Acá vive solo lo transversal a toda
 * la API: la info general, el servidor y los esquemas de plataforma
 * (paginación de Laravel, error de validación 422). Cada módulo documenta sus
 * endpoints y esquemas con atributos OA\... junto a su propio código en
 * `app/Dominios/<Módulo>/Infraestructura/Http/` — esta clase no acumula
 * documentación de módulos.
 *
 * El spec generado desde estos atributos es el contrato que consume
 * `agroya`; la copia versionada vive en `docs/api/openapi.yaml`
 * (`composer openapi` la regenera).
 */
#[OA\Info(
    version: '0.1.0',
    description: 'API del Sistema de Gestión de Operaciones de Fumigación de Agrocom SRL. '
        .'Sirve a las apps de campo (`agroya`) y al portal del cliente; el spec generado '
        .'desde el código es el contrato de la API (ADR 0014). Dinero y hectáreas viajan como '
        .'string decimal, nunca como número de punto flotante.',
    title: 'AgroYa API',
)]
#[OA\Server(
    url: '/',
    description: 'Servidor actual — la URL base la define el entorno (local, staging, producción).',
)]
#[OA\Schema(
    schema: 'PaginacionLinks',
    title: 'Links de paginación',
    description: 'Links de navegación de la respuesta paginada estándar de Laravel.',
    required: ['first', 'last', 'prev', 'next'],
    properties: [
        new OA\Property(property: 'first', description: 'URL de la primera página.', type: 'string', example: 'http://localhost:8000/api/solicitudes?page=1'),
        new OA\Property(property: 'last', description: 'URL de la última página.', type: 'string', example: 'http://localhost:8000/api/solicitudes?page=3'),
        new OA\Property(property: 'prev', description: 'URL de la página anterior; null en la primera.', type: 'string', example: null, nullable: true),
        new OA\Property(property: 'next', description: 'URL de la página siguiente; null en la última.', type: 'string', example: 'http://localhost:8000/api/solicitudes?page=2', nullable: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'PaginacionMeta',
    title: 'Metadatos de paginación',
    description: 'Metadatos de la respuesta paginada estándar de Laravel.',
    required: ['current_page', 'from', 'last_page', 'links', 'path', 'per_page', 'to', 'total'],
    properties: [
        new OA\Property(property: 'current_page', description: 'Página actual.', type: 'integer', example: 1),
        new OA\Property(property: 'from', description: 'Posición del primer registro de la página; null si está vacía.', type: 'integer', example: 1, nullable: true),
        new OA\Property(property: 'last_page', description: 'Última página disponible.', type: 'integer', example: 3),
        new OA\Property(
            property: 'links',
            description: 'Elementos del paginador para renderizar la navegación.',
            type: 'array',
            items: new OA\Items(
                required: ['url', 'label', 'page', 'active'],
                properties: [
                    new OA\Property(property: 'url', type: 'string', example: 'http://localhost:8000/api/solicitudes?page=1', nullable: true),
                    new OA\Property(property: 'label', type: 'string', example: '1'),
                    new OA\Property(property: 'page', type: 'integer', example: 1, nullable: true),
                    new OA\Property(property: 'active', type: 'boolean', example: true),
                ],
                type: 'object',
            ),
        ),
        new OA\Property(property: 'path', description: 'URL base del listado, sin query string.', type: 'string', example: 'http://localhost:8000/api/solicitudes', nullable: true),
        new OA\Property(property: 'per_page', description: 'Registros por página.', type: 'integer', example: 15),
        new OA\Property(property: 'to', description: 'Posición del último registro de la página; null si está vacía.', type: 'integer', example: 15, nullable: true),
        new OA\Property(property: 'total', description: 'Total de registros que matchean los filtros.', type: 'integer', example: 42),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'ErrorValidacion',
    title: 'Error de validación',
    description: 'Respuesta 422 estándar de Laravel: un mensaje general y los mensajes por campo.',
    required: ['message', 'errors'],
    properties: [
        new OA\Property(property: 'message', description: 'Mensaje general del primer error.', type: 'string', example: 'El valor seleccionado para estado no es válido.'),
        new OA\Property(
            property: 'errors',
            description: 'Mensajes de validación agrupados por campo.',
            type: 'object',
            additionalProperties: new OA\AdditionalProperties(
                type: 'array',
                items: new OA\Items(type: 'string'),
            ),
        ),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'CuentaNoAprobada',
    title: 'Cuenta no aprobada',
    description: 'Respuesta 403 de la compuerta de la cuenta (ADR 0046, punto 12): la cuenta existe pero su estado no permite publicar, aceptar o contraofertar (cliente), ni ofertar, contraofertar o aceptar (proveedor). La app lo muestra como la pantalla de verificación, no como un error genérico. Distinto de `proveedor_no_habilitado` (falta un equipo apto). La app no replica la regla: la decide el servidor.',
    required: ['message', 'codigo', 'estado', 'falta'],
    properties: [
        new OA\Property(property: 'message', type: 'string', example: 'Tu cuenta está en revisión. Cuando la aprobemos podrás publicar y negociar; mientras tanto puedes revisar tus datos.'),
        new OA\Property(property: 'codigo', type: 'string', enum: ['cuenta_no_aprobada'], example: 'cuenta_no_aprobada'),
        new OA\Property(property: 'estado', type: 'string', enum: ['pendiente', 'rechazado', 'suspendido', 'baja'], example: 'pendiente'),
        new OA\Property(property: 'falta', description: 'Qué impide aprobar la cuenta, con el mismo vocabulario que `siguiente_paso` de `GET /api/proveedores/mi` y `GET /api/verificacion` (`subir_documentos`, `registrar_dron`, `subir_fotos_dron`, `esperar_revision_dron`, `en_revision`, `corregir`, `suspendido`, `baja`). Vacío solo si la cuenta no tiene todavía ficha de cliente o de proveedor que lo diga.', type: 'array', items: new OA\Items(type: 'string'), example: ['en_revision']),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'CuentaEnEspera',
    title: 'Cuenta en espera',
    description: 'Respuesta 403 cuando un administrador puso la cuenta «en espera» (ADR 0066): el cliente no publica ni republica solicitudes nuevas y el proveedor u operador no ve el mercado ni oferta sobre solicitudes nuevas. No es un bloqueo: el trabajo en curso, el chat, finalizar, calificar, los reclamos y editar lo ya publicado siguen igual. Distinto de `cuenta_no_aprobada` y `cuenta_restringida`. La decide el servidor; la app deshabilita la acción y muestra el motivo. El estado también viaja en `GET /api/cuenta/mis-datos` (`en_espera`, `permisos`) y en vivo por `cuenta.actualizada`.',
    required: ['message', 'codigo', 'desde', 'motivo'],
    properties: [
        new OA\Property(property: 'message', type: 'string', example: 'Tu cuenta está en espera: no puedes publicar solicitudes nuevas por ahora. Tus solicitudes y trabajos en curso siguen igual.'),
        new OA\Property(property: 'codigo', type: 'string', enum: ['cuenta_en_espera'], example: 'cuenta_en_espera'),
        new OA\Property(property: 'desde', description: 'Desde cuándo está en espera (ISO 8601).', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'motivo', description: 'Lo que escribió el administrador; se puede mostrar.', type: 'string', nullable: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'CuentaRestringida',
    title: 'Cuenta restringida',
    description: 'Respuesta 403 cuando un administrador confirmó una restricción de la cuenta por rescisiones repetidas (ADR 0058): el cliente no publica ni acepta y el proveedor no oferta, contraoferta ni acepta. Los trabajos ya adjudicados siguen. Distinto de `cuenta_no_aprobada`. La decide el servidor; la app deshabilita las acciones y muestra la fecha de fin y cómo apelar (`POST /api/restricciones/{id}/apelar`).',
    required: ['message', 'codigo', 'nivel', 'hasta', 'motivo'],
    properties: [
        new OA\Property(property: 'message', type: 'string', example: 'Tu cuenta está suspendida por rescisiones repetidas: no puedes ofertar, publicar ni aceptar hasta que termine. Tus trabajos ya adjudicados siguen y puedes terminarlos.'),
        new OA\Property(property: 'codigo', type: 'string', enum: ['cuenta_restringida'], example: 'cuenta_restringida'),
        new OA\Property(property: 'nivel', type: 'string', enum: ['suspension', 'revision'], example: 'suspension'),
        new OA\Property(property: 'hasta', description: 'Nulo en una revisión, que rige hasta que un administrador la levante.', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'motivo', type: 'string'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'CuentaYaRegistrada',
    title: 'Cuenta ya registrada',
    description: 'Respuesta 409 de un registro (ADR 0046): el teléfono o la persona (documento) ya tiene una cuenta de ESE tipo. No dice cuál de los dos datos chocó, ni datos de nadie, ni si la cuenta está completa: la persona inicia sesión o recupera su acceso. Cada 409 cuenta contra un tope por hora por IP, teléfono y documento (después, 429).',
    required: ['message', 'codigo', 'tipo_cuenta'],
    properties: [
        new OA\Property(property: 'message', type: 'string', example: 'Ya tienes una cuenta de cliente. Inicia sesión o recupera tu acceso.'),
        new OA\Property(property: 'codigo', type: 'string', enum: ['cuenta_ya_registrada'], example: 'cuenta_ya_registrada'),
        new OA\Property(property: 'tipo_cuenta', description: 'Tipo de la cuenta que ya existe.', type: 'string', enum: ['cliente', 'proveedor'], example: 'cliente'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'ErrorDeCodigo',
    title: 'Error de código de un solo uso',
    description: 'Respuesta de los códigos de verificación (ADR 0046, puntos 27 a 30). `codigo_invalido` (422) cubre cuenta inexistente, código errado, vencido, usado o con los intentos agotados, sin distinguirlos. `canal_no_disponible` (503) dice que el medio no tiene adaptador o no está configurado; la app ofrece otro. `demasiados_codigos` y `reenvio_demasiado_pronto` (429, con `Retry-After`) dicen que la cuenta agotó su cupo de códigos o pidió otro por el mismo canal hace menos de 30 segundos. Con el celular verificado (ADR 0082): `token_de_verificacion_invalido` y `verificacion_de_telefono_requerida` (422), `sin_cuenta` (404) y `cuenta_deshabilitada` (403).',
    required: ['message', 'codigo'],
    properties: [
        new OA\Property(property: 'message', type: 'string', example: 'El código no es válido o venció. Pide uno nuevo.'),
        new OA\Property(property: 'codigo', type: 'string', enum: ['codigo_invalido', 'canal_no_disponible', 'sin_destino', 'demasiados_codigos', 'reenvio_demasiado_pronto', 'token_de_verificacion_invalido', 'verificacion_de_telefono_requerida', 'sin_cuenta', 'cuenta_deshabilitada'], example: 'codigo_invalido'),
        new OA\Property(property: 'canal', description: 'Solo en `canal_no_disponible`: el canal que falló.', type: 'string', enum: ['correo'], nullable: true, example: 'correo'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'Eliminacion',
    title: 'Eliminación de cuenta',
    description: 'Solicitud de eliminar la cuenta (ADR 0047). `solicitada`: dentro de la gracia se puede cancelar; `pospuesta`: vencida la gracia algo la impide todavía y se reintenta cada día (`motivo_posposicion`); `cancelada`: la persona conservó su cuenta; `ejecutada`: los datos personales ya se anonimizaron.',
    required: ['estado', 'solicitada_en', 'ejecutar_desde', 'cancelada_en', 'motivo_posposicion'],
    properties: [
        new OA\Property(property: 'estado', type: 'string', enum: ['solicitada', 'pospuesta', 'cancelada', 'ejecutada'], example: 'solicitada'),
        new OA\Property(property: 'solicitada_en', type: 'string', format: 'date-time'),
        new OA\Property(property: 'ejecutar_desde', description: 'Hasta esta fecha la persona puede arrepentirse; después la tarea diaria la ejecuta.', type: 'string', format: 'date-time'),
        new OA\Property(property: 'cancelada_en', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'motivo_posposicion', description: 'Solo si está `pospuesta`: los motivos que la impiden, separados por coma.', type: 'string', nullable: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'PendienteDeEliminacion',
    title: 'Pendiente de la pantalla de bloqueo al eliminar la cuenta',
    description: 'Un impedimento para eliminar la cuenta con la acción que lo resuelve (ADR 0099 §D). La pantalla de bloqueo es esta lista, no solo un aviso.',
    required: ['motivo', 'accion'],
    properties: [
        new OA\Property(property: 'motivo', type: 'string', enum: ['servicio_en_curso', 'reclamo_propio_abierto', 'reclamo_de_contraparte_abierto', 'operadores_vinculados'], example: 'servicio_en_curso'),
        new OA\Property(
            property: 'accion',
            description: '`dar_de_baja_trabajos`: cuenta de proveedor, `GET`/`POST /api/cuenta/trabajos-en-curso/baja`. `finalizar_o_rescindir_servicio`: cuenta de cliente, servicio por servicio. '
                .'`retirar_reclamo`: `POST /api/reclamos/{id}/retirar`. `esperar_reclamo` y `pedir_cambio_de_encargado`: sin acción propia en la API.',
            type: 'string',
            enum: ['dar_de_baja_trabajos', 'finalizar_o_rescindir_servicio', 'retirar_reclamo', 'esperar_reclamo', 'pedir_cambio_de_encargado'],
            example: 'dar_de_baja_trabajos',
        ),
    ],
    type: 'object',
)]
final class DocumentacionApi
{
    // Intencionalmente vacía: existe solo como ancla de los atributos OpenAPI.
}
