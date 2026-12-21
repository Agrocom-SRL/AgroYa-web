<?php

namespace App\Dominios\Proveedores\Infraestructura\Eloquent;

use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\OrigenCambio;
use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor;
use Illuminate\Support\Carbon;

/**
 * Fila del historial de aprobación (`prv_cambios_estado`): solo se inserta. El sujeto siempre es `proveedor` u
 * `operador` (lo único que aprueba este módulo); el dron y el cliente no pasan por aquí.
 *
 * @property int $id
 * @property TipoSujetoProveedor $sujeto_tipo
 * @property int $sujeto_id
 * @property EstadoAprobacion $estado_anterior
 * @property EstadoAprobacion $estado_nuevo
 * @property AccionAprobacion $accion
 * @property OrigenCambio $origen
 * @property int|null $actor_usuario_id
 * @property string|null $motivo
 * @property Carbon $created_at
 */
class HistorialEstado extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'prv_cambios_estado';

    /** @var list<string> */
    protected $fillable = [
        'sujeto_tipo',
        'sujeto_id',
        'estado_anterior',
        'estado_nuevo',
        'accion',
        'origen',
        'actor_usuario_id',
        'motivo',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'sujeto_tipo' => TipoSujetoProveedor::class,
            'estado_anterior' => EstadoAprobacion::class,
            'estado_nuevo' => EstadoAprobacion::class,
            'accion' => AccionAprobacion::class,
            'origen' => OrigenCambio::class,
            'sujeto_id' => 'integer',
            'actor_usuario_id' => 'integer',
        ];
    }
}
