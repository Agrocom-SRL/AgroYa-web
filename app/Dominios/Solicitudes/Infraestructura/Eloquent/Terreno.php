<?php

namespace App\Dominios\Solicitudes\Infraestructura\Eloquent;

use App\Dominios\Compartido\Dominio\CentroideDeGeometria;
use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use App\Dominios\Solicitudes\Dominio\LimpiezaTerreno;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Terreno de un cliente (`sol_terrenos`, especificación §4.1): el cliente lo
 * registra una vez y pide servicios sobre él, solicitud por solicitud. La
 * geometría es GeoJSON (`Point`, `Polygon` o `MultiPolygon`); `hectareas` es
 * un decimal exacto (string).
 *
 * @property int $id
 * @property int $cliente_id
 * @property string $nombre
 * @property array<string, mixed>|null $geometria
 * @property string $hectareas
 * @property string|null $latitud Centroide de la geometría (DECIMAL 10,7), derivado: se recalcula al guardar si cambia la geometría.
 * @property string|null $longitud
 * @property string|null $cultivo
 * @property string|null $referencias_acceso
 * @property string|null $colindantes_sensibles
 * @property bool $acceso_dificil
 * @property string|null $departamento_codigo Código INE del departamento (catálogo `sol_departamentos`).
 * @property string|null $provincia_codigo Código INE de la provincia, del mismo departamento.
 * @property string|null $municipio Texto libre de referencia.
 * @property LimpiezaTerreno|null $limpieza catálogo de HU-73
 * @property string|null $uuid_cliente nace en el dispositivo; hace idempotente el registro
 */
class Terreno extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'sol_terrenos';

    /** @var list<string> */
    protected $fillable = [
        'cliente_id',
        'nombre',
        'geometria',
        'hectareas',
        'cultivo',
        'referencias_acceso',
        'colindantes_sensibles',
        'acceso_dificil',
        'departamento_codigo',
        'provincia_codigo',
        'municipio',
        'limpieza',
        'uuid_cliente',
    ];

    protected static function booted(): void
    {
        // Latitud y longitud no se escriben a mano: son el centroide de la geometría y se mantienen aquí,
        // para que ningún camino de guardado (API, panel, siembra) las deje desfasadas.
        static::saving(function (self $terreno): void {
            if ($terreno->exists && ! $terreno->isDirty('geometria')) {
                return;
            }

            $centro = CentroideDeGeometria::de($terreno->geometria);
            $terreno->latitud = $centro === null ? null : number_format($centro['latitud'], 7, '.', '');
            $terreno->longitud = $centro === null ? null : number_format($centro['longitud'], 7, '.', '');
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cliente_id' => 'integer',
            'geometria' => 'array',
            'acceso_dificil' => 'boolean',
            'hectareas' => 'decimal:4',
            'limpieza' => LimpiezaTerreno::class,
        ];
    }

    /** @return BelongsTo<Cliente, $this> */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    /** @return HasMany<TerrenoFoto, $this> */
    public function fotos(): HasMany
    {
        return $this->hasMany(TerrenoFoto::class, 'terreno_id')->orderBy('id');
    }
}
