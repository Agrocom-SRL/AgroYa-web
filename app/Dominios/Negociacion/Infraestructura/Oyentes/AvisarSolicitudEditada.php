<?php

namespace App\Dominios\Negociacion\Infraestructura\Oyentes;

use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use App\Dominios\Negociacion\Aplicacion\Avisador;
use App\Dominios\Negociacion\Aplicacion\DestinatariosDeNuevaSolicitud;
use App\Dominios\Negociacion\Aplicacion\FiltrosDeProveedor\SolicitudParaAviso;
use App\Dominios\Negociacion\Aplicacion\OleadasDeAvisos;
use App\Dominios\Negociacion\Aplicacion\RegistroDeAvisos;
use App\Dominios\Negociacion\Aplicacion\ReservaPreferente;
use App\Dominios\Negociacion\Aplicacion\UnTrabajoALaVez;
use App\Dominios\Negociacion\Dominio\EstadoOferta;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Oferta;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudEditada;

/**
 * Cuando el cliente edita su solicitud en el mercado (ADR 0065):
 *
 * - **Quienes ofertaron** reciben un aviso. Si el cambio fue de fondo, sus ofertas ya se cerraron y el aviso es el cierre («la
 *   solicitud cambió y tu oferta se cerró; puedes volver a ofertar»); si fue menor, sus ofertas siguen y el aviso lista qué cambió.
 *   Un cambio solo de precio ya lo avisa {@see AvisarCambioDePrecio}, así que acá no se repite.
 * - **El tiempo real** refresca la pantalla del cliente y la de los ofertantes (`solicitud_editada`); nadie más recibe un push.
 * - **El aviso de «nueva solicitud» no se repite a todos:** solo lo recibe el operador al que antes los filtros dejaban fuera y
 *   ahora la solicitud coincide, y nunca el proveedor que rescindió la solicitud origen de una republicación. Es la diferencia entre quién coincide después y quién coincidía antes.
 *
 * Las claves de los avisos llevan la huella de la edición: reentregar el mismo hecho no duplica nada.
 */
final class AvisarSolicitudEditada
{
    public function __construct(
        private readonly LecturaProveedores $proveedores,
        private readonly Avisador $avisos,
        private readonly DestinatariosDeNuevaSolicitud $destinatarios,
        private readonly RegistroDeAvisos $registro,
        private readonly UnTrabajoALaVez $unTrabajo,
        private readonly ReservaPreferente $reserva,
        private readonly OleadasDeAvisos $oleadas,
    ) {}

    public function handle(SolicitudEditada $evento): void
    {
        $clave = "solicitud_editada:{$evento->solicitudId}:{$evento->huella}";
        $ofertantes = $this->usuariosDeLosOfertantes($evento);
        $campos = $this->camposParaElAviso($evento);

        if ($evento->sustancial) {
            $this->avisos->avisar('oferta_retirada', $clave, [
                'solicitud' => $evento->solicitudId,
                'motivo' => Texto::de('solicitudes.edicion.oferta_cerrada'),
            ], $evento->solicitudId, $ofertantes, [$evento->clienteUsuarioId]);
        } elseif ($campos !== []) {
            $this->avisos->avisar('solicitud_editada', $clave, [
                'solicitud' => $evento->solicitudId,
                'campos' => implode(', ', $campos),
            ], $evento->solicitudId, $ofertantes, [$evento->clienteUsuarioId]);
        } else {
            // Solo cambió el precio: el aviso lo da el cambio de precio; acá solo se refrescan las pantallas.
            $this->avisos->sincronizar('solicitud_editada', $evento->solicitudId, array_values(array_unique([$evento->clienteUsuarioId, ...$ofertantes])));
        }

        $this->avisarALosQueAhoraCoinciden($evento);
        // Si la marcó urgente (o ya nadie del equipo puede tomarla), la reserva termina acá mismo.
        $this->oleadas->revisarReserva($evento->solicitudId);
    }

    /** @return list<int> */
    private function usuariosDeLosOfertantes(SolicitudEditada $evento): array
    {
        $proveedores = $evento->sustancial
            ? $evento->proveedoresCerradosIds
            : Oferta::query()->where('solicitud_id', $evento->solicitudId)->where('estado', EstadoOferta::Vigente->value)->pluck('proveedor_id')->map(fn ($id): int => (int) $id)->unique()->all();

        $usuarios = [];
        foreach ($proveedores as $proveedorId) {
            array_push($usuarios, ...$this->proveedores->usuariosDeAviso($proveedorId));
        }

        return array_values(array_unique($usuarios));
    }

    /**
     * Los nombres legibles de lo que cambió, sin el precio (lo avisa su propio hecho) y sin repetir los que comparten nombre.
     *
     * @return list<string>
     */
    private function camposParaElAviso(SolicitudEditada $evento): array
    {
        $sinPrecio = array_diff($evento->camposCambiados, ['precio_ha_propuesto']);

        return array_values(array_unique(array_map(fn (string $campo): string => Texto::de("solicitudes.edicion.campos.{$campo}"), $sinPrecio)));
    }

    private function avisarALosQueAhoraCoinciden(SolicitudEditada $evento): void
    {
        if ($evento->antes === $evento->despues) {
            return;
        }

        $antes = $this->destinatarios->de($this->paraAviso($evento->antes), $evento->clienteUsuarioId, $evento->proveedorExcluidoId);
        $ahora = $this->destinatarios->de($this->paraAviso($evento->despues), $evento->clienteUsuarioId, $evento->proveedorExcluidoId);
        // Quien tiene un trabajo en marcha que no le deja tomarla no recibe el aviso (ADR 0118); tampoco quien aún no puede verla.
        $nuevos = array_values(array_filter(array_diff($ahora, $antes), fn (int $usuario): bool => $this->puedeVerla($usuario, $evento->solicitudId)
            && $this->unTrabajo->cuentaAdmiteSolicitud($usuario, $evento->solicitudId)));

        if ($nuevos === []) {
            return;
        }

        $this->registro->registrar($evento->solicitudId, $nuevos);

        // La misma clave del aviso original: quien ya lo recibió alguna vez no lo recibe de nuevo.
        $this->avisos->avisar('nueva_solicitud_abierta', "nueva_solicitud_abierta:{$evento->solicitudId}", [
            'solicitud' => $evento->solicitudId,
            'hectareas' => $evento->despues['hectareas'],
            'precio' => $evento->precioHa,
        ], $evento->solicitudId, $nuevos, [$evento->clienteUsuarioId]);
    }

    private function puedeVerla(int $usuarioId, int $solicitudId): bool
    {
        $proveedor = $this->proveedores->proveedorDeLaCuenta($usuarioId);

        return $proveedor === null || ! $this->reserva->oculta($proveedor, $solicitudId);
    }

    /** @param  array{hectareas: string, departamento_codigo: ?string, tipo_aplicacion: string, amplia_a_otros_departamentos?: bool}  $datos */
    private function paraAviso(array $datos): SolicitudParaAviso
    {
        return new SolicitudParaAviso($datos['hectareas'], $datos['departamento_codigo'], $datos['tipo_aplicacion'], $datos['amplia_a_otros_departamentos'] ?? false);
    }
}
