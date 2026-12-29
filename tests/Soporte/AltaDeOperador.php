<?php

namespace Tests\Soporte;

use App\Dominios\Proveedores\Aplicacion\MaquinaEstados\MaquinaEstadosAprobacion;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Seguridad\Contratos\DatosDePersona;
use App\Dominios\Seguridad\Contratos\RegistroCuentas;
use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use Illuminate\Support\Facades\DB;

/**
 * Arma un operador vinculado a un proveedor ya existente, como los que quedan de antes del ADR 0117: la aplicación ya no
 * tiene ningún alta así, pero sus cuentas siguen y las pruebas necesitan crearlas.
 */
final class AltaDeOperador
{
    /** @param  array{nombre: string, telefono: string, email?: ?string, documento_tipo?: ?string, documento_numero?: ?string, nombres?: ?string, apellidos?: ?string}  $datos */
    public static function en(int $proveedorId, int $registradoPor, array $datos): Operador
    {
        return DB::transaction(function () use ($proveedorId, $registradoPor, $datos): Operador {
            $persona = ! empty($datos['documento_numero']) && ! empty($datos['nombres']) && ! empty($datos['apellidos'])
                ? new DatosDePersona($datos['documento_tipo'] ?? 'ci', $datos['documento_numero'], $datos['nombres'], $datos['apellidos'])
                : null;

            $usuarioId = app(RegistroCuentas::class)->crear($datos['nombre'], null, $datos['email'] ?? null, null, TipoCuenta::Proveedor, ['operador'], ReglasDeContacto::telefono($datos['telefono']), $persona);

            return app(MaquinaEstadosAprobacion::class)->registrarOperador([
                'proveedor_id' => $proveedorId,
                'usuario_id' => $usuarioId,
                'created_by' => $registradoPor,
                'updated_by' => $registradoPor,
            ]);
        });
    }
}
