<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api;

use App\Dominios\Seguridad\Aplicacion\ConsultarDatosPersonales;
use App\Dominios\Seguridad\Aplicacion\EditarDatosPersonalesUnaVez;
use App\Dominios\Seguridad\Aplicacion\SolicitarCambioDeDatos;
use App\Dominios\Seguridad\Dominio\Excepciones\CambioDeDatosRechazado;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Requests\EditarDatosPersonalesRequest;
use App\Dominios\Seguridad\Infraestructura\Http\Requests\SolicitarCambioDeDatosRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Datos personales de la cuenta de app (ADR 0088): una edición única y, después, solicitudes de cambio que aprueba un
 * administrador. Adaptador delgado (ADR 0008): el alcance sale del token y la regla vive en los casos de uso. No exige la
 * cuenta aprobada: una cuenta en revisión también edita y pide cambios.
 */
#[OA\Schema(
    schema: 'DatosPersonalesEditables',
    title: 'Datos personales editables',
    description: 'Lo que cubren la edición única y las solicitudes (ADR 0088). El correo y el celular no: se cambian verificándolos con un código (ADR 0087, paso 4).',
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
    required: ['datos', 'puede_editar', 'edicion_usada_en', 'puede_solicitar', 'solicitud'],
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
            new OA\Property(property: 'telefono', description: 'Solo lectura aquí: se cambia con `POST /api/cuenta/telefono/verificacion/firebase`.', type: 'string', nullable: true, example: '+59170012345'),
            new OA\Property(property: 'telefono_verificado', type: 'boolean', example: true),
        ], type: 'object'),
        new OA\Property(property: 'puede_editar', description: 'Le queda la edición única (`PUT /api/cuenta/datos`).', type: 'boolean', example: true),
        new OA\Property(property: 'edicion_usada_en', description: 'Cuándo gastó la edición única; `null` si le queda.', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'puede_solicitar', description: 'Puede enviar una solicitud de cambio: ya usó la edición y no tiene una pendiente.', type: 'boolean', example: false),
        new OA\Property(property: 'solicitud', description: 'La solicitud más reciente: la pendiente o la última resuelta; `null` si nunca pidió un cambio.', ref: '#/components/schemas/SolicitudDeCambioDeDatos', nullable: true),
    ],
    type: 'object',
)]
final class DatosPersonalesController
{
    public function __construct(
        private readonly ConsultarDatosPersonales $consultar,
        private readonly EditarDatosPersonalesUnaVez $editar,
        private readonly SolicitarCambioDeDatos $solicitar,
    ) {}

    #[OA\Get(
        path: '/api/cuenta/datos',
        operationId: 'verDatosPersonales',
        description: 'Datos personales vigentes, si queda la edición única, si puede pedir un cambio y la solicitud pendiente o la última resuelta (ADR 0088). Responde aunque la cuenta no esté aprobada.',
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
        operationId: 'editarDatosPersonalesUnaVez',
        description: 'Gasta la única edición directa de los datos personales (ADR 0088) y responde el estado ya actualizado (`puede_editar: false`). Lleva todos los datos editables. Es atómica: de dos peticiones a la vez, la segunda responde `409 edicion_agotada`. La persona es compartida por la cuenta de cliente y la de proveedor de la misma gente: el cambio se ve en las dos, pero la edición se gasta solo en esta cuenta. No exige la cuenta aprobada. Límite: 10 por minuto.',
        summary: 'Editar los datos personales (una vez)',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/DatosPersonalesEditables')),
        tags: ['Seguridad'],
        responses: [
            new OA\Response(response: 200, description: 'El estado ya actualizado.', content: new OA\JsonContent(ref: '#/components/schemas/EstadoDatosPersonales')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: '`cuenta_en_eliminacion` o la cuenta no es de cliente ni de proveedor.'),
            new OA\Response(response: 409, description: '`edicion_agotada` (ya la usó: debe pedir un cambio) o `sin_persona`.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeDatosPersonales')),
            new OA\Response(response: 422, description: 'Validación (`errors` por campo) o `documento_en_uso`.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeDatosPersonales')),
            new OA\Response(response: 429, description: 'Más de 10 por minuto.'),
        ],
    )]
    public function update(EditarDatosPersonalesRequest $request): JsonResponse
    {
        /** @var SecUser $cuenta */
        $cuenta = $request->user('sanctum');

        /** @var array{nombres: string, apellidos: string, documento_identidad: array{tipo: string, numero: string}} $datos */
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
        description: 'Pide un cambio de datos personales después de la edición única (ADR 0088): el motivo y los datos propuestos (al menos uno distinto del actual). Un administrador la aprueba (se aplican los datos) o la rechaza con un motivo que la persona ve en `GET /api/cuenta/datos`. A lo sumo una pendiente por cuenta. No exige la cuenta aprobada. Límite: 5 por minuto.',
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
            new OA\Response(response: 409, description: '`edicion_disponible` (todavía puede editar ella misma), `solicitud_abierta` (ya tiene una pendiente) o `sin_persona`.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeDatosPersonales')),
            new OA\Response(response: 422, description: 'Validación (`errors` por campo) o `sin_cambios`.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeDatosPersonales')),
            new OA\Response(response: 429, description: 'Más de 5 por minuto.'),
        ],
    )]
    #[OA\Schema(
        schema: 'ErrorDeDatosPersonales',
        title: 'Error de datos personales',
        required: ['message'],
        properties: [
            new OA\Property(property: 'message', description: 'En español, listo para mostrar.', type: 'string', example: 'Ya usaste tu única edición de datos. Para otro cambio, envía una solicitud.'),
            new OA\Property(property: 'codigo', type: 'string', enum: ['edicion_agotada', 'edicion_disponible', 'solicitud_abierta', 'sin_cambios', 'sin_persona', 'documento_en_uso'], example: 'edicion_agotada'),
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
