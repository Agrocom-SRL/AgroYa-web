<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api;

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Compartido\Dominio\VarianteDeMedio;
use App\Dominios\Compartido\Infraestructura\Http\RechazoDeDominio;
use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
use App\Dominios\Solicitudes\Aplicacion\GestionarAvancesDelTrabajo;
use App\Dominios\Solicitudes\Dominio\Excepciones\EstadoNoPermiteAccion;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\AvanceDelTrabajo;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\SubirAvanceDelTrabajoRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Fotos del avance de un trabajo (ADR 0104). Adaptador delgado: quién sube, hasta cuándo y cuántas lo decide
 * {@see GestionarAvancesDelTrabajo}; un id ajeno es 404 (invariante 5 de CLAUDE.md).
 */
#[OA\Schema(
    schema: 'AvanceDelTrabajo',
    title: 'Foto del avance de un trabajo',
    description: 'Una foto que el operador subió para que el cliente vea cómo va el trabajo, con un comentario opcional. No lleva porcentaje, hectáreas ni ubicación.',
    required: ['id', 'uuid_cliente', 'solicitud_id', 'comentario', 'url', 'url_miniatura', 'url_media', 'bytes', 'propio', 'puede_quitar', 'creado_en'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 31),
        new OA\Property(property: 'uuid_cliente', type: 'string', format: 'uuid'),
        new OA\Property(property: 'solicitud_id', type: 'integer', example: 42),
        new OA\Property(property: 'comentario', type: 'string', maxLength: 280, example: 'Terminamos el lote norte.', nullable: true),
        new OA\Property(property: 'url', description: 'URL firmada relativa de la foto a su tamaño, sin EXIF, ubicación ni otros metadatos, de corta vida (15 minutos): vuelve a listar para renovarla.', type: 'string', example: '/api/solicitudes/avances/31/archivo?expires=1798500000&signature=abc'),
        new OA\Property(property: 'url_miniatura', description: 'Derivado chico para la lista. Si viene nulo, usa `url`.', type: 'string', nullable: true),
        new OA\Property(property: 'url_media', description: 'Derivado medio para la vista previa. Nulo en el mismo caso que `url_miniatura`.', type: 'string', nullable: true),
        new OA\Property(property: 'bytes', description: 'Peso del archivo guardado, ya sin metadatos: puede ser distinto del que se subió.', type: 'integer', example: 184320),
        new OA\Property(property: 'propio', description: 'Verdadero si la subió la cuenta que consulta.', type: 'boolean'),
        new OA\Property(property: 'puede_quitar', description: 'Muestra «Quitar»: la foto es propia y el trabajo sigue en curso. Lo decide el servidor.', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time'),
    ],
    type: 'object',
)]
final class AvancesDelTrabajoController
{
    private const PERMISO_CLIENTE = 'solicitudes.solicitud.gestionar';

    private const PERMISO_PROVEEDOR = 'negociacion.oferta.proveedor';

    public function __construct(
        private readonly IdentidadOperarioToken $identidad,
        private readonly GestionarAvancesDelTrabajo $avances,
    ) {}

