<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\OrigenCambio;
use App\Dominios\Compartido\Dominio\TipoDocumento;
use App\Dominios\Proveedores\Contratos\CargaDocumentos;
use App\Dominios\Proveedores\Contratos\DatosDocumento;
use App\Dominios\Proveedores\Contratos\DocumentoInvalido;
use App\Dominios\Proveedores\Contratos\LecturaDocumentos;
use App\Dominios\Proveedores\Contratos\VerificacionDocumental;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Dominio\SiguientePasoDeVerificacion;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/**
 * La verificación de identidad del cliente (ADR 0046, puntos 13 a 16; ADR 0060): la selfie, tomada con la cámara en el momento, y
 * un documento de identidad (carnet, licencia de conducir o pasaporte). Cada cuenta sube la suya: nada se reutiliza de la otra.
 *
 * El mecanismo es el del proveedor: las fotos van a `prv_documentos` por el contrato {@see CargaDocumentos}, al disco privado
 * con ruta por objeto, quedan `en_revision` y las aprueba o rechaza un administrador desde el panel. Este caso de uso solo sabe de
 * qué cliente se trata, qué estado permite subir y qué sigue; no lee ni escribe el contenido de las fotos.
 *
 * El alcance sale de la cuenta autenticada (invariante 5 de CLAUDE.md): nunca llega un id de cliente de la app.
 */
final class VerificacionDeCliente
{
    public function __construct(
        private readonly ClienteDeLaCuenta $clientes,
        private readonly CargaDocumentos $cargaDocumentos,
        private readonly LecturaDocumentos $lecturaDocumentos,
        private readonly VerificacionDocumental $verificacion,
        private readonly CambiarEstadoDeCliente $cambiarEstado,
    ) {}

    /**
     * El estado de la verificación de la cuenta.
     *
     * @return array{estado: string, motivo_rechazo: ?string, siguiente_paso: string, documentos_faltantes: list<string>, verificada_por_oficina: bool, documentos: list<array{id: int, tipo: string, estado: string, motivo_rechazo: ?string, subido_en: string}>}
     *
     * @throws SolicitudInvalida si la cuenta no tiene ficha de cliente.
     */
    public function estado(int $usuarioId): array
    {
        return $this->describir($this->clientes->resolver($usuarioId));
    }

    /**
     * Sube la selfie o el documento. Una foto nueva reemplaza a la que nadie revisó todavía y no pisa una ya aprobada. Un cliente
     * rechazado que completa lo que le faltaba vuelve solo a la cola de revisión.
     *
     * @param  string  $tipo  `selfie` o `documento_identidad`.
     * @return array{estado: string, motivo_rechazo: ?string, siguiente_paso: string, documentos_faltantes: list<string>, verificada_por_oficina: bool, documentos: list<array{id: int, tipo: string, estado: string, motivo_rechazo: ?string, subido_en: string}>}
     *
     * @throws SolicitudInvalida si la cuenta está suspendida o dada de baja, ya está verificada, o la selfie no es reciente.
     * @throws DocumentoInvalido si ese tipo ya está aprobado o el archivo no se pudo guardar.
     */
    public function cargar(int $usuarioId, string $tipo, UploadedFile $archivo, ?CarbonInterface $capturadaEn): array
    {
        $cliente = $this->clientes->activo($usuarioId);

        if ($cliente->estado === EstadoAprobacion::Aprobado && ($cliente->verificada_por_oficina_en === null || $this->verificacion->faltantes('cliente', $cliente->id) === [])) {
            throw SolicitudInvalida::verificacionYaResuelta();
        }

        if ($tipo === TipoDocumento::Selfie->value) {
            $this->exigirSelfieReciente($capturadaEn);
        } else {
            $capturadaEn = null;
        }

        $this->cargaDocumentos->cargarVerificacion('cliente', $cliente->id, $tipo, $archivo, $capturadaEn, $usuarioId);

        $this->reenviarSiEstaCompleta($cliente->refresh(), $usuarioId);

        return $this->describir($cliente->refresh(), trasSubir: true);
    }

    /** Un cliente rechazado que ya tiene toda foto obligatoria subida (aprobada o en revisión) vuelve a la cola de revisión. */
    private function reenviarSiEstaCompleta(Cliente $cliente, int $usuarioId): void
    {
        if ($cliente->estado !== EstadoAprobacion::Rechazado) {
            return;
        }

        if ($this->sinSubir($cliente->id, $this->documentos($cliente->id)) !== []) {
            return;
        }

        $this->cambiarEstado->ejecutar($cliente->id, AccionAprobacion::Reenviar, null, $usuarioId, OrigenCambio::Solicitante);
    }

    /** La selfie se toma con la cámara en el momento: la app informa cuándo, y el servidor no acepta una captura vieja ni del futuro. */
    private function exigirSelfieReciente(?CarbonInterface $capturadaEn): void
    {
        $maxima = (int) config('verificacion.selfie.maxima_antiguedad_minutos', 10);

        if ($capturadaEn === null || $capturadaEn->lt(Carbon::now()->subMinutes($maxima)) || $capturadaEn->gt(Carbon::now()->addMinutes(2))) {
            throw SolicitudInvalida::selfieNoReciente($maxima);
        }
    }

    /** @return array<string, mixed> */
    private function describir(Cliente $cliente, bool $trasSubir = false): array
    {
        $documentos = $this->documentos($cliente->id);
        $faltantes = $this->verificacion->faltantes('cliente', $cliente->id);
        $sinSubir = $this->sinSubir($cliente->id, $documentos);

        return [
            'estado' => $cliente->estado->value,
            'motivo_rechazo' => $cliente->estado === EstadoAprobacion::Rechazado ? $cliente->motivo_estado : null,
            'siguiente_paso' => ($trasSubir ? SiguientePasoDeVerificacion::trasSubir($cliente->estado, $sinSubir) : SiguientePasoDeVerificacion::de($cliente->estado, $sinSubir))->value,
            'documentos_faltantes' => $faltantes,
            // Cuenta que la oficina verificó en persona: la app le pide completar su selfie y su documento al entrar (ADR 0046, punto 19).
            'verificada_por_oficina' => $cliente->verificada_por_oficina_en !== null && $faltantes !== [],
            'documentos' => array_map(static fn (DatosDocumento $documento): array => [
                'id' => $documento->id,
                'tipo' => $documento->tipo,
                'estado' => $documento->estado,
                'motivo_rechazo' => $documento->motivoRechazo,
                'subido_en' => $documento->subidoEnIso,
            ], $documentos),
        ];
    }

    /** @return list<DatosDocumento> Del más reciente al más antiguo. */
    private function documentos(int $clienteId): array
    {
        return $this->lecturaDocumentos->de('cliente', $clienteId);
    }

    /**
     * Los tipos obligatorios sin foto aprobada y sin una en revisión: los que la persona todavía tiene que subir.
     *
     * @param  list<DatosDocumento>  $documentos
     * @return list<string>
     */
    private function sinSubir(int $clienteId, array $documentos): array
    {
        $enRevision = array_map(
            static fn (DatosDocumento $documento): string => $documento->tipo,
            array_filter($documentos, static fn (DatosDocumento $documento): bool => $documento->estado === 'en_revision'),
        );

        return array_values(array_diff($this->verificacion->faltantes('cliente', $clienteId), $enRevision));
    }
}
