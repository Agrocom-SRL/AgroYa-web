<?php

namespace App\Dominios\Verificacion\Aplicacion;

use App\Dominios\Compartido\Dominio\TipoDocumento;
use App\Dominios\Proveedores\Contratos\SujetosEquivalentesDeProveedor;
use App\Dominios\Verificacion\Aplicacion\MaquinaEstados\MaquinaEstadosDocumento;
use App\Dominios\Verificacion\Contratos\Eventos\DocumentoAprobado;
use App\Dominios\Verificacion\Contratos\VerificacionDocumental;
use App\Dominios\Verificacion\Dominio\EstadoDocumento;
use App\Dominios\Verificacion\Dominio\RequisitosDocumentales;
use App\Dominios\Verificacion\Dominio\TipoSujeto;
use App\Dominios\Verificacion\Infraestructura\Eloquent\Documento;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Qué documentos obligatorios le faltan hoy a un sujeto (política de
 * verificación). Lee los documentos y delega la regla en
 * {@see RequisitosDocumentales}; el catálogo de requisitos sale de
 * `config/proveedores.php`. El sujeto de un documento no siempre es el
 * propio: el titular de un proveedor que además es uno de sus propios
 * operadores (siempre el independiente; desde el ADR 0101 punto 3 también un
 * `tercero`/`propio` en ese mismo caso) es la misma persona en dos sujetos
 * ({@see SujetosEquivalentesDeProveedor}, un contrato de Proveedores — Verificacion
 * no conoce esa regla), así que acá se leen los documentos de todos
 * los sujetos equivalentes a `$sujeto`, no solo los suyos.
 */
final class EstadoDocumentalDeSujeto implements VerificacionDocumental
{
    public function __construct(
        private readonly SujetosEquivalentesDeProveedor $equivalentes,
        private readonly MaquinaEstadosDocumento $estados,
    ) {}

    /** @return list<TipoDocumento> */
    public function faltantesDe(TipoSujeto $sujeto, int $sujetoId, ?DateTimeImmutable $hoy = null): array
    {
        $hoy ??= new DateTimeImmutable('today');

        $documentos = $this->documentosDeLaPersona($sujeto, $sujetoId)
            ->get(['tipo', 'estado', 'vence_en'])
            ->map(static fn (Documento $documento): array => [
                'tipo' => $documento->tipo->value,
                'estado' => $documento->estado->value,
                'vence_en' => $documento->vence_en?->format('Y-m-d'),
            ])
            ->all();

        return $this->requisitos()->faltantes($sujeto, $documentos, $hoy);
    }

    public function faltantes(string $sujetoTipo, int $sujetoId): array
    {
        return array_map(
            static fn (TipoDocumento $tipo): string => $tipo->value,
            $this->faltantesDe(TipoSujeto::from($sujetoTipo), $sujetoId),
        );
    }

    public function sinSubir(string $sujetoTipo, int $sujetoId): array
    {
        return array_values(array_diff($this->faltantes($sujetoTipo, $sujetoId), $this->enRevision($sujetoTipo, $sujetoId)));
    }

    public function enRevision(string $sujetoTipo, int $sujetoId): array
    {
        return array_values(array_unique($this->documentosDeLaPersona(TipoSujeto::from($sujetoTipo), $sujetoId)
            ->where('estado', EstadoDocumento::EnRevision->value)
            ->get(['tipo'])
            ->map(static fn (Documento $documento): string => $documento->tipo->value)
            ->all()));
    }

