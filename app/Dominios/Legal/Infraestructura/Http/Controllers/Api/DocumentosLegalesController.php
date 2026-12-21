<?php

namespace App\Dominios\Legal\Infraestructura\Http\Controllers\Api;

use App\Dominios\Legal\Contratos\DocumentosLegalesPublicos;
use App\Dominios\Legal\Infraestructura\Eloquent\LegDocumento;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;

/**
 * Documentos legales y de ayuda versionados (ADR 0099 punto 7): términos, privacidad, eliminación de cuenta,
 * preguntas frecuentes y soporte. La web pública y las dos apps leen de acá su versión vigente (= la última
 * publicada). Solo lectura y sin token.
 */
#[OA\Schema(
    schema: 'DocumentoLegal',
    title: 'Documento legal vigente',
    required: ['clave', 'version', 'vigente_desde', 'contenido'],
    properties: [
        new OA\Property(property: 'clave', type: 'string', enum: ['terminos', 'privacidad', 'eliminacion_cuenta', 'preguntas_frecuentes', 'soporte']),
        new OA\Property(property: 'version', description: 'Versión vigente (`AAAA-N`).', type: 'string', example: '2026-11'),
        new OA\Property(property: 'vigente_desde', type: 'string', format: 'date', example: '2026-12-21'),
        new OA\Property(
            property: 'contenido',
            description: 'Título, introducción y secciones del documento (ver `docs/decisiones/0099-*.md` §E).',
            type: 'object',
        ),
    ],
    type: 'object',
)]
#[OA\Tag(name: 'Legal', description: 'Documentos legales y de ayuda versionados (ADR 0099 punto 7).')]
final class DocumentosLegalesController
{
    public function __construct(private readonly DocumentosLegalesPublicos $documentosLegales) {}

    #[OA\Get(
        path: '/api/legal/documentos',
        operationId: 'listarDocumentosLegalesVigentes',
        description: 'La versión vigente de cada documento legal y de ayuda (términos, privacidad, eliminación de cuenta, preguntas frecuentes y soporte). Solo lectura y sin token.',
        summary: 'Documentos legales vigentes',
        tags: ['Legal'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Mapa clave => documento vigente. Una clave sin ninguna versión publicada no aparece.',
                content: new OA\JsonContent(type: 'object', additionalProperties: new OA\AdditionalProperties(ref: '#/components/schemas/DocumentoLegal')),
            ),
        ],
    )]
    public function index(): JsonResponse
    {
        $vigentes = $this->documentosLegales->todasVigentes();

        return response()->json(array_map(fn ($version): array => [
            'clave' => $version->clave,
            'version' => $version->version,
            'vigente_desde' => $version->vigenteDesde,
            'contenido' => $version->contenido,
        ], $vigentes));
    }

    #[OA\Get(
        path: '/api/legal/documentos/{clave}',
        operationId: 'verDocumentoLegalVigente',
        description: 'La versión vigente de un documento legal o de ayuda puntual. Solo lectura y sin token.',
        summary: 'Documento legal vigente',
        tags: ['Legal'],
        parameters: [
            new OA\Parameter(name: 'clave', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: ['terminos', 'privacidad', 'eliminacion_cuenta', 'preguntas_frecuentes', 'soporte'])),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Documento vigente.', content: new OA\JsonContent(ref: '#/components/schemas/DocumentoLegal')),
            new OA\Response(response: 404, description: 'La clave no existe o todavía no tiene ninguna versión publicada.'),
        ],
    )]
    public function show(string $clave): JsonResponse
    {
        if (! in_array($clave, LegDocumento::CLAVES, true)) {
            return response()->json(['message' => 'Documento no encontrado.'], Response::HTTP_NOT_FOUND);
        }

        $version = $this->documentosLegales->vigente($clave);

        if ($version === null) {
            return response()->json(['message' => 'Este documento todavía no tiene ninguna versión publicada.'], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'clave' => $version->clave,
            'version' => $version->version,
            'vigente_desde' => $version->vigenteDesde,
            'contenido' => $version->contenido,
        ]);
    }
}
