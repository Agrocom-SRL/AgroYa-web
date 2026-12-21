<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Proveedores\Aplicacion\MaquinaEstados\MaquinaEstadosAprobacion;
use App\Dominios\Proveedores\Contratos\Eventos\ProveedorRegistrado;
use App\Dominios\Proveedores\Dominio\TipoProveedor;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Seguridad\Contratos\AceptacionesLegales;
use App\Dominios\Seguridad\Contratos\ConstanciaDeRegistro;
use App\Dominios\Seguridad\Contratos\CuentaDuplicada;
use App\Dominios\Seguridad\Contratos\CuentaYaRegistrada;
use App\Dominios\Seguridad\Contratos\DatosDePersona;
use App\Dominios\Seguridad\Contratos\RegistroCuentas;
use App\Dominios\Seguridad\Contratos\RegistroPorCelular;
use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Contratos\TokenDeVerificacionInvalido;
use App\Dominios\Seguridad\Contratos\VersionLegalDesactualizada;
use Illuminate\Support\Facades\DB;

/**
 * Registro del proveedor por celular, sin usuario ni contraseña (ADR 0082). En una sola transacción canjea el token de
 * la verificación (app `proveedor`; el teléfono sale de él), crea la cuenta con el teléfono verificado, las aceptaciones
 * legales, la ficha del proveedor `pendiente` con su propio operador, y la sesión del dispositivo.
 * Si algo falla, nada queda escrito y el token no se gasta. El documento, el correo y lo demás se completan con la
 * sesión abierta. El registro con usuario y contraseña ({@see RegistrarProveedor}) ya no tiene ruta pública: queda para el alta del panel.
 *
 * Decisión del dueño (2026-12-21, ADR 0101): el registro público ya no crea proveedores `tercero` — toda
 * cuenta que se registra por su cuenta es `independiente` (su propio operador), sin importar lo que `tipo`
 * traiga en el cuerpo (una app vieja puede seguir mandando `tercero`: se ignora, sin error).
 */
final class RegistrarProveedorPorCelular
{
    public function __construct(
        private readonly RegistroPorCelular $celular,
        private readonly RegistroCuentas $cuentas,
        private readonly MaquinaEstadosAprobacion $estados,
        private readonly AceptacionesLegales $aceptaciones,
    ) {}

    /**
     * @param  array{token_de_verificacion: string, telefono?: ?string, correo?: ?string, nombre: string, apellido: string, empresa?: ?string, documento_identidad: array{tipo?: ?string, numero: string}, tipo?: ?string, acepta_terminos_version: string, acepta_privacidad_version: string, uuid_dispositivo: string, nombre_dispositivo?: ?string}  $datos
     * @return array{proveedor: Proveedor, sesion: array<string, mixed>}
     *
     * @throws VersionLegalDesactualizada si una versión aceptada ya no es la vigente.
     * @throws TokenDeVerificacionInvalido si el token no existe, venció, ya se usó o es de otra app.
     * @throws CuentaYaRegistrada si el teléfono o el documento ya tienen una cuenta de proveedor.
     */
    public function ejecutar(array $datos): array
    {
        // `$datos['tipo']` ya no se usa: toda alta pública es independiente (ver nota de clase).
        $tipo = TipoProveedor::Independiente;

        $constancia = new ConstanciaDeRegistro($datos['acepta_terminos_version'], $datos['acepta_privacidad_version'], TipoCuenta::Proveedor, $datos['uuid_dispositivo']);
        $this->aceptaciones->exigirVigentes($constancia);

        $resultado = DB::transaction(function () use ($datos, $tipo, $constancia): array {
            // El contacto verificado sale del token; el otro, si viene en el cuerpo, queda sin verificar (ADR 0087).
            $contacto = $this->celular->canjear($datos['token_de_verificacion'], TipoCuenta::Proveedor);
            $telefono = $contacto->telefono ?? (isset($datos['telefono']) && $datos['telefono'] !== '' ? (string) $datos['telefono'] : null);
            $correo = $contacto->correo ?? (isset($datos['correo']) && $datos['correo'] !== '' ? mb_strtolower(trim((string) $datos['correo'])) : null);
            $nombreCompleto = trim($datos['nombre'].' '.$datos['apellido']);
            $roles = $tipo->titularEsOperador() ? ['proveedor', 'operador'] : ['proveedor'];

            try {
                // La cédula crea o enlaza a la persona (ADR 0093): sin ella, «Datos personales» quedaba vacío.
                $persona = new DatosDePersona((string) ($datos['documento_identidad']['tipo'] ?? 'ci'), (string) $datos['documento_identidad']['numero'], trim($datos['nombre']), trim($datos['apellido']));
                $usuarioId = $this->cuentas->crear($nombreCompleto, null, $correo, null, TipoCuenta::Proveedor, $roles, $telefono, $persona);
            } catch (CuentaDuplicada) {
                // El correo es único por tipo de cuenta (ADR 0087): la misma respuesta que un celular ya registrado.
                throw new CuentaYaRegistrada(TipoCuenta::Proveedor);
            }
            $this->celular->marcarContactoVerificado($usuarioId, $contacto);
            $this->aceptaciones->registrarAlCrearCuenta($usuarioId, $constancia);

            $empresa = isset($datos['empresa']) && trim((string) $datos['empresa']) !== '' ? trim((string) $datos['empresa']) : null;

            // Nace `pendiente`: nadie opera sin la aprobación de un administrador.
            $proveedor = $this->estados->registrarProveedor([
                'usuario_titular_id' => $usuarioId,
                'tipo' => $tipo,
                'razon_social' => $nombreCompleto,
                'empresa' => $empresa,
                'documento_fiscal' => null,
                'telefono' => $telefono,
                'nombres' => $datos['nombre'],
                'apellidos' => $datos['apellido'],
                'documento_identidad' => ReglasDeContacto::numeroDeDocumento((string) $datos['documento_identidad']['numero']),
                'created_by' => $usuarioId,
                'updated_by' => $usuarioId,
            ]);

            if ($tipo->titularEsOperador()) {
                $this->estados->registrarOperador([
                    'proveedor_id' => $proveedor->id,
                    'usuario_id' => $usuarioId,
                    'created_by' => $usuarioId,
                    'updated_by' => $usuarioId,
                ]);
            }

            $sesion = $this->celular->abrirSesion($usuarioId, $datos['uuid_dispositivo'], $datos['nombre_dispositivo'] ?? null, 'proveedor');

            return ['proveedor' => $proveedor, 'sesion' => $sesion];
        });

        event(new ProveedorRegistrado($resultado['proveedor']->id, $resultado['proveedor']->razon_social, $tipo->value));

        return ['proveedor' => $resultado['proveedor']->refresh(), 'sesion' => $resultado['sesion']];
    }
}
