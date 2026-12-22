<?php

namespace App\Dominios\Verificacion\Infraestructura\Http\Controllers\Api;

use App\Dominios\Compartido\Dominio\TipoDocumento;
use App\Dominios\Compartido\Infraestructura\Http\RechazoDeDominio;
use App\Dominios\Proveedores\Contratos\AlcanceDeSujetoProveedor;
use App\Dominios\Proveedores\Contratos\SujetosEquivalentesDeProveedor;
use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
use App\Dominios\Verificacion\Aplicacion\CargarDocumento;
use App\Dominios\Verificacion\Aplicacion\EstadoDocumentalDeSujeto;
use App\Dominios\Verificacion\Contratos\DocumentoInvalido;
use App\Dominios\Verificacion\Contratos\VersionesDeDocumentos;
use App\Dominios\Verificacion\Dominio\EstadoDocumento;
use App\Dominios\Verificacion\Dominio\Excepciones\RegistroInvalido;
use App\Dominios\Verificacion\Dominio\TipoSujeto;
use App\Dominios\Verificacion\Infraestructura\Eloquent\Documento;
use App\Dominios\Verificacion\Infraestructura\Http\Requests\CargarDocumentoDeSujetoRequest;
use App\Dominios\Verificacion\Infraestructura\Http\Requests\ListarDocumentosRequest;
use App\Dominios\Verificacion\Infraestructura\Http\Resources\DocumentoResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Documentos de verificación de proveedor y operador (el del dron lo
 * resuelve `Flota`). Se carga o lista solo lo que la cuenta gestiona (ver
 * {@see AlcanceDeSujetoProveedor}): un sujeto ajeno es 404.
 *
 * Adaptador viejo (ADR 0101, punto 1, cerrado por la decisión del dueño del 2026-12-22 «solo hay cuentas cliente
 * u operador»): un documento de identidad se guarda SIEMPRE con sujeto `operador`, nunca `proveedor`.
 * `sujeto_tipo=proveedor` sigue aceptándose por compatibilidad (la app instalada de un proveedor sigue
 * mandándolo con su propio `proveedor_id`, así la escribía antes de este ADR), pero es **obsoleto**: acá se
 * traduce siempre a su operador equivalente (la misma persona, ADR 0028, {@see SujetosEquivalentesDeProveedor})
 * antes de guardar y antes de leer, para que esta ruta vieja responda igual que siempre sin que el servidor
 * vuelva a crear o a leer un documento bajo `proveedor`. Todo proveedor (independiente, tercero o propio) tiene
 * su titular garantizado como operador — el registro, el alta del panel y la migración de datos de este mismo
 * encargo se encargan de que la traducción nunca se quede sin equivalente.
 *
 * **Obsoleto (ADR 0100, puntos E.2/E.3 y fase F-D).** Las cuatro rutas de esta clase quedan marcadas
 * `deprecated` en `docs/api/openapi.yaml` y responden con las cabeceras `Deprecation`/`Link` (middleware
 * `ruta.obsoleta` en `routes/api.php`) hacia su sucesora, `/api/verificacion` (`VerificacionController`),
 * que ya delega en los mismos casos de uso de `Verificacion` que esta clase. No se retiran todavía: se
 * retiran junto con `POST /api/proveedores/mi/reenviar` cuando la versión mínima de la app (ADR 0099, punto
 * 1) deje de admitir la versión instalada que todavía las llama (punto 18, fase F-F).
 */
final class DocumentosController
{
    use Autorizado;

    private const PERMISO = 'proveedores.documento.cargar';

    public function __construct(
        private readonly IdentidadOperarioToken $identidad,
        private readonly AlcanceDeSujetoProveedor $alcance,
        private readonly SujetosEquivalentesDeProveedor $equivalentes,
        private readonly CargarDocumento $cargar,
        private readonly EstadoDocumentalDeSujeto $estadoDocumental,
        private readonly VersionesDeDocumentos $versiones,
    ) {}

