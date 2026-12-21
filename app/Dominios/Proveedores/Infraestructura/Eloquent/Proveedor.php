<?php

namespace App\Dominios\Proveedores\Infraestructura\Eloquent;

use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use App\Dominios\Proveedores\Dominio\Disponibilidad;
use App\Dominios\Proveedores\Dominio\TipoProveedor;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Proveedor del marketplace (`prv_proveedores`, ADR 0028): propio, independiente
 * o tercero. El estado cambia solo por `ResolverAprobacion` (invariante 7).
 *
 * @property int $id
 * @property int|null $usuario_titular_id
 * @property TipoProveedor $tipo
 * @property string $razon_social
 * @property string|null $empresa Dato de referencia opcional que la persona declara (ADR 0096, punto 3); no se fusionan duplicados.
 * @property string|null $documento_fiscal
 * @property string|null $telefono
 * @property EstadoAprobacion $estado
 * @property string|null $motivo_estado
 * @property string $calificacion_promedio
 * @property int $calificaciones_conteo
 * @property string $tasa_aceptacion
 * @property string $tasa_cancelacion
 * @property int|null $aprobado_por
 * @property Carbon|null $aprobado_en
 * @property Carbon $created_at
 * @property Disponibilidad|null $disponibilidad
 * @property Carbon|null $disponibilidad_cambiada_en
 * @property int|null $disponibilidad_cambiada_por
 * @property Carbon|null $en_espera_desde Desde cuándo un administrador la tiene «en espera» (ADR 0066); `null` si no lo está.
 * @property int|null $en_espera_por
 * @property string|null $en_espera_motivo
 */
class Proveedor extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'prv_proveedores';

    /** @var list<string> */
    protected $fillable = [
        'usuario_titular_id',
        'tipo',
        'razon_social',
        'empresa',
        'documento_fiscal',
        'telefono',
        'nombres',
        'apellidos',
        'documento_identidad',
        'estado',
        'motivo_estado',
        'aprobado_por',
        'aprobado_en',
        'disponibilidad',
        'disponibilidad_cambiada_en',
        'disponibilidad_cambiada_por',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tipo' => TipoProveedor::class,
            'estado' => EstadoAprobacion::class,
            'usuario_titular_id' => 'integer',
            'aprobado_por' => 'integer',
            'aprobado_en' => 'datetime',
            'en_espera_desde' => 'datetime',
            'disponibilidad' => Disponibilidad::class,
            'disponibilidad_cambiada_en' => 'datetime',
            'disponibilidad_cambiada_por' => 'integer',
            'calificaciones_conteo' => 'integer',
        ];
    }

    /** @return HasMany<Operador, $this> */
    public function operadores(): HasMany
    {
        return $this->hasMany(Operador::class, 'proveedor_id');
    }
}
