<?php

namespace Database\Seeders\Catalogo;

use App\Dominios\Seguridad\Aplicacion\DatosPublicosDeLaEmpresa;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecDatosEmpresa;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecDatosSitio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

/**
 * Datos reales de la organización (Organización › «Empresa» y «Sitio
 * público»), los que muestran el sitio, el pie y las páginas legales.
 *
 * Corre en todos los entornos, producción incluida. Idempotente y sin pisar lo
 * que el administrador ya editó: si la fila existe, solo completa los campos
 * vacíos.
 *
 * - El número de oficina (226) está por confirmar con el dueño.
 * - El correo es provisional (el Gmail de desarrollo) hasta que la empresa
 *   tenga un correo institucional; al tenerlo se cambia desde el panel.
 * - El WhatsApp de contacto es el mismo teléfono; el sitio ya no tiene un
 *   campo propio para él. El sitio de la empresa (https://agrocom.com.bo) vive
 *   en `config/legal.php` (`sitio_empresa`).
 */
class DatosOrganizacionSeeder extends Seeder
{
    /** @var array<string, string> */
    public const EMPRESA = [
        'nombre' => 'Agrocom SRL',
        'rubro' => 'Servicios agrícolas con drones: fumigación, siembra y fertilización',
        'razon_social' => 'Agrocom SRL',
        'email' => 'developeragrocom@gmail.com',
        'telefono' => '+591 77316593',
        'direccion' => 'Av. Virgen de Cotoca, 5.º anillo, Ciudad Comercio, pasillo J, oficina 226, Santa Cruz de la Sierra, Bolivia',
    ];

    /** @var array<string, string> */
    public const SITIO = [
        'ciudad' => 'Santa Cruz de la Sierra',
        'url_publica' => 'https://app.agroya.com.bo',
    ];

    public function __construct(private readonly DatosPublicosDeLaEmpresa $datosPublicos) {}

    public function run(): void
    {
        $this->completar(SecDatosEmpresa::query()->first() ?? new SecDatosEmpresa, self::EMPRESA);
        $this->completar(SecDatosSitio::query()->first() ?? new SecDatosSitio, self::SITIO);

        $this->datosPublicos->olvidar();
    }

    /** @param  array<string, string>  $datos */
    private function completar(Model $fila, array $datos): void
    {
        foreach ($datos as $campo => $valor) {
            $actual = $fila->getAttribute($campo);

            if (! is_string($actual) || trim($actual) === '') {
                $fila->setAttribute($campo, $valor);
            }
        }

        if (! $fila->exists || $fila->isDirty()) {
            $fila->save();
        }
    }
}
