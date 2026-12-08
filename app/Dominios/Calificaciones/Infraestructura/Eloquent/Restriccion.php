<?php

namespace App\Dominios\Calificaciones\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Propuesta del sistema de suspender o revisar una cuenta por reincidencia (`cal_restricciones`, ADR 0057). No rige hasta que un administrador la confirma en {@see RestriccionResolucion}.
 */
class Restriccion extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'cal_restricciones';

    /** @var list<string> */
    protected $fillable = ['sujeto_tipo', 'cuenta_usuario_id', 'cliente_id', 'proveedor_id', 'solicitud_id', 'nivel', 'puntos', 'motivo'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['cuenta_usuario_id' => 'integer', 'cliente_id' => 'integer', 'proveedor_id' => 'integer', 'solicitud_id' => 'integer', 'puntos' => 'integer'];
    }

    /** @return HasMany<RestriccionResolucion, $this> */
    public function resoluciones(): HasMany
    {
        return $this->hasMany(RestriccionResolucion::class, 'restriccion_id')->orderBy('id');
    }

    /** @return HasOne<RestriccionApelacion, $this> */
    public function apelacion(): HasOne
    {
        return $this->hasOne(RestriccionApelacion::class, 'restriccion_id');
    }
}
