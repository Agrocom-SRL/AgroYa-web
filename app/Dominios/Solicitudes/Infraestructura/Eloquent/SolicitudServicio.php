<?php

namespace App\Dominios\Solicitudes\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use App\Dominios\Solicitudes\Dominio\ActorSolicitud;
use App\Dominios\Solicitudes\Dominio\AportaProducto;
use App\Dominios\Solicitudes\Dominio\CatalogoDeProductos;
use App\Dominios\Solicitudes\Dominio\DisposicionLotes;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Dominio\LimpiezaTerreno;
use App\Dominios\Solicitudes\Dominio\MotivoUrgencia;
use App\Dominios\Solicitudes\Dominio\TipoAplicacionServicio;
use App\Dominios\Solicitudes\Dominio\TipoInsumoSolicitud;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Solicitud de servicio (`sol_solicitudes_servicio`, especificación §4.2, ADR
 * 0027): la unidad de negocio. El `estado` solo lo cambia
 * `MaquinaEstadosSolicitud`; por eso no está en `$fillable`. Importes y
 * hectáreas son decimales exactos (string, invariante 6 de CLAUDE.md).
 *
 * @property int $id
 * @property string $uuid_cliente
 * @property int $cliente_id
 * @property int $terreno_id
 * @property int|null $contacto_id
 * @property TipoAplicacionServicio $tipo_aplicacion
 * @property string $hectareas_solicitadas
 * @property string|null $cultivo
 * @property string $producto_indicado
 * @property AportaProducto $aporta_producto
 * @property bool $amplia_a_otros_departamentos El cliente abre la solicitud a operadores de otros departamentos (ADR 0099, B).
 * @property Carbon|null $ventana_desde fecha deseada (opcional; no vence nada)
 * @property Carbon|null $ventana_hasta
 * @property bool $urgente
 * @property Carbon|null $fecha_limite fecha límite de la urgencia; nula si no es urgente
 * @property MotivoUrgencia|null $motivo_urgencia
 * @property TipoInsumoSolicitud|null $tipo_insumo
 * @property list<string>|null $productos códigos de {@see CatalogoDeProductos}
 * @property int|null $numero_aplicaciones
 * @property LimpiezaTerreno|null $limpieza congelada del terreno al crear o, si faltaba, al publicar
 * @property DisposicionLotes|null $disposicion_lotes cómo están dispuestos los lotes a fumigar; la declara el cliente para que el operador cotice
 * @property string|null $observaciones
 * @property string|null $tarifa_hectarea
 * @property string|null $monto_estimado
 * @property string|null $monto_final
 * @property string|null $precio_ha_propuesto
 * @property string|null $justificacion_precio
 * @property string|null $precio_ha_acordado
 * @property int|null $oferta_adjudicada_id
 * @property string|null $hectareas_ejecutadas
 * @property string $porcentaje_avance
 * @property Carbon|null $adjudicada_en
 * @property Carbon|null $iniciada_en
 * @property Carbon|null $cierre_solicitado_en
 * @property Carbon|null $finalizada_en
 * @property Carbon|null $ultimo_avance_en
 * @property EstadoSolicitud $estado
 * @property int|null $proveedor_id
 * @property int|null $equipo_id
 * @property Carbon|null $publicada_en
 * @property string|null $motivo_cancelacion
 * @property string|null $departamento_codigo Ubicación congelada al publicar (ADR 0045, punto 3).
 * @property string|null $provincia_codigo
 * @property string|null $municipio
 * @property ActorSolicitud|null $cancelada_por
 * @property ActorSolicitud|null $rescindida_por `cliente` o `proveedor`: quién rescindió el servicio (ADR 0052)
 * @property string|null $motivo_rescision
 * @property Carbon|null $rescindida_en
 * @property Carbon|null $inicio_desde Rango de inicio acordado, congelado al adjudicar (ADR 0058); se mueve solo por una reprogramación aceptada.
 * @property Carbon|null $inicio_hasta
 * @property string|null $iniciada_por `cliente` o `proveedor`: quién marcó «Trabajo iniciado» (ADR 0058)
 * @property int|null $iniciada_por_usuario_id
 * @property string|null $rescision_causa `propia`, `fuerza_mayor`, `incumplimiento_contraparte` o `mutuo_acuerdo`
 * @property string|null $rescision_tramo
 * @property Carbon|null $inicio_vencido_avisado_en
 * @property int|null $republicada_de_id la cancelada de la que esta es copia (ADR 0064)
 * @property int|null $republicada_en_id la copia en que se republicó esta cancelada (ADR 0064)
 * @property-read Terreno $terreno
 * @property-read Cliente $cliente
 * @property-read ClienteContacto|null $contacto
 */
