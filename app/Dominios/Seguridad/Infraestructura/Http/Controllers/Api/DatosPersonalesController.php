<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api;

use App\Dominios\Seguridad\Aplicacion\ConsultarDatosPersonales;
use App\Dominios\Seguridad\Aplicacion\EditarDatosPersonales;
use App\Dominios\Seguridad\Aplicacion\SolicitarCambioDeDatos;
use App\Dominios\Seguridad\Dominio\Excepciones\CambioDeDatosRechazado;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Requests\EditarDatosPersonalesRequest;
use App\Dominios\Seguridad\Infraestructura\Http\Requests\SolicitarCambioDeDatosRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Datos personales de la cuenta de app (ADR 0088, enmendado por el 0093): edición libre mientras la cuenta no está aprobada y,
 * después, solicitudes de cambio que aprueba un administrador; el celular se edita libre siempre. Adaptador delgado (ADR 0008): el alcance sale del token y la regla vive en los casos de uso. No exige la
 * cuenta aprobada: una cuenta en revisión también edita y pide cambios.
 */
#[OA\Schema(
    schema: 'DatosPersonalesEditables',
    title: 'Datos personales editables',
    description: 'Lo que cubren la edición directa y las solicitudes (ADR 0088 y 0093). El correo no: se cambia verificándolo con un código. El celular se edita solo por `PUT /api/cuenta/datos`, nunca por solicitud.',
    properties: [
        new OA\Property(property: 'nombres', type: 'string', maxLength: 80, example: 'Rosa María'),
        new OA\Property(property: 'apellidos', type: 'string', maxLength: 80, example: 'Condori Vargas'),
        new OA\Property(property: 'documento_identidad', properties: [
            new OA\Property(property: 'tipo', type: 'string', enum: ['ci', 'pasaporte', 'licencia_conducir'], example: 'ci'),
            new OA\Property(property: 'numero', type: 'string', example: '7654321'),
        ], type: 'object'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'SolicitudDeCambioDeDatos',
    title: 'Solicitud de cambio de datos',
    description: 'Pedido de cambio de datos personales y su resolución (ADR 0088). `datos_anteriores` y `datos_propuestos` traen solo los campos que cambian.',
    required: ['id', 'estado', 'motivo', 'datos_anteriores', 'datos_propuestos', 'motivo_rechazo', 'creada_en', 'resuelta_en'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 12),
        new OA\Property(property: 'estado', type: 'string', enum: ['pendiente', 'aprobada', 'rechazada'], example: 'pendiente'),
        new OA\Property(property: 'motivo', description: 'Lo que escribió la persona.', type: 'string', example: 'Mi segundo apellido está mal escrito en el registro.'),
        new OA\Property(property: 'datos_anteriores', ref: '#/components/schemas/DatosPersonalesEditables'),
        new OA\Property(property: 'datos_propuestos', ref: '#/components/schemas/DatosPersonalesEditables'),
        new OA\Property(property: 'motivo_rechazo', description: 'Lo que escribió el administrador al rechazarla; listo para mostrar. `null` si no está rechazada.', type: 'string', nullable: true, example: null),
        new OA\Property(property: 'creada_en', type: 'string', format: 'date-time'),
        new OA\Property(property: 'resuelta_en', type: 'string', format: 'date-time', nullable: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'EstadoDatosPersonales',
    title: 'Estado de los datos personales',
    description: 'Todo lo que la app necesita para la pantalla de datos personales; lo decide el servidor (ADR 0088).',
    required: ['datos', 'cuenta_aprobada', 'datos_incompletos', 'puede_editar', 'puede_editar_telefono', 'edicion_usada_en', 'puede_solicitar', 'solicitud'],
    properties: [
        new OA\Property(property: 'datos', description: 'Datos vigentes. `nombres`, `apellidos` y `documento_identidad` son `null` si la cuenta no tiene persona enlazada.', properties: [
            new OA\Property(property: 'nombres', type: 'string', nullable: true, example: 'Rosa'),
            new OA\Property(property: 'apellidos', type: 'string', nullable: true, example: 'Condori Vargas'),
            new OA\Property(property: 'documento_identidad', properties: [
                new OA\Property(property: 'tipo', type: 'string', enum: ['ci', 'pasaporte', 'licencia_conducir'], example: 'ci'),
                new OA\Property(property: 'numero', type: 'string', example: '7654321'),
            ], type: 'object', nullable: true),
            new OA\Property(property: 'nombre_completo', type: 'string', example: 'Rosa Condori Vargas'),
            new OA\Property(property: 'correo', description: 'Solo lectura aquí: se cambia con `POST /api/cuenta/correo/verificacion`.', type: 'string', nullable: true, example: 'rosa@correo.test'),
            new OA\Property(property: 'correo_verificado', type: 'boolean', example: true),
            new OA\Property(property: 'telefono', description: 'Dato de contacto sin verificar (ADR 0089); se edita con `PUT /api/cuenta/datos`.', type: 'string', nullable: true, example: '+59170012345'),
            new OA\Property(property: 'telefono_verificado', type: 'boolean', example: true),
        ], type: 'object'),
        new OA\Property(property: 'cuenta_aprobada', description: 'Un administrador ya aprobó la cuenta (o la aprobó alguna vez): nombres, apellidos y documento cambian solo por solicitud (ADR 0093).', type: 'boolean', example: false),
        new OA\Property(property: 'datos_incompletos', description: 'La cuenta no tiene persona enlazada (se registró antes de pedir la cédula): `PUT /api/cuenta/datos` debe llevar `nombres`, `apellidos` y `documento_identidad` juntos.', type: 'boolean', example: false),
        new OA\Property(property: 'puede_editar', description: 'Edita nombres, apellidos y documento directo con `PUT /api/cuenta/datos`, sin límite: la cuenta no está aprobada o tiene los datos incompletos (ADR 0093).', type: 'boolean', example: true),
        new OA\Property(property: 'puede_editar_telefono', description: 'Edita el celular directo con `PUT /api/cuenta/datos`. Siempre `true`: el celular es un contacto sin verificar (ADR 0089 y 0093).', type: 'boolean', example: true),
        new OA\Property(property: 'edicion_usada_en', description: 'Obsoleto: ya no hay edición única (ADR 0093). Siempre `null`.', type: 'string', format: 'date-time', nullable: true, deprecated: true),
        new OA\Property(property: 'puede_solicitar', description: 'Puede enviar una solicitud de cambio: la cuenta está aprobada, tiene persona y no tiene una pendiente.', type: 'boolean', example: false),
        new OA\Property(property: 'solicitud', description: 'La solicitud más reciente: la pendiente o la última resuelta; `null` si nunca pidió un cambio.', ref: '#/components/schemas/SolicitudDeCambioDeDatos', nullable: true),
    ],
    type: 'object',
)]
final class DatosPersonalesController
{
    public function __construct(
        private readonly ConsultarDatosPersonales $consultar,
        private readonly EditarDatosPersonales $editar,
        private readonly SolicitarCambioDeDatos $solicitar,
    ) {}

    #[OA\Get(
        path: '/api/cuenta/datos',
        operationId: 'verDatosPersonales',
        description: 'Datos personales vigentes, si los edita directo o por solicitud, si puede pedir un cambio y la solicitud pendiente o la última resuelta (ADR 0088 y 0093). Responde aunque la cuenta no esté aprobada.',
        summary: 'Estado de los datos personales',
        security: [['tokenDispositivo' => []]],
        tags: ['Seguridad'],
        responses: [
            new OA\Response(response: 200, description: 'El estado.', content: new OA\JsonContent(ref: '#/components/schemas/EstadoDatosPersonales')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: '`cuenta_en_eliminacion` o la cuenta no es de cliente ni de proveedor.'),
        ],
    )]
    public function show(Request $request): JsonResponse
    {
        /** @var SecUser $cuenta */
        $cuenta = $request->user('sanctum');
        $estado = $this->consultar->ejecutar($cuenta);

        abort_if($estado === null, 403, __('aprobacion.errores.sin_permiso'));

        return response()->json($estado);
    }

    #[OA\Put(
        path: '/api/cuenta/datos',
        operationId: 'editarDatosPersonales',
        description: 'Edición directa y parcial de los datos personales (ADR 0093): manda solo el bloque que cambia (`nombres` y `apellidos`, o `documento_identidad` y `telefono`), al menos un campo. Mientras la cuenta no está aprobada, sin límite; aprobada, un cambio de nombres, apellidos o documento responde `409 requiere_solicitud` (usa `POST /api/cuenta/datos/solicitudes`); un valor igual al actual se ignora. El celular se cambia siempre, sin verificar, único por tipo de cuenta. Sin persona enlazada (`datos_incompletos`), `nombres`, `apellidos` y `documento_identidad` van juntos (`422 datos_incompletos`). La persona es compartida por la cuenta de cliente y la de proveedor: el cambio se ve en las dos. El correo no se cambia aquí. Límite: 10 por minuto.',
        summary: 'Editar los datos personales',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'nombres', type: 'string', maxLength: 80, minLength: 2, example: 'Rosa María'),
            new OA\Property(property: 'apellidos', type: 'string', maxLength: 80, minLength: 2, example: 'Condori Vargas'),
            new OA\Property(property: 'documento_identidad', properties: [
                new OA\Property(property: 'tipo', type: 'string', description: 'Solo `ci` (ADR 0098); `pasaporte` y `licencia_conducir` responden 422.', enum: ['ci'], example: 'ci'),
                new OA\Property(property: 'numero', type: 'string', maxLength: 20, minLength: 4, example: '7654321 LP'),
            ], type: 'object'),
            new OA\Property(property: 'telefono', description: 'Celular; se guarda en E.164 (Bolivia por defecto).', type: 'string', maxLength: 30, example: '+59170012345'),
        ], type: 'object')),
        tags: ['Seguridad'],
        responses: [
            new OA\Response(response: 200, description: 'El estado ya actualizado.', content: new OA\JsonContent(ref: '#/components/schemas/EstadoDatosPersonales')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: '`cuenta_en_eliminacion` o la cuenta no es de cliente ni de proveedor.'),
            new OA\Response(response: 409, description: '`requiere_solicitud` (la cuenta está aprobada: nombres, apellidos y documento van por solicitud).', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeDatosPersonales')),
            new OA\Response(response: 422, description: 'Validación (`errors` por campo), `documento_en_uso` (`errors.documento_identidad`), `telefono_en_uso` (`errors.telefono`) o `datos_incompletos` (`errors.<campo>`).', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeDatosPersonales')),
            new OA\Response(response: 429, description: 'Más de 10 por minuto.'),
        ],
    )]
    public function update(EditarDatosPersonalesRequest $request): JsonResponse
    {
        /** @var SecUser $cuenta */
        $cuenta = $request->user('sanctum');

        /** @var array{nombres?: string, apellidos?: string, documento_identidad?: array{tipo: string, numero: string}, telefono?: string} $datos */
        $datos = $request->validated();

        try {
            $estado = $this->editar->ejecutar($cuenta, $datos);
        } catch (CambioDeDatosRechazado $falla) {
            return self::rechazo($falla);
        }

        abort_if($estado === null, 403, __('aprobacion.errores.sin_permiso'));

        return response()->json($estado);
    }

    #[OA\Post(
        path: '/api/cuenta/datos/solicitudes',
        operationId: 'solicitarCambioDeDatosPersonales',
        description: 'Pide un cambio de datos personales de una cuenta aprobada (ADR 0088 y 0093): el motivo y los datos propuestos (al menos uno distinto del actual). Un administrador la aprueba (se aplican los datos) o la rechaza con un motivo que la persona ve en `GET /api/cuenta/datos`. A lo sumo una pendiente por cuenta. No exige la cuenta aprobada. Límite: 5 por minuto.',
        summary: 'Solicitar un cambio de datos personales',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['motivo', 'datos'], properties: [
            new OA\Property(property: 'motivo', type: 'string', maxLength: 1000, minLength: 10, example: 'Mi segundo apellido está mal escrito en el registro.'),
            new OA\Property(property: 'datos', ref: '#/components/schemas/DatosPersonalesEditables'),
        ], type: 'object')),
        tags: ['Seguridad'],
        responses: [
            new OA\Response(response: 201, description: 'La solicitud creada, pendiente.', content: new OA\JsonContent(required: ['solicitud'], properties: [new OA\Property(property: 'solicitud', ref: '#/components/schemas/SolicitudDeCambioDeDatos')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: '`cuenta_en_eliminacion` o la cuenta no es de cliente ni de proveedor.'),
            new OA\Response(response: 409, description: '`edicion_disponible` (la cuenta no está aprobada: edita directo con `PUT /api/cuenta/datos`), `solicitud_abierta` (ya tiene una pendiente) o `sin_persona` (debe completar sus datos con `PUT`).', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeDatosPersonales')),
            new OA\Response(response: 422, description: 'Validación (`errors` por campo) o `sin_cambios`.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeDatosPersonales')),
            new OA\Response(response: 429, description: 'Más de 5 por minuto.'),
        ],
    )]
    #[OA\Schema(
        schema: 'ErrorDeDatosPersonales',
        title: 'Error de datos personales',
        required: ['message'],
        properties: [
            new OA\Property(property: 'message', description: 'En español, listo para mostrar.', type: 'string', example: 'Tu cuenta ya está aprobada: para cambiar este dato, envía una solicitud.'),
            new OA\Property(property: 'codigo', type: 'string', enum: ['requiere_solicitud', 'edicion_disponible', 'solicitud_abierta', 'sin_cambios', 'sin_persona', 'documento_en_uso', 'telefono_en_uso', 'datos_incompletos'], example: 'requiere_solicitud'),
            new OA\Property(property: 'errors', description: 'Mensajes por campo, cuando aplica.', type: 'object', nullable: true),
        ],
        type: 'object',
    )]
    public function store(SolicitarCambioDeDatosRequest $request): JsonResponse
    {
        /** @var SecUser $cuenta */
        $cuenta = $request->user('sanctum');

        /** @var array{nombres?: string, apellidos?: string, documento_identidad?: array{tipo: string, numero: string}} $datos */
        $datos = $request->validated('datos');

        try {
            $solicitud = $this->solicitar->ejecutar($cuenta, (string) $request->validated('motivo'), $datos);
        } catch (CambioDeDatosRechazado $falla) {
            return self::rechazo($falla);
        }

        abort_if($solicitud === null, 403, __('aprobacion.errores.sin_permiso'));

        return response()->json(['solicitud' => $solicitud], 201);
    }

    private static function rechazo(CambioDeDatosRechazado $falla): JsonResponse
    {
        $cuerpo = ['message' => $falla->getMessage(), 'codigo' => $falla->codigo];

        if ($falla->campo !== null) {
            $cuerpo['errors'] = [$falla->campo => [$falla->getMessage()]];
        }

        return response()->json($cuerpo, $falla->estadoHttp);
    }
}