    #[OA\Get(
        path: '/api/solicitudes/{id}/avances',
        operationId: 'listarAvancesDelTrabajo',
        description: 'Las fotos del avance del trabajo, la más reciente primero, sin paginar (hay un tope por trabajo). Las leen las dos partes, también después de terminar. El evento en vivo `solicitud.cambio` con `tipo` `avance_registrado` indica que hay que volver a leer.',
        summary: 'Ver las fotos del avance',
        security: [['tokenDispositivo' => []]],
        tags: ['Trabajo'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Las fotos del avance.', content: new OA\JsonContent(required: ['avances', 'puede_subir', 'maximo'], properties: [
                new OA\Property(property: 'avances', type: 'array', items: new OA\Items(ref: '#/components/schemas/AvanceDelTrabajo')),
                new OA\Property(property: 'puede_subir', description: 'Muestra «Subir foto»: la cuenta es del proveedor adjudicado, el trabajo está en curso y no se llegó al tope. Lo decide el servidor.', type: 'boolean'),
                new OA\Property(property: 'maximo', description: 'Tope de fotos por trabajo (`trabajo_avances` de `GET /api/medios/limites`).', type: 'integer', example: 20),
            ], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de cliente ni de proveedor.'),
            new OA\Response(response: 404, description: 'No existe o la cuenta no es parte del trabajo.'),
        ],
    )]
    public function index(Request $request, int $id): JsonResponse
    {
        abort_unless($this->identidad->tienePermiso($request, self::PERMISO_CLIENTE) || $this->identidad->tienePermiso($request, self::PERMISO_PROVEEDOR), 403, __('aprobacion.errores.sin_permiso'));

        try {
            $lista = $this->avances->listar($this->usuarioId(), $id);
        } catch (SolicitudInvalida $excepcion) {
            return RechazoDeDominio::respuesta($excepcion);
        }

        return response()->json([
            'avances' => array_map(fn (AvanceDelTrabajo $avance): array => $this->presentar($avance, $lista['en_curso']), $lista['avances']),
            'puede_subir' => $lista['puede_subir'],
            'maximo' => $lista['maximo'],
        ]);
    }

    #[OA\Post(
        path: '/api/solicitudes/{id}/avances',
        operationId: 'subirAvanceDelTrabajo',
        description: 'El operador sube una foto del avance (multipart, una por petición) con un comentario opcional de hasta 280 caracteres. Solo el proveedor adjudicado, titular u operador, con el trabajo `adjudicada` o `en_ejecucion`. Los formatos y el peso máximo son los de `fotos_dron_y_terreno` en `GET /api/medios/limites`. El servidor guarda la foto sin EXIF, ubicación ni otros metadatos y con la orientación ya aplicada; una HEIC, HEIF, AVIF o GIF queda en JPG. Si no la puede procesar responde 422 en `archivo` y no la guarda. Idempotente por `uuid_cliente`: reintentar responde 200 con la misma foto. Se avisa al cliente una vez por tanda, no por foto. Es opcional: no condiciona `POST /api/solicitudes/{id}/finalizar`.',
        summary: 'Subir una foto del avance (operador)',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(mediaType: 'multipart/form-data', schema: new OA\Schema(required: ['uuid_cliente', 'archivo'], properties: [
            new OA\Property(property: 'uuid_cliente', type: 'string', format: 'uuid'),
            new OA\Property(property: 'archivo', type: 'string', format: 'binary'),
            new OA\Property(property: 'comentario', type: 'string', maxLength: 280, nullable: true),
        ], type: 'object'))),
        tags: ['Trabajo'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 201, description: 'Foto guardada.', content: new OA\JsonContent(required: ['avance'], properties: [new OA\Property(property: 'avance', ref: '#/components/schemas/AvanceDelTrabajo')], type: 'object')),
            new OA\Response(response: 200, description: 'Reintento: la foto ya existía.', content: new OA\JsonContent(required: ['avance'], properties: [new OA\Property(property: 'avance', ref: '#/components/schemas/AvanceDelTrabajo')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'La cuenta no es de proveedor: el cliente solo las ve.'),
            new OA\Response(response: 404, description: 'No existe o el trabajo no es de la cuenta.'),
            new OA\Response(response: 409, description: '`estado_no_permite_avances`: el trabajo ya terminó, se rescindió o no está adjudicado.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorConflicto')),
            new OA\Response(response: 422, description: 'Archivo inválido, muy pesado o que el servidor no puede procesar para quitarle los metadatos, comentario muy largo, tope de fotos alcanzado o `uuid_cliente` ya usado (también por una foto quitada).', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function store(SubirAvanceDelTrabajoRequest $request, int $id): JsonResponse
    {
        $this->exigirProveedor($request);
        $datos = $request->validated();

        try {
            [$avance, $creado] = $this->avances->subir($this->usuarioId(), $id, $datos['uuid_cliente'], $request->file('archivo'), $datos['comentario'] ?? null);
        } catch (EstadoNoPermiteAccion $excepcion) {
            return $this->conflicto($excepcion);
        } catch (SolicitudInvalida $excepcion) {
            return RechazoDeDominio::respuesta($excepcion);
        }

        return response()->json(['avance' => $this->presentar($avance, true)], $creado ? 201 : 200);
    }

    #[OA\Delete(
        path: '/api/solicitudes/{id}/avances/{avance}',
        operationId: 'quitarAvanceDelTrabajo',
        description: 'Quita una foto del avance que subió la propia cuenta y borra su archivo. Solo con el trabajo en curso: al terminar, las fotos quedan como están. No avisa al cliente.',
        summary: 'Quitar una foto del avance (operador)',
        security: [['tokenDispositivo' => []]],
        tags: ['Trabajo'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'avance', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 204, description: 'Foto quitada.'),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'La cuenta no es de proveedor.'),
            new OA\Response(response: 404, description: 'No existe, ya se quitó, la subió otra cuenta o el trabajo no es de la cuenta.'),
            new OA\Response(response: 409, description: '`estado_no_permite_avances`: el trabajo ya no está en curso.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorConflicto')),
        ],
    )]
    public function destroy(Request $request, int $id, int $avance): JsonResponse
    {
        $this->exigirProveedor($request);

        try {
            $this->avances->quitar($this->usuarioId(), $id, $avance);
        } catch (EstadoNoPermiteAccion $excepcion) {
            return $this->conflicto($excepcion);
        } catch (SolicitudInvalida $excepcion) {
            return RechazoDeDominio::respuesta($excepcion);
        }

        return response()->json(null, 204);
    }

    #[OA\Get(
        path: '/api/solicitudes/avances/{avance}/archivo',
        operationId: 'descargarAvanceDelTrabajo',
        description: 'El archivo de una foto del avance. No lleva token: la URL es firmada y de corta vida (15 minutos), y solo la entrega el listado a las dos partes del trabajo. Una firma inválida o vencida responde 403.',
        summary: 'Descargar una foto del avance',
        tags: ['Trabajo'],
        parameters: [
            new OA\Parameter(name: 'avance', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'variante', in: 'query', required: false, description: 'Tamaño: `miniatura` o `media` (derivados reducidos) u `original` (por omisión). Va dentro de la firma: usa la URL tal como la entrega el servidor. Si el derivado aún no se generó, se entrega el original.', schema: new OA\Schema(type: 'string', enum: ['miniatura', 'media', 'original'])),
            new OA\Parameter(name: 'expires', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'signature', in: 'query', required: true, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'La imagen.', content: new OA\MediaType(mediaType: 'image/jpeg', schema: new OA\Schema(type: 'string', format: 'binary'))),
            new OA\Response(response: 403, description: 'Firma inválida o vencida.'),
            new OA\Response(response: 404, description: 'La foto ya no existe.'),
        ],
    )]
    public function archivo(Request $request, int $avance, AlmacenDeMedios $almacen): StreamedResponse|JsonResponse
    {
        $ruta = AvanceDelTrabajo::query()->find($avance)?->archivo;

        return $almacen->respuesta($ruta, VarianteDeMedio::desde($request->query('variante')), cache: 'private, max-age=600')
            ?? response()->json(['message' => __('solicitudes.errores.avance_ajeno')], 404);
    }

    /** @return array<string, mixed> */
    private function presentar(AvanceDelTrabajo $avance, bool $enCurso): array
    {
        $propio = $avance->autor_usuario_id === $this->usuarioId();

        return [
            'id' => $avance->id,
            'uuid_cliente' => $avance->uuid_cliente,
            'solicitud_id' => $avance->solicitud_id,
            'comentario' => $avance->comentario,
            ...GestionarAvancesDelTrabajo::urls($avance),
            'bytes' => $avance->bytes,
            'propio' => $propio,
            'puede_quitar' => $propio && $enCurso,
            'creado_en' => $avance->created_at?->toIso8601String(),
        ];
    }

    private function conflicto(EstadoNoPermiteAccion $excepcion): JsonResponse
    {
        return response()->json(['message' => $excepcion->getMessage(), 'codigo' => $excepcion->codigo], 409);
    }

    private function exigirProveedor(Request $request): void
    {
        abort_unless($this->identidad->tienePermiso($request, self::PERMISO_PROVEEDOR), 403, __('aprobacion.errores.sin_permiso'));
    }

    private function usuarioId(): int
    {
        return (int) Auth::guard('sanctum')->id();
    }
}
