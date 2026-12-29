<?php

namespace Tests\Soporte;

use App\Dominios\Proveedores\Aplicacion\RegistrarProveedor;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Seguridad\Contratos\ConstanciaDeRegistro;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Solicitudes\Aplicacion\RegistrarCliente;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use Illuminate\Support\Facades\DB;

/**
 * Lo que el autorregistro desde la app exige además de los datos de la cuenta (ADR 0046, punto 31): el correo de
 * respaldo, la declaración de mayoría de edad y las versiones vigentes de los términos y la privacidad. Las pruebas lo
 * suman a los datos de la cuenta y migran {@see self::MIGRACIONES}, donde queda la constancia. El registro público con
 * usuario y contraseña se retiró (ADR 0082, etapa 3): {@see self::cliente()} crea la cuenta con el mismo caso de uso.
 */
final class Autorregistro
{
    /** Migraciones de la constancia: `sec_aceptaciones` y `sec_usuarios.mayoria_declarada_en`. */
    public const MIGRACIONES = ['create_sec_aceptaciones_table', 'create_sec_usuarios_table'];

    /** @return array{email: string, mayor_de_edad: bool, acepta_terminos_version: string, acepta_privacidad_version: string} */
    public static function campos(string $email): array
    {
        return [
            'email' => $email,
            'mayor_de_edad' => true,
            'acepta_terminos_version' => (string) config('legal.documentos.terminos.version'),
            'acepta_privacidad_version' => (string) config('legal.documentos.privacidad.version'),
        ];
    }

    /**
     * Crea un cliente con el caso de uso del alta (el mismo que usaba el registro público retirado).
     *
     * @param  array<string, mixed>  $datos
     */
    public static function cliente(array $datos): Cliente
    {
        $datos = [...self::campos((string) ($datos['email'] ?? 'cliente@correo.test')), ...$datos];

        return app(RegistrarCliente::class)->ejecutar($datos, ConstanciaDeRegistro::desdeRegistro($datos, TipoCuenta::Cliente));
    }

    /**
     * Crea un proveedor con el caso de uso del alta (el mismo que usaba el registro público retirado).
     *
     * @param  array<string, mixed>  $datos
     */
    public static function proveedor(array $datos): Proveedor
    {
        $datos = [...self::campos((string) ($datos['email'] ?? 'proveedor@correo.test')), 'tipo' => 'independiente', ...$datos];

        $tipo = $datos['tipo'];
        $datos['tipo'] = 'independiente';

        $proveedor = app(RegistrarProveedor::class)->ejecutar($datos, ConstanciaDeRegistro::desdeRegistro($datos, TipoCuenta::Proveedor));

        return $tipo === 'tercero' ? self::comoTerceroHeredado($proveedor) : $proveedor;
    }

    /** Ya no nacen `tercero` (ADR 0115): reproduce el heredado, con titular y sin operador propio. */
    public static function comoTerceroHeredado(Proveedor $proveedor): Proveedor
    {
        DB::table('prv_operadores')->where('proveedor_id', $proveedor->id)->delete();
        // El titular de una empresa tenía solo el rol `proveedor`.
        DB::table('sec_usuario_roles')->where('usuario_id', $proveedor->usuario_titular_id)
            ->whereIn('rol_id', DB::table('sec_roles')->where('name', 'operador')->pluck('id'))->delete();
        DB::table('prv_proveedores')->where('id', $proveedor->id)->update(['tipo' => 'tercero']);

        return $proveedor->refresh();
    }
}
