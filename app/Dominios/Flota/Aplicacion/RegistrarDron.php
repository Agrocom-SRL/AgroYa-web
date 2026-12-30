<?php

namespace App\Dominios\Flota\Aplicacion;

use App\Dominios\Flota\Aplicacion\MaquinaEstados\MaquinaEstadosDron;
use App\Dominios\Flota\Contratos\Eventos\DronEnviadoARevision;
use App\Dominios\Flota\Dominio\Excepciones\OperacionDeFlotaInvalida;
use App\Dominios\Flota\Dominio\OrigenDron;
use App\Dominios\Flota\Infraestructura\Eloquent\Dron;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;

/**
 * El titular de un proveedor registra un dron suyo: queda `pendiente` hasta que
 * un administrador lo aprueba con sus documentos (ADR 0029, punto 2). El dueño
 * y el operador son el proveedor de quien registra; cambiar el operador (poner
 * el dron a trabajar con otro proveedor) es una decisión que hoy toma un
 * administrador. El origen sale del proveedor: `flota_agrocom` para Agrocom,
 * `externo` para el resto — `vendido_por_agrocom` no se pide por la API.
 *
 * Si el proveedor es `independiente`, el sistema garantiza su equipo
 * automático (él mismo con este dron) al registrarlo — ADR 0101: para él no
 * hay nada que armar a mano.
 */
final class RegistrarDron
{
    public function __construct(
        private readonly LecturaProveedores $proveedores,
        private readonly MaquinaEstadosDron $estados,
        private readonly GarantizaEquipoDeIndependiente $garantizaEquipo,
    ) {}

    /**
     * @param  array{marca: string, modelo: string, capacidad_tanque_l: string}  $datos
     *
     * @throws OperacionDeFlotaInvalida si la cuenta no es titular de un proveedor o el proveedor no admite altas.
     */
    public function ejecutar(int $actorUsuarioId, array $datos): Dron
    {
        $proveedor = $this->proveedores->proveedorDelTitular($actorUsuarioId) ?? throw OperacionDeFlotaInvalida::sinProveedor();

        $dron = $this->registrarEn($proveedor, $actorUsuarioId, $datos);

        event(new DronEnviadoARevision($dron->id, $actorUsuarioId));

        return $dron;
    }

    /**
     * El alta que carga la oficina desde el panel: el mismo registro, sobre un proveedor
     * elegido por su id y con quien lo carga como autor.
     *
     * @param  array{marca: string, modelo: string, capacidad_tanque_l: string}  $datos
     *
     * @throws OperacionDeFlotaInvalida si el proveedor no existe o no admite altas.
     */
    public function ejecutarParaProveedor(int $proveedorId, int $registradoPor, array $datos): Dron
    {
        $proveedor = $this->proveedores->proveedor($proveedorId) ?? throw OperacionDeFlotaInvalida::sinProveedor();

        return $this->registrarEn($proveedor, $registradoPor, $datos);
    }

    /** @param  array{marca: string, modelo: string, capacidad_tanque_l: string}  $datos */
    private function registrarEn(DatosProveedor $proveedor, int $actorUsuarioId, array $datos): Dron
    {
        if (! $proveedor->admiteAltas()) {
            throw OperacionDeFlotaInvalida::proveedorNoAdmiteAltas();
        }

        $dron = $this->estados->registrar([
            'dueno_proveedor_id' => $proveedor->id,
            'operador_proveedor_id' => $proveedor->id,
            'marca' => $datos['marca'],
            'modelo' => $datos['modelo'],
            'capacidad_tanque_l' => $datos['capacidad_tanque_l'],
            'ciclos_bateria' => 0,
            'origen' => $proveedor->tipo === 'propio' ? OrigenDron::FlotaAgrocom : OrigenDron::Externo,
            'created_by' => $actorUsuarioId,
            'updated_by' => $actorUsuarioId,
        ]);

        $this->garantizaEquipo->ejecutar($proveedor, $dron->id, $actorUsuarioId);

        return $dron;
    }
}
