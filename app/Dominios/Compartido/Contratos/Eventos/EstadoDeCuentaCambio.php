<?php

namespace App\Dominios\Compartido\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * El estado de una cuenta de app cambió de una forma que la app que la tiene abierta debe enterarse al instante (ADR 0066): la aprobaron, la
 * pusieron o sacaron de «en espera» o completó sus documentos. `Notificaciones` lo convierte en el broadcast privado `CuentaActualizada`
 * del canal `usuario.{id}`. DTO de primitivos con el mínimo: la app relee `GET /api/mis-datos` para el detalle.
 */
final readonly class EstadoDeCuentaCambio implements ShouldDispatchAfterCommit
{
    public const string APROBACION = 'aprobacion';

    public const string EN_ESPERA = 'en_espera';

    public const string FUERA_DE_ESPERA = 'fuera_de_espera';

    public const string DOCUMENTOS = 'documentos';

    /** @param  string  $motivo  Una de las constantes de esta clase. */
    public function __construct(
        public int $usuarioId,
        public string $motivo,
        public string $estado,
        public bool $enEspera,
        public bool $documentosCompletos,
    ) {}
}
