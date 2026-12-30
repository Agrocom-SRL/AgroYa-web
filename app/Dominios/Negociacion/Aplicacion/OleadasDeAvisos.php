<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Compartido\Contratos\LecturaConfiguracion;
use App\Dominios\Negociacion\Aplicacion\FiltrosDeProveedor\SolicitudParaAviso;
use App\Dominios\Negociacion\Dominio\EstadoOferta;
use App\Dominios\Negociacion\Dominio\MotivoDeLiberacion;
use App\Dominios\Negociacion\Dominio\ResultadoDeAviso;
use App\Dominios\Negociacion\Infraestructura\Eloquent\AvisoDeSolicitud;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Oferta;
use App\Dominios\Notificaciones\Contratos\PreferenciasDeCategorias;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Solicitudes\Contratos\DatosSolicitudAbierta;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudAbierta;
use App\Dominios\Solicitudes\Contratos\LecturaMercado;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Las oleadas de avisos de una nueva solicitud (ADR 0099, B). Al abrirse la solicitud se avisa al anillo 1; cada T minutos
 * (`oleadas.minutos_normal` o `oleadas.minutos_urgente` en Panel › Configuración) {@see avanzar()} avisa al anillo siguiente
 * mientras la solicitud siga abierta a ofertas, sin repetir a nadie dentro de un ciclo. Cada apertura de la solicitud
 * (publicar o relanzar) abre un ciclo nuevo desde el anillo 1.
 *
 * «En visto» es otra cosa que el paso de la oleada: un aviso sin ofertar ni omitir en `oleadas.horas_en_visto` horas (24 por
 * defecto), sin contar el tiempo en horario de silencio de la cuenta. Mientras la cuenta está en «Ocupado» o «En trabajo» el
 * aviso no pasa a «en visto»; como no hay historial de esos estados, el tiempo que pasó en ellos antes no se descuenta.
 *
 * El orden de los anillos lo da {@see DestinatariosDeNuevaSolicitud::ordenados()}; el tamaño de cada anillo (5 cuentas) es un
 * valor inicial revisable. Todo lo decide el servidor: las apps solo reciben el aviso.
 */
final class OleadasDeAvisos
{
    public function __construct(
        private readonly DestinatariosDeNuevaSolicitud $destinatarios,
        private readonly RegistroDeAvisos $registro,
        private readonly Avisador $avisos,
        private readonly LecturaMercado $mercado,
        private readonly LecturaConfiguracion $configuracion,
        private readonly PreferenciasDeCategorias $preferencias,
        private readonly LecturaProveedores $proveedores,
        private readonly UnTrabajoALaVez $unTrabajo,
        private readonly ReservaPreferente $reserva,
        private readonly SinAutocontratacion $autocontratacion,
    ) {}

    /** La solicitud se abrió: ciclo nuevo y aviso al anillo 1, o al equipo entero si queda reservada (ADR 0120). */
    public function abrirCiclo(SolicitudAbierta $evento): void
    {
        $ciclo = (int) AvisoDeSolicitud::query()->where('solicitud_id', $evento->solicitudId)->max('ciclo') + 1;

        // Una relanzada no se reserva.
        if ($ciclo === 1 && $this->reservar($evento, $ciclo)) {
            return;
        }

        $this->avisarAnillo(
            $evento->solicitudId,
            new SolicitudParaAviso($evento->hectareas, $evento->departamentoCodigo, $evento->tipoAplicacion, $evento->amplia),
            $evento->clienteUsuarioId,
            $evento->proveedorExcluidoId,
            ['hectareas' => $evento->hectareas, 'precio' => $evento->precioHa],
            $ciclo,
            1,
        );
    }

    /**
     * Da por terminada la reserva de la solicitud si ya corresponde y avisa enseguida al anillo siguiente. Sin reserva en curso no
     * hace nada: lo llaman «Omitir» y la edición del cliente.
     */
    public function revisarReserva(int $solicitudId): void
    {
        if ($this->reserva->sinLiberar($solicitudId) === null) {
            return;
        }

        Cache::lock("oleadas:solicitud:{$solicitudId}", 60)->get(fn (): array => $this->avanzarSolicitud($solicitudId, Carbon::now()));
    }

