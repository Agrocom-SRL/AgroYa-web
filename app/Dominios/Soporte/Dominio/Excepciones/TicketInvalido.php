<?php

namespace App\Dominios\Soporte\Dominio\Excepciones;

use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use RuntimeException;

/**
 * Una operación de ticket que las reglas no permiten. `esAjeno`: el registro no es de
 * quien pregunta y la API responde 404 (invariante 5 de CLAUDE.md). `esConflicto`: el
 * estado del ticket no admite el paso y la API responde 409. `esLimite`: demasiados
 * tickets abiertos y la API responde 429.
 */
final class TicketInvalido extends RuntimeException
{
    private function __construct(
        string $mensaje,
        public readonly bool $esAjeno = false,
        public readonly bool $esConflicto = false,
        public readonly ?string $campo = null,
        public readonly bool $esLimite = false,
    ) {
        parent::__construct($mensaje);
    }

    public static function ticketAjeno(): self
    {
        return new self(Texto::de('soporte.errores.ticket_ajeno'), true);
    }

    public static function adjuntoAjeno(): self
    {
        return new self(Texto::de('soporte.errores.adjunto_ajeno'), true);
    }

    public static function servicioAjeno(): self
    {
        return new self(Texto::de('soporte.errores.servicio_ajeno'), true);
    }

    public static function sinCuentaDeApp(): self
    {
        return new self(Texto::de('soporte.errores.sin_cuenta_de_app'), true);
    }

    public static function appIncorrecta(string $app): self
    {
        return new self(Texto::de('soporte.errores.app_incorrecta', ['app' => $app]), false, false, 'app');
    }

    public static function categoriaInvalida(): self
    {
        return new self(Texto::de('soporte.errores.categoria_invalida'), false, false, 'categoria');
    }

    /** `reclamo` ya no es categoría de ticket: el reclamo sobre un trabajo se abre desde el trabajo. */
    public static function categoriaReclamo(): self
    {
        return new self(Texto::de('soporte.errores.categoria_reclamo'), false, false, 'categoria');
    }

    public static function textoRequerido(string $campo): self
    {
        return new self(Texto::de('soporte.errores.texto_requerido'), false, false, $campo);
    }

    public static function limiteDeAbiertos(int $maximo): self
    {
        return new self(Texto::de('soporte.errores.limite_de_abiertos', ['maximo' => $maximo]), false, false, null, true);
    }

    public static function noAdmiteMensajes(): self
    {
        return new self(Texto::de('soporte.errores.no_admite_mensajes'), false, true);
    }

    public static function yaCerrado(): self
    {
        return new self(Texto::de('soporte.errores.ya_cerrado'), false, true);
    }

    public static function noEstaCerrado(): self
    {
        return new self(Texto::de('soporte.errores.no_esta_cerrado'), false, true);
    }

    public static function reaperturaVencida(int $dias): self
    {
        return new self(Texto::de('soporte.errores.reapertura_vencida', ['dias' => $dias]), false, false, 'ticket');
    }

    public static function limiteDeAdjuntos(int $maximo): self
    {
        return new self(Texto::de('soporte.errores.limite_de_adjuntos', ['maximo' => $maximo]), false, false, 'adjuntos');
    }

    public static function adjuntoMuyGrande(int $maximoKb): self
    {
        return new self(Texto::de('soporte.errores.adjunto_muy_grande', ['maximo' => $maximoKb]), false, false, 'adjuntos');
    }

    /** El servidor no puede leer la captura para quitarle los metadatos: no se guarda (ADR 0107). */
    public static function capturaIlegible(): self
    {
        return new self(Texto::de('ui.archivo.foto_ilegible'), false, false, 'adjuntos');
    }

    public static function transicionNoPermitida(string $desde, string $hacia): self
    {
        return new self(Texto::de('soporte.errores.transicion_no_permitida', [
            'desde' => Texto::de('soporte.estado.'.$desde),
            'hacia' => Texto::de('soporte.estado.'.$hacia),
        ]), false, true);
    }
}
