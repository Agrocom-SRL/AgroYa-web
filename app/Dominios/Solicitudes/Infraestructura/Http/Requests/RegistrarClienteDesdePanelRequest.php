<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Requests;

use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Cuerpo de `POST /panel/cuentas/clientes`: la oficina registra a mano a un cliente
 * (persona o empresa). Las reglas de la cuenta y del cliente son las del
 * registro público ({@see RegistrarClienteRequest::reglasDeRegistro()}); acá
 * solo se suma lo propio del formulario: una empresa exige al menos un
 * contacto de referencia, y el formulario manda tres filas de contacto y cuál
 * es el principal, no una lista. Sin usuario ni contraseña: el correo es obligatorio
 * porque el cliente entra a su app con el código que le llega ahí (ADR 0089, enmienda
 * del 2026-12-17); el celular también, como contacto. Un
 * `username` o `password` que aún llegue no se valida y se ignora.
 */
final class RegistrarClienteDesdePanelRequest extends FormRequest
{
    public const PERMISO = 'solicitudes.cliente.crear';

    /** Filas de contacto que ofrece el formulario. */
    public const FILAS_DE_CONTACTO = 3;

    public function authorize(): bool
    {
        return app(AutorizacionPanelWeb::class)->tienePermiso($this, self::PERMISO);
    }

    /** Descarta las filas de contacto vacías (sin renumerar las demás) y marca como principal la elegida. */
    protected function prepareForValidation(): void
    {
        $filas = (array) $this->input('contactos', []);
        $principal = $this->input('contacto_principal');
        $contactos = [];

        foreach ($filas as $indice => $fila) {
            $fila = is_array($fila) ? $fila : [];
            $nombre = trim((string) ($fila['nombre'] ?? ''));
            $telefono = trim((string) ($fila['telefono'] ?? ''));
            $cargo = trim((string) ($fila['cargo'] ?? ''));

            if ($nombre === '' && $telefono === '' && $cargo === '') {
                continue;
            }

            // Conserva el índice de la fila: un error se pinta junto a la fila que lo causó.
            $contactos[$indice] = [
                'nombre' => $nombre,
                'telefono' => $telefono,
                'cargo' => $cargo === '' ? null : $cargo,
                'es_principal' => (string) $indice === (string) $principal,
            ];
        }

        $this->merge(['contactos' => $contactos]);
        ReglasDeContacto::normalizarCorreo($this);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $reglas = RegistrarClienteRequest::reglasDeRegistro();
        unset($reglas['username'], $reglas['password']);

        return [
            ...$reglas,
            'email' => ReglasDeContacto::correoObligatorio(TipoCuenta::Cliente),
            'contactos' => ['required_if:tipo,empresa', 'nullable', 'array', 'max:'.self::FILAS_DE_CONTACTO],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return __('solicitudes.campos');
    }
}
