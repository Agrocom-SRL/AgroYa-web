<?php

namespace App\Dominios\Seguridad\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use App\Dominios\Seguridad\Infraestructura\AceptacionesLegalesEloquent;
use Illuminate\Support\Carbon;

/**
 * Una aceptación de un documento legal por una cuenta de app (ADR 0046, punto 31): qué versión de los términos o de la
 * privacidad aceptó, cuándo y desde qué app. Cada cuenta acepta una sola
 * vez (ADR 0108); las filas las escribe {@see AceptacionesLegalesEloquent} por consulta directa y se borran con la cuenta.
 *
 * @property int $id
 * @property int $usuario_id
 * @property string $documento `terminos` o `privacidad`.
 * @property string $version
 * @property int|null $version_legal_id La versión de `leg_versiones` (módulo `Legal`, ADR 0099 punto 7) que se
 *                                      aceptó. Nula en las aceptaciones sembradas antes de ese módulo: `documento`/`version` siguen siendo la
 *                                      fuente de verdad para ellas.
 * @property Carbon $aceptado_en
 * @property string $app `cliente` o `proveedor`: la app desde la que se aceptó.
 * @property string|null $uuid_dispositivo
 */
class SecAceptacion extends ModeloDominio
{
    use RegistraBitacora;

    public const DOCUMENTOS = ['terminos', 'privacidad'];

    protected $table = 'sec_aceptaciones';

    /** @var list<string> */
    protected $fillable = ['usuario_id', 'documento', 'version', 'version_legal_id', 'aceptado_en', 'app', 'uuid_dispositivo'];

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'usuario_id' => 'integer',
            'aceptado_en' => 'datetime',
        ];
    }

    /** @return list<string> */
    public function columnasSensiblesBitacora(): array
    {
        return ['uuid_dispositivo'];
    }
}
