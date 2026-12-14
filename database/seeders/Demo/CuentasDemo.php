<?php

namespace Database\Seeders\Demo;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cuentas de app de la demostración (ADR 0082): nacen sin usuario ni contraseña y con el teléfono verificado, como las
 * crea el registro por celular. El teléfono E.164 es lo que las identifica; la «clave» (`rodrigo.suarez`) es solo el
 * nombre interno con el que los seeders se refieren a cada una y ya no es un usuario de la base.
 *
 * Los casos de uso de alta por oficina (`RegistrarCliente`, `RegistrarProveedor`, `RegistrarOperador`) todavía piden
 * usuario y contraseña. La siembra los llama dentro de una transacción con {@see self::credenciales()} (usuario
 * `demo-` + 16 caracteres al azar y contraseña al azar) y {@see self::normalizar()} deja la cuenta sin ambos en esa
 * misma transacción. Cada camino de la siembra normaliza siempre, exista o no la cuenta, así que una cuenta que
 * hubiera quedado con usuario temporal se repara en la corrida siguiente.
 *
 * Todo pasa por {@see self::exigirEntornoDeDemostracion()}: fuera de `local`, `staging` y `testing` lanza una
 * excepción, para que la siembra nunca toque cuentas reales por teléfono.
 *
 * Las claves de {@see self::CON_USUARIO} conservan usuario (la clave) y contraseña `0000` porque
 * `bin/lib/generar-ejemplos.php` entra con ellas por `/auth/token`: no se convierten hasta que exista el ingreso por celular.
 */
final class CuentasDemo
{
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

    private const PREFIJO_TEMPORAL = 'demo-';

    /** @throws \RuntimeException fuera de `local`, `staging` y `testing`. */
    public static function exigirEntornoDeDemostracion(): void
    {
        if (! app()->environment(['local', 'staging', 'testing'])) {
            throw new \RuntimeException('La siembra de demostración solo corre en local, staging o testing.');
        }
    }

    /**
     * Usuario y contraseña con los que los casos de uso antiguos crean la cuenta: al azar (el usuario con el prefijo
     * `demo-`), salvo en las de {@see self::CON_USUARIO}, que conservan los suyos.
     *
     * @return array{username: string, password: string}
     */
    public static function credenciales(string $clave): array
    {
        self::exigirEntornoDeDemostracion();
        self::definicion($clave);

        return in_array($clave, self::CON_USUARIO, true)
            ? ['username' => $clave, 'password' => '0000']
            : ['username' => self::PREFIJO_TEMPORAL.Str::random(16), 'password' => Str::random(32)];
    }

    public static function telefono(string $clave): string
    {
        return self::definicion($clave)[0];
    }

    public static function id(string $clave): ?int
    {
        self::exigirEntornoDeDemostracion();
        [$telefono, $tipo] = self::definicion($clave);

        $id = DB::table('sec_usuarios')->where('telefono', $telefono)->where('tipo_cuenta', $tipo)->whereNull('deleted_at')->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Deja la cuenta sin usuario ni contraseña (salvo las de {@see self::CON_USUARIO}) y con el teléfono verificado,
     * en una sola sentencia. Solo toca una cuenta que la siembra creó: con el teléfono y el tipo de la clave y con
     * usuario temporal `demo-…`, sin usuario (ya normalizada) o, en las de CON_USUARIO, con la clave como usuario.
     *
     * @throws \RuntimeException si la cuenta no es de la demostración.
     */
    public static function normalizar(string $clave, int $usuarioId): void
    {
        self::exigirEntornoDeDemostracion();
        [$telefono, $tipo] = self::definicion($clave);
        $conUsuario = in_array($clave, self::CON_USUARIO, true);

        $cuenta = DB::table('sec_usuarios')->where('id', $usuarioId)->first(['telefono', 'tipo_cuenta', 'username', 'telefono_verificado_en']);
        $usuario = $cuenta?->username;

        $esDeLaDemo = $cuenta !== null && $cuenta->telefono === $telefono && $cuenta->tipo_cuenta === $tipo
            && ($usuario === null || $usuario === ($conUsuario ? $clave : null)
                || (! $conUsuario && str_starts_with($usuario, self::PREFIJO_TEMPORAL)));

        if (! $esDeLaDemo) {
            throw new \RuntimeException("La cuenta {$usuarioId} no es la cuenta de demostración {$clave}: no se modifica.");
        }

        $cambios = ['telefono_verificado_en' => $cuenta->telefono_verificado_en ?? now()];

        if (! $conUsuario) {
            $cambios += ['username' => null, 'password' => null];
        }

        DB::table('sec_usuarios')->where('id', $usuarioId)->update($cambios);
    }

    /** @return array{0: string, 1: string} */
    private static function definicion(string $clave): array
    {
        return self::CUENTAS[$clave] ?? throw new \InvalidArgumentException("Cuenta de demostración desconocida: {$clave}");
    }
}
