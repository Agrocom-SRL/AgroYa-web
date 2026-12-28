<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Compartido\Aplicacion\Medios\GuardarFotoSinMetadatos;
use App\Dominios\Compartido\Aplicacion\Medios\LimiteDeMedios;
use App\Dominios\Compartido\Dominio\MontoDelServicio;
use App\Dominios\Compartido\Dominio\VarianteDeMedio;
use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use App\Dominios\Negociacion\Contratos\Eventos\MensajeDelChatCreado;
use App\Dominios\Negociacion\Dominio\EstadoDeReporte;
use App\Dominios\Negociacion\Dominio\Excepciones\NegociacionInvalida;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Mensaje;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Reporte;
use App\Dominios\Solicitudes\Contratos\DatosSolicitudNegociable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Ramsey\Uuid\Uuid;

/**
 * Chat sencillo entre el cliente y el proveedor adjudicado (`negociacion-contrato.md` §5): mensajes
 * de texto, fotos (con las reglas de las evidencias: peso máximo y disco privado) y eventos de
 * sistema que el servidor escribe al cambiar la solicitud.
 * Desde `adjudicada`; se escribe hasta que el trabajo termina (`finalizada`, ADR 0102) o mientras
 * haya un reclamo abierto, y después queda de solo lectura. La consulta es incremental por cursor (el id del último mensaje recibido): el
 * cliente sondea cada pocos segundos con el chat abierto; un canal en tiempo real
 * podría reemplazar el sondeo sin cambiar los recursos.
 */
final class Mensajeria
{
    public const int LIMITE_TEXTO = 1000;

    /** Límite del pie de una foto. */
    public const int LIMITE_PIE = 280;

    /** Hecho de la negociación (tipo de `AvisoDeNegociacion`) => evento de sistema del chat. */
    public const array EVENTOS_DE_SISTEMA = [
        'solicitud_adjudicada' => 'solicitud_adjudicada',
        'solicitud_finalizada' => 'servicio_finalizado',
    ];

    private const string ESPACIO_UUID_EVENTOS = '6f1b8c9e-3d2a-4b7e-9a51-0c4d7e2f8a13';

    public function __construct(
        private readonly Participantes $participantes,
        private readonly ParametrosDeNegociacion $parametros,
        private readonly Avisador $avisos,
        private readonly AlmacenDeMedios $almacen,
        private readonly LimiteDeMedios $limites,
        private readonly GuardarFotoSinMetadatos $guardar,
        private readonly Bloqueos $bloqueos,
    ) {}

    /**
     * @return array{0: Mensaje, 1: bool} el mensaje y si se creó ahora (`false` = reintento del mismo uuid).
     *
     * @throws NegociacionInvalida
     */
    public function enviar(int $usuarioId, int $solicitudId, string $uuidCliente, string $texto): array
    {
        [$solicitud, $lado] = $this->participantes->lado($usuarioId, $solicitudId);

        $existente = Mensaje::query()->where('uuid_cliente', $uuidCliente)->first();
        if ($existente !== null) {
            if ($existente->solicitud_id !== $solicitudId || $existente->autor_usuario_id !== $usuarioId) {
                throw NegociacionInvalida::dato('uuid_en_uso', 'uuid_cliente');
            }

            return [$existente, false];
        }

        $this->exigirAbierto($solicitud);

        $texto = trim($texto);
        if ($texto === '' || mb_strlen($texto) > self::LIMITE_TEXTO) {
            throw NegociacionInvalida::dato('mensaje_invalido', 'texto', ['maximo' => self::LIMITE_TEXTO]);
        }

        try {
            $mensaje = Mensaje::query()->create([
                'uuid_cliente' => $uuidCliente,
                'solicitud_id' => $solicitudId,
                'autor_usuario_id' => $usuarioId,
                'autor_rol' => $lado,
                'tipo' => 'texto',
                'texto' => $texto,
            ]);
        } catch (UniqueConstraintViolationException) {
            return [Mensaje::query()->where('uuid_cliente', $uuidCliente)->firstOrFail(), false];
        }

        $destinatarios = $lado === Participantes::CLIENTE ? $this->participantes->cuentasDelProveedor($solicitud) : [$solicitud->clienteUsuarioId];
        $this->avisos->avisar('mensaje_nuevo', "mensaje_nuevo:{$mensaje->id}", ['solicitud' => $solicitudId], $solicitudId, array_values(array_diff($destinatarios, [$usuarioId])), [$usuarioId]);
        $this->difundir($solicitud->proveedorId, $mensaje);

        return [$mensaje, true];
    }

