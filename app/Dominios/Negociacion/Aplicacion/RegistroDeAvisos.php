<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Negociacion\Dominio\Excepciones\NegociacionInvalida;
use App\Dominios\Negociacion\Dominio\ResultadoDeAviso;
use App\Dominios\Negociacion\Infraestructura\Eloquent\AvisoDeSolicitud;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use Illuminate\Support\Carbon;

/**
 * El registro de cada aviso de «nueva solicitud» (ADR 0099, B): se crea al avisar, y la cuenta lo acusa (entregado, visto),
 * lo omite o lo responde ofertando. Todo es de la propia cuenta: el aviso de otra no existe (404).
 */
final class RegistroDeAvisos
{
    public function __construct(private readonly LecturaProveedores $proveedores) {}

    /**
     * Deja un registro por cuenta avisada. Idempotente: quien ya tiene su aviso de ese ciclo no se duplica ni se pisa.
     *
     * @param  list<int>  $usuarios
     * @return list<int> las cuentas cuyo aviso se creó ahora (las que ya lo tenían no vuelven a avisarse)
     */
    public function registrar(int $solicitudId, array $usuarios, int $ciclo = 1, int $paso = 1): array
    {
        $ahora = Carbon::now();
        $nuevos = [];

        foreach (array_unique($usuarios) as $usuarioId) {
            $proveedor = $this->proveedores->proveedorDeLaCuenta($usuarioId);
            if ($proveedor === null) {
                continue;
            }

            $aviso = AvisoDeSolicitud::query()->firstOrCreate(
                ['solicitud_id' => $solicitudId, 'usuario_id' => $usuarioId, 'ciclo' => $ciclo],
                ['proveedor_id' => $proveedor->id, 'paso' => $paso, 'avisado_en' => $ahora, 'resultado' => ResultadoDeAviso::Pendiente],
            );

            if ($aviso->wasRecentlyCreated) {
                $nuevos[] = $usuarioId;
            }
        }

        return $nuevos;
    }

    /** Marca que el aviso llegó a la app. Solo la primera vez. */
    public function entregado(int $usuarioId, int $solicitudId): AvisoDeSolicitud
    {
        $aviso = $this->delaCuenta($usuarioId, $solicitudId);
        if ($aviso->entregado_en === null) {
            $aviso->entregado_en = Carbon::now();
            $aviso->save();
        }

        return $aviso;
    }

    /**
     * Marca que la cuenta abrió el aviso. Solo la primera vez; si nunca se acusó la entrega, también queda entregado.
     * Un aviso ya respondido conserva su resultado.
     */
    public function visto(int $usuarioId, int $solicitudId): AvisoDeSolicitud
    {
        $aviso = $this->delaCuenta($usuarioId, $solicitudId);
        $ahora = Carbon::now();

        if ($aviso->visto_en === null) {
            $aviso->visto_en = $ahora;
            $aviso->entregado_en ??= $ahora;
            $aviso->save();
        }

        return $aviso;
    }

    /**
     * «Omitir»: la cuenta descarta la solicitud. Repetirlo no cambia nada.
     *
     * @throws NegociacionInvalida 404 si el aviso no es de la cuenta; 409 `aviso_ya_ofertado` si ya ofertó.
     */
    public function omitir(int $usuarioId, int $solicitudId): AvisoDeSolicitud
    {
        $aviso = $this->delaCuenta($usuarioId, $solicitudId);

        if ($aviso->resultado === ResultadoDeAviso::Oferto) {
            throw NegociacionInvalida::conflicto('aviso_ya_ofertado');
        }

        if ($aviso->resultado !== ResultadoDeAviso::Omitio) {
            $ahora = Carbon::now();
            $aviso->resultado = ResultadoDeAviso::Omitio;
            $aviso->respondido_en = $ahora;
            $aviso->entregado_en ??= $ahora;
            $aviso->save();
        }

        return $aviso;
    }

    /** La cuenta ofertó o contraofertó: su aviso pendiente o en visto pasa a `oferto`. Sin aviso, no hace nada. */
    public function oferto(int $usuarioId, int $solicitudId): void
    {
        AvisoDeSolicitud::query()
            ->where('usuario_id', $usuarioId)
            ->where('solicitud_id', $solicitudId)
            ->whereIn('resultado', [ResultadoDeAviso::Pendiente->value, ResultadoDeAviso::EnVisto->value])
            ->get()
            ->each(function (AvisoDeSolicitud $aviso): void {
                $aviso->resultado = ResultadoDeAviso::Oferto;
                $aviso->respondido_en = Carbon::now();
                $aviso->save();
            });
    }

    /** El aviso más reciente que esta cuenta recibió de la solicitud. */
    private function delaCuenta(int $usuarioId, int $solicitudId): AvisoDeSolicitud
    {
        return AvisoDeSolicitud::query()
            ->where('usuario_id', $usuarioId)
            ->where('solicitud_id', $solicitudId)
            ->orderByDesc('ciclo')
            ->first() ?? throw NegociacionInvalida::ajeno('aviso_ajeno');
    }
}
