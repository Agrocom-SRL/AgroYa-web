<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api;

use App\Dominios\Solicitudes\Contratos\LecturaCultivos;
use App\Dominios\Solicitudes\Contratos\LecturaUbicaciones;
use App\Dominios\Solicitudes\Dominio\CatalogoDeProductos;
use App\Dominios\Solicitudes\Dominio\DisposicionLotes;
use App\Dominios\Solicitudes\Dominio\LimpiezaTerreno;
use App\Dominios\Solicitudes\Dominio\MotivoUrgencia;
use App\Dominios\Solicitudes\Dominio\TipoInsumoSolicitud;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

/**
 * Catálogos públicos de solo lectura que las dos apps necesitan (ADR 0045, punto 3): ubicaciones,
 * productos por tipo de insumo y limpieza del terreno (HU-79, HU-73) y parámetros de la urgencia
 * (`negociacion-contrato.md` §3.10) y cultivos sugeridos. Las apps los leen en vez de llevar una copia propia.
 */
#[OA\Schema(
    schema: 'OpcionDeCatalogo',
    title: 'Opción de un catálogo',
    description: 'Un valor de un catálogo cerrado: el código que viaja en la API y el nombre que se muestra.',
    required: ['codigo', 'nombre'],
    properties: [
        new OA\Property(property: 'codigo', type: 'string', example: 'semilla_pasto'),
        new OA\Property(property: 'nombre', type: 'string', example: 'Semilla de pasto'),
    ],
    type: 'object',
)]
final class CatalogosController
{
    public function __construct(
        private readonly LecturaUbicaciones $ubicaciones,
        private readonly LecturaCultivos $cultivos,
    ) {}

