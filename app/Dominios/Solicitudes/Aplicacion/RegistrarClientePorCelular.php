<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Seguridad\Contratos\AceptacionesLegales;
use App\Dominios\Seguridad\Contratos\ConstanciaDeRegistro;
use App\Dominios\Seguridad\Contratos\CuentaDuplicada;
use App\Dominios\Seguridad\Contratos\CuentaYaRegistrada;
use App\Dominios\Seguridad\Contratos\DatosDePersona;
use App\Dominios\Seguridad\Contratos\RegistroCuentas;
use App\Dominios\Seguridad\Contratos\RegistroPorCelular;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Contratos\TokenDeVerificacionInvalido;
use App\Dominios\Seguridad\Contratos\VersionLegalDesactualizada;
use App\Dominios\Solicitudes\Aplicacion\MaquinaEstados\MaquinaEstadosCliente;
use App\Dominios\Solicitudes\Dominio\TipoCliente;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use Illuminate\Support\Facades\DB;

/**
 * Registro del cliente por celular, sin usuario ni contraseña (ADR 0082). En una sola transacción canjea el token de la
 * verificación (el teléfono sale de él), crea la cuenta de tipo cliente con el teléfono verificado, su ficha, las
 * aceptaciones legales y la sesión del dispositivo. Si algo falla, nada queda escrito y el token no se gasta.
 * El registro con usuario y contraseña ({@see RegistrarCliente}) ya no tiene ruta pública: queda para el alta del panel.
 */
final class RegistrarClientePorCelular
{
    public function __construct(
        private readonly RegistroPorCelular $celular,
        private readonly RegistroCuentas $cuentas,
        private readonly GestionarContactos $contactos,
        private readonly MaquinaEstadosCliente $estados,
        private readonly AceptacionesLegales $aceptaciones,
    ) {}

    /**
     * @param  array{token_de_verificacion: string, telefono?: ?string, correo?: ?string, nombre: string, apellido: string, empresa?: ?string, documento_identidad: array{tipo?: ?string, numero: string}, acepta_terminos_version: string, acepta_privacidad_version: string, uuid_dispositivo: string, nombre_dispositivo?: ?string}  $datos
     * @return array{cliente: Cliente, sesion: array<string, mixed>}
     *
     * @throws VersionLegalDesactualizada si una versión aceptada ya no es la vigente.
     * @throws TokenDeVerificacionInvalido si el token no existe, venció, ya se usó o es de otra app.
     * @throws CuentaYaRegistrada si el teléfono o el documento ya tienen una cuenta de cliente.
     */
    public function ejecutar(array $datos): array
    {
        $constancia = new ConstanciaDeRegistro($datos['acepta_terminos_version'], $datos['acepta_privacidad_version'], TipoCuenta::Cliente, $datos['uuid_dispositivo']);
        $this->aceptaciones->exigirVigentes($constancia);

        return DB::transaction(function () use ($datos, $constancia): array {
            // El contacto verificado sale del token; el otro, si viene en el cuerpo, queda sin verificar (ADR 0087).
            $contacto = $this->celular->canjear($datos['token_de_verificacion'], TipoCuenta::Cliente);
            $telefono = $contacto->telefono ?? (isset($datos['telefono']) && $datos['telefono'] !== '' ? (string) $datos['telefono'] : null);
            $correo = $contacto->correo ?? (isset($datos['correo']) && $datos['correo'] !== '' ? mb_strtolower(trim((string) $datos['correo'])) : null);
            $nombreCompleto = trim($datos['nombre'].' '.$datos['apellido']);

            try {
                // La cédula crea o enlaza a la persona (ADR 0093): sin ella, «Datos personales» quedaba vacío.
                $usuarioId = $this->cuentas->crear($nombreCompleto, null, $correo, null, TipoCuenta::Cliente, ['cliente'], $telefono, self::persona($datos));
            } catch (CuentaDuplicada) {
                // El correo es único por tipo de cuenta (ADR 0087): la misma respuesta que un celular ya registrado.
                throw new CuentaYaRegistrada(TipoCuenta::Cliente);
            }
            $this->celular->marcarContactoVerificado($usuarioId, $contacto);
            $this->aceptaciones->registrarAlCrearCuenta($usuarioId, $constancia);

            // Nace `pendiente` (ADR 0046): arma sus terrenos y borradores, pero no publica ni negocia hasta la aprobación.
            $empresa = isset($datos['empresa']) && trim((string) $datos['empresa']) !== '' ? trim((string) $datos['empresa']) : null;

            $cliente = $this->estados->registrar([
                'usuario_id' => $usuarioId,
                'tipo' => TipoCliente::Persona,
                'razon_social' => $nombreCompleto,
                'empresa' => $empresa,
                'documento_fiscal' => null,
                'telefono' => $telefono,
                'created_by' => $usuarioId,
                'updated_by' => $usuarioId,
            ], $usuarioId);

            $this->contactos->registrarIniciales($cliente, []);

            $sesion = $this->celular->abrirSesion($usuarioId, $datos['uuid_dispositivo'], $datos['nombre_dispositivo'] ?? null);

            return ['cliente' => $cliente->refresh()->load('contactos'), 'sesion' => $sesion];
        });
    }

    /** @param  array{nombre: string, apellido: string, documento_identidad: array{tipo?: ?string, numero: string}}  $datos */
    private static function persona(array $datos): DatosDePersona
    {
        return new DatosDePersona(
            (string) ($datos['documento_identidad']['tipo'] ?? 'ci'),
            (string) $datos['documento_identidad']['numero'],
            trim($datos['nombre']),
            trim($datos['apellido']),
        );
    }
}
