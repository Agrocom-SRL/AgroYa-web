<?php

namespace App\Dominios\Seguridad\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use App\Dominios\Seguridad\Dominio\EstadoDeSolicitudDeCambio;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Solicitud de una cuenta de app para cambiar sus datos personales después de su única edición directa (ADR 0088). Guarda los
 * datos de antes y los propuestos para que el administrador compare; al aprobarla se aplican los propuestos.
 *
 * @property int $id
 * @property int $usuario_id
 * @property EstadoDeSolicitudDeCambio $estado
 * @property string $motivo
 * @property array<string, mixed> $datos_anteriores
 * @property array<string, mixed> $datos_propuestos
 * @property string|null $motivo_rechazo
 * @property int|null $resuelta_por
 * @property Carbon|null $resuelta_en
 * @property Carbon|null $created_at
 * @property-read SecUser|null $usuario
 */
class SecSolicitudCambioDatos extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'sec_solicitudes_cambio_datos';

    /** @var list<string> */
    protected $fillable = ['usuario_id', 'estado', 'motivo', 'datos_anteriores', 'datos_propuestos', 'motivo_rechazo', 'resuelta_por', 'resuelta_en'];

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'estado' => EstadoDeSolicitudDeCambio::class,
            'datos_anteriores' => 'array',
            'datos_propuestos' => 'array',
            'resuelta_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<SecUser, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(SecUser::class, 'usuario_id');
    }
}
