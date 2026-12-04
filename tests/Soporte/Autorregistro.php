<?php

namespace Tests\Soporte;

/**
 * Lo que el autorregistro desde la app exige además de los datos de la cuenta (ADR 0046, punto 31): el correo de
 * respaldo, la declaración de mayoría de edad y las versiones vigentes de los términos y la privacidad. Las pruebas que
 * registran por `POST /api/clientes/registro` o `POST /api/proveedores/registro` lo suman a su cuerpo y migran
 * {@see self::MIGRACIONES}, donde queda la constancia.
 */
final class Autorregistro
{
    /** Migraciones de la constancia: `sec_aceptaciones` y `sec_usuarios.mayoria_declarada_en`. */
    public const MIGRACIONES = ['create_sec_aceptaciones_table', 'create_sec_usuarios_table'];

    /** @return array{email: string, mayor_de_edad: bool, acepta_terminos_version: string, acepta_privacidad_version: string} */
    public static function campos(string $email): array
    {
        return [
            'email' => $email,
            'mayor_de_edad' => true,
            'acepta_terminos_version' => (string) config('legal.documentos.terminos.version'),
            'acepta_privacidad_version' => (string) config('legal.documentos.privacidad.version'),
        ];
    }
}
