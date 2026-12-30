<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Proveedores\Contratos\EscrituraDeDatosPropiosDelProveedor;
use App\Dominios\Seguridad\Dominio\Excepciones\CambioDeDatosRechazado;
use App\Dominios\Seguridad\Dominio\TipoDocumento;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecPersona;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Solicitudes\Contratos\EscrituraDeDatosPropiosDelCliente;

/**
 * Escribe los datos personales de una cuenta en su persona (ADR 0088): la usan la edición única y la aprobación de una
 * solicitud. La persona es compartida por la cuenta de cliente y la de proveedor de la misma gente (ADR 0046), así que el
 * cambio se ve en las dos. El nombre para mostrar de la cuenta sigue al de la persona. Debe llamarse dentro de una transacción.
 */
final class AplicarDatosPersonales
{
    public function __construct(
        private readonly EscrituraDeDatosPropiosDelCliente $clientes,
        private readonly EscrituraDeDatosPropiosDelProveedor $proveedores,
    ) {}

    /**
     * @param  array{nombres?: string, apellidos?: string, documento_identidad?: array{tipo: string, numero: string}}  $datos
     *
     * @throws CambioDeDatosRechazado `documento_en_uso` si el documento ya es de otra persona.
     */
    public function ejecutar(SecUser $cuenta, array $datos, int $autorId): void
    {
        $persona = SecPersona::query()->lockForUpdate()->findOrFail($cuenta->persona_id);

        if (isset($datos['documento_identidad'])) {
            $tipo = TipoDocumento::from($datos['documento_identidad']['tipo']);
            $numero = TipoDocumento::normalizarNumero($datos['documento_identidad']['numero']);

            $enUso = SecPersona::query()
                ->where('documento_tipo', $tipo->value)
                ->where('documento_numero', $numero)
                ->whereKeyNot($persona->id)
                ->exists();

            if ($enUso) {
                throw CambioDeDatosRechazado::de('documento_en_uso', 422, 'documento_identidad');
            }

            $persona->documento_tipo = $tipo;
            $persona->documento_numero = $numero;
        }

        $persona->nombres = isset($datos['nombres']) ? trim($datos['nombres']) : $persona->nombres;
        $persona->apellidos = isset($datos['apellidos']) ? trim($datos['apellidos']) : $persona->apellidos;
        $persona->updated_by = $autorId;
        $persona->save();

        $nombre = trim($persona->nombres.' '.$persona->apellidos);
        SecUser::query()->where('persona_id', $persona->id)->get()->each(function (SecUser $otra) use ($nombre, $autorId): void {
            $otra->name = $nombre;
            $otra->updated_by = $autorId;
            $otra->save();
            $this->clientes->actualizarNombre($otra->id, $nombre, $autorId);
            $this->proveedores->actualizarNombre($otra->id, $nombre, $autorId);
        });
    }
}
