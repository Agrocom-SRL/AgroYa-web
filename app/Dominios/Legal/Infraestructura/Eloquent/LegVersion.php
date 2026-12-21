<?php

namespace App\Dominios\Legal\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Una versión de un {@see LegDocumento} (ADR 0099 punto 7). Inmutable una vez publicada: lo exige
 * `App\Dominios\Legal\Aplicacion\PublicarVersionDeDocumento` (publica) y `GuardarBorradorDeDocumento` (solo toca
 * una fila con `publicada_en` NULL) — no hay guarda a nivel de base porque la regla es "no reescribir desde el caso
 * de uso", no "no se puede", igual que el resto de las correcciones por registro nuevo del dominio.
 *
 * `contenido`: `{titulo, titulo_pestana?, introduccion: string[], secciones: [{titulo, parrafos?: string[],
 * items?: string[], preguntas?: [{pregunta, respuesta, enlace_eliminar_cuenta?}], condicionales?: [{si, texto}],
 * parrafos_finales?: string[]}]}`.
 *
 * @property int $id
 * @property int $documento_id
 * @property string $version
 * @property array<string, mixed> $contenido
 * @property Carbon|null $vigente_desde
 * @property Carbon|null $publicada_en
 * @property int|null $publicada_por
 */
final class LegVersion extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'leg_versiones';

    /** @var list<string> */
    protected $fillable = ['documento_id', 'version', 'contenido', 'vigente_desde', 'publicada_en', 'publicada_por'];

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'documento_id' => 'integer',
            'contenido' => 'array',
            'vigente_desde' => 'date',
            'publicada_en' => 'datetime',
            'publicada_por' => 'integer',
        ];
    }

    public function esBorrador(): bool
    {
        return $this->publicada_en === null;
    }

    /** @return BelongsTo<LegDocumento, $this> */
    public function documento(): BelongsTo
    {
        return $this->belongsTo(LegDocumento::class, 'documento_id');
    }

    /**
     * @param  Builder<LegVersion>  $query
     * @return Builder<LegVersion>
     */
    public function scopePublicadas(Builder $query): Builder
    {
        return $query->whereNotNull('publicada_en');
    }

    /**
     * @param  Builder<LegVersion>  $query
     * @return Builder<LegVersion>
     */
    public function scopeBorradores(Builder $query): Builder
    {
        return $query->whereNull('publicada_en');
    }
}
