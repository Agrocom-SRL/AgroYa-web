<?php

namespace App\Dominios\Verificacion\Infraestructura\Eloquent;

use App\Dominios\Compartido\Dominio\TipoDocumento;
use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use App\Dominios\Verificacion\Dominio\EstadoDocumento;
use App\Dominios\Verificacion\Dominio\TipoSujeto;
use Illuminate\Support\Carbon;

/**
 * Documento con vencimiento de un sujeto (`ver_documentos`). El archivo vive en
 * el disco privado bajo `archivo_ref` (ADR 0026) y solo lo ven administradores
 * y soporte (política de verificación, «Privacidad»).
 *
 * @property int $id
 * @property TipoSujeto $sujeto_tipo
 * @property int $sujeto_id
 * @property int|null $reemplaza_a_id La versión vigente que esta versión pide reemplazar (ADR 0073).
 * @property int $pagina Página del requisito (1 por defecto).
 * @property string $origen_subida `usuario` (la app) u `oficina` (el panel).
 * @property Carbon|null $anulado_en
 * @property int|null $anulado_por
 * @property Carbon|null $archivado_en
 * @property TipoDocumento $tipo
 * @property string $archivo_ref
 * @property string|null $nombre_original
 * @property string $mime
 * @property int $bytes
 * @property Carbon|null $capturada_en Cuándo se tomó la selfie con la cámara (la informa la app; solo la selfie).
 * @property Carbon|null $vence_en
 * @property EstadoDocumento $estado
 * @property int $subido_por
 * @property int|null $revisado_por
 * @property Carbon|null $revisado_en
 * @property string|null $motivo_rechazo
 * @property Carbon|null $aviso_30_en
 * @property Carbon|null $aviso_7_en
 * @property Carbon $created_at
 */
class Documento extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'ver_documentos';

    /** @var list<string> */
    protected $fillable = [
        'sujeto_tipo',
        'sujeto_id',
        'tipo',
        'reemplaza_a_id',
        'pagina',
        'origen_subida',
        'anulado_por',
        'anulado_en',
        'archivado_en',
        'archivo_ref',
        'nombre_original',
        'mime',
        'bytes',
        'capturada_en',
        'vence_en',
        'estado',
        'subido_por',
        'revisado_por',
        'revisado_en',
        'motivo_rechazo',
        'aviso_30_en',
        'aviso_7_en',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'sujeto_tipo' => TipoSujeto::class,
            'tipo' => TipoDocumento::class,
            'estado' => EstadoDocumento::class,
            'sujeto_id' => 'integer',
            'bytes' => 'integer',
            'capturada_en' => 'datetime',
            'vence_en' => 'date',
            'revisado_en' => 'datetime',
            'reemplaza_a_id' => 'integer',
            'pagina' => 'integer',
            'anulado_en' => 'datetime',
            'archivado_en' => 'datetime',
            'aviso_30_en' => 'date',
            'aviso_7_en' => 'date',
        ];
    }
}
