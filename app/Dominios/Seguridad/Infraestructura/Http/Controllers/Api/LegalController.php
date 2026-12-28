<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api;

use App\Dominios\Seguridad\Aplicacion\DatosPublicosDeLaEmpresa;
use App\Dominios\Seguridad\Contratos\AceptacionesLegales;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

/**
 * Versiones vigentes de los documentos legales para las apps (ADR 0046, punto 31; `docs/politicas/legal.md`): la app las
 * muestra en el registro, enlaza las páginas y envía las versiones que la persona aceptó. Solo lectura y sin token.
 */
#[OA\Schema(
    schema: 'DocumentoLegalVigente',
    title: 'Documento legal vigente',
    required: ['version', 'vigente_desde', 'url'],
    properties: [
        new OA\Property(property: 'version', description: 'Versión vigente (`AAAA-N`). Es lo que el registro envía como versión aceptada.', type: 'string', example: '2026-2'),
        new OA\Property(property: 'vigente_desde', type: 'string', format: 'date', example: '2026-11-27'),
        new OA\Property(property: 'url', description: 'Página pública del documento, sin sesión.', type: 'string', format: 'uri', example: 'https://app.agroya.com.bo/terminos'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'VersionesLegales',
    title: 'Versiones legales vigentes',
    description: 'Cada documento tiene su versión propia: cambiar uno no obliga a aceptar de nuevo el otro.',
    required: ['terminos', 'privacidad', 'edad_minima'],
    properties: [
        new OA\Property(property: 'terminos', ref: '#/components/schemas/DocumentoLegalVigente'),
        new OA\Property(property: 'privacidad', ref: '#/components/schemas/DocumentoLegalVigente'),
        new OA\Property(property: 'edad_minima', description: 'Edad mínima para usar las apps; el registro pide declararla.', type: 'integer', example: 18),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'VersionLegalDesactualizada',
    title: 'Versión legal desactualizada',
    description: 'Respuesta 422 de `POST /api/cuenta/aceptaciones` cuando la versión aceptada de los términos o de la privacidad ya no es la vigente: la app mostró un texto viejo. No crea nada; la app recarga los textos con `vigentes` y la persona los acepta de nuevo.',
    required: ['message', 'codigo', 'errors', 'vigentes'],
    properties: [
        new OA\Property(property: 'message', type: 'string', example: 'Los términos o la política de privacidad cambiaron. Vuelve a leerlos y acéptalos para crear tu cuenta.'),
        new OA\Property(property: 'codigo', type: 'string', enum: ['version_legal_desactualizada'], example: 'version_legal_desactualizada'),
        new OA\Property(
            property: 'errors',
            description: 'El campo o los campos cuya versión no es la vigente (`terminos_version`, `privacidad_version`).',
            type: 'object',
            additionalProperties: new OA\AdditionalProperties(type: 'array', items: new OA\Items(type: 'string')),
        ),
        new OA\Property(property: 'vigentes', ref: '#/components/schemas/VersionesLegales'),
    ],
    type: 'object',
)]
#[OA\Tag(
    name: 'Legal',
    description: 'Documentos legales públicos de AgroYa: términos y condiciones, y política de privacidad (ADR 0046, punto 31).',
)]
final class LegalController
{
    public function __construct(
        private readonly AceptacionesLegales $aceptaciones,
        private readonly DatosPublicosDeLaEmpresa $empresa,
    ) {}

    #[OA\Get(
        path: '/api/legal/vigentes',
        operationId: 'verVersionesLegales',
        description: 'Versión vigente de los términos y de la política de privacidad, desde cuándo rige cada una y la dirección de su página, más la edad mínima y el contacto de soporte. '
            .'La app las muestra en el registro y envía `acepta_terminos_version` y `acepta_privacidad_version` con las que la persona aceptó. Solo lectura y sin token.',
        summary: 'Versiones legales vigentes',
        tags: ['Legal'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Versiones vigentes, direcciones de las páginas, edad mínima y contacto.',
                content: new OA\JsonContent(
                    required: ['terminos', 'privacidad', 'edad_minima', 'contacto'],
                    properties: [
                        new OA\Property(property: 'terminos', ref: '#/components/schemas/DocumentoLegalVigente'),
                        new OA\Property(property: 'privacidad', ref: '#/components/schemas/DocumentoLegalVigente'),
                        new OA\Property(property: 'edad_minima', description: 'Edad mínima para usar las apps; el registro pide declararla.', type: 'integer', example: 18),
                        new OA\Property(
                            property: 'contacto',
                            description: 'Canales de soporte del titular; cada uno es nulo mientras no está configurado.',
                            required: ['correo', 'telefono'],
                            properties: [
                                new OA\Property(property: 'correo', type: 'string', format: 'email', nullable: true),
                                new OA\Property(property: 'telefono', type: 'string', nullable: true),
                            ],
                            type: 'object',
                        ),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 429, description: 'Demasiadas consultas desde la misma IP.'),
        ],
    )]
    public function vigentes(): JsonResponse
    {
        $empresa = $this->empresa->todos();

        return response()->json([
            ...$this->aceptaciones->vigentes()->comoArreglo(),
            // Contacto único de Panel › Organización (ADR 0099 punto 7): ya no sale de `LEGAL_CONTACTO_*` del entorno.
            'contacto' => [
                'correo' => $empresa['correo'],
                'telefono' => $empresa['telefono'],
            ],
        ]);
    }
}
