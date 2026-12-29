<?php

namespace App\Dominios\Proveedores\Infraestructura;

use App\Dominios\Calificaciones\Contratos\RestriccionesDeCuenta;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Flota\Contratos\DatosDronDeCuenta;
use App\Dominios\Flota\Contratos\FlotaDeLaCuenta;
use App\Dominios\Flota\Contratos\LecturaDrones;
use App\Dominios\Proveedores\Contratos\DatosPropiosDelProveedor;
use App\Dominios\Proveedores\Contratos\LecturaDeDatosPropiosDelProveedor;
use App\Dominios\Proveedores\Dominio\SiguientePasoDelRegistro;
use App\Dominios\Proveedores\Dominio\TipoProveedor;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor as TipoSujeto;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Verificacion\Contratos\VerificacionDocumental;
use Illuminate\Support\Carbon;

/** Implementación Eloquent de {@see LecturaDeDatosPropiosDelProveedor}. */
final class LecturaDeDatosPropiosDelProveedorEloquent implements LecturaDeDatosPropiosDelProveedor
{
    public function __construct(
        private readonly VerificacionDocumental $documental,
        private readonly RestriccionesDeCuenta $restricciones,
        private readonly LecturaDrones $drones,
        private readonly FlotaDeLaCuenta $flota,
        private readonly LecturaCuentas $cuentas,
    ) {}

    public function de(int $usuarioId): ?DatosPropiosDelProveedor
    {
        $proveedor = Proveedor::query()->where('usuario_titular_id', $usuarioId)->first();

        if ($proveedor !== null) {
            $porSubir = $this->documental->sinSubir(TipoSujeto::Proveedor->value, $proveedor->id);

            return new DatosPropiosDelProveedor(
                rol: 'titular',
                tipo: $proveedor->tipo->value,
                nombre: $proveedor->nombre,
                estado: $proveedor->estado->value,
                motivoEstado: $this->motivo($proveedor->estado, $proveedor->motivo_estado),
                aprobadoEn: $proveedor->aprobado_en?->toIso8601String(),
                documentosFaltantes: $this->documental->faltantes(TipoSujeto::Proveedor->value, $proveedor->id),
                documentosPorSubir: $porSubir,
                siguientePaso: $this->siguientePasoDelTitular($proveedor, $porSubir),
                enEsperaDesde: $proveedor->en_espera_desde?->toIso8601String(),
                enEsperaMotivo: $proveedor->en_espera_desde === null ? null : $proveedor->en_espera_motivo,
                recibeSolicitudes: $this->recibe($proveedor->estado, $proveedor->en_espera_desde, $usuarioId),
                requisitos: $this->documental->requisitosDe(TipoSujeto::Proveedor->value, $proveedor->id),
                drones: $this->dronesDe($proveedor->id, null),
                motivosDeNoAptitud: $this->flota->motivosDeNoAptitud($proveedor->id),
            );
        }

        $operador = Operador::query()->with('proveedor')->where('usuario_id', $usuarioId)->first();

        if ($operador === null) {
            return null;
        }

        $faltantes = $this->documental->faltantes(TipoSujeto::Operador->value, $operador->id);
        $porSubir = $this->documental->sinSubir(TipoSujeto::Operador->value, $operador->id);

        // Decisión del dueño (2026-12-21, ADR 0101): la cuenta operador es siempre la unidad, también para el
        // dron. Ya no se mira el tipo del proveedor (de empresa o de Agrocom): pide los mismos pasos que el
        // titular independiente, sin la excepción de `siguientePasoDelTitular()`.
        return new DatosPropiosDelProveedor(
            rol: 'operador',
            tipo: $operador->proveedor->tipo->value,
            nombre: $this->nombreParaElOperador($operador->proveedor, $usuarioId),
            estado: $operador->estado->value,
            motivoEstado: $this->motivo($operador->estado, $operador->motivo_estado),
            aprobadoEn: $operador->aprobado_en?->toIso8601String(),
            documentosFaltantes: $faltantes,
            documentosPorSubir: $porSubir,
            siguientePaso: $this->siguientePasoConDron($operador->proveedor_id, $operador->estado, $porSubir),
            verificadaPorOficina: $operador->verificada_por_oficina_en !== null && $faltantes !== [],
            enEsperaDesde: $operador->en_espera_desde?->toIso8601String(),
            enEsperaMotivo: $operador->en_espera_desde === null ? null : $operador->en_espera_motivo,
            recibeSolicitudes: $this->recibe($operador->estado, $operador->en_espera_desde, $usuarioId),
            requisitos: $this->documental->requisitosDe(TipoSujeto::Operador->value, $operador->id),
            drones: $this->dronesDe($operador->proveedor_id, $operador->id),
            motivosDeNoAptitud: $this->motivosDelOperador($operador),
        );
    }

