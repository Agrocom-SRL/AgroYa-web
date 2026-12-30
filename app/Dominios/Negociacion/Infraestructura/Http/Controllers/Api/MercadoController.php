<?php

namespace App\Dominios\Negociacion\Infraestructura\Http\Controllers\Api;

use App\Dominios\Negociacion\Aplicacion\MercadoDeSolicitudes;
use App\Dominios\Negociacion\Dominio\Excepciones\NegociacionInvalida;
use App\Dominios\Negociacion\Infraestructura\Http\RespuestaDeNegociacion;
use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * El mapa de solicitudes abiertas del operador (`negociacion-contrato.md` §8): todas las
 * solicitudes `abierta` y `con_ofertas` de Santa Cruz con filtros del usuario, sin radio
 * fijo de operación y sin datos privados del cliente. Requiere red.
 */
#[OA\Tag(name: 'Mercado', description: 'El operador ve en un mapa las solicitudes abiertas para decidir a cuáles ofertar.')]
#[OA\Schema(
    schema: 'SolicitudAbierta',
    title: 'Solicitud abierta (mapa)',
    description: 'Lo que un operador ve de una solicitud antes de ofertar. Nunca incluye nombre, teléfono, documento ni dirección del cliente, ni los precios de las ofertas de otros proveedores.',
    required: ['id', 'hectareas_solicitadas', 'precio_ha_propuesto', 'ofertas_vigentes'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 31),
        new OA\Property(property: 'centro', description: 'Centroide de los lotes, o el punto si la propiedad se marcó con un punto.', properties: [new OA\Property(property: 'latitud', type: 'number', example: -17.7833), new OA\Property(property: 'longitud', type: 'number', example: -63.1821)], type: 'object', nullable: true),
        new OA\Property(property: 'hectareas_solicitadas', type: 'string', example: '80.0000'),
        new OA\Property(property: 'precio_ha_propuesto', type: 'string', example: '125.0000'),
        new OA\Property(property: 'monto_estimado', description: 'Total estimado: hectáreas por precio propuesto. Lo calcula el servidor y es de solo lectura.', type: 'string', nullable: true, example: '10000.00'),
        new OA\Property(property: 'departamento_codigo', description: 'Código INE del departamento de la solicitud (`GET /api/catalogos/ubicaciones`).', type: 'string', nullable: true, example: '07'),
        new OA\Property(property: 'en_otro_departamento', description: 'true si la solicitud llega por ampliación del cliente: la cuenta declaró sus departamentos (`nuevas_solicitudes.departamentos_trabajo`) y el de la solicitud no es uno de ellos. Calculado por el servidor para la cuenta que pregunta.', type: 'boolean', example: false),
        new OA\Property(property: 'provincia_codigo', description: 'Código INE de la provincia, del mismo departamento.', type: 'string', nullable: true, example: '0702'),
        new OA\Property(property: 'cultivo', type: 'string', nullable: true),
        new OA\Property(property: 'categoria_cultivo', description: 'Solo en la lista: categoría del catálogo de cultivos del cultivo de la solicitud (`cultivo` o `pastura`), comparando nombres sin distinguir mayúsculas; nula si el cultivo no está en el catálogo.', type: 'string', enum: ['cultivo', 'pastura'], nullable: true),
        new OA\Property(property: 'tipo_aplicacion', type: 'string'),
        new OA\Property(property: 'ventana_desde', description: 'Fecha deseada (opcional; nulo si el cliente no pidió fecha).', type: 'string', format: 'date', nullable: true),
        new OA\Property(property: 'ventana_hasta', type: 'string', format: 'date', nullable: true),
        new OA\Property(property: 'ofertas_vigentes', description: 'Cuántas ofertas vigentes tiene (sin sus precios).', type: 'integer'),
        new OA\Property(property: 'mi_negociacion', description: 'Estado de la última oferta de mi proveedor, o null si no oferté.', type: 'string', nullable: true),
        new OA\Property(property: 'publicada_en', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'cumplimiento_cliente', description: 'Cuánto cumple el cliente con sus trabajos (ADR 0058): porcentaje desde 5 trabajos y `nivel` `nuevo`, `normal` o `bajo`. El operador lo ve antes de ofertar; no revela nada más del cliente.', ref: '#/components/schemas/Cumplimiento'),
        new OA\Property(property: 'dias_restantes', description: 'Días que faltan para la fecha límite de una solicitud urgente (0: hoy es el último día), contados por el servidor; nulo si no es urgente, no tiene fecha límite o ya pasó. La app no calcula días.', type: 'integer', nullable: true, example: 3),
        new OA\Property(property: 'foto_portada_url', description: 'URL firmada de corta vida (relativa, se une a la base de la app) de la primera foto del estado del terreno; nula si no tiene fotos. Solo una: el resto va en el detalle (`terreno.fotos`).', type: 'string', nullable: true),
        new OA\Property(property: 'urgente', description: 'Verdadero si el cliente marcó la solicitud como urgente. En la lista y en el detalle (filtro rápido `urgente` de la app).', type: 'boolean'),
        new OA\Property(property: 'producto_indicado', description: 'Solo en el detalle.', type: 'string'),
        new OA\Property(property: 'aporta_producto', description: 'Solo en el detalle.', type: 'string'),
        new OA\Property(property: 'fecha_limite', description: 'Solo en el detalle: fecha límite que declaró el cliente si es urgente; nula si no lo es.', type: 'string', format: 'date', nullable: true),
        new OA\Property(property: 'motivo_urgencia', description: 'Solo en el detalle.', type: 'string', enum: ['plaga', 'siembra', 'cosecha', 'clima', 'otro'], nullable: true),
        new OA\Property(property: 'tipo_insumo', description: 'Solo en el detalle: líquido o sólido.', type: 'string', enum: ['liquido', 'solido'], nullable: true),
        new OA\Property(property: 'productos', description: 'Solo en el detalle: códigos del catálogo de productos (`GET /api/catalogos/productos`).', type: 'array', items: new OA\Items(type: 'string', enum: ['insecticida', 'herbicida', 'fungicida', 'fertilizante', 'coadyuvante', 'antiespumante', 'semilla_pasto'])),
        new OA\Property(property: 'numero_aplicaciones', description: 'Solo en el detalle.', type: 'integer', nullable: true),
        new OA\Property(property: 'limpieza', description: 'Solo en el detalle: limpieza del terreno congelada en la solicitud.', type: 'string', enum: ['limpio', 'algunos_obstaculos', 'muchos_obstaculos'], nullable: true),
        new OA\Property(property: 'disposicion_lotes', description: 'En la lista y en el detalle: disposición de los lotes a fumigar que declaró el cliente (todo junto, separados o distantes entre sí), para que el operador cotice. Nula si no la dio.', type: 'string', enum: ['continuos', 'separados', 'distantes'], nullable: true),
        new OA\Property(property: 'detalle_hectareas', description: 'Detalle libre del cliente sobre las hectáreas (máximo 500); nulo si no escribió nada.', type: 'string', maxLength: 500, nullable: true),
        new OA\Property(property: 'observaciones', description: 'Solo en el detalle.', type: 'string', nullable: true),
        new OA\Property(property: 'puede_ofertar', description: 'Solo en el detalle: `false` si tu trabajo en marcha no te deja tomar esta solicitud (un trabajo a la vez, ADR 0118). No considera otras condiciones para ofertar.', type: 'boolean'),
        new OA\Property(property: 'justificacion_precio', description: 'Solo en el detalle: texto del cliente (hasta 500 caracteres) que explica el precio que propone; nulo si no escribió nada.', type: 'string', nullable: true),
        new OA\Property(property: 'terreno', description: 'En la lista, solo `{nombre}` (nombre de la propiedad, que el proveedor ya ve antes de ofertar). En el detalle: nombre, hectáreas, `geometria` GeoJSON de los lotes, referencias de acceso, colindantes sensibles, acceso difícil y `fotos` del estado del terreno con URL firmada de corta vida (se piden sin token).', type: 'object', nullable: true),
    ],
    type: 'object',
)]
final class MercadoController
{
    use ActuaDeLaCuenta;

