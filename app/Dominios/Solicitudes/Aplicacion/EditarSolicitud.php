<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Compartido\Dominio\Excepciones\CuentaRestringida;
use App\Dominios\Compartido\Dominio\MontoDelServicio;
use App\Dominios\Compartido\Dominio\TextoLibre;
use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use App\Dominios\Negociacion\Contratos\CerrarOfertasPorCambioDeSolicitud;
use App\Dominios\Solicitudes\Contratos\Eventos\PrecioPropuestoCambiado;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudEditada;
use App\Dominios\Solicitudes\Contratos\LecturaUbicaciones;
use App\Dominios\Solicitudes\Dominio\ActorSolicitud;
use App\Dominios\Solicitudes\Dominio\AportaProducto;
use App\Dominios\Solicitudes\Dominio\CamposEditables;
use App\Dominios\Solicitudes\Dominio\CatalogoDeProductos;
use App\Dominios\Solicitudes\Dominio\DisposicionLotes;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Dominio\Excepciones\EstadoNoPermiteAccion;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Dominio\LimpiezaTerreno;
use App\Dominios\Solicitudes\Dominio\TipoAplicacionServicio;
use App\Dominios\Solicitudes\Dominio\TipoInsumoSolicitud;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\HistorialSolicitud;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Terreno;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * El cliente edita su solicitud hasta antes de adjudicar (`PATCH /api/solicitudes/{id}`, ADR 0065): en `borrador`, `abierta` y
 * `con_ofertas`; desde `adjudicada` es 409 `estado_no_permite_edicion` (ahí se rescinde y se vuelve a publicar, ADR 0064).
 * Parcial: solo cambia lo que llega. Sin cambios reales responde la solicitud tal cual, sin historial ni avisos.
 *
 * Todo ocurre en una transacción con la solicitud bloqueada. Un cambio **sustancial** ({@see CamposEditables}) cierra las ofertas
 * vigentes en esa misma transacción (bloqueo de la solicitud y luego de las ofertas, invariante 12); uno menor las deja vivas.
 * Lo que sigue (avisos y tiempo real) lo hace la negociación al escuchar {@see SolicitudEditada}; si cambió el precio,
 * se anuncia además {@see PrecioPropuestoCambiado}, el mismo hecho de siempre, para no duplicar su aviso.
 * Editar una solicitud en el mercado nunca repite el aviso de «nueva solicitud» a todos los operadores.
 */
final class EditarSolicitud
{
    public function __construct(
        private readonly ClienteDeLaCuenta $clientes,
        private readonly ObtenerSolicitudDelCliente $solicitudes,
        private readonly LecturaUbicaciones $ubicaciones,
        private readonly CerrarOfertasPorCambioDeSolicitud $cerrarOfertas,
    ) {}

