<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\SiguientePasoDeVerificacion;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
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

        return [...$datos, ...$this->estadoDeLaCuenta($datos), 'edicion' => $this->edicion($datos, $persona !== null)];
    }

    /**
     * El estado de la cuenta a la vista, sin tener que abrir `aprobacion` ni `verificacion` (ADR 0066): lo que la app necesita al abrir la
     * sesión y al recibir `CuentaActualizada`. Todo lo decide el servidor; la app solo lo muestra. Del proveedor reusa el `siguiente_paso` que
     * ya arma `Proveedores` (incluye sus pasos de dron, ADR 0046 punto 26); del cliente lo calcula acá porque no los tiene.
     *
     * @param  array<string, mixed>  $datos
     * @return array{estado: string|null, documentos_faltantes: list<string>, documentos_por_subir: list<string>, siguiente_paso: string|null, verificada_por_oficina: bool, en_espera: array{desde: string, motivo: string|null}|null, permisos: array{puede_publicar: bool, recibe_solicitudes: bool, ve_solicitudes: bool, puede_ofertar: bool}}
     */
    private function estadoDeLaCuenta(array $datos): array
    {
        /** @var string|null $estadoValor */
        $estadoValor = $datos['aprobacion']['estado'] ?? null;
        /** @var list<string> $porSubir */
        $porSubir = $datos['verificacion']['documentos_por_subir'] ?? [];

        $siguientePaso = match (true) {
            $estadoValor === null => null,
            $datos['proveedor'] !== null => $datos['proveedor']['siguiente_paso'],
            default => SiguientePasoDeVerificacion::de(EstadoAprobacion::from($estadoValor), $porSubir)->value,
        };

        return [
            'estado' => $estadoValor,
            'documentos_faltantes' => $datos['verificacion']['documentos_faltantes'] ?? [],
            'documentos_por_subir' => $porSubir,
            'siguiente_paso' => $siguientePaso,
            'verificada_por_oficina' => ($datos['verificacion']['verificada_por_oficina'] ?? false) === true,
            'en_espera' => $datos['en_espera'] ?? null,
            'permisos' => $datos['permisos'] ?? ['puede_publicar' => false, 'recibe_solicitudes' => false, 've_solicitudes' => false, 'puede_ofertar' => false],
        ];
    }

    /**
     * Qué puede cambiar la cuenta por `PATCH /api/cuenta/mis-datos` y, si no puede, el motivo listo para mostrar. El nombre se
     * edita libre hasta que un administrador aprueba la cuenta (ADR 0093, la misma regla que {@see CuentaAprobada}); después
     * va por una solicitud de cambio. `empresa` (ADR 0096, punto 3) la edita el cliente y el proveedor titular siempre, sin
     * depender de la aprobación: un operador de una empresa no tiene una propia que editar. Registrarse no cuenta como edición.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, array{editable: bool, motivo: string|null, requiere_password?: bool}>
     */
    private function edicion(array $datos, bool $tienePersona): array
    {
        $verificada = ($datos['aprobacion']['estado'] ?? null) === 'aprobado'
            || ($datos['aprobacion']['aprobado_en'] ?? null) !== null;

        $motivoNombre = match (true) {
            ! $tienePersona => __('seguridad.mis_datos.nombre_sin_persona'),
            $verificada => __('seguridad.mis_datos.nombre_verificado'),
            default => null,
        };
        $nombre = ['editable' => $motivoNombre === null, 'motivo' => $motivoNombre];
        $cerrado = static fn (string $clave): array => ['editable' => false, 'motivo' => __("seguridad.mis_datos.{$clave}")];

        $rolProveedor = $datos['proveedor']['rol'] ?? null;
        $motivoEmpresa = match (true) {
            $datos['cliente'] !== null, $rolProveedor === 'titular' => null,
            $rolProveedor === 'operador' => __('seguridad.mis_datos.empresa_operador'),
            default => __('seguridad.mis_datos.no_editable'),
        };

        return [
            'nombres' => $nombre,
            'apellidos' => $nombre,
            // `requiere_password` se conserva en `false` por las apps ya instaladas: las cuentas de app no tienen contraseña (ADR 0082).
            'correo_respaldo' => ['editable' => true, 'motivo' => null, 'requiere_password' => false],
            'empresa' => ['editable' => $motivoEmpresa === null, 'motivo' => $motivoEmpresa],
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
                'documentos_por_subir' => $ficha->documentosPorSubir,
                'verificada_por_oficina' => $ficha->verificadaPorOficina,
            ],
            'requisitos' => $ficha === null ? [] : $ficha->requisitos,
            'drones' => [],
            'aptitud' => null,
            'cliente' => $ficha === null ? null : [
                'tipo' => $ficha->tipo,
                'razon_social' => $ficha->razonSocial,
                'empresa' => $ficha->empresa,
                'documento_fiscal' => $ficha->documentoFiscal,
            ],
            'proveedor' => null,
            'en_espera' => $ficha === null || $ficha->enEsperaDesde === null ? null : ['desde' => $ficha->enEsperaDesde, 'motivo' => $ficha->enEsperaMotivo],
            'permisos' => ['puede_publicar' => $ficha !== null && $ficha->puedePublicar, 'recibe_solicitudes' => false, 've_solicitudes' => false, 'puede_ofertar' => false],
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
                'documentos_por_subir' => $ficha->documentosPorSubir,
                'verificada_por_oficina' => $ficha->verificadaPorOficina,
            ],
            'requisitos' => $ficha === null ? [] : $ficha->requisitos,
            'drones' => $ficha === null ? [] : $ficha->drones,
            'aptitud' => $ficha === null ? null : ['apto' => $ficha->motivosDeNoAptitud === [], 'motivos' => $ficha->motivosDeNoAptitud],
            'cliente' => null,
            'proveedor' => $ficha === null ? null : [
                'rol' => $ficha->rol,
                'tipo' => $ficha->tipo,
                'razon_social' => $ficha->razonSocial,
                'empresa' => $ficha->empresa,
                'documento_fiscal' => $ficha->documentoFiscal,
                'siguiente_paso' => $ficha->siguientePaso,
            ],
            'en_espera' => $ficha === null || $ficha->enEsperaDesde === null ? null : ['desde' => $ficha->enEsperaDesde, 'motivo' => $ficha->enEsperaMotivo],
            // Ver el mapa no exige la aprobación: basta estar aprobada, en revisión o rechazada y sin espera; ofertar sí (ADR 0094). `recibe_solicitudes` sigue siendo el aviso de nuevas.
            'permisos' => [
                'puede_publicar' => false,
                'recibe_solicitudes' => $ficha !== null && $ficha->recibeSolicitudes,
                've_solicitudes' => $ficha !== null && $ficha->enEsperaDesde === null && in_array($ficha->estado, DatosProveedor::ESTADOS_QUE_VEN_EL_MERCADO, true),
                'puede_ofertar' => $ficha !== null && $ficha->recibeSolicitudes,
            ],
        ];
    }
}
