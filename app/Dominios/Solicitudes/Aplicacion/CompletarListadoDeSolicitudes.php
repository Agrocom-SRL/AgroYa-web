<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Calificaciones\Contratos\EstadoDeCalificacionDeLasSolicitudes;
use App\Dominios\Calificaciones\Contratos\PuntajesDelClienteEnSolicitudes;
use App\Dominios\Flota\Contratos\LecturaIntegrantesDeEquipo;
use App\Dominios\Negociacion\Contratos\OfertasVigentesPorSolicitud;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Proveedores\Contratos\NombreVisibleDelProveedor;
use App\Dominios\Seguridad\Contratos\LecturaContactosDeReferencia;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;

/**
 * Lo que cada fila del listado del cliente (`GET /solicitudes`) trae para que la app no pregunte solicitud por
 * solicitud: la oferta adjudicada resumida (el proveedor, con su teléfono, que el cliente ya recibe al adjudicar),
 * el puntaje que el cliente dio y cuántas ofertas vigentes tiene. Las lee de los demás módulos por sus contratos,
 * en una sola consulta por dato para toda la página.
 */
final class CompletarListadoDeSolicitudes
{
    public function __construct(
        private readonly LecturaIntegrantesDeEquipo $integrantesDeEquipo,
        private readonly NombreVisibleDelProveedor $nombreVisible,
        private readonly LecturaProveedores $proveedores,
        private readonly OfertasVigentesPorSolicitud $ofertas,
        private readonly PuntajesDelClienteEnSolicitudes $puntajes,
        private readonly EstadoDeCalificacionDeLasSolicitudes $calificaciones,
        private readonly LecturaContactosDeReferencia $contactos,
        private readonly VisibilidadDeContactosDeReferencia $visibilidad,
    ) {}

    /**
     * Deja en cada solicitud los atributos `oferta_adjudicada`, `puntaje_cliente`, `ofertas_vigentes` y `calificacion`.
     *
     * @param  iterable<SolicitudServicio>  $solicitudes  todas del mismo cliente
     */
    public function ejecutar(iterable $solicitudes): void
    {
        $lista = [];
        foreach ($solicitudes as $solicitud) {
            $lista[] = $solicitud;
        }

        if ($lista === []) {
            return;
        }

        $ids = array_map(fn (SolicitudServicio $s): int => $s->id, $lista);
        $vigentes = $this->ofertas->contar($ids);
        $puntajes = $this->puntajes->deLasSolicitudes($lista[0]->cliente_id, $ids);

        $calificaciones = $this->calificaciones->delCliente($this->paraCalificar($lista));

        $proveedores = [];
        foreach ($lista as $solicitud) {
            $proveedorId = $solicitud->oferta_adjudicada_id === null ? null : $solicitud->proveedor_id;
            if ($proveedorId !== null && ! array_key_exists($proveedorId, $proveedores)) {
                $proveedores[$proveedorId] = $this->proveedores->proveedor($proveedorId);
            }
        }

        $atienden = [];
        foreach ($lista as $solicitud) {
            $proveedor = $solicitud->oferta_adjudicada_id === null || $solicitud->proveedor_id === null ? null : ($proveedores[$solicitud->proveedor_id] ?? null);
            $atienden[$solicitud->id] = $proveedor === null ? null : $this->quienAtiende($proveedor, $solicitud);
        }

        // Los contactos de todas las cuentas que atienden, en una sola consulta para toda la página.
        $cuentas = array_values(array_unique(array_filter(array_map(fn (?array $a): ?int => $a['usuario_id'] ?? null, $atienden))));
        $contactos = $cuentas === [] ? [] : $this->contactos->deCuentas($cuentas);

        $vencidas = $contactos === [] ? [] : $this->visibilidad->vencidas(array_filter($lista, fn (SolicitudServicio $s): bool => $s->oferta_adjudicada_id !== null));

        foreach ($lista as $solicitud) {
            $atiende = $atienden[$solicitud->id];

            $solicitud->setAttribute('oferta_adjudicada', $atiende === null ? null : [
                'id' => $solicitud->oferta_adjudicada_id,
                'proveedor_id' => $solicitud->proveedor_id,
                'proveedor_nombre' => $atiende['nombre'],
                'proveedor_telefono' => $atiende['telefono'],
            ]);
            $this->adjuntarContactos($solicitud, $atiende['usuario_id'] ?? null, in_array($solicitud->id, $vencidas, true) ? [] : $contactos);
            $solicitud->setAttribute('puntaje_cliente', $puntajes[$solicitud->id] ?? null);
            $solicitud->setAttribute('ofertas_vigentes', $vigentes[$solicitud->id] ?? 0);
            $solicitud->setAttribute('calificacion', $calificaciones[$solicitud->id]);
        }
    }