    /**
     * @param  array<string, mixed>  $datos  solo las claves de {@see CamposEditables::todos()}; una clave presente con `null` limpia el campo.
     *
     * @throws SolicitudInvalida `solicitudAjena` (404) si no es del cliente; 422 si un valor no cumple las reglas de publicar.
     * @throws EstadoNoPermiteAccion `estado_no_permite_edicion` (409) desde `adjudicada`.
     * @throws CuentaRestringida `403 cuenta_restringida` si cambia una solicitud publicada con una restricción vigente.
     */
    public function ejecutar(int $usuarioId, int $solicitudId, array $datos): SolicitudServicio
    {
        $cliente = $this->clientes->activo($usuarioId);
        $solicitud = $this->solicitudes->ejecutar($usuarioId, $solicitudId);
        $datos = array_intersect_key($datos, array_flip(CamposEditables::todos()));

        $editada = DB::transaction(function () use ($usuarioId, $solicitud, $cliente, $datos): SolicitudServicio {
            /** @var SolicitudServicio $actual */
            $actual = SolicitudServicio::query()->lockForUpdate()->findOrFail($solicitud->id);

            if (! CamposEditables::admiteEdicion($actual->estado)) {
                throw EstadoNoPermiteAccion::edicion();
            }

            $antes = $this->valoresDe($actual);
            $despues = $this->aplicar($actual, $antes, $datos, $cliente->id);
            $cambiados = array_values(array_filter(CamposEditables::todos(), fn (string $campo): bool => $antes[$campo] !== $despues[$campo]));

            if ($cambiados === []) {
                return $actual;
            }

            $enMercado = $actual->estado->enMercado();
            // Sancionado, no se mueve lo publicado (ADR 0058); sus borradores sí se editan.
            if ($enMercado) {
                $this->clientes->exigirSinSancion($usuarioId);
            }
            $antesDelAviso = $this->paraFiltros($actual);
            $sustancial = CamposEditables::esSustancial($cambiados);
            $precioAnterior = $actual->precio_ha_propuesto;

            $actual->forceFill($this->atributos($actual, $despues, $cambiados))->save();

            $paso = HistorialSolicitud::query()->create([
                'solicitud_id' => $actual->id,
                'estado_anterior' => $actual->estado,
                'estado_nuevo' => $actual->estado,
                'origen' => ActorSolicitud::Cliente,
                'actor_usuario_id' => $cliente->usuario_id,
                'motivo' => Texto::de('solicitudes.edicion.historial', ['campos' => $this->textoDeCampos($cambiados)]),
            ]);

            $proveedoresCerrados = [];
            if ($sustancial && $enMercado) {
                $proveedoresCerrados = $this->cerrarOfertas->cerrar($actual->id, Texto::de('solicitudes.edicion.oferta_cerrada'));
            }

            // `cerrar` pudo devolver la solicitud a `abierta` por su propia máquina: se relee para responder el estado real.
            $actual->refresh();

            if ($enMercado) {
                if (in_array('precio_ha_propuesto', $cambiados, true)) {
                    event(new PrecioPropuestoCambiado($actual->id, $precioAnterior === null ? null : (string) $precioAnterior, (string) $actual->precio_ha_propuesto));
                }

                event(new SolicitudEditada(
                    $actual->id,
                    $cambiados,
                    $sustancial,
                    substr(sha1($paso->id.'|'.json_encode(array_intersect_key($despues, array_flip($cambiados)))), 0, 12),
                    $cliente->usuario_id,
                    (string) $actual->precio_ha_propuesto,
                    $antesDelAviso,
                    $this->paraFiltros($actual),
                    $proveedoresCerrados,
                    $this->proveedorQueRescindioElOrigen($actual),
                ));
            }

            return $actual;
        });

        return $editada->load(['terreno', 'historial']);
    }

    /** El proveedor que rescindió la cancelada de la que esta es copia (ADR 0064): no recibe el aviso de «nueva solicitud». */
    private function proveedorQueRescindioElOrigen(SolicitudServicio $solicitud): ?int
    {
        if ($solicitud->republicada_de_id === null) {
            return null;
        }

        $origen = SolicitudServicio::query()->find($solicitud->republicada_de_id);

        return $origen?->rescindida_por === ActorSolicitud::Proveedor ? $origen->proveedor_id : null;
    }

    /**
     * Los valores editables de la solicitud, normalizados para compararlos: decimales a 4 decimales, productos en el orden del catálogo,
     * texto vacío como nulo, enums por su valor.
     *
     * @return array<string, mixed>
     */
    private function valoresDe(SolicitudServicio $solicitud): array
    {
        return [
            'terreno_id' => $solicitud->terreno_id,
            'hectareas_solicitadas' => $this->decimal($solicitud->hectareas_solicitadas),
            'tipo_aplicacion' => $solicitud->tipo_aplicacion->value,
            'cultivo' => $this->texto($solicitud->cultivo),
            'numero_aplicaciones' => $solicitud->numero_aplicaciones,
            'tipo_insumo' => $solicitud->tipo_insumo?->value,
            'productos' => $this->productos($solicitud->productos ?? []),
            'producto_indicado' => $this->texto($solicitud->producto_indicado),
            'aporta_producto' => $solicitud->aporta_producto->value,
            'ventana_desde' => $solicitud->ventana_desde?->toDateString(),
            'ventana_hasta' => $solicitud->ventana_hasta?->toDateString(),
            'urgente' => (bool) $solicitud->urgente,
            'fecha_limite' => $solicitud->fecha_limite?->toDateString(),
            'motivo_urgencia' => $solicitud->motivo_urgencia?->value,
            'limpieza' => $solicitud->limpieza?->value,
            'disposicion_lotes' => $solicitud->disposicion_lotes?->value,
            'amplia_a_otros_departamentos' => (bool) $solicitud->amplia_a_otros_departamentos,
            'observaciones' => $this->texto($solicitud->observaciones),
            'detalle_hectareas' => $this->texto($solicitud->detalle_hectareas),
            'precio_ha_propuesto' => $this->decimal($solicitud->precio_ha_propuesto),
            'justificacion_precio' => TextoLibre::sanear($solicitud->justificacion_precio),
        ];
    }