    /**
     * El sujeto bajo el que esta ruta vieja lee y guarda: `proveedor` se traduce siempre a su operador
     * equivalente (ADR 0101, punto 1, cerrado el 2026-12-22 — ver docblock de la clase). El `fallback` que
     * mantenía `proveedor` cuando el titular todavía no tenía su propio operador queda solo como defensa: con el
     * registro, el alta del panel y la migración de datos garantizando esa fila para todo titular, no debería
     * ejercitarse más.
     *
     * @return array{0: TipoSujeto, 1: int}
     */
    private function sujetoDeEscritura(TipoSujeto $tipoPedido, int $sujetoIdPedido): array
    {
        if ($tipoPedido !== TipoSujeto::Proveedor) {
            return [$tipoPedido, $sujetoIdPedido];
        }

        $equivalente = collect($this->equivalentes->de($tipoPedido->value, $sujetoIdPedido))
            ->first(static fn (array $par): bool => $par['tipo'] === TipoSujeto::Operador->value);

        return $equivalente === null ? [$tipoPedido, $sujetoIdPedido] : [TipoSujeto::Operador, (int) $equivalente['id']];
    }

    #[OA\Get(
        path: '/api/proveedores/documentos',
        operationId: 'listarDocumentosProveedor',
        description: 'Obsoleta (ADR 0100, fase F-D): usa `GET /api/verificacion`. Documentos de un sujeto que la cuenta gestiona, del más reciente al más antiguo, con su estado de revisión. '
            .'El archivo no se descarga por la API. Responde con las cabeceras `Deprecation` y `Link` hacia su sucesora.',
        summary: 'Documentos de un sujeto',
        deprecated: true,
        security: [['tokenDispositivo' => []]],
        tags: ['Proveedores'],
        parameters: [
            new OA\Parameter(name: 'sujeto_tipo', in: 'query', required: true, schema: new OA\Schema(type: 'string', enum: ['proveedor', 'operador'])),
            new OA\Parameter(name: 'sujeto_id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'historial', description: 'Con `1` incluye también las versiones `anulado` y `archivado`; por defecto no salen.', in: 'query', required: false, schema: new OA\Schema(type: 'boolean')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Documentos.', content: new OA\JsonContent(required: ['data'], properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/DocumentoProveedor'))], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no carga documentos.'),
            new OA\Response(response: 404, description: 'El sujeto no existe o no es de esta cuenta.'),
        ],
    )]
    public function index(ListarDocumentosRequest $request): JsonResponse
    {
        $this->exigirPermiso($this->identidad, $request, self::PERMISO);

        $datos = $request->validated();

        $tipo = TipoSujeto::from($datos['sujeto_tipo']);

        abort_unless($this->alcance->puedeGestionar($this->usuarioId($request), $tipo->value, (int) $datos['sujeto_id']), 404, __('proveedores.errores.sujeto_ajeno'));

        [$tipo, $sujetoId] = $this->sujetoDeEscritura($tipo, (int) $datos['sujeto_id']);

        $documentos = Documento::query()
            ->where('sujeto_tipo', $tipo->value)
            ->where('sujeto_id', $sujetoId)
            // Lo anulado y lo archivado es historia (ADR 0073): una app anterior no conoce esos estados, así que solo sale con `historial=1`.
            ->when(! $request->boolean('historial'), static fn ($consulta) => $consulta->whereNotIn('estado', [EstadoDocumento::Anulado->value, EstadoDocumento::Archivado->value]))
            ->orderByDesc('id')
            ->get();

        return response()->json(['data' => DocumentoResource::collection($documentos)->resolve($request)]);
    }

    #[OA\Get(
        path: '/api/proveedores/documentos/resumen',
        operationId: 'resumenDeDocumentosProveedor',
        description: 'Obsoleta (ADR 0100, fase F-D): usa `GET /api/verificacion`. Los documentos de un sujeto por requisito, con su versión vigente (aprobada), el reemplazo pendiente de verificación y el último reemplazo rechazado (ADR 0073). '
            .'Mientras un reemplazo espera, la vigente sigue valiendo y el estado de la cuenta no cambia. Cada versión trae URL firmadas y de corta vida de vista previa y las `acciones` que el servidor permite. '
            .'Antes de que la cuenta esté aprobada el usuario reemplaza o anula sus imágenes con libertad; después, subir crea una versión pendiente y no pisa la vigente. Responde con las cabeceras `Deprecation` y `Link` hacia su sucesora.',
        summary: 'Documentos por requisito con sus versiones',
        deprecated: true,
        security: [['tokenDispositivo' => []]],
        tags: ['Proveedores'],
        parameters: [
            new OA\Parameter(name: 'sujeto_tipo', in: 'query', required: true, schema: new OA\Schema(type: 'string', enum: ['proveedor', 'operador'])),
            new OA\Parameter(name: 'sujeto_id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Un elemento por requisito y página.', content: new OA\JsonContent(required: ['data'], properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/RequisitoDocumental'))], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no carga documentos.'),
            new OA\Response(response: 404, description: 'El sujeto no existe o no es de esta cuenta.'),
        ],
    )]
    public function resumen(ListarDocumentosRequest $request): JsonResponse
    {
        $this->exigirPermiso($this->identidad, $request, self::PERMISO);

        $datos = $request->validated();
        $tipo = TipoSujeto::from($datos['sujeto_tipo']);

        abort_unless($this->alcance->puedeGestionar($this->usuarioId($request), $tipo->value, (int) $datos['sujeto_id']), 404, __('proveedores.errores.sujeto_ajeno'));

        [$tipo, $sujetoId] = $this->sujetoDeEscritura($tipo, (int) $datos['sujeto_id']);

        return response()->json(['data' => $this->versiones->resumen($tipo->value, $sujetoId)]);
    }

    #[OA\Delete(
        path: '/api/proveedores/documentos/{id}',
        operationId: 'anularDocumentoProveedor',
        description: 'Obsoleta (ADR 0100, fase F-D): usa `DELETE /api/verificacion/documentos/{id}`. Anula (retira) una versión que nadie revisó todavía. Una versión que pide reemplazar a la vigente se puede anular siempre; una primera versión, solo mientras la cuenta no está aprobada. '
            .'La versión vigente no se anula: sigue valiendo hasta que otra aprobada la reemplace. Responde el resumen actualizado de ese sujeto. El archivo se conserva para la auditoría. Responde con las cabeceras `Deprecation` y `Link` hacia su sucesora.',
        summary: 'Anula una versión sin revisar',
        deprecated: true,
        security: [['tokenDispositivo' => []]],
        tags: ['Proveedores'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Versión anulada.', content: new OA\JsonContent(required: ['data'], properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/RequisitoDocumental'))], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no carga documentos.'),
            new OA\Response(response: 404, description: 'El documento no existe o no es de esta cuenta.'),
            new OA\Response(response: 422, description: 'La versión ya no se puede anular (ya fue revisada, es la vigente, o es una primera versión de una cuenta aprobada).', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function anular(Request $request, int $id): JsonResponse
    {
        $this->exigirPermiso($this->identidad, $request, self::PERMISO);

        $documento = Documento::query()->whereKey($id)->first(['id', 'sujeto_tipo', 'sujeto_id']);

        abort_if($documento === null || ! $this->alcance->puedeGestionar($this->usuarioId($request), $documento->sujeto_tipo->value, $documento->sujeto_id), 404, __('proveedores.errores.sujeto_ajeno'));

        try {
            $this->versiones->anular($documento->sujeto_tipo->value, $documento->sujeto_id, $id, $this->usuarioId($request));
        } catch (DocumentoInvalido $excepcion) {
            return RechazoDeDominio::respuesta($excepcion);
        }

        return response()->json(['data' => $this->versiones->resumen($documento->sujeto_tipo->value, $documento->sujeto_id)]);
    }

    #[OA\Post(
        path: '/api/proveedores/documentos',
        operationId: 'cargarDocumentoProveedor',
        description: 'Obsoleta (ADR 0100, fase F-D): usa `POST /api/verificacion/documentos`. Carga un archivo de un documento: un solo archivo por petición, hasta 50 MB; la selfie solo imagen (JPG, PNG, WebP, HEIC, HEIF, AVIF o GIF) y la cédula, imagen o PDF (ADR 0070; los formatos y el tope vigentes están en `GET /api/medios/limites`) de un proveedor o operador que la cuenta gestiona: '
            .'`selfie` (selfie del operador, tomada con la cámara de la app), `cedula_anverso` o `cedula_reverso` (cédula de identidad); las tres son obligatorias. '
            .'Queda `en_revision` (pendiente de verificación) hasta que un administrador lo aprueba o lo rechaza con motivo. Si el requisito ya tiene una versión vigente aprobada, la nueva NO la reemplaza: queda como reemplazo pendiente (`es_reemplazo`) y la vigente sigue valiendo; si no, reemplaza a la última sin revisar (ADR 0073). `pagina` (opcional, 1 por defecto) es para requisitos de varias páginas. '
            .'`vence_en` se acepta pero se ignora: la cédula de identidad no vence para ninguna cuenta (ADR 0100, punto 15). A diferencia de la ruta nueva, esta ruta no exige `capturada_en` en la selfie (no rompe a la app instalada que nunca la manda: ADR 0100, punto D.13). Va como '
            .'`multipart/form-data`. `sujeto_tipo=proveedor` es obsoleto: se acepta por compatibilidad y se guarda siempre como `operador` (el de la misma cuenta). Responde con las cabeceras `Deprecation` y `Link` hacia su sucesora.',
        summary: 'Carga un documento de verificación',
        deprecated: true,
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['sujeto_tipo', 'sujeto_id', 'tipo', 'archivo'],
                    properties: [
                        new OA\Property(property: 'sujeto_tipo', description: '`proveedor` es obsoleto: se acepta por compatibilidad y se guarda siempre como `operador`, el de la misma cuenta.', type: 'string', enum: ['proveedor', 'operador']),
                        new OA\Property(property: 'sujeto_id', type: 'integer', example: 5),
                        new OA\Property(property: 'tipo', type: 'string', enum: ['selfie', 'cedula_anverso', 'cedula_reverso']),
                        new OA\Property(property: 'archivo', type: 'string', format: 'binary'),
                        new OA\Property(property: 'vence_en', description: 'Obsoleto: la cédula de identidad no vence para ninguna cuenta (ADR 0100, punto 15). Se acepta por compatibilidad con la app instalada y se ignora: no se graba.', type: 'string', format: 'date', deprecated: true, nullable: true),
                        new OA\Property(property: 'pagina', type: 'integer', minimum: 1, example: 1, nullable: true),
                    ],
                    type: 'object',
                ),
            ),
        ),
        tags: ['Proveedores'],
        responses: [
            new OA\Response(response: 201, description: 'Documento cargado `en_revision`.', content: new OA\JsonContent(required: ['documento', 'siguiente_paso', 'documentos_por_subir'], properties: [
                new OA\Property(property: 'documento', ref: '#/components/schemas/DocumentoProveedor'),
                new OA\Property(property: 'siguiente_paso', description: '`inicio` (terminal) cuando al sujeto ya no le queda nada por subir; si no, `subir_documentos`.', type: 'string', enum: ['inicio', 'subir_documentos'], example: 'inicio'),
                new OA\Property(property: 'documentos_por_subir', description: 'Tipos obligatorios que todavía faltan por subir (sin aprobar ni en revisión).', type: 'array', items: new OA\Items(type: 'string'), example: []),
            ], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no carga documentos.'),
            new OA\Response(response: 404, description: 'El sujeto no existe o no es de esta cuenta.'),
            new OA\Response(response: 422, description: 'Archivo o datos inválidos, o el sujeto ya tiene el máximo de documentos en revisión (`GET /api/medios/limites`).', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function store(CargarDocumentoDeSujetoRequest $request): JsonResponse
    {
        $this->exigirPermiso($this->identidad, $request, self::PERMISO);

        $datos = $request->validated();
        $tipo = TipoSujeto::from($datos['sujeto_tipo']);
        $usuarioId = $this->usuarioId($request);

        abort_unless($this->alcance->puedeGestionar($usuarioId, $tipo->value, (int) $datos['sujeto_id']), 404, __('proveedores.errores.sujeto_ajeno'));

        // ADR 0101, punto 1: se guarda siempre como `operador` cuando hay uno equivalente (ver docblock de la clase).
        [$tipoDeGuardado, $sujetoIdDeGuardado] = $this->sujetoDeEscritura($tipo, (int) $datos['sujeto_id']);

        try {
            $documento = $this->cargar->ejecutar(
                $tipoDeGuardado,
                $sujetoIdDeGuardado,
                TipoDocumento::from($datos['tipo']),
                $request->file('archivo'),
                $datos['vence_en'] ?? null,
                $usuarioId,
                pagina: (int) ($datos['pagina'] ?? 1),
            );
        } catch (RegistroInvalido $excepcion) {
            return RechazoDeDominio::respuesta($excepcion, isset($datos['pagina']) && str_contains($excepcion->getMessage(), 'página') ? 'pagina' : 'vence_en');
        }

        // Sin nada más por subir, el paso es el terminal `inicio` (ADR 0066): la app sigue al inicio sin esperar la revisión.
        $sinSubir = $this->estadoDocumental->sinSubir($tipo->value, (int) $datos['sujeto_id']);

        return response()->json([
            'documento' => (new DocumentoResource($documento))->resolve($request),
            'siguiente_paso' => $sinSubir === [] ? 'inicio' : 'subir_documentos',
            'documentos_por_subir' => $sinSubir,
        ], 201);
    }
}