    /**
     * Mismo criterio que `MiProveedorController::siguientePaso()` (`GET /api/proveedores/mi`): el proveedor propio no
     * registra su propio dron como titular (Agrocom no tiene una cuenta titular real); el titular independiente o
     * tercero sí (ADR 0046, punto 26).
     *
     * @param  list<string>  $porSubir
     */
    private function siguientePasoDelTitular(Proveedor $proveedor, array $porSubir): string
    {
        if ($proveedor->tipo === TipoProveedor::Propio) {
            return SiguientePasoDelRegistro::de($proveedor->estado, $porSubir)->value;
        }

        return $this->siguientePasoConDron($proveedor->id, $proveedor->estado, $porSubir);
    }

    /**
     * Pasos del dron según lo que ya tiene registrado el proveedor de esa cuenta (titular u operador), sin mirar
     * su tipo (ADR 0101): la cuenta que entra es la unidad.
     *
     * @param  list<string>  $porSubir
     */
    private function siguientePasoConDron(int $proveedorId, EstadoAprobacion $estado, array $porSubir): string
    {
        $conDron = $this->drones->tieneDron($proveedorId);
        $fotosSubidas = $conDron && $this->drones->tieneDronConFotosSubidas($proveedorId);
        $dronAprobado = $conDron && $this->drones->tieneDronAprobado($proveedorId);

        return SiguientePasoDelRegistro::de($estado, $porSubir, $conDron, $fotosSubidas, $dronAprobado)->value;
    }

    /** @return list<array{id: int, nombre: string, estado: string, fotos: int, faltan_fotos: bool, principal: bool}> */
    private function dronesDe(int $proveedorId, ?int $operadorId): array
    {
        return array_map(static fn (DatosDronDeCuenta $dron): array => [
            'id' => $dron->id,
            'nombre' => $dron->nombre,
            'estado' => $dron->estado,
            'fotos' => $dron->fotos,
            'faltan_fotos' => $dron->faltanFotos(),
            'principal' => $dron->principal,
        ], $this->flota->dronesDe($proveedorId, $operadorId));
    }

    /**
     * La aptitud es del proveedor: un compañero puede tenerla. A quien no está aprobado se le dice igual.
     *
     * @return list<string>
     */
    private function motivosDelOperador(Operador $operador): array
    {
        $motivos = $this->flota->motivosDeNoAptitud($operador->proveedor_id);

        return $operador->estado === EstadoAprobacion::Aprobado
            ? $motivos
            : array_values(array_unique(['operador_no_aprobado', ...$motivos]));
    }

    private function recibe(EstadoAprobacion $estado, ?Carbon $enEsperaDesde, int $usuarioId): bool
    {
        return $estado === EstadoAprobacion::Aprobado && $enEsperaDesde === null && $this->restricciones->restriccionVigente($usuarioId) === null;
    }

    private function motivo(EstadoAprobacion $estado, ?string $motivo): ?string
    {
        return $estado === EstadoAprobacion::Aprobado || $estado === EstadoAprobacion::Pendiente ? null : $motivo;
    }

    /** Un operador vinculado a un `tercero` que no es su titular ve su propio nombre, no el de la persona titular (ADR 0115). */
    private function nombreParaElOperador(Proveedor $proveedor, int $usuarioId): string
    {
        if ($proveedor->tipo !== TipoProveedor::Tercero || $proveedor->usuario_titular_id === $usuarioId) {
            return $proveedor->nombre;
        }

        return $this->cuentas->porIds([$usuarioId])[$usuarioId]->nombre ?? (string) __('proveedores.nombre_sin_operador');
    }
}