    /**
     * Envía una foto al chat. Pesa menos de `medios.peso_maximo_kb`
     * (la app la comprime antes) y se guarda en el disco privado, sin los metadatos de la cámara (ADR 0107). Idempotente por `uuid_cliente`.
     *
     * @return array{0: Mensaje, 1: bool} el mensaje y si se creó ahora.
     *
     * @throws NegociacionInvalida
     */
    public function enviarFoto(int $usuarioId, int $solicitudId, string $uuidCliente, UploadedFile $archivo, ?string $pie): array
    {
        [$solicitud, $lado] = $this->participantes->lado($usuarioId, $solicitudId);

        $existente = Mensaje::query()->where('uuid_cliente', $uuidCliente)->first();
        if ($existente !== null) {
            if ($existente->solicitud_id !== $solicitudId || $existente->autor_usuario_id !== $usuarioId) {
                throw NegociacionInvalida::dato('uuid_en_uso', 'uuid_cliente');
            }

            return [$existente, false];
        }

        $this->exigirAbierto($solicitud);

        $pie = trim((string) $pie);
        if (mb_strlen($pie) > self::LIMITE_PIE) {
            throw NegociacionInvalida::dato('mensaje_invalido', 'texto', ['maximo' => self::LIMITE_PIE]);
        }

        if ($archivo->getSize() > $this->parametros->fotoMaxKb() * 1024) {
            throw NegociacionInvalida::dato('evidencia_muy_grande', 'archivo', ['maximo' => $this->parametros->fotoMaxKb()]);
        }

        if ($this->limites->excede('servicio_chat', Mensaje::query()->where('solicitud_id', $solicitudId)->where('tipo', 'foto')->count())) {
            throw NegociacionInvalida::dato('limite_fotos_del_chat', 'archivo', ['maximo' => $this->limites->porEntidad('servicio_chat')]);
        }

        $foto = $this->guardar->ejecutar($archivo, "servicios/{$solicitudId}/chat", $uuidCliente) ?? throw NegociacionInvalida::dato('foto_ilegible', 'archivo');

        try {
            $mensaje = Mensaje::query()->create([
                'uuid_cliente' => $uuidCliente,
                'solicitud_id' => $solicitudId,
                'autor_usuario_id' => $usuarioId,
                'autor_rol' => $lado,
                'tipo' => 'foto',
                'texto' => $pie,
                'archivo' => $foto->ruta,
                'hash' => $foto->hash,
                'bytes' => $foto->bytes,
            ]);
        } catch (UniqueConstraintViolationException) {
            return [Mensaje::query()->where('uuid_cliente', $uuidCliente)->firstOrFail(), false];
        }

        $destinatarios = $lado === Participantes::CLIENTE ? $this->participantes->cuentasDelProveedor($solicitud) : [$solicitud->clienteUsuarioId];
        $this->avisos->avisar('mensaje_nuevo', "mensaje_nuevo:{$mensaje->id}", ['solicitud' => $solicitudId], $solicitudId, array_values(array_diff($destinatarios, [$usuarioId])), [$usuarioId]);
        $this->difundir($solicitud->proveedorId, $mensaje);

        return [$mensaje, true];
    }

    /** Avisa al socket del mensaje nuevo, solo a su conversación; `propio` va en falso porque el canal lo ven las dos partes. */
    private function difundir(?int $proveedorId, Mensaje $mensaje): void
    {
        if ($proveedorId !== null) {
            event(new MensajeDelChatCreado($mensaje->solicitud_id, $proveedorId, Presentacion::mensaje($mensaje, 0)));
        }
    }

