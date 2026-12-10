<?php

namespace App\Dominios\Negociacion\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use App\Dominios\Negociacion\Dominio\EstadoDeReporte;
use App\Dominios\Negociacion\Dominio\MotivoDeReporte;
use App\Dominios\Negociacion\Dominio\ObjetoDeReporte;
use App\Dominios\Negociacion\Dominio\ResolucionDeReporte;
use Illuminate\Support\Carbon;

/**
 * Reporte de conducta sobre el chat (`neg_reportes`, ADR 0047 puntos 15 a 17). `estado` y la resolución solo los cambia
 * `MaquinaEstadosReporte`; por eso no están en `$fillable`.
 *
 * @property int $id
 * @property int $solicitud_id
 * @property int $reportante_usuario_id
 * @property string $reportante_rol `cliente` o `proveedor`
 * @property int|null $reportado_usuario_id
 * @property ObjetoDeReporte $objeto
 * @property int|null $mensaje_id
 * @property MotivoDeReporte $motivo
 * @property string|null $detalle
 * @property bool $consentimiento_lectura
 * @property EstadoDeReporte $estado
 * @property string|null $clave_abierta
 * @property ResolucionDeReporte|null $resolucion
 * @property string|null $resolucion_motivo
 * @property int|null $resuelto_por
 * @property Carbon|null $resuelto_en
 */
class Reporte extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'neg_reportes';

    /** @var list<string> */
    protected $fillable = [
        'solicitud_id', 'reportante_usuario_id', 'reportante_rol', 'reportado_usuario_id', 'objeto', 'mensaje_id', 'motivo', 'detalle',
        'consentimiento_lectura', 'clave_abierta',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'solicitud_id' => 'integer',
            'reportante_usuario_id' => 'integer',
            'reportado_usuario_id' => 'integer',
            'mensaje_id' => 'integer',
            'objeto' => ObjetoDeReporte::class,
            'estado' => EstadoDeReporte::class,
            'motivo' => MotivoDeReporte::class,
            'consentimiento_lectura' => 'boolean',
            'resolucion' => ResolucionDeReporte::class,
            'resuelto_por' => 'integer',
            'resuelto_en' => 'datetime',
        ];
    }

    public function estaAbierto(): bool
    {
        return $this->estado === EstadoDeReporte::Abierto;
    }
}
