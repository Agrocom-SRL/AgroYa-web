<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Resources;

use App\Dominios\Solicitudes\Dominio\CamposEditables;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\HistorialSolicitud;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use App\Dominios\Solicitudes\Infraestructura\PropuestasPendientes;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use OpenApi\Attributes as OA;

/** @mixin SolicitudServicio */
#[OA\Schema(
    schema: 'CalificacionDeLaSolicitud',
    title: 'Estado de la calificación de una solicitud',
    description: 'Si quien consulta aún puede calificar el trabajo y hasta cuándo; el servidor aplica la misma regla que `GET /api/solicitudes/{id}/calificaciones` (plazo de 7 días desde `finalizada_en` o `rescindida_en`, y aún queda a quién calificar) y la app no la replica. '
        .'En una solicitud que no terminó ni se rescindió: `puede_calificar` falso y `vence_en` nulo. Para el cliente, `ya_califico` es verdadero cuando ya calificó a todos los que puede calificar (el proveedor y, si hay, el operador).',
    required: ['puede_calificar', 'vence_en', 'ya_califico'],
    properties: [
        new OA\Property(property: 'puede_calificar', type: 'boolean', example: true),
        new OA\Property(property: 'vence_en', description: 'Cuándo se cierra el plazo de calificación; nulo si la solicitud no se puede calificar.', type: 'string', format: 'date-time', nullable: true, example: '2026-12-15T12:00:00+00:00'),
        new OA\Property(property: 'ya_califico', type: 'boolean', example: false),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'AccionesDeLaSolicitud',
    title: 'Acciones disponibles sobre una solicitud',
    description: 'Lo que el servidor deja hacer al cliente dueño ahora mismo. Solo viaja en las respuestas del cliente.',
    required: ['puede_republicar', 'puede_editar', 'campos_editables'],
    properties: [
        new OA\Property(property: 'puede_republicar', type: 'boolean', example: true),
        new OA\Property(property: 'puede_editar', description: 'La solicitud es del cliente que consulta y está en `borrador`, `abierta` o `con_ofertas` (`PATCH /api/solicitudes/{id}`, ADR 0065). Desde `adjudicada` es falso.', type: 'boolean', example: true),
        new OA\Property(property: 'campos_editables', description: 'Los campos que el cliente puede enviar al editar, según el estado; vacía si `puede_editar` es falso. La app solo muestra editable lo que esta lista diga. Un cambio en `terreno_id`, `hectareas_solicitadas`, `tipo_aplicacion`, `cultivo`, `numero_aplicaciones` o `tipo_insumo` cierra las ofertas vigentes; los demás las dejan.', type: 'array', items: new OA\Items(type: 'string', example: 'hectareas_solicitadas')),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'SolicitudServicio',
    title: 'Solicitud de servicio',
    description: 'La unidad de negocio del marketplace (especificación §4.2, ADR 0027). Hectáreas, precios y montos son decimales exactos en string. '
        .'`precio_ha_propuesto` lo fija el cliente; `precio_ha_acordado` queda fijo al adjudicar; `monto_final` (hectáreas ejecutadas × precio acordado) se congela al finalizar y es lo que el cliente paga fuera de la app. `terreno` e `historial` solo viajan en el detalle.',
    required: ['id', 'uuid_cliente', 'terreno_id', 'tipo_aplicacion', 'hectareas_solicitadas', 'producto_indicado', 'aporta_producto', 'urgente', 'estado'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 31),
        new OA\Property(property: 'uuid_cliente', description: 'Nace en el dispositivo; hace idempotente la creación.', type: 'string', format: 'uuid'),
        new OA\Property(property: 'terreno_id', type: 'integer', example: 12),
        new OA\Property(property: 'tipo_aplicacion', type: 'string', enum: ['herbicida', 'insecticida', 'fungicida', 'fertilizante_foliar', 'desecante', 'otro']),
        new OA\Property(property: 'hectareas_solicitadas', type: 'string', example: '80.0000'),
        new OA\Property(property: 'cultivo', type: 'string', nullable: true, example: 'Soya'),
        new OA\Property(property: 'producto_indicado', description: 'Texto libre (marca, dosis). Si el cliente solo marcó `productos`, el servidor lo arma con sus nombres.', type: 'string', example: 'Glifosato 480 SL, 2 L/ha'),
        new OA\Property(property: 'aporta_producto', type: 'string', enum: ['cliente', 'proveedor']),
        new OA\Property(property: 'ventana_desde', description: 'Fecha deseada de fumigación: inicio. Opcional; no vence nada (nulo si el cliente no pidió fecha).', type: 'string', format: 'date', nullable: true, example: '2026-12-01'),
        new OA\Property(property: 'ventana_hasta', description: 'Fecha deseada de fumigación: fin. Opcional.', type: 'string', format: 'date', nullable: true, example: '2026-12-10'),
        new OA\Property(property: 'urgente', description: 'La declara el cliente; el servidor nunca la deduce.', type: 'boolean', example: false),
        new OA\Property(property: 'fecha_limite', description: 'Fecha límite de la urgencia (obligatoria si `urgente`; nula si no lo es).', type: 'string', format: 'date', nullable: true, example: '2026-12-08'),
        new OA\Property(property: 'motivo_urgencia', description: 'Por qué es urgente (opcional; nulo si no es urgente). Catálogo en `GET /api/catalogos/urgencia`.', type: 'string', enum: ['plaga', 'siembra', 'cosecha', 'clima', 'otro'], nullable: true),
        new OA\Property(property: 'tipo_insumo', description: 'Si el producto es líquido o sólido (HU-79). Nulo en solicitudes creadas sin él.', type: 'string', enum: ['liquido', 'solido'], nullable: true),
        new OA\Property(property: 'productos', description: 'Códigos de los productos marcados, del catálogo de su tipo de insumo (`GET /api/catalogos/productos`). Vacío si el cliente no marcó ninguno; `producto_indicado` sigue siendo el texto libre.', type: 'array', items: new OA\Items(type: 'string', enum: ['insecticida', 'herbicida', 'fungicida', 'fertilizante', 'coadyuvante', 'antiespumante', 'semilla_pasto'])),
        new OA\Property(property: 'numero_aplicaciones', description: 'Cuántas aplicaciones pide el cliente (1 a `negociacion.aplicaciones_maximas`, 3).', type: 'integer', minimum: 1, nullable: true, example: 2),
        new OA\Property(property: 'amplia_a_otros_departamentos', description: 'El cliente abrió la solicitud a operadores de otros departamentos (ADR 0099, B); por defecto false. Con false, el aviso solo sale a quienes declararon el departamento de la solicitud entre los suyos.', type: 'boolean', example: false),
        new OA\Property(property: 'limpieza', description: 'Limpieza del terreno (HU-73), congelada en la solicitud: la que envía el cliente o, si no, la del terreno.', type: 'string', enum: ['limpio', 'algunos_obstaculos', 'muchos_obstaculos'], nullable: true),
        new OA\Property(property: 'disposicion_lotes', description: 'Disposición de los lotes a fumigar: todo junto (`continuos`), en lotes separados pero cercanos (`separados`) o en lotes distantes entre sí (`distantes`). La declara el cliente para que el operador cotice; opcional, nula si no la dio.', type: 'string', enum: ['continuos', 'separados', 'distantes'], nullable: true),
        new OA\Property(property: 'detalle_hectareas', description: 'Detalle libre del cliente sobre las hectáreas (máximo 500); nulo si no escribió nada.', type: 'string', maxLength: 500, nullable: true),
        new OA\Property(property: 'observaciones', type: 'string', nullable: true),
        new OA\Property(property: 'precio_ha_propuesto', description: 'Precio por hectárea que propone el cliente.', type: 'string', nullable: true, example: '125.0000'),
        new OA\Property(property: 'justificacion_precio', description: 'Texto opcional (hasta 500 caracteres, sin HTML) con que el cliente explica el precio que propone; lo escribe solo el cliente y lo ve el proveedor.', type: 'string', nullable: true, example: 'Es la tarifa de la zona del año pasado.'),
        new OA\Property(property: 'precio_ha_acordado', description: 'Precio de la oferta adjudicada.', type: 'string', nullable: true, example: '118.0000'),
        new OA\Property(property: 'monto_estimado', description: 'Total estimado: hectáreas solicitadas por el precio vigente (el propuesto y, tras adjudicar, el acordado). Lo calcula el servidor con decimal exacto y es de solo lectura: si una app lo envía, se ignora.', type: 'string', nullable: true, example: '9440.00'),
        new OA\Property(property: 'hectareas_ejecutadas', type: 'string', nullable: true, example: '78.5000'),
        new OA\Property(property: 'porcentaje_avance', type: 'string', example: '65.00'),
        new OA\Property(property: 'monto_final', description: 'Se congela al finalizar: hectáreas ejecutadas por el precio acordado.', type: 'string', nullable: true),
        new OA\Property(property: 'estado', type: 'string', enum: ['borrador', 'abierta', 'con_ofertas', 'adjudicada', 'en_ejecucion', 'finalizada', 'calificada', 'cancelada', 'en_reclamo']),
        new OA\Property(property: 'oferta_adjudicada_id', type: 'integer', nullable: true),
        new OA\Property(property: 'proveedor_id', type: 'integer', nullable: true),
        new OA\Property(property: 'publicada_en', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'motivo_cancelacion', type: 'string', nullable: true),
        new OA\Property(property: 'cancelada_por', type: 'string', enum: ['cliente', 'proveedor', 'administrador', 'sistema'], nullable: true),
        new OA\Property(property: 'rescindida_por', description: 'Quién rescindió el servicio adjudicado o en ejecución (ADR 0052). Nulo si no se rescindió. La solicitud queda `cancelada` y la parte que rescinde recibe una penalización; `mutuo` es el trabajo terminado de común acuerdo (ADR 0058), sin penalización.', type: 'string', enum: ['cliente', 'proveedor', 'mutuo'], nullable: true),
        new OA\Property(property: 'inicio_desde', description: 'Rango de inicio acordado, congelado al adjudicar (ADR 0058): primer día en que puede empezar el trabajo. Nulo si la solicitud no tenía fecha deseada. Solo cambia por una reprogramación aceptada.', type: 'string', format: 'date', nullable: true, example: '2026-12-01'),
        new OA\Property(property: 'inicio_hasta', description: 'Último día del rango de inicio acordado.', type: 'string', format: 'date', nullable: true, example: '2026-12-10'),
        new OA\Property(property: 'iniciada_en', description: 'Cuándo una de las partes marcó «Trabajo iniciado» (`POST /api/solicitudes/{id}/iniciado`). El sistema nunca lo marca solo.', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'iniciada_por', description: 'Quién marcó «Trabajo iniciado».', type: 'string', enum: ['cliente', 'proveedor'], nullable: true),
        new OA\Property(property: 'rescision_causa', description: 'Causa con que se rescindió (ADR 0058). Nula si no se rescindió.', type: 'string', enum: ['propia', 'fuerza_mayor', 'incumplimiento_contraparte', 'mutuo_acuerdo'], nullable: true),
        new OA\Property(property: 'rescision_tramo', description: 'Tramo que calculó el servidor al rescindir (decide el peso y los puntos). Nulo si no se rescindió o fue de mutuo acuerdo.', type: 'string', enum: ['gracia', 'anticipada', 'cercana', 'iniciada', 'sin_tramo'], nullable: true),
        new OA\Property(property: 'reprogramacion_pendiente', nullable: true, allOf: [new OA\Schema(ref: '#/components/schemas/ReprogramacionPendiente')]),
        new OA\Property(property: 'rescision_mutua_pendiente', nullable: true, allOf: [new OA\Schema(ref: '#/components/schemas/RescisionMutuaPendiente')]),
        new OA\Property(property: 'motivo_rescision', description: 'Motivo que escribió quien rescindió (10 a 500 caracteres). Nulo si no se rescindió o si quien consulta es la contraparte de quien rescindió: solo lo ve quien rescindió (o las dos partes, si fue de mutuo acuerdo) y el panel (decisión del 21/12/2026).', type: 'string', nullable: true),
        new OA\Property(property: 'rescindida_en', description: 'Cuándo se rescindió; desde ahí corre el plazo de calificación. Nulo si no se rescindió.', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'departamento_codigo', description: 'Ubicación congelada al publicar: código INE del departamento. Nulo en `borrador`.', type: 'string', nullable: true, example: '07'),
        new OA\Property(property: 'provincia_codigo', description: 'Ubicación congelada al publicar: código INE de la provincia.', type: 'string', nullable: true, example: '0702'),
        new OA\Property(property: 'municipio', description: 'Texto de referencia copiado del terreno al publicar.', type: 'string', nullable: true),
        new OA\Property(property: 'consecuencia_aplicada', description: 'Solo en la respuesta de `POST /api/solicitudes/{id}/rescindir`: la consecuencia que se aplicó a quien rescindió (tramo, peso, puntos, estado firme o provisional). Nunca se muestra la de la contraparte.', ref: '#/components/schemas/ConsecuenciaDeRescision'),
        new OA\Property(property: 'oferta_adjudicada', description: 'Solo en el listado (`GET /api/solicitudes`): el proveedor de la oferta adjudicada, con su nombre y teléfono (el cliente ya los recibe al adjudicar); nulo mientras no hay oferta adjudicada.', properties: [
            new OA\Property(property: 'id', type: 'integer'),
            new OA\Property(property: 'proveedor_id', type: 'integer'),
            new OA\Property(property: 'proveedor_nombre', type: 'string'),
            new OA\Property(property: 'proveedor_telefono', type: 'string', nullable: true),
        ], type: 'object', nullable: true),
        new OA\Property(property: 'puntaje_cliente', description: 'Solo en el listado: las estrellas (1 a 5) que el cliente dio al servicio; nulo si aún no calificó.', type: 'integer', nullable: true),
        new OA\Property(property: 'calificacion', description: 'En el listado y el detalle del cliente (`GET /api/solicitudes`, `GET /api/solicitudes/{id}`): si el cliente aún puede calificar este trabajo terminado o rescindido, hasta cuándo y si ya calificó. Las demás respuestas con esta solicitud no lo traen.', ref: '#/components/schemas/CalificacionDeLaSolicitud'),
        new OA\Property(property: 'acciones', description: 'Qué puede hacer ahora el cliente dueño con esta solicitud; lo decide el servidor y la app no replica la regla. `puede_republicar`: está `cancelada`, el terreno existe y aún no se republicó (`POST /api/solicitudes/{id}/republicar`). `puede_editar` y `campos_editables`: se puede editar antes de adjudicar (`PATCH /api/solicitudes/{id}`). Siempre falso (y la lista vacía) para quien no es el dueño. Las acciones nuevas se suman acá; `calificacion.puede_calificar` se queda donde está.', ref: '#/components/schemas/AccionesDeLaSolicitud'),
        new OA\Property(property: 'republicada_de_id', description: 'Si esta solicitud es la copia de una cancelada (`POST /api/solicitudes/{id}/republicar`), el id de la cancelada; si no, nulo.', type: 'integer', nullable: true),
        new OA\Property(property: 'republicada_en_id', description: 'Si esta cancelada ya se republicó, el id de la solicitud nueva; si no, nulo.', type: 'integer', nullable: true),
        new OA\Property(property: 'ofertas_vigentes', description: 'Solo en el listado: cuántas ofertas vigentes tiene la solicitud.', type: 'integer', example: 2),
        new OA\Property(property: 'contactos_del_operador', description: 'En el listado y el detalle del cliente, solo con la solicitud adjudicada: los contactos de referencia del operador (ADR 0109). Ausente en las demás respuestas; lista vacía si no registró ninguno. Vacía pasados 30 días (configurable) desde que el trabajo terminó o se rescindió; con un reclamo, desde que se resuelve.', type: 'array', items: new OA\Items(ref: '#/components/schemas/ContactoDeLaOtraParte')),
        new OA\Property(property: 'terreno', ref: '#/components/schemas/Terreno'),
        new OA\Property(property: 'historial', type: 'array', items: new OA\Items(ref: '#/components/schemas/HistorialSolicitud')),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'HistorialSolicitud',
    title: 'Paso del historial de una solicitud',
    description: 'Cada transición deja una fila inmutable con quién, por qué y cuándo (ADR 0027, punto 4).',
    required: ['estado_nuevo', 'origen', 'creado_en'],
    properties: [
        new OA\Property(property: 'estado_anterior', type: 'string', nullable: true),
        new OA\Property(property: 'estado_nuevo', type: 'string'),
        new OA\Property(property: 'origen', type: 'string', enum: ['cliente', 'proveedor', 'administrador', 'sistema']),
        new OA\Property(property: 'motivo', description: 'Nulo en el paso que registra una rescisión si quien consulta es la contraparte de quien rescindió: solo lo ve quien rescindió (o las dos partes, si fue de mutuo acuerdo) y el panel (decisión del 21/12/2026). Los demás pasos siempre lo muestran.', type: 'string', nullable: true),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'ResumenDeSolicitudes',
    title: 'Resumen del historial del cliente',
    description: 'Se calcula sobre TODAS las solicitudes del cliente, no sobre la página ni sobre los filtros. Hectáreas como decimal exacto en string (4 decimales). '
        .'Una solicitud terminada cuenta en el mes de su fecha deseada (`ventana_desde`) o, si no pidió fecha, en el de su creación.',
    required: ['hectareas_fumigadas', 'hectareas_por_mes', 'conteos'],
    properties: [
        new OA\Property(property: 'hectareas_fumigadas', description: 'Hectáreas ejecutadas de las solicitudes `finalizada` y `calificada`.', type: 'string', example: '312.5000'),
        new OA\Property(property: 'hectareas_por_mes', description: 'Los últimos 12 meses (el actual incluido), del más antiguo al más reciente; los meses sin servicios van en cero.', type: 'array', items: new OA\Items(
            required: ['mes', 'hectareas'],
            properties: [
                new OA\Property(property: 'mes', type: 'string', example: '2026-11'),
                new OA\Property(property: 'hectareas', type: 'string', example: '80.0000'),
            ],
            type: 'object',
        )),
        new OA\Property(property: 'conteos', description: 'Cuántas solicitudes entran en cada filtro de la app: `todas`; `activas` (todas menos `calificada` y `cancelada`); `terminadas` (`finalizada` y `calificada`).', required: ['todas', 'activas', 'terminadas'], properties: [
            new OA\Property(property: 'todas', type: 'integer', example: 9),
            new OA\Property(property: 'activas', type: 'integer', example: 4),
            new OA\Property(property: 'terminadas', type: 'integer', example: 5),
        ], type: 'object'),
    ],
    type: 'object',
)]
final class SolicitudServicioResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid_cliente' => $this->uuid_cliente,
            'terreno_id' => $this->terreno_id,
            'tipo_aplicacion' => $this->tipo_aplicacion->value,
            'hectareas_solicitadas' => $this->hectareas_solicitadas,
            'cultivo' => $this->cultivo,
            'producto_indicado' => $this->producto_indicado,
            'aporta_producto' => $this->aporta_producto->value,
            'ventana_desde' => $this->ventana_desde?->toDateString(),
            'ventana_hasta' => $this->ventana_hasta?->toDateString(),
            'urgente' => $this->urgente,
            'fecha_limite' => $this->fecha_limite?->toDateString(),
            'motivo_urgencia' => $this->motivo_urgencia?->value,
            'tipo_insumo' => $this->tipo_insumo?->value,
            'productos' => $this->productos ?? [],
            'numero_aplicaciones' => $this->numero_aplicaciones,
            'limpieza' => $this->limpieza?->value,
            'disposicion_lotes' => $this->disposicion_lotes?->value,
            'detalle_hectareas' => $this->detalle_hectareas,
            'amplia_a_otros_departamentos' => (bool) $this->amplia_a_otros_departamentos,
            'observaciones' => $this->observaciones,
            'precio_ha_propuesto' => $this->precio_ha_propuesto,
            'justificacion_precio' => $this->justificacion_precio,
            'precio_ha_acordado' => $this->precio_ha_acordado,
            'monto_estimado' => $this->monto_estimado,
            'hectareas_ejecutadas' => $this->hectareas_ejecutadas,
            'porcentaje_avance' => $this->porcentaje_avance,
            'monto_final' => $this->monto_final,
            'estado' => $this->estado->value,
            'oferta_adjudicada_id' => $this->oferta_adjudicada_id,
            'proveedor_id' => $this->proveedor_id,
            'publicada_en' => $this->publicada_en?->toIso8601String(),
            'motivo_cancelacion' => $this->motivo_cancelacion,
            'cancelada_por' => $this->cancelada_por?->value,
            'rescindida_por' => $this->rescindida_por?->value,
            // Quien rescindió ve su propio motivo (y las dos partes si fue de mutuo acuerdo); la contraparte, no (decisión del 21/12/2026).
            // Este recurso lo arman tanto el cliente (`SolicitudesController`) como el proveedor adjudicado (`TrabajoController`).
            'motivo_rescision' => $this->motivoRescisionVisible($request) ? $this->motivo_rescision : null,
            'rescindida_en' => $this->rescindida_en?->toIso8601String(),
            'inicio_desde' => $this->inicio_desde?->toDateString(),
            'inicio_hasta' => $this->inicio_hasta?->toDateString(),
            'iniciada_en' => $this->iniciada_en?->toIso8601String(),
            'iniciada_por' => $this->iniciada_por,
            'rescision_causa' => $this->rescision_causa,
            'rescision_tramo' => $this->rescision_tramo,
            'reprogramacion_pendiente' => PropuestasPendientes::reprogramacion($this->resource),
            'rescision_mutua_pendiente' => PropuestasPendientes::rescisionMutua($this->resource),
            'departamento_codigo' => $this->departamento_codigo,
            'provincia_codigo' => $this->provincia_codigo,
            'municipio' => $this->municipio,
            'consecuencia_aplicada' => $this->when(array_key_exists('consecuencia_aplicada', $this->getAttributes()), fn () => $this->getAttributes()['consecuencia_aplicada']),
            'oferta_adjudicada' => $this->when(array_key_exists('oferta_adjudicada', $this->getAttributes()), fn () => $this->getAttributes()['oferta_adjudicada']),
            'puntaje_cliente' => $this->when(array_key_exists('puntaje_cliente', $this->getAttributes()), fn () => $this->getAttributes()['puntaje_cliente']),
            'calificacion' => $this->when(array_key_exists('calificacion', $this->getAttributes()), fn () => $this->getAttributes()['calificacion']),
            'acciones' => $this->acciones($request),
            'republicada_de_id' => $this->republicada_de_id,
            'republicada_en_id' => $this->republicada_en_id,
            'ofertas_vigentes' => $this->when(array_key_exists('ofertas_vigentes', $this->getAttributes()), fn () => $this->getAttributes()['ofertas_vigentes']),
            'contactos_del_operador' => $this->when(array_key_exists('contactos_del_operador', $this->getAttributes()), fn () => $this->getAttributes()['contactos_del_operador']),
            'terreno' => $this->whenLoaded('terreno', fn () => new TerrenoResource($this->terreno)),
            'historial' => $this->whenLoaded('historial', fn () => $this->historial->map(fn (HistorialSolicitud $paso): array => [
                'estado_anterior' => $paso->estado_anterior?->value,
                'estado_nuevo' => $paso->estado_nuevo->value,
                'origen' => $paso->origen->value,
                // El paso que registra la rescisión repite la misma regla que `motivo_rescision` (decisión del 21/12/2026).
                'motivo' => $this->motivoDelPasoVisible($paso, $request) ? $paso->motivo : null,
                'creado_en' => $paso->created_at->toIso8601String(),
            ])->all()),
        ];
    }

    /** @return array{puede_republicar: bool, puede_editar: bool, campos_editables: list<string>} */
    private function acciones(Request $request): array
    {
        $esDelCliente = $this->esDelClienteQueConsulta($request);
        $campos = $esDelCliente ? CamposEditables::paraEstado($this->estado) : [];

        return [
            'puede_republicar' => $esDelCliente && $this->puedeRepublicar(),
            'puede_editar' => $campos !== [],
            'campos_editables' => $campos,
        ];
    }

    /** Cancelada, con su terreno todavía y sin republicar (ADR 0064). */
    private function puedeRepublicar(): bool
    {
        return $this->estado === EstadoSolicitud::Cancelada && $this->republicada_en_id === null && $this->resource->terreno()->exists();
    }

    /**
     * El paso del historial que registra la rescisión (la transición a `cancelada` cuyo `origen` es quien
     * rescindió) oculta su motivo a la contraparte igual que `motivo_rescision`; cualquier otro paso del
     * historial (incluida una cancelación sin rescisión) muestra su motivo siempre.
     */
    private function motivoDelPasoVisible(HistorialSolicitud $paso, Request $request): bool
    {
        $esElPasoDeLaRescision = $this->rescindida_por !== null
            && $paso->estado_nuevo === EstadoSolicitud::Cancelada
            && $paso->origen->value === $this->rescindida_por->value;

        return ! $esElPasoDeLaRescision || $this->motivoRescisionVisible($request);
    }

    /**
     * Si quien consulta puede ver el motivo de la rescisión: quien rescindió (o las dos partes, si fue de
     * mutuo acuerdo), nunca la contraparte (decisión del 21/12/2026). Nulo si no se rescindió.
     */
    private function motivoRescisionVisible(Request $request): bool
    {
        return match ($this->rescindida_por?->value) {
            null => false,
            'mutuo' => true,
            'cliente' => $this->esDelClienteQueConsulta($request),
            default => ! $this->esDelClienteQueConsulta($request),
        };
    }

    /** El dueño se resuelve una sola vez por petición. */
    private function esDelClienteQueConsulta(Request $request): bool
    {
        $usuarioId = Auth::guard('sanctum')->id();
        if ($usuarioId === null) {
            return false;
        }

        if (! $request->attributes->has('cliente_id_de_la_cuenta')) {
            $request->attributes->set('cliente_id_de_la_cuenta', Cliente::query()->where('usuario_id', $usuarioId)->value('id'));
        }

        return $request->attributes->get('cliente_id_de_la_cuenta') === $this->cliente_id;
    }
}
