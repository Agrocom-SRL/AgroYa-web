<?php

namespace App\Dominios\Notificaciones\Aplicacion;

use App\Dominios\Compartido\Contratos\LecturaConfiguracion;
use App\Dominios\Notificaciones\Contratos\LecturaDestinatariosDeAvisosPorCorreo;
use App\Dominios\Notificaciones\Dominio\RolDestinatario;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Seguridad\Contratos\LecturaUsuariosPorRol;

/** A quién van los correos de avisos: los configurados en el panel; sin ellos, los administradores activos con correo. */
final class DestinatariosDeAvisos implements LecturaDestinatariosDeAvisosPorCorreo
{
    public function __construct(
        private readonly LecturaConfiguracion $configuracion,
        private readonly LecturaUsuariosPorRol $usuariosPorRol,
        private readonly LecturaCuentas $cuentas,
    ) {}

    /** @return list<string> */
    public function lista(): array
    {
        $configurados = preg_split('/[\s,;]+/', (string) $this->configuracion->valor('correo.avisos_destinatarios'), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($configurados !== []) {
            return array_values(array_unique($configurados));
        }

        $correos = [];

        foreach ($this->cuentas->porIds($this->usuariosPorRol->idsConRol(RolDestinatario::Administrador->value)) as $cuenta) {
            if ($cuenta->activa && filter_var((string) $cuenta->email, FILTER_VALIDATE_EMAIL) !== false) {
                $correos[] = (string) $cuenta->email;
            }
        }

        return array_values(array_unique($correos));
    }

    public function alguienLosRecibe(): bool
    {
        return $this->configuracion->valor('correo.avisos_activos') === '0' || $this->lista() !== [];
    }
}
