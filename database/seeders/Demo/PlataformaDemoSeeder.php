<?php

namespace Database\Seeders\Demo;

use App\Dominios\Seguridad\Aplicacion\GuardarDatosEmpresa;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecDatosEmpresa;
use Illuminate\Database\Seeder;

/**
 * Lo que vive en Seguridad → Organización: datos de la empresa (con razón
 * social y NIT). Solo siembra si la tabla está vacía: si el dueño ya cargó
 * los datos de su empresa, no se pisan.
 *
 * Configuración del sistema (`plt_configuraciones`: mapas, correo) no se
 * siembra: la carga el administrador en el panel y los seeders se corren en
 * cada actualización. Un remitente demo (`@agrocom.demo`) tampoco serviría,
 * porque el correo sale solo por Gmail; sin nada guardado, el correo usa el
 * `.env` (Mailpit en local).
 */
class PlataformaDemoSeeder extends Seeder
{
    public function __construct(
        private readonly GuardarDatosEmpresa $guardarDatosEmpresa,
    ) {}

    public function run(): void
    {
        $this->empresa();
    }

    private function empresa(): void
    {
        if (SecDatosEmpresa::query()->doesntExist()) {
            $this->guardarDatosEmpresa->ejecutar([
                'nombre' => 'Agrocom SRL',
                'rubro' => 'Servicios agrícolas con drones: fumigación, siembra y fertilización',
                'email' => 'contacto@agrocom.demo',
                'telefono' => '+591 3 3456789',
                'direccion' => 'Av. Banzer km 9, Santa Cruz de la Sierra, Bolivia',
                'razon_social' => 'AGROCOM S.R.L.',
                'nit' => '1028374650',
            ]);
        }
    }
}