    /**
     * Mezcla lo recibido con lo vigente y aplica las reglas de crear y publicar a lo que cambia.
     *
     * @param  array<string, mixed>  $vigente
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     *
     * @throws SolicitudInvalida
     */
    private function aplicar(SolicitudServicio $actual, array $vigente, array $datos, int $clienteId): array
    {
        $nuevo = $vigente;

        foreach ($datos as $campo => $valor) {
            $nuevo[$campo] = match ($campo) {
                'terreno_id' => (int) $valor,
                'hectareas_solicitadas', 'precio_ha_propuesto' => $this->decimal($valor),
                'tipo_aplicacion' => TipoAplicacionServicio::from((string) $valor)->value,
                'aporta_producto' => AportaProducto::from((string) $valor)->value,
                'tipo_insumo' => $valor === null ? null : TipoInsumoSolicitud::from((string) $valor)->value,
                'limpieza' => $valor === null ? null : LimpiezaTerreno::from((string) $valor)->value,
                'disposicion_lotes' => $valor === null ? null : DisposicionLotes::from((string) $valor)->value,
                'numero_aplicaciones' => $valor === null ? null : (int) $valor,
                'productos' => $this->productos((array) ($valor ?? [])),
                'urgente', 'amplia_a_otros_departamentos' => (bool) $valor,
                'justificacion_precio' => TextoLibre::sanear($valor === null ? null : (string) $valor),
                default => $valor === null ? null : $this->texto((string) $valor),
            };
        }

        $cambioElTerreno = $nuevo['terreno_id'] !== $vigente['terreno_id'];
        $cambiaTerrenoOHectareas = $cambioElTerreno || $nuevo['hectareas_solicitadas'] !== $vigente['hectareas_solicitadas'];

        if ($cambiaTerrenoOHectareas) {
            /** @var Terreno|null $terreno */
            $terreno = Terreno::query()->where('cliente_id', $clienteId)->find($nuevo['terreno_id']);
            if ($terreno === null) {
                throw $cambioElTerreno ? SolicitudInvalida::terrenoAjeno() : SolicitudInvalida::terrenoNoDisponible();
            }

            if (BigDecimal::of($nuevo['hectareas_solicitadas'])->isGreaterThan(BigDecimal::of($terreno->hectareas))) {
                throw SolicitudInvalida::hectareasExcedenTerreno($nuevo['hectareas_solicitadas'], $terreno->hectareas);
            }

            // Fuera del borrador la ubicación ya está congelada: el terreno nuevo la recalcula, y debe poder publicarse.
            if ($cambioElTerreno && $actual->estado !== EstadoSolicitud::Borrador) {
                $this->validarUbicacion($terreno);
            }

            // La limpieza describe el terreno: si el cliente no la manda con el terreno nuevo, rige la de ese terreno.
            if ($cambioElTerreno && ! array_key_exists('limpieza', $datos) && $terreno->limpieza !== null) {
                $nuevo['limpieza'] = $terreno->limpieza->value;
            }
        }

        if (array_key_exists('precio_ha_propuesto', $datos)) {
            PublicarSolicitud::validarPrecioDe($nuevo['precio_ha_propuesto']);
        }

        // Cada extremo se valida solo si cambió: una `ventana_desde` vieja que el cliente no toca no se revalida
        // contra «hoy» (no rompe solicitudes ya creadas con fechas pasadas).
        if (array_key_exists('ventana_hasta', $datos) && $nuevo['ventana_hasta'] !== $vigente['ventana_hasta']) {
            PublicarSolicitud::validarVentanaDe($nuevo['ventana_hasta']);
        }

        if (array_key_exists('ventana_desde', $datos) && $nuevo['ventana_desde'] !== $vigente['ventana_desde']) {
            PublicarSolicitud::validarVentanaDe(null, $nuevo['ventana_desde']);
        }

        if (array_intersect(['urgente', 'fecha_limite', 'motivo_urgencia', 'ventana_desde', 'ventana_hasta'], array_keys($datos)) !== []) {
            $urgencia = UrgenciaDeSolicitud::validar($nuevo['urgente'], $nuevo['fecha_limite'], $nuevo['motivo_urgencia'], $nuevo['ventana_desde'], $nuevo['ventana_hasta']);
            $nuevo['fecha_limite'] = $urgencia['fecha_limite'];
            $nuevo['motivo_urgencia'] = $urgencia['motivo_urgencia']?->value;
        }

        if (array_intersect(['tipo_insumo', 'productos', 'producto_indicado'], array_keys($datos)) !== []) {
            $this->validarProductos($nuevo);
            // Solo marcó productos del catálogo: el texto que leen el panel y las apps es su lista de nombres (como al crear).
            if ($nuevo['producto_indicado'] === null) {
                $nuevo['producto_indicado'] = implode(', ', array_map(fn (string $codigo): string => Texto::de("solicitudes.productos.{$codigo}"), $nuevo['productos'] ?? []));
            }
        }

        return $nuevo;
    }

