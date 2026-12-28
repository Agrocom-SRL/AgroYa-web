<?php

namespace App\Dominios\Seguridad\Infraestructura;

use App\Dominios\Seguridad\Aplicacion\AccesoPorCelularActivo;
use App\Dominios\Seguridad\Aplicacion\EliminarMiCuenta;
use App\Dominios\Seguridad\Aplicacion\EmitirTokenDispositivo;
use App\Dominios\Seguridad\Aplicacion\TokensDeVerificacionDeTelefono;
use App\Dominios\Seguridad\Contratos\AceptacionesLegales;
use App\Dominios\Seguridad\Contratos\ContactoVerificado;
use App\Dominios\Seguridad\Contratos\RegistroPorCelular;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecRole;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Resources\DispositivoResource;
use App\Dominios\Seguridad\Infraestructura\Http\Resources\EliminacionResource;
use App\Dominios\Seguridad\Infraestructura\Http\Resources\RolActivoResource;
use App\Dominios\Seguridad\Infraestructura\Http\Resources\UsuarioCampoResource;
use Illuminate\Http\Request;

/** Adaptador de {@see RegistroPorCelular} sobre los casos de uso de Seguridad (ADR 0082). */
final class RegistroPorCelularDeSeguridad implements RegistroPorCelular
{
    public function __construct(
        private readonly AccesoPorCelularActivo $acceso,
        private readonly TokensDeVerificacionDeTelefono $tokens,
        private readonly EmitirTokenDispositivo $emitirToken,
        private readonly EliminarMiCuenta $eliminacion,
        private readonly AceptacionesLegales $aceptaciones,
    ) {}

    public function activo(): bool
    {
        return $this->acceso->activo();
    }

    public function canjear(?string $token, TipoCuenta $app): ContactoVerificado
    {
        return $this->tokens->canjear($token, $app->value);
    }

    public function marcarContactoVerificado(int $usuarioId, ContactoVerificado $contacto): void
    {
        SecUser::query()->whereKey($usuarioId)->update([$contacto->esCorreo() ? 'correo_verificado_en' : 'telefono_verificado_en' => now()]);
    }

    public function aceptarDocumentosLegales(int $usuarioId, TipoCuenta $app, ?string $terminosVersion, ?string $privacidadVersion): void
    {
        $this->aceptaciones->registrarAlCrearCuenta($usuarioId, $app, $terminosVersion, $privacidadVersion);
    }

    public function abrirSesion(int $usuarioId, string $uuidDispositivo, ?string $nombreDispositivo, ?string $rol = null): array
    {
        $usuario = SecUser::query()->findOrFail($usuarioId);
        $resultado = $this->emitirToken->ejecutar($usuario, $uuidDispositivo, $nombreDispositivo, $rol === null ? null : (int) SecRole::query()->where('name', $rol)->value('id'));
        $token = $resultado->token ?? throw new \LogicException('La cuenta nueva debe tener un rol vivo con el que abrir la sesión.');
        $peticion = Request::create('/');

        return [
            'token' => $resultado->tokenPlano,
            'token_type' => 'Bearer',
            'usuario' => (new UsuarioCampoResource($usuario))->resolve($peticion),
            'rol' => (new RolActivoResource($token->rol))->resolve($peticion),
            'dispositivo' => (new DispositivoResource($token))->resolve($peticion),
            'eliminacion' => EliminacionResource::de($this->eliminacion->vigente($usuario)),
            'legal_pendiente' => $this->aceptaciones->pendientesDe($usuarioId),
        ];
    }
}
