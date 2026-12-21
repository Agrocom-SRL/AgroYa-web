<?php

namespace App\Dominios\Legal\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un documento legal o de ayuda versionado (ADR 0099 punto 7): términos, privacidad, eliminación de cuenta,
 * preguntas frecuentes o soporte. Catálogo fijo (`CLAVES`); el contenido versionado vive en {@see LegVersion}.
 *
 * @property int $id
 * @property string $clave
 * @property string $nombre
 */
final class LegDocumento extends ModeloDominio
{
    use RegistraBitacora;

    /** Las cinco claves fijas del catálogo (ADR 0099 punto 7), en el mismo orden que el CHECK de la migración. */
    public const CLAVES = ['terminos', 'privacidad', 'eliminacion_cuenta', 'preguntas_frecuentes', 'soporte'];

    protected $table = 'leg_documentos';

    /** @var list<string> */
    protected $fillable = ['clave', 'nombre'];

    /** @return HasMany<LegVersion, $this> */
    public function versiones(): HasMany
    {
        return $this->hasMany(LegVersion::class, 'documento_id');
    }
}
