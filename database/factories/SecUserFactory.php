<?php

namespace Database\Factories;

use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Dominio\TipoUsuario;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SecUser>
 */
class SecUserFactory extends Factory
{
    protected $model = SecUser::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'username' => fake()->unique()->userName(),
            'password' => 'password',
            'type' => TipoUsuario::Interno,
            'state' => true,
            'tipo_cuenta' => TipoCuenta::Panel,
            'contrasena_cambiada_en' => now(),
        ];
    }

    /**
     * Cuenta de app creada como la crea el registro por celular (ADR 0082): sin usuario ni contraseña, con el teléfono
     * E.164 verificado. Solo el panel conserva usuario y contraseña.
     */
    public function porCelular(TipoCuenta $tipo = TipoCuenta::Cliente): static
    {
        return $this->state(fn () => [
            'username' => null,
            'password' => null,
            'tipo_cuenta' => $tipo,
            'telefono' => '+5917'.fake()->unique()->numerify('#######'),
            'telefono_verificado_en' => now(),
        ]);
    }

    /** Cuenta del panel que todavía no eligió su contraseña: el primer ingreso la obliga a cambiarla (ADR 0083). */
    public function debeCambiarContrasena(): static
    {
        return $this->state(fn () => ['contrasena_cambiada_en' => null]);
    }

    /** Cuenta «antigua» con usuario y contraseña, para las pruebas del ingreso con usuario que sigue vigente. */
    public function conUsuarioYContrasena(string $username = 'usuario.antiguo', string $password = 'password'): static
    {
        return $this->state(fn () => ['username' => $username, 'password' => $password]);
    }
}
