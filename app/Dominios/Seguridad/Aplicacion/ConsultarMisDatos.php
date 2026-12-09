<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Proveedores\Contratos\LecturaDeDatosPropiosDelProveedor;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecPersona;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Solicitudes\Contratos\LecturaDeDatosPropiosDelCliente;

/**
 * «Mis datos»: arma, para la cuenta autenticada, lo que ella misma declaró al registrarse (persona, documento, teléfono, correo
 * de respaldo) junto con el estado de su ficha de cliente o proveedor. El alcance es siempre la cuenta del token: nunca recibe un
 * id ajeno. No entrega selfie ni imágenes de documentos (solo qué falta subir), ni el token.
 *
 * Los datos de la ficha de cada tipo llegan por los contratos de `Solicitudes` y `Proveedores`.
 */
final class ConsultarMisDatos
{
    public function __construct(
        private readonly LecturaDeDatosPropiosDelCliente $clientes,
        private readonly LecturaDeDatosPropiosDelProveedor $proveedores,
    ) {}

    /**
     * @return array<string, mixed>|null `null` si la cuenta no es de cliente ni de proveedor (cuenta de panel).
     */
    public function ejecutar(SecUser $cuenta): ?array
    {
        if ($cuenta->tipo_cuenta === TipoCuenta::Panel) {
            return null;
        }

        $persona = $cuenta->persona_id === null ? null : SecPersona::query()->find($cuenta->persona_id);

        $base = [
            'tipo_cuenta' => $cuenta->tipo_cuenta->value,
            'username' => $cuenta->username,
            'nombre_completo' => $cuenta->name,
            'nombres' => $persona?->nombres,
            'apellidos' => $persona?->apellidos,
            'documento_identidad' => $persona === null ? null : [
                'tipo' => $persona->documento_tipo->value,
                'numero' => $persona->documento_numero,
            ],
            'telefono' => $cuenta->telefono,
            'telefono_verificado' => $cuenta->telefono_verificado_en !== null,
            'correo_respaldo' => $cuenta->email,
            'registrado_en' => $cuenta->created_at?->toIso8601String(),
        ];

        $datos = $cuenta->tipo_cuenta === TipoCuenta::Cliente
            ? [...$base, ...$this->delCliente($cuenta->id)]
            : [...$base, ...$this->delProveedor($cuenta->id)];

        return [...$datos, 'edicion' => $this->edicion($datos, $persona !== null)];
    }

    /**
     * Qué puede cambiar la cuenta por `PATCH /api/cuenta/mis-datos` y, si no puede, el motivo listo para mostrar. El nombre se
     * cierra cuando un administrador aprobó la cuenta (o la oficina verificó la identidad): ya se comprobó contra el documento.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, array{editable: bool, motivo: string|null, requiere_password?: bool}>
     */
    private function edicion(array $datos, bool $tienePersona): array
    {
        $verificada = ($datos['aprobacion']['estado'] ?? null) === 'aprobado'
            || ($datos['aprobacion']['aprobado_en'] ?? null) !== null
            || ($datos['verificacion']['verificada_por_oficina'] ?? false) === true;

        $motivoNombre = match (true) {
            ! $tienePersona => __('seguridad.mis_datos.nombre_sin_persona'),
            $verificada => __('seguridad.mis_datos.nombre_verificado'),
            default => null,
        };
        $nombre = ['editable' => $motivoNombre === null, 'motivo' => $motivoNombre];
        $cerrado = static fn (string $clave): array => ['editable' => false, 'motivo' => __("seguridad.mis_datos.{$clave}")];

        return [
            'nombres' => $nombre,
            'apellidos' => $nombre,
            'correo_respaldo' => ['editable' => true, 'motivo' => null, 'requiere_password' => true],
            'documento_identidad' => $cerrado('documento'),
            'username' => $cerrado('username'),
            'telefono' => $cerrado('telefono'),
        ];
    }

    /** @return array<string, mixed> */
    private function delCliente(int $usuarioId): array
    {
        $ficha = $this->clientes->de($usuarioId);

        return [
            'aprobacion' => $ficha === null ? null : [
                'estado' => $ficha->estado,
                'motivo' => $ficha->motivoEstado,
                'aprobado_en' => $ficha->aprobadoEn,
            ],
            'verificacion' => $ficha === null ? null : [
                'documentos_faltantes' => $ficha->documentosFaltantes,
                'verificada_por_oficina' => $ficha->verificadaPorOficina,
            ],
            'cliente' => $ficha === null ? null : [
                'tipo' => $ficha->tipo,
                'razon_social' => $ficha->razonSocial,
                'documento_fiscal' => $ficha->documentoFiscal,
            ],
            'proveedor' => null,
        ];
    }

    /** @return array<string, mixed> */
    private function delProveedor(int $usuarioId): array
    {
        $ficha = $this->proveedores->de($usuarioId);

        return [
            'aprobacion' => $ficha === null ? null : [
                'estado' => $ficha->estado,
                'motivo' => $ficha->motivoEstado,
                'aprobado_en' => $ficha->aprobadoEn,
            ],
            'verificacion' => $ficha === null ? null : [
                'documentos_faltantes' => $ficha->documentosFaltantes,
                'verificada_por_oficina' => null,
            ],
            'cliente' => null,
            'proveedor' => $ficha === null ? null : [
                'rol' => $ficha->rol,
                'tipo' => $ficha->tipo,
                'razon_social' => $ficha->razonSocial,
                'documento_fiscal' => $ficha->documentoFiscal,
            ],
        ];
    }
}
