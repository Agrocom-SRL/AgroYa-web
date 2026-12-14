<?php

namespace Database\Seeders\Demo;

use Illuminate\Support\Facades\DB;

/**
 * Cuentas de app de la demostración (ADR 0082): nacen sin usuario ni contraseña y con el teléfono verificado, como las
 * crea el registro por celular. El teléfono E.164 es lo que las identifica; la «clave» (`rodrigo.suarez`) es solo el
 * nombre interno con el que los seeders se refieren a cada una y ya no es un usuario de la base.
 *
 * Los casos de uso de alta por oficina (`RegistrarCliente`, `RegistrarProveedor`, `RegistrarOperador`) todavía piden
 * usuario y contraseña. La siembra los llama con la clave como usuario temporal y {@see self::normalizar()} deja la
 * cuenta sin usuario ni contraseña en la misma operación; si la siembra se corta en medio, la corrida siguiente la
 * encuentra por teléfono y la normaliza.
 *
 * Las claves de {@see self::CON_USUARIO} conservan usuario y contraseña porque `bin/lib/generar-ejemplos.php` entra
 * con ellas por `/auth/token`: no se convierten hasta que exista el ingreso por celular.
 */
final class CuentasDemo
{
    public const CONTRASENA = '0000';

    /** Clave => [teléfono E.164 de ejemplo, tipo de cuenta]. El mismo número puede repetirse solo entre tipos distintos. */
    public const CUENTAS = [
        'rodrigo.suarez' => ['+59170811001', 'proveedor'],
        'valeria.montano' => ['+59170811002', 'proveedor'],
        'carlos.mamani' => ['+59170012345', 'proveedor'],
        'marcelo.terrazas' => ['+59170811006', 'proveedor'],
        'ivan.cuellar' => ['+59170811007', 'proveedor'],
        'fumigaciones.oriente' => ['+59133461122', 'proveedor'],
        'rosa.condori' => ['+59176543210', 'proveedor'],
        'alberto.hurtado' => ['+59139462210', 'proveedor'],
        'jorge.vaca' => ['+59171567890', 'proveedor'],
        'daniel.rojas' => ['+59169012345', 'proveedor'],
        'agro.sanrafael' => ['+59176543210', 'cliente'],
        'luis.antelo' => ['+59172288410', 'cliente'],
        'coop.valle.grande' => ['+59139452216', 'cliente'],
        'hacienda.chane' => ['+59139233140', 'cliente'],
        'ana.roca' => ['+59177345612', 'cliente'],
        'agricola.guarayos' => ['+59139671180', 'cliente'],
        'pedro.justiniano' => ['+59175512098', 'cliente'],
    ];

    /** Cuentas con las que un script entra hoy con usuario y contraseña. */
    public const CON_USUARIO = ['rodrigo.suarez', 'agro.sanrafael', 'carlos.mamani'];

    public static function telefono(string $clave): string
    {
        return (self::CUENTAS[$clave] ?? throw new \InvalidArgumentException("Cuenta de demostración desconocida: {$clave}"))[0];
    }

    public static function id(string $clave): ?int
    {
        [$telefono, $tipo] = self::CUENTAS[$clave] ?? throw new \InvalidArgumentException("Cuenta de demostración desconocida: {$clave}");

        $id = DB::table('sec_usuarios')->where('telefono', $telefono)->where('tipo_cuenta', $tipo)->whereNull('deleted_at')->value('id');

        return $id === null ? null : (int) $id;
    }

    /** Deja la cuenta sin usuario ni contraseña (salvo las de {@see self::CON_USUARIO}) y con el teléfono verificado. */
    public static function normalizar(string $clave, int $usuarioId): void
    {
        $consulta = DB::table('sec_usuarios')->where('id', $usuarioId);

        if (! in_array($clave, self::CON_USUARIO, true)) {
            (clone $consulta)->update(['username' => null, 'password' => null]);
        }

        (clone $consulta)->whereNull('telefono_verificado_en')->update(['telefono_verificado_en' => now()]);
    }
}
