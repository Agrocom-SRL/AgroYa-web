<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Proveedores\Aplicacion\MaquinaEstados\MaquinaEstadosAprobacion;
use App\Dominios\Proveedores\Dominio\Excepciones\RegistroInvalido;
use App\Dominios\Proveedores\Dominio\TipoProveedor;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Seguridad\Contratos\CuentaDuplicada;
use App\Dominios\Seguridad\Contratos\CuentaYaRegistrada;
use App\Dominios\Seguridad\Contratos\DatosDePersona;
use App\Dominios\Seguridad\Contratos\RegistroCuentas;
use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use Illuminate\Support\Facades\DB;

/**
 * El titular de un proveedor `tercero` registra a un operador suyo: crea la cuenta
 * (rol `operador`) y el operador `pendiente`, que un administrador aprueba (ADR
 * 0032). El proveedor `independiente` es su propio operador y no suma otros: si
 * crece, se registra como `tercero`. La cuenta nace sin usuario ni contraseña: el operador entra a su app con el
 * celular y el código de un solo uso (`POST /api/sesion/por-celular`, ADR 0086).
 */
final class RegistrarOperador
{
    public function __construct(
        private readonly AlcanceDelSolicitante $alcance,
        private readonly RegistroCuentas $cuentas,
        private readonly MaquinaEstadosAprobacion $estados,
    ) {}

    /**
     * @param  array{nombre: string, email?: ?string, telefono: string, licencia_numero: string, licencia_vence: string, categoria_habilitacion: string, documento_tipo?: ?string, documento_numero?: ?string, nombres?: ?string, apellidos?: ?string}  $datos
     *
     * @throws RegistroInvalido si la cuenta no es titular de un proveedor, el proveedor no admite altas o es independiente.
     * @throws CuentaDuplicada si el `email` ya existe.
     * @throws CuentaYaRegistrada si el teléfono o el documento ya tienen una cuenta de proveedor.
     */
    public function ejecutar(int $actorUsuarioId, array $datos): Operador
    {
        $proveedor = $this->alcance->proveedorDelTitular($actorUsuarioId) ?? throw RegistroInvalido::sinProveedor();

        return $this->registrarEn($proveedor, $actorUsuarioId, $datos);
    }

    /**
     * El alta que carga la oficina desde el panel: el mismo registro, sobre un proveedor
     * elegido por su id y con quien lo carga como autor.
     *
     * @param  array{nombre: string, email?: ?string, telefono: string, licencia_numero: string, licencia_vence: string, categoria_habilitacion: string, documento_tipo?: ?string, documento_numero?: ?string, nombres?: ?string, apellidos?: ?string}  $datos
     *
     * @throws RegistroInvalido si el proveedor no existe, no admite altas o es independiente.
     * @throws CuentaDuplicada si el `email` ya existe.
     * @throws CuentaYaRegistrada si el teléfono o el documento ya tienen una cuenta de proveedor.
     */
    public function ejecutarParaProveedor(int $proveedorId, int $registradoPor, array $datos): Operador
    {
        $proveedor = Proveedor::query()->find($proveedorId) ?? throw RegistroInvalido::sinProveedor();

        return $this->registrarEn($proveedor, $registradoPor, $datos);
    }

    /** @param  array{nombre: string, email?: ?string, telefono: string, licencia_numero: string, licencia_vence: string, categoria_habilitacion: string, documento_tipo?: ?string, documento_numero?: ?string, nombres?: ?string, apellidos?: ?string}  $datos */
    private function registrarEn(Proveedor $proveedor, int $actorUsuarioId, array $datos): Operador
    {
        if ($proveedor->tipo === TipoProveedor::Independiente) {
            throw RegistroInvalido::tipoDeProveedorSinPersonal();
        }

        if (! in_array($proveedor->estado, [EstadoAprobacion::Pendiente, EstadoAprobacion::Aprobado], true)) {
            throw RegistroInvalido::proveedorNoAprobado();
        }

        return DB::transaction(function () use ($proveedor, $datos, $actorUsuarioId): Operador {
            // Sin usuario ni contraseña: el operador entra con el celular y el código de un solo uso (ADR 0086, enmienda
            // del 2026-12-16). La persona (documento) sigue opcional (ADR 0046).
            $telefono = ReglasDeContacto::telefono($datos['telefono']) ?? throw new \InvalidArgumentException('El operador necesita un teléfono válido.');
            $persona = ! empty($datos['documento_numero']) && ! empty($datos['nombres']) && ! empty($datos['apellidos'])
                ? new DatosDePersona($datos['documento_tipo'] ?? 'ci', $datos['documento_numero'], $datos['nombres'], $datos['apellidos'])
                : null;

            $usuarioId = $this->cuentas->crear($datos['nombre'], null, $datos['email'] ?? null, null, TipoCuenta::Proveedor, ['operador'], $telefono, $persona);

            return $this->estados->registrarOperador([
                'proveedor_id' => $proveedor->id,
                'usuario_id' => $usuarioId,
                'licencia_numero' => $datos['licencia_numero'],
                'licencia_vence' => $datos['licencia_vence'],
                'categoria_habilitacion' => $datos['categoria_habilitacion'],
                'created_by' => $actorUsuarioId,
                'updated_by' => $actorUsuarioId,
            ]);
        });
    }
}
