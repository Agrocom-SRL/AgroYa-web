<?php

namespace App\Dominios\Negociacion\Infraestructura\Oyentes;

use App\Dominios\Negociacion\Aplicacion\Avisador;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Solicitudes\Contratos\Eventos\AvancesDelTrabajoCambiaron;

/**
 * Cuando el operador sube o quita una foto del avance (ADR 0104) refresca la pantalla de las dos partes; al cliente le
 * avisa solo la primera foto de cada tanda, que ya decidió Solicitudes.
 */
final class AvisarAvanceDelTrabajo
{
    private const string TIPO = 'avance_registrado';

    public function __construct(
        private readonly Avisador $avisos,
        private readonly LecturaProveedores $proveedores,
    ) {}

    public function handle(AvancesDelTrabajoCambiaron $evento): void
    {
        $this->avisos->avisar(
            self::TIPO,
            self::TIPO.":{$evento->avanceId}",
            ['solicitud' => $evento->solicitudId],
            $evento->solicitudId,
            $evento->avisar ? [$evento->clienteUsuarioId] : [],
            [$evento->clienteUsuarioId, ...$this->proveedores->usuariosDeAviso($evento->proveedorId)],
        );
    }
}
