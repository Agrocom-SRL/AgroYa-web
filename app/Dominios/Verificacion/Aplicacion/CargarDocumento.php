<?php

namespace App\Dominios\Verificacion\Aplicacion;

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Compartido\Aplicacion\Medios\LimiteDeMedios;
use App\Dominios\Compartido\Dominio\Excepciones\MedioNoGuardado;
use App\Dominios\Compartido\Dominio\TipoDocumento;
use App\Dominios\Proveedores\Contratos\AlcanceDeSujetoProveedor;
use App\Dominios\Verificacion\Aplicacion\MaquinaEstados\MaquinaEstadosDocumento;
use App\Dominios\Verificacion\Contratos\CargaDocumentos;
use App\Dominios\Verificacion\Contratos\DocumentoInvalido;
use App\Dominios\Verificacion\Contratos\Eventos\DocumentosDeSujetoActualizados;
use App\Dominios\Verificacion\Dominio\EstadoDocumento;
use App\Dominios\Verificacion\Dominio\Excepciones\RegistroInvalido;
use App\Dominios\Verificacion\Dominio\ReglasDeVersionesDeDocumento;
use App\Dominios\Verificacion\Dominio\TipoSujeto;
use App\Dominios\Verificacion\Infraestructura\Eloquent\Documento;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Carga un documento de un sujeto y lo deja `en_revision` (ADR 0032, punto 3).
 * El archivo va al disco privado bajo la ruta por objeto del ADR 0026:
 * `{objeto}/{id}/documentos/{nombre-aleatorio}.{ext}`, con nombre generado por
 * el servidor (no se adivina, no lleva datos personales), nunca el que subió el
 * usuario; la base guarda solo esa ruta relativa. Un documento nuevo no reemplaza
 * al aprobado: queda pendiente de verificación y el vigente sigue valiendo (ADR 0073). Un sujeto no
 * puede tener más de `medios.limites.por_entidad.documentos` documentos en
 * revisión a la vez.
 *
 * Que quien carga pueda gestionar a este sujeto lo verifica el controlador contra
 * {@see AlcanceDeSujetoProveedor} (API) o el módulo que llama (el dron, en Flota).
 */
final class CargarDocumento implements CargaDocumentos
{
    /** Veces que se intenta la transacción de carga si la base la aborta por interbloqueo. */
    private const int INTENTOS_ANTE_INTERBLOQUEO = 3;

    private const array RAIZ_POR_SUJETO = [
        'proveedor' => 'proveedores',
        'operador' => 'operadores',
        'dron' => 'drones',
        'cliente' => 'clientes',
    ];

    public function __construct(
        private readonly MaquinaEstadosDocumento $estados,
        private readonly AlmacenDeMedios $almacen,
        private readonly LimiteDeMedios $limites,
        private readonly AnunciarDocumentosDeCuenta $anuncio,
    ) {}

    public function cargar(string $sujetoTipo, int $sujetoId, string $tipo, UploadedFile $archivo, ?string $venceEn, int $usuarioId): int
    {
        try {
            return $this->ejecutar(TipoSujeto::from($sujetoTipo), $sujetoId, TipoDocumento::from($tipo), $archivo, $venceEn, $usuarioId)->id;
        } catch (RegistroInvalido $excepcion) {
            throw new DocumentoInvalido($excepcion->getMessage());
        }
    }

    public function cargarVerificacion(string $sujetoTipo, int $sujetoId, string $tipo, UploadedFile $archivo, ?CarbonInterface $capturadaEn, int $usuarioId): int
    {
        try {
            return $this->ejecutar(TipoSujeto::from($sujetoTipo), $sujetoId, TipoDocumento::from($tipo), $archivo, null, $usuarioId, $capturadaEn)->id;
        } catch (RegistroInvalido $excepcion) {
            throw new DocumentoInvalido($excepcion->getMessage(), 'archivo');
        }
    }