class SolicitudServicio extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'sol_solicitudes_servicio';

    /**
     * Sin `estado`, `proveedor_id`, `equipo_id`, `precio_ha_acordado`,
     * `monto_*`, avance ni `motivo_cancelacion`: los fijan la máquina de
     * estados y los casos de uso, no la entrada del cliente.
     *
     * @var list<string>
     */
    protected $fillable = [
        'uuid_cliente',
        'cliente_id',
        'terreno_id',
        'contacto_id',
        'tipo_aplicacion',
        'hectareas_solicitadas',
        'cultivo',
        'producto_indicado',
        'aporta_producto',
        'ventana_desde',
        'ventana_hasta',
        'urgente',
        'fecha_limite',
        'motivo_urgencia',
        'tipo_insumo',
        'productos',
        'numero_aplicaciones',
        'limpieza',
        'disposicion_lotes',
        'amplia_a_otros_departamentos',
        'observaciones',
        'precio_ha_propuesto',
        'justificacion_precio',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cliente_id' => 'integer',
            'terreno_id' => 'integer',
            'contacto_id' => 'integer',
            'proveedor_id' => 'integer',
            'equipo_id' => 'integer',
            'tipo_aplicacion' => TipoAplicacionServicio::class,
            'aporta_producto' => AportaProducto::class,
            'amplia_a_otros_departamentos' => 'boolean',
            'estado' => EstadoSolicitud::class,
            'cancelada_por' => ActorSolicitud::class,
            'rescindida_por' => ActorSolicitud::class,
            'rescindida_en' => 'datetime',
            'inicio_desde' => 'date',
            'inicio_hasta' => 'date',
            'iniciada_por_usuario_id' => 'integer',
            'inicio_vencido_avisado_en' => 'datetime',
            'hectareas_solicitadas' => 'decimal:4',
            'tarifa_hectarea' => 'decimal:4',
            'monto_estimado' => 'decimal:2',
            'monto_final' => 'decimal:2',
            'precio_ha_propuesto' => 'decimal:4',
            'precio_ha_acordado' => 'decimal:4',
            'oferta_adjudicada_id' => 'integer',
            'hectareas_ejecutadas' => 'decimal:4',
            'porcentaje_avance' => 'decimal:2',
            'adjudicada_en' => 'datetime',
            'iniciada_en' => 'datetime',
            'cierre_solicitado_en' => 'datetime',
            'finalizada_en' => 'datetime',
            'ultimo_avance_en' => 'datetime',
            'urgente' => 'boolean',
            'ventana_desde' => 'date',
            'ventana_hasta' => 'date',
            'fecha_limite' => 'date',
            'motivo_urgencia' => MotivoUrgencia::class,
            'tipo_insumo' => TipoInsumoSolicitud::class,
            'productos' => 'array',
            'numero_aplicaciones' => 'integer',
            'limpieza' => LimpiezaTerreno::class,
            'disposicion_lotes' => DisposicionLotes::class,
            'publicada_en' => 'datetime',
            'republicada_de_id' => 'integer',
            'republicada_en_id' => 'integer',
        ];
    }

    /**
     * Desde cuándo corre el plazo de calificación (misma regla que `DatosServicio::calificableDesde()`): `finalizada_en`
     * si terminó, `rescindida_en` si se rescindió (no por mutuo acuerdo); nulo si no se puede calificar.
     */
    public function calificableDesde(): ?string
    {
        return match (true) {
            in_array($this->estado, [EstadoSolicitud::Finalizada, EstadoSolicitud::Calificada], true) => $this->finalizada_en?->toIso8601String(),
            $this->estado === EstadoSolicitud::Cancelada && $this->rescindida_por !== null && $this->rescision_causa !== 'mutuo_acuerdo' => $this->rescindida_en?->toIso8601String(),
            default => null,
        };
    }

    /** @return BelongsTo<Terreno, $this> */
    public function terreno(): BelongsTo
    {
        return $this->belongsTo(Terreno::class, 'terreno_id');
    }

    /** @return BelongsTo<ClienteContacto, $this> Con los dados de baja: la solicitud conserva a la persona elegida. */
    public function contacto(): BelongsTo
    {
        return $this->belongsTo(ClienteContacto::class, 'contacto_id')->withTrashed();
    }

    /** @return BelongsTo<Cliente, $this> */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    /** @return HasMany<HistorialSolicitud, $this> */
    public function historial(): HasMany
    {
        return $this->hasMany(HistorialSolicitud::class, 'solicitud_id')->orderBy('id');
    }

    /** @return HasOne<Reprogramacion, $this> La propuesta de nuevo rango que espera respuesta (ADR 0058). */
    public function reprogramacionPendiente(): HasOne
    {
        return $this->hasOne(Reprogramacion::class, 'solicitud_id')->where('estado', 'pendiente')->latestOfMany();
    }

    /** @return HasOne<RescisionMutua, $this> La propuesta de terminar de común acuerdo que espera respuesta (ADR 0058). */
    public function rescisionMutuaPendiente(): HasOne
    {
        return $this->hasOne(RescisionMutua::class, 'solicitud_id')->where('estado', 'pendiente')->latestOfMany();
    }
}