    /**
     * La ruta de la foto de un mensaje, para las dos partes del servicio.
     *
     * @return array{0: Mensaje, 1: string}
     *
     * @throws NegociacionInvalida `evidencia_ajena` (404)
     */
    public function archivoDeFoto(int $usuarioId, int $mensajeId, VarianteDeMedio $variante = VarianteDeMedio::Original): array
    {
        $mensaje = Mensaje::query()->where('tipo', 'foto')->whereNull('oculto_en')->find($mensajeId) ?? throw NegociacionInvalida::ajeno('evidencia_ajena');
        $this->participantes->lado($usuarioId, $mensaje->solicitud_id);

        $ruta = $this->almacen->rutaAbsoluta($mensaje->archivo, $variante);

        if ($ruta === null) {
            throw NegociacionInvalida::ajeno('evidencia_ajena');
        }

        return [$mensaje, $ruta];
    }

    /**
     * Escribe un mensaje de sistema («El operador inició el servicio») cuando la negociación avisa de un
     * hecho de la solicitud. Sin autor ni aviso propio (el hecho ya avisó); se escribe aunque el chat
     * esté en solo lectura. Idempotente por la clave del hecho: repetirlo no duplica la línea.
     *
     * @param  array<string, string|int>  $parametros
     */
    public function registrarEvento(int $solicitudId, string $evento, string $claveEvento, array $parametros = []): ?Mensaje
    {
        $uuid = Uuid::uuid5(self::ESPACIO_UUID_EVENTOS, $claveEvento)->toString();

        if (Mensaje::query()->where('uuid_cliente', $uuid)->exists()) {
            return null;
        }

        if (isset($parametros['monto'])) {
            $parametros['monto'] = MontoDelServicio::conFormato((string) $parametros['monto']);
        }

        // La línea nombra a quien finalizó: el operador, un administrador (ADR 0104) o el cliente desde una app 1.0.2 (ADR 0102).
        $clave = $evento === 'servicio_finalizado' && in_array($parametros['finalizada_por'] ?? null, ['cliente', 'administrador'], true)
            ? "servicio_finalizado_por_{$parametros['finalizada_por']}"
            : $evento;

        try {
            $mensaje = Mensaje::query()->create([
                'uuid_cliente' => $uuid,
                'solicitud_id' => $solicitudId,
                'autor_usuario_id' => null,
                'autor_rol' => 'sistema',
                'tipo' => 'sistema',
                'evento' => $evento,
                'texto' => Texto::de("negociacion.chat_sistema.{$clave}", $parametros),
            ]);

            $this->difundir($this->participantes->proveedorAdjudicado($solicitudId), $mensaje);

            return $mensaje;
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    /**
     * Los mensajes posteriores al cursor, en orden de creación. Con `$antes` (el id de un mensaje, o 0 para
     * partir del final) trae en cambio los `$limite` mensajes inmediatamente más viejos que él, con el mismo
     * orden y la misma forma (de más viejo a más nuevo); `cursor_antes` es el id desde el que se pide la página
     * anterior, o nulo si ya no hay mensajes más viejos.
     *
     * @return array{mensajes: list<Mensaje>, cursor: int|null, solo_lectura: bool, estado: array<string, mixed>, reportados: list<int>, cursor_antes?: int|null}
     *
     * @throws NegociacionInvalida
     */
    public function listar(int $usuarioId, int $solicitudId, ?int $despues, int $limite, ?int $antes = null): array
    {
        [$solicitud, $lado] = $this->participantes->lado($usuarioId, $solicitudId);
        $limite = max(1, min($limite, 100));

        if ($antes !== null) {
            $viejos = Mensaje::query()
                ->where('solicitud_id', $solicitudId)
                ->when($antes > 0, fn ($q) => $q->where('id', '<', $antes))
                ->orderByDesc('id')
                ->limit($limite + 1)
                ->get();

            $hayMasViejos = $viejos->count() > $limite;
            $mensajes = $viejos->take($limite)->reverse()->values();

            return [
                'mensajes' => $mensajes->all(),
                'cursor' => $mensajes->isEmpty() ? null : $mensajes->last()->id,
                'solo_lectura' => $this->soloLectura($solicitud),
                'estado' => $this->estadoDelChat($usuarioId, $solicitud, $lado),
                'reportados' => $this->reportadosPor($usuarioId, $mensajes->all()),
                'cursor_antes' => $hayMasViejos ? $mensajes->first()->id : null,
            ];
        }

        $mensajes = Mensaje::query()
            ->where('solicitud_id', $solicitudId)
            ->when($despues !== null, fn ($q) => $q->where('id', '>', $despues))
            ->orderBy('id')
            ->limit($limite)
            ->get();

        return [
            'mensajes' => $mensajes->all(),
            'cursor' => $mensajes->isEmpty() ? $despues : $mensajes->last()->id,
            'solo_lectura' => $this->soloLectura($solicitud),
            'estado' => $this->estadoDelChat($usuarioId, $solicitud, $lado),
            'reportados' => $this->reportadosPor($usuarioId, $mensajes->all()),
        ];
    }

    /**
     * Lo que la app necesita para pintar el chat sin replicar reglas (ADR 0047, punto 18): si está cerrado por un bloqueo (sin
     * decir a la otra parte quién lo cerró), si ESTA cuenta lo hizo y puede deshacerlo, y si puede bloquear y reportar.
     *
     * @return array{cerrado_por_bloqueo: bool, bloqueaste: bool, bloqueo_id: int|null, puede_bloquear: bool, puede_reportar: bool}
     */
    public function estadoDelChat(int $usuarioId, DatosSolicitudNegociable $solicitud, string $lado): array
    {
        $bloqueo = $this->bloqueos->vigenteEntre($solicitud->clienteUsuarioId, $solicitud->proveedorId);
        $propio = $bloqueo !== null && $bloqueo->bloqueador_usuario_id === $usuarioId;

        return [
            'cerrado_por_bloqueo' => $bloqueo !== null,
            'bloqueaste' => $propio,
            'bloqueo_id' => $propio ? $bloqueo->id : null,
            'puede_bloquear' => $bloqueo === null && $solicitud->proveedorId !== null,
            'puede_reportar' => true,
        ];
    }

    /**
     * De estos mensajes, los que esta cuenta ya reportó y siguen abiertos.
     *
     * @param  list<Mensaje>  $mensajes
     * @return list<int>
     */
    private function reportadosPor(int $usuarioId, array $mensajes): array
    {
        if ($mensajes === []) {
            return [];
        }

        return Reporte::query()->where('reportante_usuario_id', $usuarioId)->where('estado', EstadoDeReporte::Abierto->value)
            ->whereIn('mensaje_id', array_map(static fn (Mensaje $m): int => $m->id, $mensajes))
            ->pluck('mensaje_id')->map(static fn (mixed $id): int => (int) $id)->all();
    }

    /** Marca como leídos los mensajes de la contraparte hasta el cursor. */
    public function marcarLeidos(int $usuarioId, int $solicitudId, int $hasta): int
    {
        $this->participantes->lado($usuarioId, $solicitudId);

        return Mensaje::query()
            ->where('solicitud_id', $solicitudId)
            ->where('id', '<=', $hasta)
            ->where('tipo', '!=', 'sistema')
            ->where('autor_usuario_id', '!=', $usuarioId)
            ->whereNull('leido_en')
            ->update(['leido_en' => Carbon::now()]);
    }

    /** @throws NegociacionInvalida `chat_cerrado` (409) */
    private function exigirAbierto(DatosSolicitudNegociable $solicitud): void
    {
        if ($this->soloLectura($solicitud)) {
            throw NegociacionInvalida::conflicto('chat_cerrado');
        }
    }

    private function soloLectura(DatosSolicitudNegociable $solicitud): bool
    {
        // Un bloqueo vigente entre las partes cierra el chat para las dos (ADR 0047, punto 18).
        if ($this->bloqueos->hayEntre($solicitud->clienteUsuarioId, $solicitud->proveedorId)) {
            return true;
        }

        return match ($solicitud->estado) {
            'adjudicada', 'en_ejecucion', 'en_reclamo' => false,
            default => true,
        };
    }
}