    /**
     * Avanza todas las solicitudes con avisos: «en visto» y siguiente anillo. Idempotente; una solicitud a la vez (candado).
     *
     * @return array{anillos: int, en_visto: int}
     */
    public function avanzar(?Carbon $ahora = null): array
    {
        $ahora ??= Carbon::now();
        $total = ['anillos' => 0, 'en_visto' => 0];

        $solicitudes = AvisoDeSolicitud::query()->distinct()->orderBy('solicitud_id')->pluck('solicitud_id');

        foreach ($solicitudes as $solicitudId) {
            $resultado = Cache::lock("oleadas:solicitud:{$solicitudId}", 60)->get(fn (): array => $this->avanzarSolicitud((int) $solicitudId, $ahora));

            if (is_array($resultado)) {
                $total['anillos'] += $resultado['anillos'];
                $total['en_visto'] += $resultado['en_visto'];
            }
        }

        return $total;
    }

    /** @return array{anillos: int, en_visto: int} */
    private function avanzarSolicitud(int $solicitudId, Carbon $ahora): array
    {
        $vacio = ['anillos' => 0, 'en_visto' => 0];
        // Cerrada a ofertas (en acuerdo, adjudicada, cancelada…): no hay oleada que seguir.
        $solicitud = $this->mercado->abierta($solicitudId);
        if ($solicitud === null) {
            return $vacio;
        }

        $enVisto = $this->marcarEnVisto($solicitudId, $ahora);

        $ciclo = (int) AvisoDeSolicitud::query()->where('solicitud_id', $solicitudId)->max('ciclo');
        $avisos = AvisoDeSolicitud::query()->where('solicitud_id', $solicitudId)->where('ciclo', $ciclo)->get();
        $minutos = $this->minutos($solicitud->urgente);

        $ultimo = $avisos->max('avisado_en');
        $reserva = $this->reserva->sinLiberar($solicitudId, $ciclo);

        if ($reserva !== null) {
            // Mientras dura, no salen más anillos; al liberarse, el siguiente sale sin esperar los T minutos.
            $motivo = $this->motivoParaLiberar($solicitud, $reserva->hasta, $avisos, $ahora);
            if ($motivo === null || ! $this->reserva->liberar($reserva, $motivo)) {
                return ['anillos' => 0, 'en_visto' => $enVisto];
            }
        } elseif ($ultimo === null || $ahora->lt($ultimo->copy()->addMinutes($minutos))) {
            return ['anillos' => 0, 'en_visto' => $enVisto];
        }

        $nuevos = $this->avisarAnillo(
            $solicitudId,
            new SolicitudParaAviso($solicitud->hectareasSolicitadas, $solicitud->departamentoCodigo, $solicitud->tipoAplicacion, $solicitud->ampliaAOtrosDepartamentos),
            $solicitud->clienteUsuarioId,
            null,
            ['hectareas' => $solicitud->hectareasSolicitadas, 'precio' => $solicitud->precioHaPropuesto],
            $ciclo,
            (int) $avisos->max('paso') + 1,
            $avisos->pluck('usuario_id')->map(fn ($id): int => (int) $id)->all(),
        );

        return ['anillos' => $nuevos > 0 ? 1 : 0, 'en_visto' => $enVisto];
    }

    /** Reserva la solicitud si es preferente y alguien del equipo puede tomarla, y les avisa a todos a la vez. */
    private function reservar(SolicitudAbierta $evento, int $ciclo): bool
    {
        if (! $this->reserva->encendida()) {
            return false;
        }

        $solicitud = $this->mercado->abierta($evento->solicitudId);
        if ($solicitud === null || ! $this->reserva->corresponde($solicitud)) {
            return false;
        }

        $equipo = $this->equipoQuePuede(
            $evento->solicitudId,
            new SolicitudParaAviso($evento->hectareas, $evento->departamentoCodigo, $evento->tipoAplicacion, $evento->amplia),
            $evento->clienteUsuarioId,
            $evento->proveedorExcluidoId,
        );
        if ($equipo === []) {
            return false;
        }

        $nuevos = DB::transaction(function () use ($evento, $ciclo, $equipo): array {
            $this->reserva->crear($evento->solicitudId, $ciclo);

            return $this->registro->registrar($evento->solicitudId, $equipo, $ciclo, 1);
        });

        $this->avisos->avisar('nueva_solicitud_abierta', "nueva_solicitud_abierta:{$evento->solicitudId}", [
            'solicitud' => $evento->solicitudId,
            'hectareas' => $evento->hectareas,
            'precio' => $evento->precioHa,
        ], $evento->solicitudId, $nuevos, [$evento->clienteUsuarioId]);

        return true;
    }

