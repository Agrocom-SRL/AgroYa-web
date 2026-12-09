<?php

namespace App\Dominios\Calificaciones\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Penalización de quien rescinde un servicio (`cal_penalizaciones`, ADR 0052 y 0058). La escribe una sola vez el caso de
 * uso de la rescisión (o, al trasladarla a la contraparte, la resolución de un administrador) y no se edita: lo que decide
 * un administrador vive en {@see PenalizacionResolucion}. `parte` es quien rescindió y quien la recibe; `cliente_id` y
 * `proveedor_id` son las dos partes del servicio; `cuenta_usuario_id` es la cuenta penalizada (sobre ella corre la reincidencia).
 *
 * @property int $id
 * @property int $solicitud_id
 * @property string $parte `cliente` o `proveedor`
 * @property int $cliente_id
 * @property int|null $proveedor_id
 * @property int $autor_usuario_id
 * @property string $tipo `rescision`
 * @property string $motivo
 * @property string $tramo `gracia`, `anticipada`, `cercana`, `iniciada` o `sin_tramo`
 * @property int $peso estrellas de 1 que suma al promedio
 * @property int $puntos puntos de reincidencia si queda firme
 * @property string $causa `propia`, `fuerza_mayor` o `incumplimiento_contraparte`
 * @property string $estado `firme` o `provisional`
 * @property string $origen `rescision` o `resolucion_admin`
 * @property int|null $cuenta_usuario_id
 * @property Carbon|null $evidencia_hasta
 * @property Carbon $created_at
 * @property-read PenalizacionResolucion|null $resolucion
 */
class Penalizacion extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'cal_penalizaciones';

    /** @var list<string> */
    protected $fillable = ['solicitud_id', 'parte', 'cliente_id', 'proveedor_id', 'autor_usuario_id', 'tipo', 'motivo', 'tramo', 'peso', 'puntos', 'causa', 'estado', 'origen', 'cuenta_usuario_id', 'evidencia_hasta'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'solicitud_id' => 'integer',
            'cliente_id' => 'integer',
            'proveedor_id' => 'integer',
            'autor_usuario_id' => 'integer',
            'cuenta_usuario_id' => 'integer',
            'peso' => 'integer',
            'puntos' => 'integer',
            'evidencia_hasta' => 'datetime',
        ];
    }

    /** @return HasOne<PenalizacionResolucion, $this> */
    public function resolucion(): HasOne
    {
        return $this->hasOne(PenalizacionResolucion::class, 'penalizacion_id');
    }

    /** @return HasMany<PenalizacionEvidencia, $this> */
    public function evidencias(): HasMany
    {
        return $this->hasMany(PenalizacionEvidencia::class, 'penalizacion_id')->orderBy('id');
    }

    /**
     * Las que siguen contando: ni exoneradas ni trasladadas a la contraparte por un administrador.
     *
     * @param  Builder<Penalizacion>  $consulta
     * @return Builder<Penalizacion>
     */
    public function scopeVigentes(Builder $consulta): Builder
    {
        return $consulta->whereDoesntHave('resolucion', fn ($r) => $r->whereIn('decision', ['exonerada', 'trasladada']));
    }

    /** `firme`, `provisional` o `exonerada`: el estado que cuenta tras la resolución del administrador, si la hay. */
    public function estadoEfectivo(): string
    {
        $decision = $this->resolucion?->decision;

        return match ($decision) {
            'exonerada', 'trasladada' => 'exonerada',
            'confirmada' => 'firme',
            default => $this->estado,
        };
    }
}
