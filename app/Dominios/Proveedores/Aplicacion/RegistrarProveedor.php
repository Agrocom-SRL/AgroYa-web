<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Compartido\Infraestructura\Eloquent\IndiceUnico;
use App\Dominios\Proveedores\Aplicacion\MaquinaEstados\MaquinaEstadosAprobacion;
use App\Dominios\Proveedores\Contratos\Eventos\ProveedorRegistrado;
use App\Dominios\Proveedores\Dominio\Excepciones\RegistroDuplicado;
use App\Dominios\Proveedores\Dominio\TipoProveedor;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Seguridad\Contratos\AceptacionesLegales;
use App\Dominios\Seguridad\Contratos\ConstanciaDeRegistro;
use App\Dominios\Seguridad\Contratos\CuentaDuplicada;
use App\Dominios\Seguridad\Contratos\CuentaYaRegistrada;
use App\Dominios\Seguridad\Contratos\DatosDePersona;
use App\Dominios\Seguridad\Contratos\RegistroCuentas;
use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Contratos\TokenDeVerificacionInvalido;
use App\Dominios\Seguridad\Contratos\VerificacionPreviaDeTelefono;
use App\Dominios\Seguridad\Contratos\VersionLegalDesactualizada;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Registro público de un proveedor independiente o tercero (ADR 0032, punto 1):
 * crea la cuenta (rol `proveedor`, más `operador` si es independiente), el
 * proveedor `pendiente` y, para el independiente, su propio operador `pendiente`.
 * Nada queda aprobado: solo un administrador aprueba. Todo en una transacción:
 * si algo falla no queda una cuenta huérfana.
 *
 * Nunca registra el tipo `propio`: Agrocom se siembra, no se auto-registra. El panel
 * lo reutiliza para el alta en la oficina (`registrado_por` es quien lo carga y no
 * podrá aprobarlo). El autorregistro desde la app trae además su
 * {@see ConstanciaDeRegistro}: las versiones legales aceptadas, que deben ser las
 * vigentes, y la declaración de mayoría de edad (ADR 0046, punto 31).
 */
final class RegistrarProveedor
{
    public function __construct(
        private readonly RegistroCuentas $cuentas,
        private readonly MaquinaEstadosAprobacion $estados,
        private readonly AceptacionesLegales $aceptaciones,
        private readonly VerificacionPreviaDeTelefono $verificacionDeTelefono,
    ) {}

