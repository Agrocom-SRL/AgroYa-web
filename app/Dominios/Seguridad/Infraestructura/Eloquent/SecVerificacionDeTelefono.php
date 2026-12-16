<?php

namespace App\Dominios\Seguridad\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use Illuminate\Support\Carbon;

/**
 * Una verificación inversa del teléfono (ADR 0071). Guarda el hash del código y del token de verificación,
 * nunca el valor; el teléfono solo vive mientras la verificación puede usarse y la limpieza lo anula.
 *
 * @property int $id
 * @property string $uuid
 * @property int|null $usuario_id
 * @property string|null $telefono E.164; nulo si el código fue por correo.
 * @property string|null $correo En minúsculas; solo si el código fue por correo (ADR 0087).
 * @property string $codigo_hash
 * @property Carbon $vence_en
 * @property Carbon|null $verificada_en
 * @property string|null $token_hash
 * @property Carbon|null $token_vence_en
 * @property Carbon|null $token_entregado_en
 * @property Carbon|null $token_usado_en
 * @property string|null $app `cliente` o `proveedor` (verificación por código, ADR 0086); nula en el flujo inverso.
 * @property int $intentos
 * @property Carbon|null $enviada_en
 * @property Carbon|null $reenviar_en
 * @property string|null $canal
 */
class SecVerificacionDeTelefono extends ModeloDominio
{
    protected $table = 'sec_verificaciones_telefono';

    /** @var list<string> */
    protected $fillable = ['uuid', 'usuario_id', 'telefono', 'correo', 'codigo_hash', 'vence_en', 'verificada_en', 'token_hash', 'token_vence_en', 'token_entregado_en', 'token_usado_en', 'app', 'intentos', 'enviada_en', 'reenviar_en', 'canal'];

    /** @var list<string> */
    protected $hidden = ['codigo_hash', 'token_hash'];

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'vence_en' => 'datetime',
            'verificada_en' => 'datetime',
            'token_vence_en' => 'datetime',
            'token_entregado_en' => 'datetime',
            'token_usado_en' => 'datetime',
            'intentos' => 'integer',
            'enviada_en' => 'datetime',
            'reenviar_en' => 'datetime',
        ];
    }
}
