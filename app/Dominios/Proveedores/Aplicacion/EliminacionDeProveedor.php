<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Compartido\Aplicacion\Bitacora\RedactarBitacora;
use App\Dominios\Notificaciones\Contratos\RedaccionDeAvisos;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Seguridad\Contratos\ParticipanteDeEliminacion;
use App\Dominios\Verificacion\Contratos\RetiroDeDocumentos;
use Illuminate\Support\Facades\DB;

/**
 * Lo que Proveedores aporta a la eliminación de una cuenta de proveedor o operador (ADR 0047, puntos 3 y 6): los operadores
 * vinculados activos de la empresa de la que la cuenta es titular la impiden (hay que liberarlos); al ejecutarla se borran los
 * documentos (con sus archivos, por {@see RetiroDeDocumentos}: desde la F-A del ADR 0100 `ver_documentos` es de `Verificacion`,
 * nunca de este módulo) y los datos personales de la ficha: razón social, documentos de identidad y fiscal, teléfono y licencia. La
 * ficha y su historial de estados se conservan porque los servicios y las calificaciones la referencian.
 */
final class EliminacionDeProveedor implements ParticipanteDeEliminacion
{
    public function __construct(private readonly RedaccionDeAvisos $avisos, private readonly RetiroDeDocumentos $documentos, private readonly RedactarBitacora $bitacora) {}

    public function impedimentos(int $usuarioId): array
    {
        $vinculados = Operador::query()
            ->whereIn('proveedor_id', $this->proveedores($usuarioId))
            ->where('usuario_id', '!=', $usuarioId)
            ->where('estado', 'aprobado')
            ->exists();

        return $vinculados ? ['operadores_vinculados'] : [];
    }

    public function alSolicitar(int $usuarioId): void {}

    public function anonimizar(int $usuarioId): void
    {
        $proveedores = $this->proveedores($usuarioId);
        $operadores = Operador::query()->where('usuario_id', $usuarioId)->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        $documentos = [
            ...$this->documentos->retirar(TipoSujetoProveedor::Proveedor->value, $proveedores),
            ...$this->documentos->retirar(TipoSujetoProveedor::Operador->value, $operadores),
        ];

        DB::table('prv_proveedores')->whereIn('id', $proveedores)->update([
            'razon_social' => __('seguridad.eliminacion.nombre_anonimo'),
            'documento_identidad' => null,
            'nombres' => null,
            'apellidos' => null,
            'empresa' => null,
            'documento_fiscal' => null,
            'telefono' => null,
        ]);

        $this->avisos->delRecurso('proveedor', $proveedores);
        $this->avisos->delRecurso('operador', $operadores);

        // La bitácora copió esos valores al darlos de alta o cambiarlos: se redactan también ahí (ADR 0047, punto 6).
        $this->bitacora->registros('prv_proveedores', $proveedores);
        $this->bitacora->registros('prv_operadores', $operadores);
        $this->bitacora->registros('ver_documentos', $documentos);
    }

    /** @return list<int> */
    private function proveedores(int $usuarioId): array
    {
        return Proveedor::query()->where('usuario_titular_id', $usuarioId)->pluck('id')->map(static fn ($id): int => (int) $id)->all();
    }
}
