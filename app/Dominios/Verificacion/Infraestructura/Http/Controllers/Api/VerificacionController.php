<?php

namespace App\Dominios\Verificacion\Infraestructura\Http\Controllers\Api;

use App\Dominios\Compartido\Infraestructura\Http\RechazoDeDominio;
use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
use App\Dominios\Verificacion\Aplicacion\CargarVerificacionDeCuenta;
use App\Dominios\Verificacion\Aplicacion\EstadoDeVerificacion;
use App\Dominios\Verificacion\Aplicacion\ResolverCuentaDeVerificacion;
use App\Dominios\Verificacion\Contratos\DocumentoInvalido;
use App\Dominios\Verificacion\Contratos\VersionesDeDocumentos;
use App\Dominios\Verificacion\Dominio\Excepciones\RegistroInvalido;
use App\Dominios\Verificacion\Infraestructura\Eloquent\Documento;
use App\Dominios\Verificacion\Infraestructura\Http\Requests\CargarVerificacionDeSujetoRequest;
use App\Dominios\Verificacion\Infraestructura\Http\Requests\VerificacionDeSujetoRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use OpenApi\Attributes as OA;

/**
 * `/api/verificacion` (ADR 0100, F-C): una sola fachada para la verificación de identidad de las tres cuentas de
 * app (cliente, proveedor y operador), adaptador delgado (ADR 0008) sobre {@see ResolverCuentaDeVerificacion}
 * (quién es el sujeto) y {@see EstadoDeVerificacion} (cómo se describe). El alcance (invariante 5 de CLAUDE.md)
 * lo deciden esos casos de uso, nunca este controlador: un sujeto ajeno es 404. Las rutas viejas del cliente
 * (`PUT /api/verificacion/selfie` y `/documento`) siguen en `Solicitudes\Infraestructura\Http\Controllers\Api\VerificacionDeIdentidadController`
 * (ADR 0100, punto E.1: mismo cuerpo, ahora llamando a los casos de uso de este módulo).
 */
final class VerificacionController
{
    use Autorizado;

    private const PERMISO = 'proveedores.documento.cargar';

    public function __construct(
        private readonly IdentidadOperarioToken $identidad,
        private readonly ResolverCuentaDeVerificacion $resolver,
        private readonly EstadoDeVerificacion $estado,
        private readonly CargarVerificacionDeCuenta $cargar,
        private readonly VersionesDeDocumentos $versiones,
    ) {}

    #[OA\Get(
        path: '/api/verificacion',
        operationId: 'verMiVerificacion',
        description: 'Estado de la verificación de identidad del sujeto: el estado de la cuenta, lo que falta subir, qué sigue y las fotos con su revisión. '
            .'Una cuenta de cliente siempre ve la suya (ignora `sujeto_tipo`/`sujeto_id` si llegan). Una cuenta de campo (proveedor u operador) ve la suya si no manda nada, '
            .'o la de un operador que gestiona (`sujeto_tipo=operador`) si lo manda. Responde aunque la cuenta no esté aprobada.',
        summary: 'Mi verificación de identidad',
        security: [['tokenDispositivo' => []]],
        tags: ['Verificación'],
        parameters: [
            new OA\Parameter(name: 'sujeto_tipo', description: 'Solo `operador`; lo ignora una cuenta de cliente. Sin este parámetro, el servidor resuelve el sujeto propio.', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['operador'])),
            new OA\Parameter(name: 'sujeto_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Estado de la verificación.', content: new OA\JsonContent(required: ['verificacion'], properties: [new OA\Property(property: 'verificacion', ref: '#/components/schemas/VerificacionDeIdentidad')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no tiene el permiso.'),
            new OA\Response(response: 404, description: 'El sujeto pedido no existe o no es de esta cuenta, o la cuenta no tiene ningún sujeto de verificación.'),
        ],
    )]
    public function show(VerificacionDeSujetoRequest $request): JsonResponse
    {
        $this->exigirPermiso($this->identidad, $request, self::PERMISO);

        $datos = $request->validated();

        try {
            $cuenta = $this->resolver->ejecutar($this->usuarioId($request), $datos['sujeto_tipo'] ?? null, isset($datos['sujeto_id']) ? (int) $datos['sujeto_id'] : null);
        } catch (RegistroInvalido $excepcion) {
            return RechazoDeDominio::respuesta($excepcion);
        }

        return response()->json(['verificacion' => $this->estado->describir($cuenta->sujeto->value, $cuenta->sujetoId, $cuenta->estado, $cuenta->motivoEstado, $cuenta->verificadaPorOficina)]);
    }

