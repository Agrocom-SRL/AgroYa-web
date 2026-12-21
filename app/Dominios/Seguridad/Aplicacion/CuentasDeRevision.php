<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Compartido\Infraestructura\Eloquent\Configuracion;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecCuentaRevision;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Cuentas de revisión de las tiendas (ADR 0097). Los revisores de App Store y Google Play no reciben el código por
 * correo, así que cada correo listado entra con un código fijo propio de 6 dígitos:
 *
 * - vale solo para ese correo y esa app, y solo con el interruptor «Activas» encendido (apagado por defecto);
 * - vale en cualquier entorno: es independiente del código de desarrollo, que sigue solo en `local` y `testing`;
 * - a esos correos no se envía ningún correo real;
 * - cada ingreso suma `ingresos` y deja su fila en la bitácora (sin el código, que se guarda cifrado).
 */
final class CuentasDeRevision
{
    /** Clave del interruptor en `plt_configuraciones` (fuera del catálogo de la pantalla de claves). */
    public const CLAVE_INTERRUPTOR = 'revision_tiendas.activas';

    public const APPS = ['cliente', 'proveedor'];

    public function __construct(private readonly RevocarTokensDeCuenta $revocar) {}

    public function activas(): bool
    {
        return Configuracion::query()->where('clave', self::CLAVE_INTERRUPTOR)->value('valor') === '1';
    }

    public function cambiarInterruptor(bool $activas): void
    {
        Configuracion::query()->updateOrCreate(
            ['clave' => self::CLAVE_INTERRUPTOR],
            ['valor' => $activas ? '1' : '0', 'grupo' => 'revision', 'descripcion' => 'Cuentas de revisión de las tiendas', 'es_secreto' => false],
        );
    }

    /** El código fijo del correo y la app, o `null` si no es una cuenta de revisión vigente con el interruptor encendido. */
    public function codigoPara(string $correo, string $app): ?string
    {
        if (! $this->activas()) {
            return null;
        }

        return $this->buscar($correo, $app)?->codigo;
    }

    /** Anota un ingreso con el código fijo: la actualización deja su fila en la bitácora. */
    public function registrarIngreso(string $correo, string $app): void
    {
        $cuenta = $this->buscar($correo, $app);

        if ($cuenta === null) {
            return;
        }

        $cuenta->ingresos++;
        $cuenta->ultimo_ingreso_en = now();
        $cuenta->save();
    }

    /** @return Collection<int, SecCuentaRevision> */
    public function listar(): Collection
    {
        return SecCuentaRevision::query()->orderBy('app')->orderBy('correo')->get();
    }

    /** Agrega (o reactiva) la cuenta de revisión del correo y la app con un código nuevo. */
    public function agregar(string $correo, string $app, ?string $nota): SecCuentaRevision
    {
        $correo = IniciarVerificacionDeCelular::normalizarCorreo($correo);

        if (filter_var($correo, FILTER_VALIDATE_EMAIL) === false || ! in_array($app, self::APPS, true)) {
            throw new InvalidArgumentException('Correo o app inválidos.');
        }

        $existente = $this->buscar($correo, $app);

        if ($existente !== null) {
            $existente->nota = $nota;
            $existente->save();

            return $existente;
        }

        return SecCuentaRevision::query()->create([
            'correo' => $correo,
            'app' => $app,
            'nota' => $nota,
            'codigo' => self::generarCodigo(),
            'ingresos' => 0,
        ]);
    }

    public function regenerar(int $id): void
    {
        $cuenta = SecCuentaRevision::query()->findOrFail($id);
        $cuenta->codigo = self::generarCodigo();
        $cuenta->save();
    }

    /** Quita la marca (borrado lógico) y revoca las sesiones de la cuenta de app de ese correo, si existe. */
    public function quitar(int $id): void
    {
        $cuenta = SecCuentaRevision::query()->findOrFail($id);
        $cuenta->delete();

        $usuario = SecUser::query()
            ->where('email', $cuenta->correo)
            ->where('tipo_cuenta', $cuenta->app === 'cliente' ? TipoCuenta::Cliente->value : TipoCuenta::Proveedor->value)
            ->first();

        if ($usuario !== null) {
            $this->revocar->ejecutar($usuario);
        }
    }

    /** Seis dígitos al azar, nunca `000000` ni una secuencia trivial (repetidos o consecutivos). */
    public static function generarCodigo(): string
    {
        do {
            $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        } while (self::esTrivial($codigo));

        return $codigo;
    }

    public static function esTrivial(string $codigo): bool
    {
        if (count(array_unique(str_split($codigo))) === 1) {
            return true;
        }

        return str_contains('0123456789', $codigo) || str_contains('9876543210', $codigo);
    }

    private function buscar(string $correo, string $app): ?SecCuentaRevision
    {
        return SecCuentaRevision::query()
            ->where('correo', IniciarVerificacionDeCelular::normalizarCorreo($correo))
            ->where('app', $app)
            ->first();
    }
}
