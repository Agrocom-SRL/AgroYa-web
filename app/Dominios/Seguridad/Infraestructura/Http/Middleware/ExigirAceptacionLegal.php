<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Middleware;

use App\Dominios\Seguridad\Contratos\AceptacionesLegales;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Aceptación única (ADR 0108): una cuenta que creó la oficina no publica, no negocia, no escribe ni sube contenido
 * hasta aceptar los términos y la privacidad en su primer ingreso. Responde `403 aceptacion_pendiente` con lo que falta.
 * Leer, pedir soporte, eliminar la cuenta y aceptar (`POST /api/cuenta/aceptaciones`) siguen disponibles.
 */
final class ExigirAceptacionLegal
{
    /** Rutas que publican, negocian o suben contenido de la persona. */
    public const EXIGEN = [
        // Publicar.
        'api.solicitudes.store',
        'api.solicitudes.update',
        'api.solicitudes.publicar',
        'api.solicitudes.republicar',
        'api.solicitudes.precio',
        'api.terrenos.store',
        'api.terrenos.update',
        // Negociar.
        'api.solicitudes.ofertas.store',
        'api.ofertas.contraofertar',
        'api.ofertas.aceptar',
        // Escribir.
        'api.solicitudes.mensajes.store',
        'api.solicitudes.calificaciones.store',
        'api.solicitudes.calificar-cliente.store',
        'api.solicitudes.reclamos.store',
        'api.reclamos.mensajes',
        // Subir fotos y documentos.
        'api.solicitudes.mensajes.fotos',
        'api.solicitudes.avances.store',
        'api.solicitudes.rescision.evidencias',
        'api.terrenos.fotos.store',
        'api.proveedores.drones.fotos.store',
        'api.proveedores.documentos.store',
        'api.verificacion.documentos.store',
        'api.verificacion.selfie',
        'api.verificacion.documento',
        'api.perfil.foto.update',
    ];

    public function __construct(private readonly AceptacionesLegales $aceptaciones) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var SecUser|null $usuario */
        $usuario = $request->user();

        if ($usuario === null || ! in_array($request->route()?->getName(), self::EXIGEN, true)) {
            return $next($request);
        }

        $pendientes = $this->aceptaciones->pendientesDe($usuario->id);

        if ($pendientes === null) {
            return $next($request);
        }

        return response()->json([
            'message' => __('seguridad.legal.aceptacion_pendiente'),
            'codigo' => 'aceptacion_pendiente',
            'legal_pendiente' => $pendientes,
        ], 403);
    }
}
