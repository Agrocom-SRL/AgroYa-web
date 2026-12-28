<?php

namespace App\Dominios\Proveedores\Dominio;

use App\Dominios\Compartido\Dominio\EstadoAprobacion;

/**
 * Qué sigue para quien ya tiene su cuenta de proveedor creada (ADR 0046, punto 26). Registrarse con un teléfono o un
 * documento que ya tiene cuenta responde `409 cuenta_ya_registrada` y la persona inicia sesión en lugar de crear otra
 * cuenta; con la sesión, `GET /api/proveedores/mi` le dice en qué punto del registro está y la app la lleva al paso
 * que falta, sin repetir el formulario.
 *
 * Orden de los pasos de un proveedor `pendiente` (el primero que no está cumplido): `subir_documentos`, `registrar_dron`,
 * `subir_fotos_dron` y `en_revision`. Los dos del dron los pide cualquier cuenta que opere drones: el titular
 * independiente o tercero, y también el operador de una empresa o de Agrocom (ADR 0101: la cuenta que entra es la
 * unidad, sin mirar el tipo del proveedor). Solo el proveedor `propio` como titular (Agrocom no tiene una cuenta
 * titular real) queda fuera.
 *
 * Un titular ya `aprobado` puede seguir agregando drones (un operador admite más de uno): si el nuevo dron todavía no
 * tiene ninguno aprobado, el paso vuelve a `registrar_dron`, `subir_fotos_dron` o `esperar_revision_dron` aunque la
 * cuenta en sí ya esté operando; un dron aprobado de otro no lo cubre, solo el propio.
 */
enum SiguientePasoDelRegistro: string
{
    /** Aprobado: nada pendiente del registro. */
    case Listo = 'listo';

    /** Pendiente y le faltan documentos obligatorios por subir (`documentos_faltantes`). */
    case SubirDocumentos = 'subir_documentos';

    /** Sin ningún dron vivo registrado (`POST /api/proveedores/drones`). */
    case RegistrarDron = 'registrar_dron';

    /** Con un dron registrado sin ninguna foto subida (ADR 0091; `POST /api/proveedores/drones/{id}/fotos`). */
    case SubirFotosDron = 'subir_fotos_dron';

    /** Con las fotos del dron subidas y ningún dron propio aprobado todavía: espera la revisión del dron. */
    case EsperarRevisionDron = 'esperar_revision_dron';

    /** Pendiente con todo subido (documentos y, si opera drones, dron con sus fotos): espera la revisión de un administrador. */
    case EnRevision = 'en_revision';

    /** Rechazado: corrige lo observado y reenvía a revisión (`POST /api/proveedores/mi/reenviar`). */
    case Corregir = 'corregir';

    case Suspendido = 'suspendido';

    case Baja = 'baja';

    /**
     * @param  list<string>  $documentosFaltantes
     * @param  bool|null  $conDron  `null` si el sujeto no necesita un dron propio; si lo necesita, si ya tiene uno vivo registrado.
     * @param  bool  $fotosDelDronSubidas  si algún dron suyo ya tiene al menos una foto subida (solo cuenta con `$conDron`).
     * @param  bool  $dronAprobado  si algún dron suyo ya está aprobado (solo cuenta con `$conDron`); por defecto `true` para no
     *                              exigirlo a quien llama sin manejar varios drones (el proveedor propio, el operador de una empresa).
     */
    public static function de(EstadoAprobacion $estado, array $documentosFaltantes, ?bool $conDron = null, bool $fotosDelDronSubidas = true, bool $dronAprobado = true): self
    {
        return match ($estado) {
            EstadoAprobacion::Aprobado => match (true) {
                $conDron === false => self::RegistrarDron,
                // Con un dron aprobado ya puede trabajar: que falten sus fotos es un aviso, no un paso pendiente (ADR 0103).
                $conDron === null || $dronAprobado => self::Listo,
                ! $fotosDelDronSubidas => self::SubirFotosDron,
                default => self::EsperarRevisionDron,
            },
            EstadoAprobacion::Pendiente => match (true) {
                $documentosFaltantes !== [] => self::SubirDocumentos,
                $conDron === false => self::RegistrarDron,
                $conDron === true && ! $fotosDelDronSubidas => self::SubirFotosDron,
                default => self::EnRevision,
            },
            EstadoAprobacion::Rechazado => self::Corregir,
            EstadoAprobacion::Suspendido => self::Suspendido,
            EstadoAprobacion::Baja => self::Baja,
        };
    }
}
