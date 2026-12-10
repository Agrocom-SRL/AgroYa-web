<?php

namespace App\Dominios\Negociacion\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use Illuminate\Support\Carbon;

/**
 * Bloqueo entre un cliente y un proveedor (`neg_bloqueos`, ADR 0047 punto 18). Simétrico: lo mismo da quién lo hizo para
 * lo que se ve y se oculta; `bloqueado_por` solo decide quién puede deshacerlo (la cuenta que lo hizo).
 *
 * @property int $id
 * @property int $cliente_usuario_id
 * @property int $proveedor_id
 * @property string $bloqueado_por `cliente` o `proveedor`
 * @property int $bloqueador_usuario_id
 * @property int $solicitud_id solicitud desde la que se bloqueó
 * @property int|null $vigente 1 mientras está vigente; nulo al deshacerlo
 * @property Carbon|null $desbloqueado_en
 * @property int|null $desbloqueado_por_usuario_id
 */
class Bloqueo extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'neg_bloqueos';

    /** @var list<string> */
    protected $fillable = ['cliente_usuario_id', 'proveedor_id', 'bloqueado_por', 'bloqueador_usuario_id', 'solicitud_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cliente_usuario_id' => 'integer',
            'proveedor_id' => 'integer',
            'bloqueador_usuario_id' => 'integer',
            'solicitud_id' => 'integer',
            'vigente' => 'integer',
            'desbloqueado_en' => 'datetime',
            'desbloqueado_por_usuario_id' => 'integer',
        ];
    }
}
