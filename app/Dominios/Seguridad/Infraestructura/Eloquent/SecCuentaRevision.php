<?php

namespace App\Dominios\Seguridad\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use Illuminate\Support\Carbon;

/**
 * Cuenta de revisión de las tiendas (ADR 0097). El código fijo se guarda cifrado y la bitácora no lo copia.
 *
 * @property int $id
 * @property string $correo
 * @property string $app `cliente` o `proveedor`
 * @property string|null $nota
 * @property string $codigo
 * @property int $ingresos
 * @property Carbon|null $ultimo_ingreso_en
 */
final class SecCuentaRevision extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'sec_cuentas_revision';

    /** @var list<string> */
    protected $fillable = ['correo', 'app', 'nota', 'codigo', 'ingresos', 'ultimo_ingreso_en'];

    /** @var list<string> */
    protected $hidden = ['codigo'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'codigo' => 'encrypted',
            'ingresos' => 'integer',
            'ultimo_ingreso_en' => 'datetime',
        ];
    }

    /** @return list<string> */
    public function columnasSensiblesBitacora(): array
    {
        return ['codigo'];
    }
}
