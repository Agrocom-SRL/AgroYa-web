<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Compartido\Aplicacion\PaginaPorCursor;
use App\Dominios\Compartido\Dominio\Excepciones\CuentaNoAprobada;
use App\Dominios\Compartido\Dominio\Excepciones\CuentaRestringida;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Terreno;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;

/**
 * Los terrenos del cliente de la cuenta (`GET/POST/PUT /terrenos`,
 * especificación §10.1): se registran una vez y se reutilizan en cada
 * solicitud. Todo parte de `cliente_id` (invariante 5): un id ajeno responde
 * como si no existiera. Registrar es idempotente por `uuid_cliente`
 * (invariante 1) cuando la app lo envía: un reintento devuelve el terreno ya
 * creado y nunca uno segundo.
 */
final class GestionarTerrenos
{
    public function __construct(private readonly ClienteDeLaCuenta $clientes) {}

    /** @return Collection<int, Terreno> */
    public function listar(int $usuarioId): Collection
    {
        $cliente = $this->clientes->resolver($usuarioId);

        return Terreno::query()->where('cliente_id', $cliente->id)->with('fotos')->orderBy('nombre')->get();
    }

    /**
     * Una página de los terrenos del cliente, por nombre, por cursor opaco (ver {@see PaginaPorCursor}).
     *
     * @return array{terrenos: list<Terreno>, siguiente_cursor: string|null}
     */
    public function listarPaginado(int $usuarioId, int $limite, ?string $cursor): array
    {
        $cliente = $this->clientes->resolver($usuarioId);

        $pagina = PaginaPorCursor::deConsulta(Terreno::query()->where('cliente_id', $cliente->id)->with('fotos'), 'nombre', false, $limite, $cursor);

        return ['terrenos' => $pagina['filas'], 'siguiente_cursor' => $pagina['siguiente_cursor']];
    }

    /** @throws SolicitudInvalida `terrenoAjeno` (404) si no es del cliente. */
    public function obtener(int $usuarioId, int $terrenoId): Terreno
    {
        $cliente = $this->clientes->resolver($usuarioId);

        $terreno = Terreno::query()->where('cliente_id', $cliente->id)->with('fotos')->find($terrenoId);

        if ($terreno === null) {
            throw SolicitudInvalida::terrenoAjeno();
        }

        return $terreno;
    }

    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws SolicitudInvalida
     */
    public function crear(int $usuarioId, array $datos): Terreno
    {
        return $this->registrar($usuarioId, $datos)[0];
    }

    /**
     * Para el panel: registra un terreno en nombre de un cliente elegido,
     * sin validar que sea activo (el rol puede elegir a quién registrar).
     * El administrador que llama queda como `created_by` en la bitácora (invariante 9).
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws SolicitudInvalida
     */
    public function crearParaCliente(int $clienteId, array $datos): Terreno
    {
        $uuid = isset($datos['uuid_cliente']) && $datos['uuid_cliente'] !== '' ? (string) $datos['uuid_cliente'] : null;
        unset($datos['uuid_cliente']);

        if ($uuid !== null) {
            $existente = $this->porUuid($uuid);
            if ($existente !== null) {
                return $this->deLaCuenta($existente, $clienteId);
            }
            $datos['uuid_cliente'] = $uuid;
        }

        try {
            $terreno = Terreno::query()->create([...$datos, 'cliente_id' => $clienteId]);
        } catch (QueryException $excepcion) {
            $ganador = $uuid === null ? null : $this->porUuid($uuid);
            if ($ganador === null) {
                throw $excepcion;
            }

            return $this->deLaCuenta($ganador, $clienteId);
        }

        return $terreno->refresh()->load('fotos');
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{0: Terreno, 1: bool} el terreno y si se creó ahora (`false` = reintento con el mismo `uuid_cliente`).
     *
     * @throws SolicitudInvalida
     */
    public function registrar(int $usuarioId, array $datos): array
    {
        $cliente = $this->clientes->activo($usuarioId);
        $uuid = isset($datos['uuid_cliente']) && $datos['uuid_cliente'] !== '' ? (string) $datos['uuid_cliente'] : null;
        unset($datos['uuid_cliente']);

        if ($uuid !== null) {
            $existente = $this->porUuid($uuid);
            if ($existente !== null) {
                return [$this->deLaCuenta($existente, $cliente->id), false];
            }
            $datos['uuid_cliente'] = $uuid;
        }

        try {
            $terreno = Terreno::query()->create([...$datos, 'cliente_id' => $cliente->id]);
        } catch (QueryException $excepcion) {
            // Dos reintentos en paralelo: gana el primero y el segundo recibe esa misma fila.
            $ganador = $uuid === null ? null : $this->porUuid($uuid);
            if ($ganador === null) {
                throw $excepcion;
            }

            return [$this->deLaCuenta($ganador, $cliente->id), false];
        }

        return [$terreno->refresh()->load('fotos'), true];
    }

    /** @param  array<string, mixed>  $datos */
    public function actualizar(int $usuarioId, int $terrenoId, array $datos): Terreno
    {
        $this->clientes->activo($usuarioId);
        $terreno = $this->obtener($usuarioId, $terrenoId);
        $this->exigirSinSancionSiEstaPublicado($usuarioId, $terreno->id);
        // El uuid nace con el registro y no se cambia.
        unset($datos['uuid_cliente']);

        // Cambiar o quitar el departamento sin elegir provincia suelta la provincia anterior:
        // pertenecía a otro departamento y dejarla dejaría la ubicación incoherente.
        if (array_key_exists('departamento_codigo', $datos)
            && $datos['departamento_codigo'] !== $terreno->departamento_codigo
            && ! array_key_exists('provincia_codigo', $datos)) {
            $datos['provincia_codigo'] = null;
        }

        $terreno->fill($datos)->save();

        return $terreno->refresh();
    }

    /**
     * Un cliente sancionado no cambia la propiedad (ni sus fotos) que los operadores ven en una solicitud publicada (ADR 0058).
     * Las demás propiedades se editan como siempre.
     *
     * @throws SolicitudInvalida|CuentaNoAprobada|CuentaRestringida
     */
    public function exigirSinSancionSiEstaPublicado(int $usuarioId, int $terrenoId): void
    {
        $publicado = SolicitudServicio::query()
            ->where('terreno_id', $terrenoId)
            ->whereIn('estado', [EstadoSolicitud::Abierta->value, EstadoSolicitud::ConOfertas->value])
            ->exists();

        if ($publicado) {
            $this->clientes->exigirSinSancion($usuarioId);
        }
    }

    /** Incluye los dados de baja: su uuid ya se usó y un reintento no crea otro. */
    private function porUuid(string $uuid): ?Terreno
    {
        return Terreno::withTrashed()->with('fotos')->where('uuid_cliente', $uuid)->first();
    }

    /** Un `uuid_cliente` de otro cliente no revela ese terreno; uno dado de baja tampoco vuelve. */
    private function deLaCuenta(Terreno $terreno, int $clienteId): Terreno
    {
        if ($terreno->cliente_id !== $clienteId || $terreno->trashed()) {
            throw SolicitudInvalida::uuidDeTerrenoEnUso();
        }

        return $terreno;
    }
}
