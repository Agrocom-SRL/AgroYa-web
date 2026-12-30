<?php

namespace App\Dominios\Seguridad\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use App\Dominios\Seguridad\Contratos\VetosDeCuentas;
use App\Dominios\Seguridad\Dominio\TipoDocumento;

/**
 * Persona real, única por su documento (ADR 0046, punto 7): `(documento_tipo, documento_numero)`
 * normalizado. Una persona tiene a lo sumo una cuenta de cliente y una de proveedor
 * (`sec_usuarios.persona_id` + `tipo_cuenta`), y los datos de la persona se comparten entre las dos
 * sin duplicarse. El teléfono y el correo NO son de la persona sino de cada cuenta.
 *
 * Contiene datos personales: la bitácora de auditoría registra quién la creó o cambió, y
 * ninguna pantalla ni respuesta de la API expone el número de documento (solo su tipo).
 *
 * @property int $id
 * @property TipoDocumento $documento_tipo
 * @property string $documento_numero
 * @property string $nombres
 * @property string $apellidos
 */
class SecPersona extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'sec_personas';

    /** @var list<string> */
    protected $fillable = [
        'documento_tipo',
        'documento_numero',
        'nombres',
        'apellidos',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'documento_tipo' => TipoDocumento::class,
        ];
    }

    protected static function booted(): void
    {
        // Todo cambio de documento pasa por el control de vetos (ADR 0116).
        static::saving(function (self $persona): void {
            $numero = $persona->getAttribute('documento_numero');
            if ($persona->isDirty(['documento_numero', 'documento_tipo']) && $numero !== null) {
                $tipo = $persona->getAttribute('documento_tipo');
                app(VetosDeCuentas::class)->exigirLibre(null, null, $tipo instanceof TipoDocumento ? $tipo->value : $tipo, $numero);
            }
        });
    }
}
