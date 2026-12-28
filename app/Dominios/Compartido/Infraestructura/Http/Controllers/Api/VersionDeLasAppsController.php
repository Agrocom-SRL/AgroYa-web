<?php

namespace App\Dominios\Compartido\Infraestructura\Http\Controllers\Api;

use App\Dominios\Compartido\Aplicacion\VersionDeLasApps;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;

/** Versión mínima y recomendada de las apps, informada por el servidor (ADR 0099, paso 1). Pública, sin token. */
#[OA\Tag(name: 'Apps', description: 'Versión mínima y recomendada de las apps (ADR 0099). Bajo la mínima, cualquier ruta `/api/*` responde `426 actualizacion_requerida` si la app envía `X-App`, `X-App-Plataforma` y `X-App-Version`.')]
final class VersionDeLasAppsController
{
    public function __construct(private readonly VersionDeLasApps $versiones) {}

    #[OA\Get(
        path: '/api/apps/version',
        operationId: 'verVersionDeLaApp',
        description: 'Versión mínima (obligatoria) y recomendada (opcional) de la app y plataforma indicadas, y el enlace a su tienda. '
            .'La app la consulta al abrir. Además, la app envía en cada petición las cabeceras `X-App` (`cliente` u `operador`), `X-App-Plataforma` (`android` o `ios`) y `X-App-Version` (`x.y.z`, con o sin `+build`): '
            .'si su versión es menor que la mínima, el servidor responde `426` con `{"message", "codigo": "actualizacion_requerida", "minima", "url_tienda"}` en cualquier ruta `/api/*` salvo esta. '
            .'Sin ninguna de esas cabeceras no se comprueba nada, salvo que el servidor tenga encendido el bloqueo de versiones viejas (ADR 0106): entonces el acceso y las rutas con token responden el mismo `426`, con `minima` y `url_tienda` en `null`. Solo lectura y sin token.',
        summary: 'Versión mínima y recomendada de la app',
        tags: ['Apps'],
        parameters: [
            new OA\Parameter(name: 'app', in: 'query', required: true, schema: new OA\Schema(type: 'string', enum: ['cliente', 'operador'])),
            new OA\Parameter(name: 'plataforma', in: 'query', required: true, schema: new OA\Schema(type: 'string', enum: ['android', 'ios'])),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Versiones vigentes de esa app y plataforma.',
                content: new OA\JsonContent(
                    required: ['minima', 'recomendada', 'url_tienda'],
                    properties: [
                        new OA\Property(property: 'minima', description: 'SemVer `x.y.z`. Bajo esta versión la app debe actualizarse para seguir.', type: 'string', example: '1.0.0'),
                        new OA\Property(property: 'recomendada', description: 'SemVer `x.y.z`. Bajo esta versión la app invita a actualizar sin bloquear.', type: 'string', example: '1.2.0'),
                        new OA\Property(property: 'url_tienda', description: 'Página de la app en Google Play o App Store.', type: 'string', format: 'uri', nullable: true),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 422, description: 'Falta `app` o `plataforma`, o su valor no es uno de los permitidos.'),
            new OA\Response(response: 429, description: 'Demasiadas consultas desde la misma IP.'),
        ],
    )]
    public function version(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'app' => ['required', 'string', Rule::in(VersionDeLasApps::APPS)],
            'plataforma' => ['required', 'string', Rule::in(VersionDeLasApps::PLATAFORMAS)],
        ]);

        return response()->json($this->versiones->de($datos['app'], $datos['plataforma']));
    }
}
