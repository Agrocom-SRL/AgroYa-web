<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Negociacion\Contratos\AlcanceDelIntegrante;
use App\Dominios\Negociacion\Dominio\EstadoOferta;
use App\Dominios\Negociacion\Dominio\Excepciones\NegociacionInvalida;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Mensaje;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Oferta;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Seguridad\Contratos\ImpideEliminacionPorOficina;
use App\Dominios\Seguridad\Contratos\ParticipanteDeEliminacion;
use App\Dominios\Solicitudes\Contratos\LecturaServicios;
use Illuminate\Support\Facades\DB;

/**
 * Lo que Negociación aporta a la eliminación de una cuenta de proveedor (ADR 0047): un servicio adjudicado o en ejecución la
 * impide; al pedirla se retiran las ofertas vigentes del proveedor (o se rechaza la contraoferta del cliente que esperaba su
 * respuesta), por el camino normal; al ejecutarla se borra el texto de los mensajes que escribió la cuenta y las fotos que
 * envió al chat (el archivo del disco o de R2, con sus derivados): el mensaje queda como texto «[mensaje eliminado]», para que
 * la conversación de la contraparte no pierda el orden. Las ofertas, el precio acordado y los mensajes de la contraparte se
 * conservan hasta la retención del servicio (ADR 0047, punto 9, {@see PurgarRetencionDeServicios}).
 */
final class EliminacionDeNegociaciones implements ImpideEliminacionPorOficina, ParticipanteDeEliminacion
{
    public function __construct(private readonly RedactarAvisosDelProveedor $avisos,
        private readonly Negociar $negociar,
        private readonly LecturaProveedores $proveedores,
        private readonly LecturaServicios $servicios,
        private readonly AlmacenDeMedios $almacen,
        private readonly AlcanceDelIntegrante $alcance,
    ) {}

    public function impedimentos(int $usuarioId): array
    {
        $proveedor = $this->proveedores->proveedorDeLaCuenta($usuarioId);

        if ($proveedor === null) {
            return [];
        }

        $solicitudes = Oferta::query()
            ->where('proveedor_id', $proveedor->id)
            ->where('estado', EstadoOferta::Aceptada->value)
            ->get()
            ->filter(fn (Oferta $oferta): bool => $this->alcance->leCorresponde($proveedor, $usuarioId, $oferta->equipo_id, $oferta->solicitud_id))
            ->pluck('solicitud_id');

        foreach ($solicitudes as $solicitudId) {
            $estado = $this->servicios->datos((int) $solicitudId)?->estado;

            if (in_array($estado, ['adjudicada', 'en_ejecucion'], true)) {
                return ['servicio_en_curso'];
            }
        }

        return [];
    }

    public function impedimentosDeOficina(int $usuarioId): array
    {
        $proveedor = $this->proveedores->proveedorDeLaCuenta($usuarioId);
        $vigentes = $proveedor === null ? collect() : Oferta::query()->where('proveedor_id', $proveedor->id)
            ->where('estado', EstadoOferta::Vigente->value)->orderBy('solicitud_id')->get()
            ->filter(fn (Oferta $oferta): bool => $this->alcance->leCorresponde($proveedor, $usuarioId, $oferta->equipo_id, $oferta->solicitud_id))
            ->pluck('solicitud_id')->unique();

        return $vigentes->isEmpty() ? [] : ['oferta_vigente:#'.$vigentes->implode(', #')];
    }

    public function alSolicitar(int $usuarioId): void
    {
        $proveedor = $this->proveedores->proveedorDeLaCuenta($usuarioId);

        if ($proveedor === null) {
            return;
        }

        Oferta::query()
            ->where('proveedor_id', $proveedor->id)
            ->where('estado', EstadoOferta::Vigente->value)
            ->get()
            ->filter(fn (Oferta $oferta): bool => $this->alcance->leCorresponde($proveedor, $usuarioId, $oferta->equipo_id, $oferta->solicitud_id))
            ->each(function (Oferta $oferta) use ($usuarioId): void {
                try {
                    $oferta->autor === Negociar::LADO_PROVEEDOR
                        ? $this->negociar->retirar(Negociar::LADO_PROVEEDOR, $usuarioId, $oferta->id)
                        : $this->negociar->rechazar(Negociar::LADO_PROVEEDOR, $usuarioId, $oferta->id);
                } catch (NegociacionInvalida $falla) {
                    report($falla);
                }
            });
    }

    public function anonimizar(int $usuarioId): void
    {
        $this->avisos->ejecutar($usuarioId);

        $tabla = (new Mensaje)->getTable();
        $borrado = __('seguridad.eliminacion.mensaje_borrado');

        foreach (DB::table($tabla)->where('autor_usuario_id', $usuarioId)->where('tipo', 'foto')->get(['id', 'archivo']) as $foto) {
            $this->almacen->borrar($foto->archivo);
            // Sin archivo el mensaje deja de ser una foto (lo exige `neg_mensajes_coherencia_check`).
            DB::table($tabla)->where('id', $foto->id)->update(['tipo' => 'texto', 'archivo' => null, 'hash' => null, 'bytes' => null, 'texto' => $borrado]);
        }

        DB::table($tabla)
            ->where('autor_usuario_id', $usuarioId)
            ->update(['texto' => $borrado]);
    }
}