    /**
     * @param  array<string, mixed>  $nuevo
     *
     * @throws SolicitudInvalida
     */
    private function validarProductos(array $nuevo): void
    {
        $productos = $nuevo['productos'] ?? [];

        if ($productos !== []) {
            $tipo = TipoInsumoSolicitud::tryFrom((string) $nuevo['tipo_insumo']);
            if ($tipo === null || array_filter($productos, fn (string $codigo): bool => ! CatalogoDeProductos::pertenece($tipo, $codigo)) !== []) {
                throw SolicitudInvalida::productoNoEsDelTipo();
            }
        }

        if ($nuevo['producto_indicado'] === null && $productos === []) {
            throw SolicitudInvalida::productoRequerido();
        }
    }

    /** Departamento y provincia obligatorios y coherentes entre sí, como al publicar (ADR 0045, punto 3). */
    private function validarUbicacion(Terreno $terreno): void
    {
        if ($terreno->departamento_codigo === null || $terreno->departamento_codigo === '') {
            throw SolicitudInvalida::terrenoSinDepartamento();
        }

        if ($terreno->provincia_codigo === null || $terreno->provincia_codigo === '') {
            throw SolicitudInvalida::terrenoSinProvincia();
        }

        if (! $this->ubicaciones->provinciaEsDelDepartamento($terreno->departamento_codigo, $terreno->provincia_codigo)) {
            throw SolicitudInvalida::provinciaNoEsDelDepartamento();
        }
    }

    /**
     * Lo que se escribe: los campos que cambiaron, más lo que se deriva (el monto, y la ubicación congelada si cambió el terreno).
     *
     * @param  array<string, mixed>  $despues
     * @param  list<string>  $cambiados
     * @return array<string, mixed>
     */
    private function atributos(SolicitudServicio $actual, array $despues, array $cambiados): array
    {
        $atributos = array_intersect_key($despues, array_flip($cambiados));

        if (array_key_exists('productos', $atributos)) {
            $atributos['productos'] = $atributos['productos'] === [] ? null : $atributos['productos'];
        }

        if (array_intersect(['hectareas_solicitadas', 'precio_ha_propuesto'], $cambiados) !== [] && $despues['precio_ha_propuesto'] !== null) {
            $atributos['monto_estimado'] = MontoDelServicio::monto($despues['hectareas_solicitadas'], $despues['precio_ha_propuesto']);
        }

        if (in_array('terreno_id', $cambiados, true) && $actual->estado !== EstadoSolicitud::Borrador) {
            /** @var Terreno $terreno */
            $terreno = Terreno::query()->findOrFail($despues['terreno_id']);
            $atributos['departamento_codigo'] = $terreno->departamento_codigo;
            $atributos['provincia_codigo'] = $terreno->provincia_codigo;
            $atributos['municipio'] = $terreno->municipio;
        }

        // `producto_indicado` puede haberse derivado de los productos aunque el cliente no lo mandara.
        if ($despues['producto_indicado'] !== $this->texto($actual->producto_indicado)) {
            $atributos['producto_indicado'] = $despues['producto_indicado'];
        }

        return $atributos;
    }

    /**
     * Lo que miran los filtros de aviso del operador.
     *
     * @return array{hectareas: string, departamento_codigo: ?string, tipo_aplicacion: string, amplia_a_otros_departamentos: bool}
     */
    private function paraFiltros(SolicitudServicio $solicitud): array
    {
        return [
            'hectareas' => (string) $solicitud->hectareas_solicitadas,
            'departamento_codigo' => $solicitud->departamento_codigo,
            'tipo_aplicacion' => $solicitud->tipo_aplicacion->value,
            'amplia_a_otros_departamentos' => (bool) $solicitud->amplia_a_otros_departamentos,
        ];
    }

    /** @param  list<string>  $campos */
    private function textoDeCampos(array $campos): string
    {
        $nombres = array_map(fn (string $campo): string => Texto::de("solicitudes.edicion.campos.{$campo}"), $campos);

        return implode(', ', array_values(array_unique($nombres)));
    }

    private function decimal(mixed $valor): ?string
    {
        return $valor === null || $valor === '' ? null : (string) BigDecimal::of((string) $valor)->toScale(4);
    }

    private function texto(?string $valor): ?string
    {
        $limpio = trim((string) $valor);

        return $limpio === '' ? null : $limpio;
    }

    /**
     * @param  array<int, mixed>  $productos
     * @return list<string>
     */
    private function productos(array $productos): array
    {
        return array_values(array_intersect(CatalogoDeProductos::codigos(), array_map('strval', $productos)));
    }
}
