<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Calificaciones\Contratos\CumplimientoDeLasPartes;
use App\Dominios\Compartido\Dominio\Excepciones\CuentaEnEspera;
use App\Dominios\Negociacion\Aplicacion\FiltrosDeProveedor\DepartamentosDeTrabajo;
use App\Dominios\Negociacion\Aplicacion\FiltrosDeProveedor\SolicitudParaAviso;
use App\Dominios\Negociacion\Dominio\EstadoOferta;
use App\Dominios\Negociacion\Dominio\Excepciones\NegociacionInvalida;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Oferta;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Solicitudes\Contratos\DatosSolicitudAbierta;
use App\Dominios\Solicitudes\Contratos\LecturaMercado;
use Illuminate\Support\Carbon;

/**
 * El mapa de solicitudes abiertas del operador (`negociacion-contrato.md` §8): todas las
 * solicitudes `abierta` y `con_ofertas` de Santa Cruz, con filtros del usuario y sin
 * radio fijo de operación ni división por zonas. Lo ve la cuenta de proveedor u operador aprobada, en revisión o rechazada que
 * no esté en espera (ADR 0094): la aprobación solo frena ofertar. Nunca devuelve nombre, teléfono,
 * documento ni dirección del cliente (§3.4), ni precios de las ofertas de otros proveedores.
 */
final class MercadoDeSolicitudes
{
    public function __construct(
        private readonly LecturaMercado $mercado,
        private readonly LecturaProveedores $proveedores,
        private readonly SinAutocontratacion $autocontratacion,
        private readonly CumplimientoDeLasPartes $cumplimiento,
        private readonly Bloqueos $bloqueos,
        private readonly PreferenciasDeAviso $preferencias,
        private readonly UnTrabajoALaVez $unTrabajo,
        private readonly ReservaPreferente $reserva,
    ) {}

    /** @var array<int, array{porcentaje: ?string, trabajos: int, nivel: string}> el cumplimiento de cada cliente, calculado una vez por pedido. */
    private array $cumplimientoDeClientes = [];

    /**
     * @param  array<string, mixed>  $filtros  hectareas_min/max, precio_ha_min/max, fecha_hasta, cultivo, categoria_cultivo, tipo_aplicacion, bbox, orden, cursor, limite
     * @return array{items: list<array<string, mixed>>, siguiente_cursor: string|null}
     *
     * @throws NegociacionInvalida
     * @throws CuentaEnEspera
     */
    public function listar(int $usuarioId, array $filtros): array
    {
        $proveedor = $this->habilitado($usuarioId);

        $propios = $this->preferencias->departamentosDeTrabajo($usuarioId);
        $filas = $this->filtrar($proveedor, $filtros, $propios);

        $items = array_map(fn (array $fila): array => $this->item($fila['solicitud'], $fila['negociacion'], $fila['vigentes'], $propios), $filas);

        $orden = (string) ($filtros['orden'] ?? 'reciente');
        usort($items, match ($orden) {
            'precio_ha' => fn (array $a, array $b): int => (float) $b['precio_ha_propuesto'] <=> (float) $a['precio_ha_propuesto'],
            'hectareas' => fn (array $a, array $b): int => (float) $b['hectareas_solicitadas'] <=> (float) $a['hectareas_solicitadas'],
            default => fn (array $a, array $b): int => $b['id'] <=> $a['id'],
        });

        $limite = max(1, min((int) ($filtros['limite'] ?? 50), 100));
        $desde = max(0, (int) base64_decode((string) ($filtros['cursor'] ?? ''), true));
        $pagina = array_slice($items, $desde, $limite);
        $siguiente = $desde + $limite < count($items) ? base64_encode((string) ($desde + $limite)) : null;

        return ['items' => $pagina, 'siguiente_cursor' => $siguiente];
    }

