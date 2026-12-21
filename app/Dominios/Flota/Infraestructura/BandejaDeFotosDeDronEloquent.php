<?php

namespace App\Dominios\Flota\Infraestructura;

use App\Dominios\Compartido\Infraestructura\Busqueda\BusquedaTexto;
use App\Dominios\Flota\Aplicacion\GestionarFotosDeDron;
use App\Dominios\Flota\Contratos\BandejaDeFotosDeDron;
use App\Dominios\Flota\Contratos\FotoDeDronNoRevisada;
use App\Dominios\Flota\Contratos\FotoEnBandeja;
use App\Dominios\Flota\Dominio\Excepciones\OperacionDeFlotaInvalida;
use App\Dominios\Flota\Infraestructura\Eloquent\Dron;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class BandejaDeFotosDeDronEloquent implements BandejaDeFotosDeDron
{
    private const array ESTADOS = ['en_revision', 'aprobada', 'rechazada'];

    private const int POR_PAGINA = 24;

    public function __construct(
        private readonly GestionarFotosDeDron $fotos,
        private readonly LecturaProveedores $proveedores,
    ) {}

    public function estados(): array
    {
        return self::ESTADOS;
    }

    public function listar(?string $estado, ?string $busqueda): LengthAwarePaginator
    {
        $estado = in_array($estado, self::ESTADOS, true) ? $estado : null;
        $busqueda = trim((string) $busqueda);

        $pagina = DB::table('flo_dron_fotos as f')
            ->join('flo_drones as d', 'd.id', '=', 'f.dron_id')
            ->whereNull('f.deleted_at')
            ->whereNull('d.deleted_at')
            ->when($estado !== null, fn ($consulta) => $consulta->where('f.estado', $estado))
            ->when($busqueda !== '', fn ($consulta) => $consulta->whereIn('f.dron_id', BusquedaTexto::aplicar(Dron::query(), ['marca', 'modelo'], $busqueda)->select('id')))
            ->orderByRaw("CASE f.estado WHEN 'en_revision' THEN 0 WHEN 'rechazada' THEN 1 ELSE 2 END")
            ->orderBy('f.created_at')
            ->orderBy('f.id')
            ->select(['f.id', 'f.dron_id', 'f.estado', 'f.archivo', 'f.motivo', 'f.created_at', 'd.marca', 'd.modelo', 'd.dueno_proveedor_id'])
            ->paginate(self::POR_PAGINA)
            ->withQueryString();

        $duenos = [];
        foreach ($pagina->getCollection()->pluck('dueno_proveedor_id')->unique() as $id) {
            $duenos[(int) $id] = $this->proveedores->proveedor((int) $id)->razonSocial ?? "#{$id}";
        }

        $pagina->setCollection($pagina->getCollection()->map(static fn (object $fila): FotoEnBandeja => new FotoEnBandeja(
            id: (int) $fila->id,
            dronId: (int) $fila->dron_id,
            dron: trim("{$fila->marca} {$fila->modelo}"),
            proveedor: $duenos[(int) $fila->dueno_proveedor_id] ?? '—',
            estado: (string) $fila->estado,
            archivo: (string) $fila->archivo,
            motivo: $fila->motivo,
            subidaEn: $fila->created_at === null ? null : Carbon::parse($fila->created_at),
        )));

        return $pagina;
    }

    public function revisar(int $revisorUsuarioId, int $fotoId, bool $aprobar, ?string $motivo): void
    {
        try {
            $this->fotos->revisar($revisorUsuarioId, $fotoId, $aprobar, $motivo);
        } catch (OperacionDeFlotaInvalida $excepcion) {
            throw new FotoDeDronNoRevisada($excepcion->getMessage(), 0, $excepcion);
        }
    }
}
