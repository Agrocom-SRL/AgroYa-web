<?php

namespace App\Dominios\Flota\Contratos;

/**
 * Lectura de drones para otros módulos (ADR 0003, regla 2): `Proveedores`
 * necesita el dueño de un dron para avisarle de un documento por vencer, y la
 * negociación (ADR 0030) pide los equipos aptos por `LecturaEquipos`.
 */
interface LecturaDrones
{
    public function dron(int $id): ?DatosDron;

    /**
     * Fotos del dron que el administrador aprobó: lo que el cliente ve al comparar ofertas.
     *
     * @return list<array{id: int}>
     */
    public function fotosAprobadas(int $dronId): array;

    /** Si el proveedor (dueño u operador) tiene al menos un dron vivo: sin dar de baja ni borrado. */
    public function tieneDron(int $proveedorId): bool;

    /**
     * Si algún dron vivo del proveedor ya tiene subida (en revisión o aprobada, no rechazada) al menos una foto
     * (ADR 0091): es lo que el registro guiado pide antes de esperar la revisión.
     */
    public function tieneDronConFotosSubidas(int $proveedorId): bool;

    /**
     * Si algún dron vivo del proveedor ya está aprobado: con esto, el titular que opera drones propios no tiene
     * ningún paso de dron pendiente, también con la cuenta ya aprobada (un operador puede tener más de un dron, y
     * uno nuevo pendiente de revisión no afecta a los que ya están aprobados).
     */
    public function tieneDronAprobado(int $proveedorId): bool;
}