    /**
     * El detalle previo a ofertar: lotes (polígonos), estado del terreno y datos del servicio. Sin datos del cliente.
     *
     * @return array<string, mixed>
     *
     * @throws NegociacionInvalida
     */
    public function detalle(int $usuarioId, int $solicitudId): array
    {
        $proveedor = $this->habilitado($usuarioId);
        // La de un cliente sancionado solo la sigue viendo quien ya negocia en ella.
        $negociacion = $this->negociacionDe($proveedor->id, [$solicitudId])[$solicitudId] ?? null;
        $solicitud = $this->mercado->abierta($solicitudId, $negociacion !== null) ?? throw NegociacionInvalida::ajeno('solicitud_ajena');

        // Un cliente bloqueado (o que bloqueó a este proveedor) no existe para él: 404 como cualquier solicitud ajena (ADR 0047, punto 18).
        if ($this->bloqueos->hayEntre($solicitud->clienteUsuarioId, $proveedor->id) || $this->reserva->oculta($proveedor, $solicitudId)) {
            throw NegociacionInvalida::ajeno('solicitud_ajena');
        }

        $vigentes = $this->vigentesPorSolicitud([$solicitudId])[$solicitudId] ?? 0;
        $propios = $this->preferencias->departamentosDeTrabajo($usuarioId);

        // Misma regla que los avisos (ADR 0099, B): una solicitud de otro departamento sin ampliar no le corresponde, salvo que ya ofertó.
        if ($negociacion === null && ! $this->leCorresponde($solicitud, $propios)) {
            throw NegociacionInvalida::ajeno('solicitud_ajena');
        }

        return [
            ...$this->item($solicitud, $negociacion, $vigentes, $propios),
            // Solo por la regla de un trabajo a la vez (ADR 0118).
            'puede_ofertar' => $this->unTrabajo->cuentaAdmite($usuarioId, $solicitud->ventanaHasta, $solicitud->id),
            'producto_indicado' => $solicitud->productoIndicado,
            'aporta_producto' => $solicitud->aportaProducto,
            'fecha_limite' => $solicitud->fechaLimite,
            'motivo_urgencia' => $solicitud->motivoUrgencia,
            'tipo_insumo' => $solicitud->tipoInsumo,
            'productos' => $solicitud->productos,
            'numero_aplicaciones' => $solicitud->numeroAplicaciones,
            'limpieza' => $solicitud->limpieza,
            'disposicion_lotes' => $solicitud->disposicionLotes,
            'detalle_hectareas' => $solicitud->detalleHectareas,
            'observaciones' => $solicitud->observaciones,
            'justificacion_precio' => $solicitud->justificacionPrecio,
            'terreno' => $solicitud->terreno,
        ];
    }

