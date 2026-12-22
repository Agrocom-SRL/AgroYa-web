<?php

namespace App\Dominios\Notificaciones\Aplicacion;

use App\Dominios\Notificaciones\Dominio\CanalPush;
use App\Dominios\Notificaciones\Dominio\CategoriaDeAviso;
use App\Dominios\Notificaciones\Dominio\MensajePush;
use App\Dominios\Notificaciones\Dominio\NotificacionArmada;
use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Seguridad\Contratos\CanalesDeAvisoDeCuenta;
use App\Dominios\Solicitudes\Contratos\LecturaContextoSolicitudes;

/**
 * Arma el push de un aviso (ADR 0059): decide si ese tipo sale por push, a qué canal y con qué texto, y fija la
 * forma exacta del `data` que las apps usan para enrutar el toque. Nunca copia los parámetros del aviso: el texto es
 * genérico y el `data` solo lleva identificadores.
 *
 * El sonido y la vibración son el canal del aviso de la cuenta destinataria (ADR 0099 punto 5 bis), no del tipo de
 * aviso: se piden al final, por `$usuarioId`, vía {@see CanalesDeAvisoDeCuenta} (Seguridad), sin importar su tabla.
 * La alarma de nueva solicitud ignora ese canal y siempre suena y vibra (ADR 0068 puntos 4 y 6): leer el canal de la
 * cuenta nunca debe impedir el reparto a los demás destinatarios, así que un fallo ahí (cualquiera, no solo de la
 * base) se reporta y cae al valor por defecto (los dos encendidos).
 */
final class ArmarPush
{
    public function __construct(
        private readonly LecturaContextoSolicitudes $solicitudes,
        private readonly CanalesDeAvisoDeCuenta $canales,
    ) {}

    public function para(NotificacionArmada $armada, int $avisoId, int $usuarioId): ?MensajePush
    {
        $canal = CanalPush::deTipo($armada->tipo);

        if ($canal === null) {
            return null;
        }

        $categoria = CategoriaDeAviso::deTipo($armada->tipo);

        $tipo = $armada->tipo->value;
        // La alarma es solo de la nueva solicitud; si la cuenta silenciara las alarmas se enviaría sin ella (ADR 0068).
        $alarma = $armada->tipo === TipoNotificacion::NuevaSolicitudAbierta;
        $recurso = $armada->recurso->value;

        // Con el estado actual de la solicitud, la app sabe qué pantalla abrir sin pedirlo antes (como texto: FCM data es texto).
        $estado = [];

        if ($armada->recurso === RecursoNotificable::Solicitud) {
            $contexto = $this->solicitudes->porIds([$armada->recursoId])[$armada->recursoId] ?? null;

            if ($contexto !== null) {
                $estado = [
                    'estado_solicitud' => $contexto->estado,
                    'rescindida' => $contexto->rescindida ? 'true' : 'false',
                ];
            }
        }

        // Un aviso de reclamo lleva también el otro id: la solicitud (la app abre el reclamo desde el trabajo) o el reclamo.
        if ($armada->recurso === RecursoNotificable::Reclamo && is_int($armada->parametros['solicitud'] ?? null)) {
            $estado['solicitud_id'] = (string) $armada->parametros['solicitud'];
        }

        // La solicitud republicada por baja de cuenta (ADR 0047/0099 §D) es una copia nueva: `recurso_id` sigue
        // siendo la rescindida (donde el cliente calificaba), así que la app necesita el id de la copia aparte.
        if ($armada->tipo === TipoNotificacion::SolicitudRepublicada && is_int($armada->parametros['dato_solicitud_republicada_en'] ?? null)) {
            $estado['solicitud_republicada_en'] = (string) $armada->parametros['dato_solicitud_republicada_en'];
        }

        if (is_int($armada->parametros['dato_reclamo_id'] ?? null)) {
            $estado['reclamo_id'] = (string) $armada->parametros['dato_reclamo_id'];
        }

        $canalesDeLaCuenta = $this->canalesDeLaCuenta($usuarioId);

        return new MensajePush(
            titulo: __("push.titulo.{$tipo}"),
            cuerpo: __("push.cuerpo.{$tipo}", ['recurso' => $armada->recursoId]),
            canal: $canal,
            datos: [
                'tipo' => $tipo,
                'recurso_tipo' => $recurso,
                'recurso_id' => (string) $armada->recursoId,
                'carga' => "{$recurso}:{$armada->recursoId}",
                'canal' => $canal->value,
                'categoria' => $categoria->value,
                'aviso_id' => (string) $avisoId,
                ...$estado,
                ...($alarma ? ['alarma' => '1'] : []),
            ],
            perfil: $categoria->perfil(),
            alarma: $alarma,
            categoria: $categoria,
            // La alarma ignora el canal de la cuenta: suena y vibra siempre (ADR 0068 puntos 4 y 6).
            sonido: $alarma || $canalesDeLaCuenta['sonido'],
            vibracion: $alarma || $canalesDeLaCuenta['vibracion'],
        );
    }

    /**
     * Nunca deja que un fallo al leer el canal de la cuenta frene el reparto del push a los demás destinatarios
     * (`EntregarNotificacion` arma uno por destinatario en el mismo bucle): ante cualquier excepción se reporta y
     * se usa el valor por defecto, igual que «sin preferencias guardadas».
     *
     * @return array{sonido: bool, vibracion: bool}
     */
    private function canalesDeLaCuenta(int $usuarioId): array
    {
        try {
            return $this->canales->canales($usuarioId);
        } catch (\Throwable $excepcion) {
            report($excepcion);

            return ['sonido' => true, 'vibracion' => true];
        }
    }
}
