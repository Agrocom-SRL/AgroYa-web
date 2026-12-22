<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Requests;

use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Cuerpo de `POST /panel/cuentas/clientes`: la oficina registra a mano a un cliente
 * con los mismos datos que la app ({@see RegistrarClientePorCelular}):
 * nombre, apellido, celular, correo, empresa (opcional). Un cliente siempre nace
 * como Persona con razon_social = nombre + apellido. El formulario manda tres filas
 * de contacto de referencia (opcionales siempre) y cuál es el principal, no una lista.
 * Sin usuario ni contraseña (ADR 0086, enmienda del 2026-12-17). Un `username` o
 * `password` que aún llegue no se valida y se ignora.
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

    /** Descarta las filas de contacto vacías (sin renumerar las demás), marca como principal la elegida y normaliza correo. */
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
        // Fija tipo = persona y documento_fiscal = null para alinear con el registro de la app.
        $this->merge(['tipo' => 'persona', 'documento_fiscal' => null]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $reglas = RegistrarClienteRequest::reglasDeRegistro();
        // Quita campos que el panel no pide: tipo (se fija a persona), razon_social (= nombre + apellido),
        // documento_fiscal (= null), documento_tipo/numero/nombres/apellidos (documentos de la persona),
        // username, password (sin usuario/contraseña en el panel).
        unset($reglas['tipo'], $reglas['username'], $reglas['password'], $reglas['razon_social'], $reglas['documento_fiscal'], $reglas['documento_tipo'], $reglas['documento_numero'], $reglas['nombres'], $reglas['apellidos']);

        return [
            ...$reglas,
            'nombre' => ['required', 'string', 'max:150'],  // Nombre de pila de la persona.
            'apellido' => ['required', 'string', 'max:150'],  // Apellido de la persona.
            'email' => ReglasDeContacto::correoObligatorio(TipoCuenta::Cliente),
            'empresa' => ['nullable', 'string', 'max:150'],  // Empresa de referencia opcional (ADR 0096).
            'contactos' => ['nullable', 'array', 'max:'.self::FILAS_DE_CONTACTO],  // Contactos de referencia siempre opcionales.
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return __('solicitudes.campos');
    }
}