    /**
     * Una versión por requisito (sujeto, tipo y página) espera revisión a la vez (ADR 0073): si el requisito ya tiene una
     * versión vigente (aprobada), la subida queda pendiente de verificación y NO la reemplaza; si no, reemplaza a la que nadie
     * revisó todavía (la anterior queda `anulado`, sin borrar su archivo).
     *
     * @throws RegistroInvalido si el documento ya vence en el pasado, la página no existe o el sujeto ya tiene el máximo en revisión.
     */
    public function ejecutar(
        TipoSujeto $sujeto,
        int $sujetoId,
        TipoDocumento $tipo,
        UploadedFile $archivo,
        ?string $venceEn,
        int $usuarioId,
        ?CarbonInterface $capturadaEn = null,
        string $origen = 'usuario',
        int $pagina = 1,
    ): Documento {
        // Decisión del dueño (2026-12-22): ya no existe documento con sujeto `proveedor` (el CHECK de
        // `ver_documentos` tampoco lo admite). Quien todavía manda `proveedor` (la ruta vieja de la app) lo
        // traduce ANTES de llegar acá (`DocumentosController::sujetoDeEscritura()`); esto es la defensa de
        // dominio para que ningún otro llamador pueda intentarlo.
        if ($sujeto === TipoSujeto::Proveedor) {
            throw RegistroInvalido::sujetoProveedorObsoleto();
        }

        // La cédula de identidad no vence para ninguna cuenta (ADR 0100, punto 15 y fase F-G): la ruta vieja del
        // proveedor sigue aceptando `vence_en` para no romper la app instalada, pero para un tipo que no vence se
        // ignora, nunca se graba.
        if (! $tipo->vence()) {
            $venceEn = null;
        }

        if ($venceEn !== null && $venceEn < now()->toDateString()) {
            throw RegistroInvalido::documentoVencido();
        }

        $paginas = max(1, (int) config('proveedores.paginas_por_requisito.'.$tipo->value, 1));

        if ($pagina < 1 || $pagina > $paginas) {
            throw RegistroInvalido::paginaInexistente($paginas);
        }

        $enRevision = Documento::query()
            ->where('sujeto_tipo', $sujeto->value)
            ->where('sujeto_id', $sujetoId)
            ->where('estado', EstadoDocumento::EnRevision->value)
            ->count();

        if ($this->limites->excede('documentos', $enRevision)) {
            throw RegistroInvalido::limiteDeDocumentos($this->limites->porEntidad('documentos'));
        }

        $disco = (string) config('proveedores.disco_documentos', 'local');

        try {
            $ruta = $this->almacen->guardar($archivo, self::RAIZ_POR_SUJETO[$sujeto->value]."/{$sujetoId}/documentos", null, $disco);
        } catch (MedioNoGuardado) {
            throw RegistroInvalido::archivoNoDisponible();
        }

        // El cargador del panel y la app suben varios archivos del mismo sujeto a la vez: en MariaDB dos
        // de esas transacciones pueden interbloquearse (bloqueo de hueco + insert). Laravel reintenta la
        // transacción entera ante ese error; el archivo ya está guardado fuera de ella.
        $documento = DB::transaction(function () use ($sujeto, $sujetoId, $tipo, $archivo, $venceEn, $usuarioId, $capturadaEn, $origen, $pagina, $ruta): Documento {
            $vigente = Documento::query()
                ->where('sujeto_tipo', $sujeto->value)->where('sujeto_id', $sujetoId)->where('tipo', $tipo->value)->where('pagina', $pagina)
                ->where('estado', EstadoDocumento::Aprobado->value)
                ->orderByDesc('id')->lockForUpdate()->first();

            $nuevo = $this->estados->cargar([
                'sujeto_tipo' => $sujeto,
                'sujeto_id' => $sujetoId,
                'tipo' => $tipo,
                'pagina' => $pagina,
                'reemplaza_a_id' => ReglasDeVersionesDeDocumento::subidaQuedaPendiente($vigente !== null) ? $vigente?->id : null,
                'origen_subida' => $origen,
                'archivo_ref' => $ruta,
                'nombre_original' => mb_substr($archivo->getClientOriginalName(), 0, 150),
                'mime' => (string) ($archivo->getMimeType() ?? $archivo->getClientMimeType()),
                'bytes' => (int) $archivo->getSize(),
                ...($capturadaEn === null ? [] : ['capturada_en' => $capturadaEn]),
                'vence_en' => $venceEn,
                'subido_por' => $usuarioId,
                'created_by' => $usuarioId,
                'updated_by' => $usuarioId,
            ]);

            // La versión sin revisar anterior del mismo requisito queda anulada: una sola espera revisión.
            $anteriores = Documento::query()
                ->where('sujeto_tipo', $sujeto->value)->where('sujeto_id', $sujetoId)->where('tipo', $tipo->value)->where('pagina', $pagina)
                ->where('estado', EstadoDocumento::EnRevision->value)->where('id', '!=', $nuevo->id)
                ->lockForUpdate()->get();

            foreach ($anteriores as $anterior) {
                $this->estados->anular($anterior, $usuarioId);
            }

            return $nuevo;
        }, self::INTENTOS_ANTE_INTERBLOQUEO);

        // Si con esto ya no le queda nada por subir, la app que tiene abierta la cuenta se entera al instante (ADR 0066).
        $this->anuncio->ejecutar($sujeto, $sujetoId);

        // ADR 0100, punto D.14: toda cuenta (no el dron, que no tiene una) reenvía sola a revisión al completar
        // sus documentos — la regla de "cuándo" vive en el módulo dueño de la cuenta, que escucha este evento.
        if ($sujeto !== TipoSujeto::Dron) {
            event(new DocumentosDeSujetoActualizados($sujeto->value, $sujetoId, $usuarioId));
        }

        return $documento;
    }
}