    /**
     * Quién ve el mercado (ADR 0094): la cuenta de proveedor u operador aprobada, en revisión (`pendiente`) o con algo por corregir
     * (`rechazado`), tenga o no un equipo apto. Una suspendida o dada de baja no lo ve. Ofertar sigue
     * exigiendo la cuenta aprobada (`cuenta_no_aprobada`) y un equipo apto (`proveedor_no_habilitado`); eso lo decide {@see Negociar}.
     *
     * @throws NegociacionInvalida `proveedor_no_habilitado` (403): la cuenta no es de proveedor ni de operador, o está suspendida o dada de baja.
     * @throws CuentaEnEspera `cuenta_en_espera` (403): un administrador puso la cuenta en espera y no ve solicitudes nuevas (ADR 0066).
     */
    private function habilitado(int $usuarioId): DatosProveedor
    {
        $espera = $this->proveedores->esperaDeLaCuenta($usuarioId);

        if ($espera !== null) {
            throw new CuentaEnEspera('proveedor', $espera->desde, $espera->motivo);
        }

        $proveedor = $this->proveedores->proveedorDeLaCuenta($usuarioId);

        if ($proveedor === null || ! $proveedor->veElMercado()) {
            throw NegociacionInvalida::prohibido('proveedor_no_habilitado');
        }

        return $proveedor;
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @param  list<string>  $departamentosPropios
     * @return list<array{solicitud: DatosSolicitudAbierta, negociacion: string|null, vigentes: int}>
     */
    private function filtrar(DatosProveedor $proveedor, array $filtros, array $departamentosPropios): array
    {
        $abiertas = $this->mercado->abiertas($this->filtrosDeContenido($filtros));
        $ids = array_map(fn (DatosSolicitudAbierta $s): int => $s->id, $abiertas);

        $negociaciones = $this->negociacionDe($proveedor->id, $ids);
        $vigentes = $this->vigentesPorSolicitud($ids);
        // Ni las solicitudes de su propia cuenta de cliente ni las de otra cuenta de la misma persona (ADR 0046, punto 10).
        $propios = $this->autocontratacion->propios(array_map(fn (DatosSolicitudAbierta $s): int => $s->clienteUsuarioId, $abiertas), $this->autocontratacion->delProveedor($proveedor->id));
        $bbox = $this->bbox($filtros['bbox'] ?? null);
        // Ni las de un cliente con el que tiene un bloqueo vigente, lo haya hecho quien lo haya hecho (ADR 0047, punto 18).
        $bloqueados = $this->bloqueos->clientesBloqueadosDelProveedor($proveedor->id);

        $reservadas = $this->reserva->ocultas($proveedor, $ids);

        $filas = [];
        foreach ($abiertas as $solicitud) {
            if (in_array($solicitud->clienteUsuarioId, $propios, true) || in_array($solicitud->clienteUsuarioId, $bloqueados, true) || in_array($solicitud->id, $reservadas, true)) {
                continue;
            }

            if ($bbox !== null && ($solicitud->centro === null
                || $solicitud->centro['longitud'] < $bbox[0] || $solicitud->centro['latitud'] < $bbox[1]
                || $solicitud->centro['longitud'] > $bbox[2] || $solicitud->centro['latitud'] > $bbox[3])) {
                continue;
            }

            if (! isset($negociaciones[$solicitud->id]) && ! $this->leCorresponde($solicitud, $departamentosPropios)) {
                continue;
            }

            $filas[] = ['solicitud' => $solicitud, 'negociacion' => $negociaciones[$solicitud->id] ?? null, 'vigentes' => $vigentes[$solicitud->id] ?? 0];
        }

        return $filas;
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    private function filtrosDeContenido(array $filtros): array
    {
        return array_filter([
            'hectareas_min' => $filtros['hectareas_min'] ?? null,
            'hectareas_max' => $filtros['hectareas_max'] ?? null,
            'precio_ha_min' => $filtros['precio_ha_min'] ?? null,
            'precio_ha_max' => $filtros['precio_ha_max'] ?? null,
            'fecha_hasta' => $filtros['fecha_hasta'] ?? null,
            'cultivo' => $filtros['cultivo'] ?? null,
            'categoria_cultivo' => $filtros['categoria_cultivo'] ?? null,
            'tipo_aplicacion' => $filtros['tipo_aplicacion'] ?? null,
            'urgente' => $filtros['urgente'] ?? null,
        ], fn (mixed $v): bool => $v !== null && $v !== '');
    }

    /** @return array{0: float, 1: float, 2: float, 3: float}|null oeste, sur, este, norte */
    private function bbox(mixed $texto): ?array
    {
        if (! is_string($texto) || $texto === '') {
            return null;
        }

        $partes = array_map('trim', explode(',', $texto));
        if (count($partes) !== 4 || array_filter($partes, 'is_numeric') !== $partes) {
            throw NegociacionInvalida::dato('bbox_invalido', 'bbox');
        }

        return [(float) $partes[0], (float) $partes[1], (float) $partes[2], (float) $partes[3]];
    }

    /**
     * @param  list<int>  $solicitudIds
     * @return array<int, string> estado de la última oferta del proveedor en cada solicitud
     */
    private function negociacionDe(int $proveedorId, array $solicitudIds): array
    {
        if ($solicitudIds === []) {
            return [];
        }

        return Oferta::query()
            ->where('proveedor_id', $proveedorId)
            ->whereIn('solicitud_id', $solicitudIds)
            ->orderBy('id')
            ->get(['solicitud_id', 'estado'])
            ->mapWithKeys(fn (Oferta $o): array => [$o->solicitud_id => $o->estado->value])
            ->all();
    }

    /**
     * @param  list<int>  $solicitudIds
     * @return array<int, int>
     */
    private function vigentesPorSolicitud(array $solicitudIds): array
    {
        if ($solicitudIds === []) {
            return [];
        }

        return Oferta::query()
            ->whereIn('solicitud_id', $solicitudIds)
            ->where('estado', EstadoOferta::Vigente->value)
            ->selectRaw('solicitud_id, count(*) as total')
            ->groupBy('solicitud_id')
            ->pluck('total', 'solicitud_id')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();
    }

    /** La regla de los avisos, en un solo lugar: sin departamentos declarados ve todo; si no, el suyo o uno ampliado por el cliente. */
    /** @param  list<string>  $departamentosPropios */
    private function leCorresponde(DatosSolicitudAbierta $s, array $departamentosPropios): bool
    {
        if ($departamentosPropios === []) {
            return true;
        }

        return (new DepartamentosDeTrabajo)->admite($departamentosPropios, new SolicitudParaAviso(
            hectareas: $s->hectareasSolicitadas,
            departamentoCodigo: $s->departamentoCodigo,
            tipoAplicacion: $s->tipoAplicacion,
            ampliaAOtrosDepartamentos: $s->ampliaAOtrosDepartamentos,
        ));
    }

    /**
     * @param  list<string>  $departamentosPropios  Los departamentos donde trabaja la cuenta.
     * @return array<string, mixed>
     */
    private function item(DatosSolicitudAbierta $s, ?string $negociacion, int $vigentes, array $departamentosPropios): array
    {
        return [
            'id' => $s->id,
            'centro' => $s->centro,
            'hectareas_solicitadas' => $s->hectareasSolicitadas,
            'precio_ha_propuesto' => $s->precioHaPropuesto,
            'monto_estimado' => $s->montoEstimado,
            'departamento_codigo' => $s->departamentoCodigo,
            // Llega por ampliación del cliente: el operador declaró sus departamentos y este no es uno de ellos (ADR 0099, B).
            'en_otro_departamento' => $departamentosPropios !== [] && $s->departamentoCodigo !== null && $s->ampliaAOtrosDepartamentos
                && ! in_array($s->departamentoCodigo, $departamentosPropios, true),
            'provincia_codigo' => $s->provinciaCodigo,
            'cultivo' => $s->cultivo,
            // Los filtros rápidos de la app separan cultivos de pasturas con esto, sin listas en duro.
            'categoria_cultivo' => $s->categoriaCultivo,
            'tipo_aplicacion' => $s->tipoAplicacion,
            'ventana_desde' => $s->ventanaDesde,
            'ventana_hasta' => $s->ventanaHasta,
            'ofertas_vigentes' => $vigentes,
            'mi_negociacion' => $negociacion,
            'publicada_en' => $s->publicadaEn,
            // El cumplimiento del cliente, antes de ofertar (ADR 0058, punto 6): porcentaje desde 5 trabajos y `nivel` (`nuevo`, `normal` o `bajo`).
            'cumplimiento_cliente' => $this->cumplimientoDeClientes[$s->clienteId] ??= $this->cumplimiento->deCliente($s->clienteId, $s->clienteUsuarioId),
            // Lo que necesita la alerta de «Nueva solicitud»: los días los cuenta el servidor y la portada es una sola foto.
            'dias_restantes' => $this->diasRestantes($s),
            // El filtro rápido «Urgente» de la app (agroya #488) lo lee de acá; el detalle ya lo traía.
            'urgente' => $s->urgente,
            // Continuos, separados o distantes: el operador lo ve en la tarjeta antes de abrir el detalle.
            'disposicion_lotes' => $s->disposicionLotes,
            'detalle_hectareas' => $s->detalleHectareas,
            'foto_portada_url' => $s->fotoPortadaUrl,
            // En la lista, solo el nombre de la propiedad (lo mismo que ya ve en el detalle antes de ofertar); el detalle trae el terreno completo.
            'terreno' => $s->terreno === null ? null : ['nombre' => $s->terreno['nombre'] ?? null],
        ];
    }

    /** Días que faltan para la fecha límite de una solicitud urgente (0 el último día); nulo si no es urgente, no hay fecha límite o ya pasó. */
    private function diasRestantes(DatosSolicitudAbierta $s): ?int
    {
        if (! $s->urgente || $s->fechaLimite === null) {
            return null;
        }

        $dias = (int) Carbon::today()->diffInDays(Carbon::parse($s->fechaLimite)->startOfDay(), false);

        return $dias < 0 ? null : $dias;
    }
}