    /**
     * Sin `username` ni `password` (alta desde el panel, ADR 0086, enmienda del 2026-12-16) la cuenta nace solo con
     * el celular y entra con el código de un solo uso (`POST /api/sesion/por-celular`).
     *
     * El alta a mano del panel (ADR 0101, cierre) ya no pide «Nombre completo» ni razón social: si `nombre` o
     * `razon_social` no llegan, se arman acá desde `nombres` + `apellidos`, como lo hace
     * {@see RegistrarProveedorPorCelular::ejecutar()} con el registro de la app. Así el FormRequest y el
     * controlador del panel no arman nada — la regla vive una sola vez.
     *
     * @param  array{tipo: string, nombre?: ?string, username?: ?string, email: ?string, password?: ?string, telefono: ?string, razon_social?: ?string, empresa?: ?string, documento_fiscal?: ?string, nombres?: ?string, apellidos?: ?string, documento_identidad?: ?string, registrado_por?: ?int, documento_tipo?: ?string, documento_numero?: ?string}  $datos
     *
     * @throws CuentaDuplicada si el `username` o el `email` ya existen.
     * @throws CuentaYaRegistrada si el teléfono o el documento ya tienen una cuenta de proveedor.
     * @throws RegistroDuplicado si el documento fiscal ya pertenece a otro proveedor.
     * @throws VersionLegalDesactualizada si la constancia trae una versión legal que ya no es la vigente.
     * @throws TokenDeVerificacionInvalido si el autorregistro no trae una verificación de teléfono que sirva (ADR 0071).
     */
    public function ejecutar(array $datos, ?ConstanciaDeRegistro $constancia = null): Proveedor
    {
        $tipo = TipoProveedor::from($datos['tipo']);

        if (! $tipo->seRegistraPorSiMismo()) {
            throw new \InvalidArgumentException('El proveedor propio no se registra por la API.');
        }

        if ($constancia !== null) {
            $this->aceptaciones->exigirVigentes($constancia);
        }

        $proveedor = DB::transaction(function () use ($datos, $tipo, $constancia): Proveedor {
            $roles = $tipo->titularEsOperador() ? ['proveedor', 'operador'] : ['proveedor'];

            // Teléfono en E.164 (único por tipo) y persona por documento (ADR 0046): quien ya tiene una cuenta
            // de proveedor, por teléfono o por documento, no abre otra. `documento_identidad` es el nombre de
            // siempre del número de documento; `documento_numero` es el nuevo y manda si llega.
            $telefono = ReglasDeContacto::telefono($datos['telefono'] ?? null);
            $numero = $datos['documento_numero'] ?? $datos['documento_identidad'] ?? null;
            $persona = ! empty($numero) && ! empty($datos['nombres']) && ! empty($datos['apellidos'])
                ? new DatosDePersona($datos['documento_tipo'] ?? 'ci', (string) $numero, $datos['nombres'], $datos['apellidos'])
                : null;

            // Nombre completo y razón social: si no llegan armados, se arman desde nombres + apellidos (alta a
            // mano del panel, ADR 0101); si tampoco hay nombres/apellidos, quedan vacíos (no debería pasar: la
            // validación los exige en todo alta vigente).
            $nombreCompleto = $datos['nombre'] ?? trim(($datos['nombres'] ?? '').' '.($datos['apellidos'] ?? ''));
            $razonSocial = $datos['razon_social'] ?? $nombreCompleto;

            // Solo el autorregistro verifica el teléfono (ADR 0071): la oficina carga la cuenta sin token.
            if ($constancia !== null) {
                $this->verificacionDeTelefono->exigirParaRegistro($constancia->tokenDeVerificacion, $telefono);
            }

            $usuarioId = $this->cuentas->crear($nombreCompleto, $datos['username'] ?? null, $datos['email'] ?? null, $datos['password'] ?? null, TipoCuenta::Proveedor, $roles, $telefono, $persona);

            if ($constancia !== null) {
                $this->aceptaciones->registrarAlCrearCuenta($usuarioId, $constancia);
                $this->verificacionDeTelefono->consumir($constancia->tokenDeVerificacion, $usuarioId);
            }
            // Quien registra: la propia cuenta (app) o la persona de la oficina que lo carga a mano (panel).
            $autorId = $datos['registrado_por'] ?? $usuarioId;

            // Dato de referencia opcional (ADR 0096, punto 3), distinto de `razon_social`; no se exige una
            // organización formal ni se fusionan duplicados.
            $empresa = isset($datos['empresa']) && trim((string) $datos['empresa']) !== '' ? trim((string) $datos['empresa']) : null;

            try {
                $proveedor = $this->estados->registrarProveedor([
                    'usuario_titular_id' => $usuarioId,
                    'tipo' => $tipo,
                    'razon_social' => $razonSocial,
                    'empresa' => $empresa,
                    'documento_fiscal' => $datos['documento_fiscal'] ?? null,
                    'telefono' => $telefono ?? ($datos['telefono'] ?? null),
                    'nombres' => $datos['nombres'] ?? null,
                    'apellidos' => $datos['apellidos'] ?? null,
                    'documento_identidad' => $datos['documento_numero'] ?? $datos['documento_identidad'] ?? null,
                    'created_by' => $autorId,
                    'updated_by' => $autorId,
                ]);
            } catch (QueryException $excepcion) {
                if (IndiceUnico::violado($excepcion->getMessage(), IndiceUnico::PRV_PROVEEDORES_DOCUMENTO_FISCAL)) {
                    throw RegistroDuplicado::porDocumentoFiscal((string) $datos['documento_fiscal']);
                }

                throw $excepcion;
            }

            if ($tipo->titularEsOperador()) {
                $this->estados->registrarOperador([
                    'proveedor_id' => $proveedor->id,
                    'usuario_id' => $usuarioId,
                    'created_by' => $autorId,
                    'updated_by' => $autorId,
                ]);
            }

            return $proveedor;
        });

        event(new ProveedorRegistrado($proveedor->id, $proveedor->razon_social, $tipo->value));

        return $proveedor->refresh();
    }
}