    /**
     * Deja solo en la solicitud el bloque `calificacion` (para el detalle, que no trae lo demás del listado).
     *
     * @param  list<SolicitudServicio>  $solicitudes
     */
    public function soloCalificacion(array $solicitudes): void
    {
        $calificaciones = $this->calificaciones->delCliente($this->paraCalificar($solicitudes));

        foreach ($solicitudes as $solicitud) {
            $solicitud->setAttribute('calificacion', $calificaciones[$solicitud->id]);
        }
    }

    /** Los contactos del operador viajan solo con la solicitud adjudicada (ADR 0109). */
    public function soloContactos(SolicitudServicio $solicitud): void
    {
        $proveedor = $solicitud->oferta_adjudicada_id === null || $solicitud->proveedor_id === null ? null : $this->proveedores->proveedor($solicitud->proveedor_id);

        $usuarioId = $proveedor === null ? null : $this->quienAtiende($proveedor, $solicitud)['usuario_id'];

        $contactos = $solicitud->oferta_adjudicada_id === null || $usuarioId === null ? [] : $this->contactos->deCuentas([$usuarioId]);
        $vencida = $contactos !== [] && $this->visibilidad->vencidas([$solicitud]) !== [];

        $this->adjuntarContactos($solicitud, $usuarioId, $vencida ? [] : $contactos);
    }

    /**
     * A quién ve el cliente: el titular, salvo en un `tercero`, donde es la persona que opera y nunca el titular (ADR 0115).
     *
     * @return array{usuario_id: ?int, nombre: string, telefono: ?string}
     */
    private function quienAtiende(DatosProveedor $proveedor, SolicitudServicio $solicitud): array
    {
        $operadorId = $solicitud->equipo_id === null ? null : $this->integrantesDeEquipo->integrantes($solicitud->equipo_id)?->operadorId;
        $nombre = $this->nombreVisible->de($proveedor, $operadorId);

        if ($proveedor->tipo !== 'tercero') {
            return ['usuario_id' => $proveedor->usuarioTitularId, 'nombre' => $nombre, 'telefono' => $proveedor->telefono];
        }

        $operador = $this->nombreVisible->operadorVisible($proveedor, $operadorId);

        return ['usuario_id' => $operador?->usuarioId, 'nombre' => $nombre, 'telefono' => $operador?->telefono];
    }

    /** @param  array<int, list<array{nombre: string, telefono: string}>>  $contactos  por cuenta. */
    private function adjuntarContactos(SolicitudServicio $solicitud, ?int $usuarioId, array $contactos): void
    {
        if ($solicitud->oferta_adjudicada_id !== null && $usuarioId !== null) {
            $solicitud->setAttribute('contactos_del_operador', $contactos[$usuarioId] ?? []);
        }
    }

    /**
     * @param  list<SolicitudServicio>  $solicitudes
     * @return array<int, array{desde: ?string, proveedor_id: ?int, equipo_id: ?int}>
     */
    private function paraCalificar(array $solicitudes): array
    {
        $datos = [];
        foreach ($solicitudes as $solicitud) {
            $datos[$solicitud->id] = ['desde' => $solicitud->calificableDesde(), 'proveedor_id' => $solicitud->proveedor_id, 'equipo_id' => $solicitud->equipo_id];
        }

        return $datos;
    }
}
