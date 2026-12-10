<?php

namespace App\Dominios\Proveedores\Infraestructura\Eloquent;

use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use App\Dominios\Proveedores\Dominio\Disponibilidad;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Operador de un proveedor (`prv_operadores`). Comparte el ciclo de aprobación.
 *
 * @property int $id
 * @property int $proveedor_id
 * @property int $usuario_id
 * @property string|null $licencia_numero
 * @property Carbon|null $licencia_vence
 * @property string|null $categoria_habilitacion
 * @property EstadoAprobacion $estado
 * @property string|null $motivo_estado
 * @property Carbon|null $aprobado_en
 * @property Disponibilidad|null $disponibilidad
 * @property Carbon|null $disponibilidad_cambiada_en
 * @property int|null $disponibilidad_cambiada_por
 * @property Carbon|null $verificada_por_oficina_en Cuando la oficina aprobó al operador sin todos sus documentos, tras comprobar su identidad en persona (ADR 0062).
 * @property int|null $verificada_por_oficina_por
 * @property string|null $verificada_por_oficina_motivo
 * @property-read Proveedor $proveedor
 * @property Carbon|null $en_espera_desde Desde cuándo un administrador la tiene «en espera» (ADR 0066); `null` si no lo está.
 * @property int|null $en_espera_por
 * @property string|null $en_espera_motivo
 */
class Operador extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'prv_operadores';

    /** @var list<string> */
    protected $fillable = [
        'proveedor_id',
        'usuario_id',
        'licencia_numero',
        'licencia_vence',
        'categoria_habilitacion',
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
            'estado' => EstadoAprobacion::class,
            'proveedor_id' => 'integer',
            'usuario_id' => 'integer',
            'licencia_vence' => 'date',
            'aprobado_en' => 'datetime',
            'verificada_por_oficina_en' => 'datetime',
            'en_espera_desde' => 'datetime',
            'disponibilidad' => Disponibilidad::class,
            'disponibilidad_cambiada_en' => 'datetime',
            'disponibilidad_cambiada_por' => 'integer',
        ];
    }

    /** @return BelongsTo<Proveedor, $this> */
    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class, 'proveedor_id');
    }
}