    public function __construct(
        private readonly IdentidadOperarioToken $identidad,
        private readonly MercadoDeSolicitudes $mercado,
    ) {}

    #[OA\Get(
        path: '/api/solicitudes-abiertas',
        operationId: 'listarSolicitudesAbiertas',
        description: 'Las solicitudes `abierta` y `con_ofertas`, para pintar el mapa. Todos los filtros son del usuario: no hay un radio fijo de operación. Paginación por cursor opaco (`siguiente_cursor`). '
            .'Lo ve la cuenta de proveedor u operador aprobada, en revisión (`pendiente`) o con algo por corregir (`rechazado`), tenga o no un equipo apto (ADR 0094): la aprobación solo frena ofertar (`cuenta_no_aprobada`). Una cuenta suspendida, dada de baja o que no es de proveedor responde 403 `proveedor_no_habilitado`.',
        summary: 'Mapa de solicitudes abiertas',
        security: [['tokenDispositivo' => []]],
        tags: ['Mercado'],
        parameters: [
            new OA\Parameter(name: 'bbox', in: 'query', required: false, description: 'Encuadre del mapa: `oeste,sur,este,norte`.', schema: new OA\Schema(type: 'string', example: '-64.5,-18.5,-61.0,-16.5')),
            new OA\Parameter(name: 'hectareas_min', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'hectareas_max', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'precio_ha_min', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'precio_ha_max', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'fecha_hasta', in: 'query', required: false, description: 'Ventana deseada que empieza antes de esa fecha; las solicitudes sin fecha deseada siempre entran.', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'cultivo', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'categoria_cultivo', in: 'query', required: false, description: 'Filtra por la categoría del catálogo de cultivos (`GET /api/catalogos/cultivos`): `pastura` trae Pasto, Potrero y las demás pasturas; `cultivo`, los cultivos. Compara el cultivo de la solicitud con los nombres del catálogo, sin distinguir mayúsculas. Un valor desconocido no trae solicitudes.', schema: new OA\Schema(type: 'string', enum: ['cultivo', 'pastura'])),
            new OA\Parameter(name: 'tipo_aplicacion', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'urgente', in: 'query', required: false, description: 'Filtro rápido: con `urgente=1` solo trae las solicitudes urgentes. Ausente o `0` no filtra.', schema: new OA\Schema(type: 'boolean')),
            new OA\Parameter(name: 'orden', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['precio_ha', 'hectareas', 'reciente'])),
            new OA\Parameter(name: 'cursor', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'limite', in: 'query', required: false, schema: new OA\Schema(type: 'integer', maximum: 100)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Solicitudes del mapa.', content: new OA\JsonContent(required: ['solicitudes', 'siguiente_cursor'], properties: [new OA\Property(property: 'solicitudes', type: 'array', items: new OA\Items(ref: '#/components/schemas/SolicitudAbierta')), new OA\Property(property: 'siguiente_cursor', type: 'string', nullable: true)], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol no ve el mapa, la cuenta no es de proveedor ni de operador o está suspendida o dada de baja (`proveedor_no_habilitado`) o un administrador puso la cuenta en espera (`cuenta_en_espera`, ADR 0066: no ve solicitudes nuevas; el cuerpo es `CuentaEnEspera`).', content: new OA\JsonContent(ref: '#/components/schemas/ErrorConflicto')),
            new OA\Response(response: 422, description: 'Encuadre inválido.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function index(Request $request): JsonResponse
    {
        $this->exigirPermiso($request, 'negociacion.mercado.ver');

        try {
            $pagina = $this->mercado->listar($this->usuarioId(), $request->query());
        } catch (NegociacionInvalida $excepcion) {
            return RespuestaDeNegociacion::de($excepcion);
        }

        return response()->json(['solicitudes' => $pagina['items'], 'siguiente_cursor' => $pagina['siguiente_cursor']]);
    }

    #[OA\Get(
        path: '/api/solicitudes-abiertas/{id}',
        operationId: 'verSolicitudAbierta',
        description: 'El detalle previo a ofertar: los lotes como polígonos GeoJSON, el estado del terreno, el cultivo, el producto y las observaciones. No incluye nombre, teléfono ni documento del cliente: esos datos se entregan solo tras la adjudicación. Lo ve también la cuenta en revisión o rechazada (ADR 0094), con los mismos datos.',
        summary: 'Detalle de una solicitud abierta',
        security: [['tokenDispositivo' => []]],
        tags: ['Mercado'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'La solicitud.', content: new OA\JsonContent(required: ['solicitud'], properties: [new OA\Property(property: 'solicitud', ref: '#/components/schemas/SolicitudAbierta')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol no ve el mapa, la cuenta no es de proveedor ni de operador o está suspendida o dada de baja (`proveedor_no_habilitado`) o un administrador puso la cuenta en espera (`cuenta_en_espera`, ADR 0066: no ve solicitudes nuevas; el cuerpo es `CuentaEnEspera`).', content: new OA\JsonContent(ref: '#/components/schemas/ErrorConflicto')),
            new OA\Response(response: 404, description: 'No existe o ya no está abierta.'),
        ],
    )]
    public function show(Request $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request, 'negociacion.mercado.ver');

        try {
            return response()->json(['solicitud' => $this->mercado->detalle($this->usuarioId(), $id)]);
        } catch (NegociacionInvalida $excepcion) {
            return RespuestaDeNegociacion::de($excepcion);
        }
    }
}
