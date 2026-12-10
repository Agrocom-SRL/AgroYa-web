<?php

namespace App\Dominios\Notificaciones\Dominio;

/**
 * Cómo suena un aviso push (ADR 0068): el canal de Android que lo lleva y el sonido propio de cada familia de avisos.
 * Es contrato con las apps. En Android los canales son inmutables y el sonido vive en el canal, así que los ids cuyo
 * sonido cambió llevan sufijo de versión (`_v2`) para que la app cree canales nuevos; una app que aún no los conoce
 * cae al canal por defecto de FCM. Los nombres de sonido son archivos de la app: `res/raw/<nombre>` en Android
 * (sin extensión) y `<nombre>.caf` en iOS.
 *
 * Es independiente de {@see CanalPush}, que sigue siendo la categoría estable del aviso (`data.canal`, categoría de
 * iOS y filtro de «marcar como leídas»).
 */
enum PerfilSonoroPush: string
{
    /** Nueva solicitud para el operador: suena como alarma. */
    case NuevaSolicitud = 'nueva_solicitud';

    /** Ofertas y estado de la negociación (oferta recibida para el cliente). */
    case Oferta = 'oferta';

    /** Trabajo rescindido (ambas partes). */
    case Rescision = 'rescision';

    /** Mensaje de la conversación (ambas partes). */
    case Mensaje = 'mensaje';

    /** Lo demás: cuenta, trabajo, soporte; sonido por defecto del sistema. */
    case Cuenta = 'cuenta';

    public static function deTipo(TipoNotificacion $tipo, CanalPush $canal): self
    {
        if ($tipo === TipoNotificacion::SolicitudRescindida) {
            return self::Rescision;
        }

        return match ($canal) {
            CanalPush::NuevasSolicitudes => self::NuevaSolicitud,
            CanalPush::Ofertas => self::Oferta,
            CanalPush::Mensajes => self::Mensaje,
            CanalPush::Cuenta => self::Cuenta,
        };
    }

    /** Id del canal de Android (versionado donde el sonido cambió). */
    public function canalAndroid(): string
    {
        return match ($this) {
            self::NuevaSolicitud => 'nuevas_solicitudes_v2',
            self::Oferta => 'ofertas_v2',
            self::Rescision => 'rescisiones_v1',
            self::Mensaje => 'mensajes_v2',
            self::Cuenta => 'cuenta',
        };
    }

    /** Recurso `raw` de Android (sin extensión), o `null` para el sonido por defecto. */
    public function sonido(): ?string
    {
        return match ($this) {
            self::NuevaSolicitud => 'agroya_nueva_solicitud',
            self::Oferta => 'agroya_oferta',
            self::Rescision => 'agroya_rescision',
            self::Mensaje => 'agroya_mensaje',
            self::Cuenta => null,
        };
    }

    /** Archivo de sonido de iOS (`.caf` en el bundle) o `default`. */
    public function sonidoApns(): string
    {
        $sonido = $this->sonido();

        return $sonido === null ? 'default' : "{$sonido}.caf";
    }
}
