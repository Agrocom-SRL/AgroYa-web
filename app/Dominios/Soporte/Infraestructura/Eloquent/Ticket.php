<?php

namespace App\Dominios\Soporte\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use App\Dominios\Soporte\Dominio\CategoriaTicket;
use App\Dominios\Soporte\Dominio\EstadoTicket;
use App\Dominios\Soporte\Dominio\ParteDeTicket;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Ticket de soporte (`sop_tickets`, ADR 0057): lo escribe una persona desde su app y lo
 * atiende soporte en el panel. El `estado` y las marcas de atención solo las cambia
 * `MaquinaEstadosTicket`; por eso no están en `$fillable`. El autor no edita lo que envió:
 * sigue escribiendo mensajes (un solo escritor por registro, invariante 3 de la app).
 *
 * @property int $id
 * @property int $usuario_id
 * @property ParteDeTicket $tipo_cuenta
 * @property string $app `cliente` u `operador`.
 * @property string|null $version_app
 * @property CategoriaTicket $categoria
 * @property string $asunto
 * @property string $detalle
 * @property int|null $solicitud_id
 * @property EstadoTicket $estado
 * @property int|null $atendido_por
 * @property Carbon $ultima_actividad_en
 * @property Carbon|null $cerrado_en
 * @property string|null $cerrado_por_rol `cliente`, `proveedor`, `soporte` o `sistema`.
 * @property-read Collection<int, MensajeDeTicket> $mensajes
 * @property-read Collection<int, AdjuntoDeTicket> $adjuntos
 */
class Ticket extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'sop_tickets';

    /** @var list<string> */
    protected $fillable = [
        'usuario_id',
        'tipo_cuenta',
        'app',
        'version_app',
        'categoria',
        'asunto',
        'detalle',
        'solicitud_id',
        'ultima_actividad_en',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'usuario_id' => 'integer',
            'tipo_cuenta' => ParteDeTicket::class,
            'categoria' => CategoriaTicket::class,
            'estado' => EstadoTicket::class,
            'solicitud_id' => 'integer',
            'atendido_por' => 'integer',
            'ultima_actividad_en' => 'datetime',
            'cerrado_en' => 'datetime',
        ];
    }

    /** @return HasMany<MensajeDeTicket, $this> */
    public function mensajes(): HasMany
    {
        return $this->hasMany(MensajeDeTicket::class, 'ticket_id')->orderBy('id');
    }

    /** @return HasMany<AdjuntoDeTicket, $this> */
    public function adjuntos(): HasMany
    {
        return $this->hasMany(AdjuntoDeTicket::class, 'ticket_id')->orderBy('id');
    }

    /** @return HasMany<HistorialDeTicket, $this> */
    public function historial(): HasMany
    {
        return $this->hasMany(HistorialDeTicket::class, 'ticket_id')->orderBy('id');
    }
}
