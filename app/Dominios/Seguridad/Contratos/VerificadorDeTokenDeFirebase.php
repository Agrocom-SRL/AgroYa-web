<?php

namespace App\Dominios\Seguridad\Contratos;

use App\Dominios\Seguridad\Dominio\Excepciones\TokenDeFirebaseInvalido;

/**
 * Verifica el ID token que entrega Firebase Phone Auth tras validar el SMS en la app (ADR 0087, enmienda del paso 3) y
 * devuelve el celular que Firebase probó. La API no envía SMS: solo confía en un token firmado por Google para el
 * proyecto configurado.
 */
interface VerificadorDeTokenDeFirebase
{
    /**
     * @return string el `phone_number` del token, tal como lo entrega Firebase (E.164).
     *
     * @throws TokenDeFirebaseInvalido si la firma, el emisor, la audiencia, las fechas, el proveedor o el teléfono no sirven.
     */
    public function telefonoVerificado(string $idToken): string;
}