    /**
     * Las cuentas con prioridad que hoy pueden tomar la solicitud: elegibles para el aviso, sin trabajo que se lo impida, sin la
     * cuenta en espera y que no sean el propio cliente.
     *
     * @return list<int>
     */
    private function equipoQuePuede(int $solicitudId, SolicitudParaAviso $solicitud, int $clienteUsuarioId, ?int $excluido): array
    {
        return array_values(array_filter(
            $this->destinatarios->ordenados($solicitud, $clienteUsuarioId, $excluido),
            function (int $usuario) use ($solicitudId, $clienteUsuarioId): bool {
                $proveedor = $this->proveedores->proveedorDeLaCuenta($usuario);

                return $proveedor !== null
                    && $proveedor->tienePrioridad()
                    && $this->proveedores->esperaDeLaCuenta($usuario) === null
                    && ! $this->autocontratacion->esPropia($clienteUsuarioId, $proveedor->id)
                    && $this->unTrabajo->cuentaAdmiteSolicitud($usuario, $solicitudId);
            },
        ));
    }

    /**
     * Urgente, vencida, omitida por todos los avisados, o ya ninguno de ellos puede tomarla (y nadie del equipo tiene una oferta
     * vigente en ella).
     *
     * @param  Collection<int, AvisoDeSolicitud>  $avisos
     */
    private function motivoParaLiberar(DatosSolicitudAbierta $solicitud, Carbon $hasta, Collection $avisos, Carbon $ahora): ?MotivoDeLiberacion
    {
        if ($solicitud->urgente) {
            return MotivoDeLiberacion::Urgente;
        }

        if ($ahora->gte($hasta)) {
            return MotivoDeLiberacion::Vencida;
        }

        $sinOmitir = $avisos->filter(fn (AvisoDeSolicitud $aviso): bool => $aviso->resultado !== ResultadoDeAviso::Omitio);
        if ($sinOmitir->isEmpty()) {
            return MotivoDeLiberacion::Omitida;
        }

        $equipo = $this->equipoQuePuede(
            $solicitud->id,
            new SolicitudParaAviso($solicitud->hectareasSolicitadas, $solicitud->departamentoCodigo, $solicitud->tipoAplicacion, $solicitud->ampliaAOtrosDepartamentos),
            $solicitud->clienteUsuarioId,
            null,
        );
        if ($sinOmitir->contains(fn (AvisoDeSolicitud $aviso): bool => in_array((int) $aviso->usuario_id, $equipo, true))) {
            return null;
        }

        $ofertaDelEquipo = Oferta::query()
            ->where('solicitud_id', $solicitud->id)
            ->where('estado', EstadoOferta::Vigente->value)
            ->pluck('proveedor_id')
            ->contains(fn (mixed $id): bool => (bool) $this->proveedores->proveedor((int) $id)?->tienePrioridad());

        return $ofertaDelEquipo ? null : MotivoDeLiberacion::SinEquipo;
    }

