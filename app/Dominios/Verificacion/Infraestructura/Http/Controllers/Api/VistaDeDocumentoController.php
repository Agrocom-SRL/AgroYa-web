<?php

namespace App\Dominios\Verificacion\Infraestructura\Http\Controllers\Api;

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Compartido\Dominio\VarianteDeMedio;
use App\Dominios\Verificacion\Infraestructura\Eloquent\Documento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Vista previa de un documento para su dueño en la app (ADR 0073): una URL firmada y de corta vida que solo emite el
 * servidor en el resumen de versiones. Entrega la miniatura o el tamaño medio (sin metadatos de ubicación), nunca el original,
 * con `Cache-Control: private, no-store` y `nosniff`. El original solo lo ve quien revisa, por el panel, con permiso y bitácora.
 */
final class VistaDeDocumentoController
{
    public function __construct(private readonly AlmacenDeMedios $almacen) {}

    #[OA\Get(
        path: '/api/documentos/{documento}/vista',
        operationId: 'verVistaPreviaDeDocumento',
        description: 'Vista previa (miniatura o tamaño medio, WebP o JPEG) de una versión de documento, con URL firmada de corta vida. '
            .'La URL la entrega el resumen de documentos (`url_miniatura`, `url_media`); no hace falta token porque la firma lo reemplaza. '
            .'Un archivo sin vista previa en el servidor (por ejemplo, un HEIC sin conversión) responde 404: la app muestra un ícono.',
        summary: 'Vista previa de un documento (URL firmada)',
        tags: ['Proveedores'],
        parameters: [
            new OA\Parameter(name: 'documento', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'variante', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['miniatura', 'media'])),
            new OA\Parameter(name: 'expires', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'signature', in: 'query', required: true, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'La imagen.', content: new OA\MediaType(mediaType: 'image/webp', schema: new OA\Schema(type: 'string', format: 'binary'))),
            new OA\Response(response: 403, description: 'Firma inválida o vencida.'),
            new OA\Response(response: 404, description: 'El documento ya no existe o no tiene vista previa.'),
        ],
    )]
    public function __invoke(Request $request, int $documento): StreamedResponse|JsonResponse
    {
        $modelo = Documento::query()->find($documento);

        if ($modelo === null) {
            return response()->json(['message' => __('proveedores.errores.archivo_no_disponible')], 404);
        }

        $disco = (string) config('proveedores.disco_documentos', 'local');
        $variante = $request->query('variante') === 'miniatura' ? VarianteDeMedio::Miniatura : VarianteDeMedio::Media;
        $derivado = $this->almacen->derivado($modelo->archivo_ref, $variante, $disco);

        // Sin derivado solo se sirve el original si es una imagen que cualquier app abre sola; nunca un PDF ni un HEIC en crudo.
        $original = in_array(strtolower(pathinfo($modelo->archivo_ref, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);

        if ($derivado === null && ! $original) {
            return response()->json(['message' => __('proveedores.errores.archivo_no_disponible')], 404);
        }

        $respuesta = $this->almacen->respuesta($modelo->archivo_ref, $variante, $disco, mime: $modelo->mime);

        return $respuesta ?? response()->json(['message' => __('proveedores.errores.archivo_no_disponible')], 404);
    }
}
