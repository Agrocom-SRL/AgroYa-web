<?php

namespace App\Dominios\Seguridad\Contratos;

/**
 * Para la oficina, nunca para una respuesta pública (ADR 0112): qué cuentas de app usan un correo o un celular que
 * alguien escribió sin iniciar sesión. Una coincidencia no prueba que sea esa persona.
 */
interface CuentasPorContacto
{
    /** @return string|null el celular en E.164 (Bolivia por defecto) o `null` si no se reconoce. */
    public function normalizarCelular(string $crudo): ?string;

    /** @return list<int> ids de las cuentas de app vivas con ese correo o ese celular. */
    public function idsDeAppPorContacto(?string $correo, ?string $celular): array;
}