    /**
     * Avisa al siguiente anillo: las primeras `tamano_anillo` cuentas elegibles que aún no tienen aviso en este ciclo.
     * Devuelve cuántas cuentas se avisaron.
     *
     * @param  array{hectareas: string, precio: string}  $datos
     * @param  list<int>  $yaAvisados
     */
    private function avisarAnillo(int $solicitudId, SolicitudParaAviso $solicitud, int $clienteUsuarioId, ?int $excluido, array $datos, int $ciclo, int $paso, array $yaAvisados = []): int
    {
        $pendientes = array_values(array_filter(
            $this->destinatarios->ordenados($solicitud, $clienteUsuarioId, $excluido),
            // Tampoco a quien tiene un trabajo en marcha que no le deja tomarla (ADR 0118).
            fn (int $usuario): bool => ! in_array($usuario, $yaAvisados, true) && $this->unTrabajo->cuentaAdmiteSolicitud($usuario, $solicitudId),
        ));

        $usuarios = array_slice($pendientes, 0, $this->tamanoDelAnillo());

        // Un registro por cuenta avisada (ADR 0099, B), antes del aviso para que la app ya lo encuentre al acusarlo.
        $nuevos = $this->registro->registrar($solicitudId, $usuarios, $ciclo, $paso);

        // El anillo 1 avisa aunque no haya nadie elegible: el aviso también sincroniza las otras pantallas del cliente.
        if ($nuevos !== [] || $paso === 1) {
            $clave = $ciclo === 1 && $paso === 1 ? "nueva_solicitud_abierta:{$solicitudId}" : "nueva_solicitud_abierta:{$solicitudId}:{$ciclo}:{$paso}";

            $this->avisos->avisar('nueva_solicitud_abierta', $clave, [
                'solicitud' => $solicitudId,
                'hectareas' => $datos['hectareas'],
                'precio' => $datos['precio'],
            ], $solicitudId, $nuevos, [$clienteUsuarioId]);
        }

        return count($nuevos);
    }

    /** Pasa a «en visto» los avisos pendientes de la solicitud que cumplieron el plazo sin respuesta. Devuelve cuántos. */
    private function marcarEnVisto(int $solicitudId, Carbon $ahora): int
    {
        $plazo = $this->horasEnVisto() * 3600;
        $disponibles = [];
        $marcados = 0;

        $pendientes = AvisoDeSolicitud::query()->where('solicitud_id', $solicitudId)->where('resultado', ResultadoDeAviso::Pendiente->value)->get();

        foreach ($pendientes as $aviso) {
            if ($this->segundosContados($aviso, $ahora) < $plazo) {
                continue;
            }

            // En «Ocupado» o «En trabajo» (propio o de su empresa) el plazo no corre.
            $disponibles[$aviso->proveedor_id] ??= $this->proveedores->usuariosParaAvisoDeNuevasSolicitudes((int) $aviso->proveedor_id);
            if (! in_array((int) $aviso->usuario_id, $disponibles[$aviso->proveedor_id], true)) {
                continue;
            }

            $aviso->resultado = ResultadoDeAviso::EnVisto;
            $aviso->save();
            $marcados++;
        }

        return $marcados;
    }

    /** Segundos del aviso sin responder que cuentan para «en visto»: el tiempo en horario de silencio de la cuenta no cuenta. */
    private function segundosContados(AvisoDeSolicitud $aviso, Carbon $ahora): int
    {
        $total = max(0, $aviso->avisado_en->diffInSeconds($ahora, false));
        $silencio = $this->preferencias->silencio($aviso->usuario_id);

        if (! $silencio['activo'] || $total === 0) {
            return (int) $total;
        }

        $zona = $silencio['zona'];
        $dia = $aviso->avisado_en->copy()->setTimezone($zona)->startOfDay()->subDay();
        $fin = $ahora->copy()->setTimezone($zona);
        $inicio = $aviso->avisado_en->copy()->setTimezone($zona);
        $enSilencio = 0;

        for (; $dia->lte($fin); $dia->addDay()) {
            $desde = Carbon::parse($dia->toDateString().' '.$silencio['desde'], $zona);
            $hasta = Carbon::parse($dia->toDateString().' '.$silencio['hasta'], $zona);
            if ($hasta->lte($desde)) {
                $hasta->addDay();
            }

            $a = $desde->gt($inicio) ? $desde : $inicio;
            $b = $hasta->lt($fin) ? $hasta : $fin;
            if ($b->gt($a)) {
                $enSilencio += $a->diffInSeconds($b);
            }
        }

        return (int) max(0, $total - $enSilencio);
    }

    private function minutos(bool $urgente): int
    {
        $clave = $urgente ? 'oleadas.minutos_urgente' : 'oleadas.minutos_normal';

        return max(1, (int) ($this->configuracion->valor($clave) ?? ($urgente ? 2 : 5)));
    }

    private function horasEnVisto(): int
    {
        return max(1, (int) ($this->configuracion->valor('oleadas.horas_en_visto') ?? 24));
    }

    private function tamanoDelAnillo(): int
    {
        return max(1, (int) ($this->configuracion->valor('oleadas.tamano_anillo') ?? 5));
    }
}
