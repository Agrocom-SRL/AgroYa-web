<?php

namespace App\Dominios\Proveedores\Contratos;

/**
 * Lo que una cuenta de proveedor ve de sí misma en «Mis datos»: su propio registro (titular u operador de una empresa) y el
 * proveedor al que pertenece. Nunca datos de otros operadores.
 */
final readonly class DatosPropiosDelProveedor
{
    /**
     * @param  list<string>  $documentosFaltantes  Documentos obligatorios del propio registro sin una foto aprobada y vigente.
     * @param  list<string>  $documentosPorSubir  Lo que todavía falta subir: los `documentosFaltantes` sin una foto en revisión (un rechazado sigue contando).
     * @param  string  $siguientePaso  Mismo vocabulario que `GET /api/proveedores/mi` (incluye los pasos del dron: `registrar_dron`, `subir_fotos_dron`, `esperar_revision_dron`).
     */
    public function __construct(
        public string $rol,
        public string $tipo,
        public string $razonSocial,
        /** Dato de referencia opcional que declaró el titular independiente (ADR 0096, punto 3); `null` si no la declaró o es operador de una empresa. */
        public ?string $empresa,
        public ?string $documentoFiscal,
        public string $estado,
        public ?string $motivoEstado,
        public ?string $aprobadoEn,
        public array $documentosFaltantes,
        public array $documentosPorSubir,
        public string $siguientePaso,
        /** La oficina aprobó al operador sin todos sus documentos y todavía le faltan (ADR 0062); `false` para el titular, que no tiene la marca. */
        public bool $verificadaPorOficina = false,
        /** Desde cuándo un administrador la tiene «en espera» (ADR 0066), en ISO 8601; `null` si no lo está. */
        public ?string $enEsperaDesde = null,
        public ?string $enEsperaMotivo = null,
        /** Si hoy recibe solicitudes nuevas: aprobada, sin espera y sin restricción. La decide el servidor. */
        public bool $recibeSolicitudes = false,
        /** @var list<array{codigo: string, estado: string, motivo_rechazo: string|null}> El estado de cada documento obligatorio (ADR 0103). */
        public array $requisitos = [],
        /** @var list<array{id: int, nombre: string, estado: string, fotos: int, faltan_fotos: bool, principal: bool}> */
        public array $drones = [],
        /** @var list<string> Por qué todavía no puede ofertar; vacío si puede. */
        public array $motivosDeNoAptitud = [],
    ) {}
}