    #[OA\Get(
        path: '/api/catalogos/ubicaciones',
        operationId: 'listarUbicaciones',
        description: 'Catálogo oficial de Bolivia: los 9 departamentos y sus provincias, con el código del INE (dos dígitos el departamento, cuatro la provincia), ordenados por código. '
            .'De solo lectura y sin token: las apps lo usan para elegir la ubicación de un terreno sin llevar una copia propia. Solo el departamento sirve de filtro de búsqueda; la provincia informa.',
        summary: 'Catálogo de departamentos y provincias',
        tags: ['Clientes'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Departamentos con sus provincias.',
                content: new OA\JsonContent(
                    required: ['data'],
                    properties: [
                        new OA\Property(
                            property: 'data',
                            type: 'array',
                            items: new OA\Items(
                                required: ['codigo', 'nombre', 'provincias'],
                                properties: [
                                    new OA\Property(property: 'codigo', type: 'string', example: '07'),
                                    new OA\Property(property: 'nombre', type: 'string', example: 'Santa Cruz'),
                                    new OA\Property(
                                        property: 'provincias',
                                        type: 'array',
                                        items: new OA\Items(
                                            required: ['codigo', 'nombre'],
                                            properties: [
                                                new OA\Property(property: 'codigo', type: 'string', example: '0702'),
                                                new OA\Property(property: 'nombre', type: 'string', example: 'Warnes'),
                                            ],
                                            type: 'object',
                                        ),
                                    ),
                                ],
                                type: 'object',
                            ),
                        ),
                    ],
                    type: 'object',
                ),
            ),
        ],
    )]
    public function ubicaciones(): JsonResponse
    {
        return response()->json(['data' => $this->ubicaciones->catalogo()]);
    }

    #[OA\Get(
        path: '/api/catalogos/productos',
        operationId: 'listarCatalogoDeProductos',
        description: 'Los productos que el cliente puede marcar al pedir un servicio, por tipo de insumo (HU-79), y la limpieza del terreno (HU-73), con código y nombre visible. '
            .'`POST /api/solicitudes` acepta en `productos` solo códigos del tipo de insumo enviado; fuera de ese catálogo responde 422. De solo lectura y sin token.',
        summary: 'Catálogo de productos y limpieza del terreno',
        tags: ['Clientes'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Tipos de insumo con sus productos, el máximo de aplicaciones y la limpieza del terreno.',
                content: new OA\JsonContent(
                    required: ['tipos_insumo', 'aplicaciones_maximas', 'limpieza'],
                    properties: [
                        new OA\Property(
                            property: 'tipos_insumo',
                            type: 'array',
                            items: new OA\Items(
                                required: ['codigo', 'nombre', 'productos'],
                                properties: [
                                    new OA\Property(property: 'codigo', type: 'string', enum: ['liquido', 'solido'], example: 'solido'),
                                    new OA\Property(property: 'nombre', type: 'string', example: 'Sólido'),
                                    new OA\Property(property: 'productos', type: 'array', items: new OA\Items(ref: '#/components/schemas/OpcionDeCatalogo')),
                                ],
                                type: 'object',
                            ),
                        ),
                        new OA\Property(property: 'aplicaciones_maximas', description: 'Tope de `numero_aplicaciones` (de 1 a este número).', type: 'integer', example: 3),
                        new OA\Property(property: 'limpieza', description: 'Valores de `limpieza` del terreno y de la solicitud.', type: 'array', items: new OA\Items(ref: '#/components/schemas/OpcionDeCatalogo')),
                        new OA\Property(property: 'disposicion_lotes', description: 'Título y opciones de `disposicion_lotes` de la solicitud: cómo están dispuestos los lotes a fumigar.', properties: [
                            new OA\Property(property: 'titulo', type: 'string', example: 'Disposición de los lotes'),
                            new OA\Property(property: 'opciones', type: 'array', items: new OA\Items(ref: '#/components/schemas/OpcionDeCatalogo')),
                        ], required: ['titulo', 'opciones'], type: 'object'),
                    ],
                    type: 'object',
                ),
            ),
        ],
    )]
    public function productos(): JsonResponse
    {
        return response()->json([
            'tipos_insumo' => array_map(fn (TipoInsumoSolicitud $tipo): array => [
                'codigo' => $tipo->value,
                'nombre' => __("solicitudes.tipo_insumo.{$tipo->value}"),
                'productos' => array_map(fn (string $codigo): array => ['codigo' => $codigo, 'nombre' => __("solicitudes.productos.{$codigo}")], CatalogoDeProductos::de($tipo)),
            ], TipoInsumoSolicitud::cases()),
            'aplicaciones_maximas' => (int) config('negociacion.aplicaciones_maximas', 3),
            'limpieza' => array_map(fn (string $codigo): array => ['codigo' => $codigo, 'nombre' => __("solicitudes.limpieza.{$codigo}")], LimpiezaTerreno::valores()),
            'disposicion_lotes' => [
                'titulo' => __('solicitudes.disposicion_lotes_titulo'),
                'opciones' => array_map(fn (string $codigo): array => ['codigo' => $codigo, 'nombre' => __("solicitudes.disposicion_lotes.{$codigo}")], DisposicionLotes::valores()),
            ],
        ]);
    }

    #[OA\Get(
        path: '/api/catalogos/urgencia',
        operationId: 'verCatalogoDeUrgencia',
        description: 'Parámetros de la solicitud urgente (`negociacion-contrato.md` §3.10): el tope de días de la fecha límite desde hoy, el umbral con que la app sugiere (nunca marca) la urgencia y los motivos. '
            .'La urgencia la declara el cliente; el servidor no la deduce. De solo lectura y sin token.',
        summary: 'Parámetros de la urgencia',
        tags: ['Clientes'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Tope, umbral de sugerencia y motivos.',
                content: new OA\JsonContent(
                    required: ['dias_maximos', 'dias_sugerencia', 'motivos'],
                    properties: [
                        new OA\Property(property: 'dias_maximos', description: 'La fecha límite puede estar a lo más a estos días de hoy.', type: 'integer', example: 14),
                        new OA\Property(property: 'dias_sugerencia', description: 'La app sugiere marcar urgente si la fecha deseada está a menos de estos días.', type: 'integer', example: 2),
                        new OA\Property(property: 'motivos', type: 'array', items: new OA\Items(ref: '#/components/schemas/OpcionDeCatalogo')),
                    ],
                    type: 'object',
                ),
            ),
        ],
    )]
    public function urgencia(): JsonResponse
    {
        return response()->json([
            'dias_maximos' => (int) config('negociacion.urgencia.dias_maximos', 14),
            'dias_sugerencia' => (int) config('negociacion.urgencia.dias_sugerencia', 2),
            'motivos' => array_map(fn (string $codigo): array => ['codigo' => $codigo, 'nombre' => __("solicitudes.motivo_urgencia.{$codigo}")], MotivoUrgencia::valores()),
        ]);
    }

    #[OA\Get(
        path: '/api/catalogos/cultivos',
        operationId: 'listarCatalogoDeCultivos',
        description: 'Los tipos de cultivo que el administrador mantiene en el panel, solo los activos, agrupados por categoría (primero `cultivo`, después `pastura`) y por nombre dentro de cada una. La app del cliente los ofrece como SUGERENCIAS al describir un terreno: '
            .'el cultivo del terreno sigue siendo texto libre (máximo 80 caracteres) y puede ser uno que no figure aquí. De solo lectura y sin token.',
        summary: 'Catálogo de cultivos sugeridos',
        tags: ['Clientes'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Cultivos activos: primero los de categoría `cultivo`, luego los de `pastura`; por nombre dentro de cada grupo.',
                content: new OA\JsonContent(
                    required: ['cultivos'],
                    properties: [
                        new OA\Property(
                            property: 'cultivos',
                            type: 'array',
                            items: new OA\Items(
                                required: ['id', 'nombre', 'categoria'],
                                properties: [
                                    new OA\Property(property: 'id', type: 'integer', example: 1),
                                    new OA\Property(property: 'nombre', type: 'string', example: 'Soya'),
                                    new OA\Property(property: 'categoria', type: 'string', enum: ['cultivo', 'pastura'], example: 'cultivo', description: 'Uso del terreno: `cultivo` se muestra «Cultivos»; `pastura`, «Pastos y potreros».'),
                                ],
                                type: 'object',
                            ),
                        ),
                    ],
                    type: 'object',
                ),
            ),
        ],
    )]
    public function cultivos(): JsonResponse
    {
        return response()->json(['cultivos' => $this->cultivos->activos()]);
    }
}
