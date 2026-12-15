<?php

namespace Database\Seeders\Demo;

use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * Datos de demostración de la beta: la plataforma (datos de la empresa y configuración) y los drones
 * operativos de Agrocom. No crea ninguna cuenta de las apps (clientes, proveedores ni operadores) ni
 * datos que cuelguen de ellas (propiedades, solicitudes, ofertas, drones del marketplace...): decisión
 * del dueño del 2026-12-15, la beta arranca vacía y cada persona se registra con su celular desde su
 * app. El administrador del panel (`admin`) lo crea `DatabaseSeeder`, no este seeder.
 *
 * Reglas de la familia:
 * - Idempotente: cada seeder mira un centinela (la tabla con datos, el dron
 *   `AG-02`) y si ya está, no vuelve a sembrar.
 * - Todo pasa por los casos de uso reales (invariante 7).
 * - La autoría y la bitácora salen solas: se deja autenticado al admin de
 *   plataforma durante la siembra, así `RegistraAutoria` y
 *   `BitacoraObserver` completan `created_by` y `plt_bitacoras` como en una
 *   sesión del panel.
 *
 * No corre desde `DatabaseSeeder` a propósito (tarea 100: la instalación
 * nueva arranca con el mínimo dato estructural). Se invoca con `bin/demo seed`
 * o a mano:
 *
 *   docker compose exec -T app php artisan db:seed --class='Database\Seeders\Demo\DemoSeeder'
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'staging'])) {
            return;
        }

        $admin = SecUser::query()->where('username', 'admin')->first()
            ?? SecUser::query()->orderBy('id')->first();

        if ($admin === null) {
            $this->command?->warn('No hay ningún usuario en sec_usuarios: corre primero DatabaseSeeder.');

            return;
        }

        Auth::guard('interno')->setUser($admin);

        $this->call(PlataformaDemoSeeder::class);
        // Los drones operativos de Agrocom: no dependen de cuentas de las apps.
        $this->call(FlotaDemoSeeder::class);
    }
}