    public function requisitosDe(string $sujetoTipo, int $sujetoId): array
    {
        $faltantes = $this->faltantes($sujetoTipo, $sujetoId);
        $versiones = $this->documentosDeLaPersona(TipoSujeto::from($sujetoTipo), $sujetoId)->orderByDesc('id')->get(['id', 'tipo', 'estado', 'motivo_rechazo']);
        $requisitos = [];

        foreach ($this->requisitos()->paraSujeto(TipoSujeto::from($sujetoTipo)) as $tipo) {
            $delTipo = $versiones->filter(static fn (Documento $documento): bool => $documento->tipo === $tipo);
            // Lo que espera revisión manda sobre un rechazo: la persona ya lo volvió a subir.
            $actual = $delTipo->first(static fn (Documento $documento): bool => $documento->estado === EstadoDocumento::EnRevision)
                ?? $delTipo->first(static fn (Documento $documento): bool => ! $documento->estado->esHistoria());

            $estado = match (true) {
                ! in_array($tipo->value, $faltantes, true) => 'aprobado',
                $actual?->estado === EstadoDocumento::EnRevision => 'pendiente_verificacion',
                $actual?->estado === EstadoDocumento::Rechazado => 'rechazado',
                default => 'sin_subir',
            };

            $requisitos[] = [
                'codigo' => $tipo->value,
                'estado' => $estado,
                'motivo_rechazo' => $estado === 'rechazado' ? $actual->motivo_rechazo : null,
            ];
        }

        return $requisitos;
    }

    public function aprobarEnRevision(string $sujetoTipo, int $sujetoId, int $actorUsuarioId): void
    {
        $pendientes = $this->documentosDeLaPersona(TipoSujeto::from($sujetoTipo), $sujetoId)
            ->where('estado', EstadoDocumento::EnRevision->value)
            ->lockForUpdate()
            ->get();

        foreach ($pendientes as $documento) {
            // Una versión que reemplaza a la vigente (ADR 0073): al aprobarla, la anterior pasa a historia,
            // igual que en `RevisarDocumento::aprobar()` (que esta cascada no llama: no reacciona hacia otro
            // módulo, eso ya lo resuelve quien aprueba al sujeto).
            $vigente = $documento->reemplaza_a_id === null ? null : Documento::query()->lockForUpdate()->find($documento->reemplaza_a_id);

            if ($vigente !== null && $vigente->estado === EstadoDocumento::Aprobado) {
                $this->estados->archivar($vigente);
            }

            $this->estados->aprobar($documento, $actorUsuarioId);

            event(new DocumentoAprobado($documento->id, $documento->sujeto_tipo->value, $documento->sujeto_id, $documento->tipo->value));
        }
    }

    public function aprobarRechazados(string $sujetoTipo, int $sujetoId, int $actorUsuarioId): void
    {
        $tipos = array_column(array_filter(
            $this->requisitosDe($sujetoTipo, $sujetoId),
            static fn (array $requisito): bool => $requisito['estado'] === 'rechazado',
        ), 'codigo');

        foreach ($tipos as $tipo) {
            $documento = $this->documentosDeLaPersona(TipoSujeto::from($sujetoTipo), $sujetoId)
                ->where('tipo', $tipo)
                ->where('estado', EstadoDocumento::Rechazado->value)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->firstOrFail();

            $this->estados->aprobar($documento, $actorUsuarioId, aprobacionTotal: true);

            event(new DocumentoAprobado($documento->id, $documento->sujeto_tipo->value, $documento->sujeto_id, $documento->tipo->value));
        }
    }

    /**
     * Los documentos del sujeto y de sus equivalentes (ver {@see SujetosEquivalentesDeProveedor}), en una sola
     * consulta.
     *
     * @return Builder<Documento>
     */
    private function documentosDeLaPersona(TipoSujeto $sujeto, int $sujetoId): Builder
    {
        $pares = $this->equivalentes->de($sujeto->value, $sujetoId);

        /** @var Builder<Documento> $consulta */
        $consulta = Documento::query()->where(function (Builder $interna) use ($pares): void {
            foreach ($pares as $par) {
                $interna->orWhere(function (Builder $grupo) use ($par): void {
                    $grupo->where('sujeto_tipo', $par['tipo'])->where('sujeto_id', $par['id']);
                });
            }
        });

        return $consulta;
    }

    public function requisitos(): RequisitosDocumentales
    {
        /** @var array<string, list<string>> $catalogo */
        $catalogo = config('proveedores.documentos_requeridos', RequisitosDocumentales::POR_DEFECTO);

        return new RequisitosDocumentales($catalogo);
    }
}
