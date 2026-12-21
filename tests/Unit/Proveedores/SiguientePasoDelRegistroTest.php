<?php

use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Proveedores\Dominio\SiguientePasoDelRegistro;

/*
 * Qué sigue para quien ya tiene su cuenta de proveedor creada (ADR 0046, punto 26): la app lo lee de
 * `GET /api/proveedores/mi` tras iniciar sesión, en lugar de repetir el registro.
 */

it('indica el siguiente paso del registro según el estado y los documentos faltantes', function (EstadoAprobacion $estado, array $faltantes, SiguientePasoDelRegistro $esperado) {
    expect(SiguientePasoDelRegistro::de($estado, $faltantes))->toBe($esperado);
})->with([
    'pendiente con documentos por subir' => [EstadoAprobacion::Pendiente, ['selfie'], SiguientePasoDelRegistro::SubirDocumentos],
    'pendiente con todo subido' => [EstadoAprobacion::Pendiente, [], SiguientePasoDelRegistro::EnRevision],
    'rechazado corrige y reenvía' => [EstadoAprobacion::Rechazado, ['selfie'], SiguientePasoDelRegistro::Corregir],
    'aprobado' => [EstadoAprobacion::Aprobado, [], SiguientePasoDelRegistro::Listo],
    'suspendido' => [EstadoAprobacion::Suspendido, [], SiguientePasoDelRegistro::Suspendido],
    'baja' => [EstadoAprobacion::Baja, [], SiguientePasoDelRegistro::Baja],
]);

it('agrega el dron y sus fotos entre los documentos y la revisión, solo a quien opera drones propios', function (EstadoAprobacion $estado, array $faltantes, ?bool $conDron, bool $fotos, SiguientePasoDelRegistro $esperado) {
    expect(SiguientePasoDelRegistro::de($estado, $faltantes, $conDron, $fotos))->toBe($esperado);
})->with([
    'los documentos van primero aunque falte el dron' => [EstadoAprobacion::Pendiente, ['cedula_anverso'], false, false, SiguientePasoDelRegistro::SubirDocumentos],
    'documentos al día y sin dron' => [EstadoAprobacion::Pendiente, [], false, false, SiguientePasoDelRegistro::RegistrarDron],
    'con dron sin fotos subidas' => [EstadoAprobacion::Pendiente, [], true, false, SiguientePasoDelRegistro::SubirFotosDron],
    'con dron y las fotos subidas' => [EstadoAprobacion::Pendiente, [], true, true, SiguientePasoDelRegistro::EnRevision],
    'quien no necesita dron pasa a revisión' => [EstadoAprobacion::Pendiente, [], null, false, SiguientePasoDelRegistro::EnRevision],
    'rechazado corrige aunque falte el dron' => [EstadoAprobacion::Rechazado, [], false, false, SiguientePasoDelRegistro::Corregir],
    // Aprobado sin ningún dron todavía (p. ej. el primero, o uno nuevo tras dar de baja el único que tenía): vuelve a pedirlo, no es `listo` (ver siguiente test).
    'aprobado sin dron vuelve a pedirlo' => [EstadoAprobacion::Aprobado, [], false, false, SiguientePasoDelRegistro::RegistrarDron],
    'aprobado y sin necesitar dron, listo' => [EstadoAprobacion::Aprobado, [], null, false, SiguientePasoDelRegistro::Listo],
]);

/*
 * Un titular ya aprobado admite más de un dron (ver {@see \App\Dominios\Flota\Contratos\LecturaDrones::tieneDronAprobado()}): si
 * agrega uno nuevo todavía sin aprobar, el paso de dron vuelve aunque la cuenta en sí ya esté `aprobado`.
 */
it('con la cuenta ya aprobada, un dron nuevo sin aprobar vuelve a pedir su paso', function (?bool $conDron, bool $fotos, bool $dronAprobado, SiguientePasoDelRegistro $esperado) {
    expect(SiguientePasoDelRegistro::de(EstadoAprobacion::Aprobado, [], $conDron, $fotos, $dronAprobado))->toBe($esperado);
})->with([
    'aprobado sin ningún dron todavía' => [false, false, false, SiguientePasoDelRegistro::RegistrarDron],
    'aprobado con un dron nuevo sin fotos' => [true, false, false, SiguientePasoDelRegistro::SubirFotosDron],
    'aprobado con las fotos subidas y el dron nuevo sin aprobar' => [true, true, false, SiguientePasoDelRegistro::EsperarRevisionDron],
    'aprobado con el dron también aprobado: sin paso de dron pendiente' => [true, true, true, SiguientePasoDelRegistro::Listo],
    'aprobado y sin necesitar dron' => [null, false, true, SiguientePasoDelRegistro::Listo],
]);
