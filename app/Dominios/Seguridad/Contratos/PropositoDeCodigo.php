<?php

namespace App\Dominios\Seguridad\Contratos;

/**
 * Para qué se pidió un código (`sec_codigos_verificacion.proposito`). Un código solo sirve a su propósito.
 *
 * `RecuperarAcceso`, `CambiarContrasena` y `CambiarTelefono` ya no los emite nadie (ADR 0082, etapa 3): se conservan porque
 * puede haber filas guardadas con esos valores y el modelo `SecCodigoVerificacion` convierte la columna a este enum.
 */
enum PropositoDeCodigo: string
{
    case VerificarTelefono = 'verificar_telefono';
    case RecuperarAcceso = 'recuperar_acceso';
    case CambiarContrasena = 'cambiar_contrasena';
    case CambiarTelefono = 'cambiar_telefono';
    case EliminarCuenta = 'eliminar_cuenta';
    // Probar un correo nuevo o el actual desde el perfil (ADR 0087, paso 4): el código queda atado a ese correo.
    case VerificarCorreo = 'verificar_correo';
}
