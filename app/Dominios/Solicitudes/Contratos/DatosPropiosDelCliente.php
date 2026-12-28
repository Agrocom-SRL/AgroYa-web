<?php

namespace App\Dominios\Solicitudes\Contratos;

/** Lo que el cliente ve de su propia ficha en «Mis datos»: nada de otras cuentas ni de imágenes de verificación. */
final readonly class DatosPropiosDelCliente
{
    /**
     * @param  list<string>  $documentosFaltantes  Tipos de la verificación de identidad sin una foto aprobada.
     * @param  list<string>  $documentosPorSubir  Lo que todavía falta subir: los `documentosFaltantes` sin una foto en revisión (un rechazado sigue contando).
     */
    public function __construct(
        public string $tipo,
        public string $razonSocial,
        /** Dato de referencia opcional que la persona declaró (ADR 0096, punto 3); `null` si no la declaró. */
        public ?string $empresa,
        public ?string $documentoFiscal,
        public string $estado,
        public ?string $motivoEstado,
        public ?string $aprobadoEn,
        public array $documentosFaltantes,
        public array $documentosPorSubir,
        public bool $verificadaPorOficina,
        /** Desde cuándo un administrador la tiene «en espera» (ADR 0066), en ISO 8601; `null` si no lo está. */
        public ?string $enEsperaDesde = null,
        public ?string $enEsperaMotivo = null,
        /** Si hoy puede publicar solicitudes nuevas: aprobada, sin espera, sin publicación limitada y sin restricción. La decide el servidor. */
        public bool $puedePublicar = false,
        /** @var list<array{codigo: string, estado: string, motivo_rechazo: string|null}> El estado de cada documento obligatorio (ADR 0103). */
        public array $requisitos = [],
    ) {}
}