    #[OA\Post(
        path: '/api/verificacion/documentos',
        operationId: 'cargarDocumentoDeVerificacion',
        description: 'Sube la selfie (imagen JPG, PNG, WebP, HEIC, HEIF, AVIF o GIF; tomada con la cámara en el momento, no hay galería para ella) o un lado de la cédula de identidad '
            .'(imagen o PDF, ADR 0070) del sujeto: `sujeto_tipo`/`sujeto_id` opcionales (sin ellos, el sujeto propio); una cuenta de cliente los ignora siempre. '
            .'`capturada_en` es obligatoria para la selfie (máximo 10 minutos de antigüedad, nunca del futuro) y se exige sin importar el tipo de cuenta (ADR 0100, punto 13). '
            .'`vence_en` no se admite: la cédula de identidad no vence para ninguna cuenta (ADR 0100, punto 15). Reemplaza a `PUT /api/verificacion/selfie`, `/documento` y a '
            .'`POST /api/proveedores/documentos` (ADR 0100, punto B.6). Queda `en_revision`; si el requisito ya tiene una versión vigente aprobada, la nueva no la reemplaza '
            .'(queda pendiente de verificación, ADR 0073). Va como `multipart/form-data`.',
        summary: 'Sube una foto de mi verificación',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['tipo', 'archivo'],
                    properties: [
                        new OA\Property(property: 'sujeto_tipo', type: 'string', enum: ['operador'], nullable: true),
                        new OA\Property(property: 'sujeto_id', type: 'integer', nullable: true, example: 5),
                        new OA\Property(property: 'tipo', type: 'string', enum: ['selfie', 'cedula_anverso', 'cedula_reverso']),
                        new OA\Property(property: 'archivo', type: 'string', format: 'binary'),
                        new OA\Property(property: 'capturada_en', description: 'Obligatoria con `tipo=selfie`; no se admite con la cédula.', type: 'string', format: 'date-time', nullable: true, example: '2026-12-21T10:15:00-04:00'),
                        new OA\Property(property: 'pagina', type: 'integer', minimum: 1, example: 1, nullable: true),
                    ],
                    type: 'object',
                ),
            ),
        ),
        tags: ['Verificación'],
        responses: [
            new OA\Response(response: 200, description: 'Foto recibida, en revisión. Devuelve el estado de la verificación.', content: new OA\JsonContent(required: ['verificacion'], properties: [new OA\Property(property: 'verificacion', ref: '#/components/schemas/VerificacionDeIdentidad')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no tiene el permiso.'),
            new OA\Response(response: 404, description: 'El sujeto pedido no existe o no es de esta cuenta.'),
            new OA\Response(response: 422, description: 'Archivo o datos inválidos (selfie no reciente, `vence_en` presente, u otro).', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function store(CargarVerificacionDeSujetoRequest $request): JsonResponse
    {
        $this->exigirPermiso($this->identidad, $request, self::PERMISO);

        $datos = $request->validated();
        $usuarioId = $this->usuarioId($request);
        $capturadaEn = $request->filled('capturada_en') ? Carbon::parse((string) $request->input('capturada_en')) : null;

        try {
            $cuenta = $this->resolver->ejecutar($usuarioId, $datos['sujeto_tipo'] ?? null, isset($datos['sujeto_id']) ? (int) $datos['sujeto_id'] : null);

            $this->cargar->ejecutar($cuenta->sujeto, $cuenta->sujetoId, $datos['tipo'], $request->file('archivo'), $capturadaEn, $usuarioId);

            // El estado puede haber cambiado con la subida (p. ej. `siguiente_paso`): se vuelve a resolver la ficha.
            $actualizada = $this->resolver->conocido($usuarioId, $cuenta->sujeto, $cuenta->sujetoId);
        } catch (RegistroInvalido|DocumentoInvalido $excepcion) {
            return RechazoDeDominio::respuesta($excepcion, $excepcion instanceof DocumentoInvalido ? 'archivo' : null);
        }

        return response()->json(['verificacion' => $this->estado->describir($actualizada->sujeto->value, $actualizada->sujetoId, $actualizada->estado, $actualizada->motivoEstado, $actualizada->verificadaPorOficina, trasSubir: true)]);
    }

    #[OA\Delete(
        path: '/api/verificacion/documentos/{id}',
        operationId: 'anularDocumentoDeVerificacion',
        description: 'Anula (retira) una foto que nadie revisó todavía: un reemplazo pendiente siempre (cancela el pedido y la vigente sigue valiendo); una primera foto, solo mientras la cuenta no está aprobada. '
            .'La foto vigente aprobada no se anula. Responde la verificación actualizada.',
        summary: 'Anula una foto sin revisar',
        security: [['tokenDispositivo' => []]],
        tags: ['Verificación'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Foto anulada.', content: new OA\JsonContent(required: ['verificacion'], properties: [new OA\Property(property: 'verificacion', ref: '#/components/schemas/VerificacionDeIdentidad')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no tiene el permiso.'),
            new OA\Response(response: 404, description: 'La foto no existe o no es de esta cuenta.'),
            new OA\Response(response: 422, description: 'La foto ya no se puede anular.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->exigirPermiso($this->identidad, $request, self::PERMISO);

        $usuarioId = $this->usuarioId($request);
        $documento = Documento::query()->whereKey($id)->first(['id', 'sujeto_tipo', 'sujeto_id']);

        if ($documento === null || ! $this->resolver->puedeGestionar($usuarioId, $documento->sujeto_tipo, $documento->sujeto_id)) {
            return RechazoDeDominio::respuesta(RegistroInvalido::sujetoAjeno());
        }

        try {
            $this->versiones->anular($documento->sujeto_tipo->value, $documento->sujeto_id, $id, $usuarioId);

            $cuenta = $this->resolver->conocido($usuarioId, $documento->sujeto_tipo, $documento->sujeto_id);
        } catch (RegistroInvalido|DocumentoInvalido $excepcion) {
            return RechazoDeDominio::respuesta($excepcion, $excepcion instanceof DocumentoInvalido ? 'documento' : null);
        }

        return response()->json(['verificacion' => $this->estado->describir($cuenta->sujeto->value, $cuenta->sujetoId, $cuenta->estado, $cuenta->motivoEstado, $cuenta->verificadaPorOficina)]);
    }
}
