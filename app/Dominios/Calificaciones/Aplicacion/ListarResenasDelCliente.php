<?php

namespace App\Dominios\Calificaciones\Aplicacion;

use App\Dominios\Calificaciones\Dominio\AutorCalificacion;
use App\Dominios\Calificaciones\Dominio\EstadoCalificacion;
use App\Dominios\Calificaciones\Dominio\Excepciones\CalificacionInvalida;
use App\Dominios\Calificaciones\Dominio\SujetoCalificacion;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Calificacion;
use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Proveedores\Contratos\NombreVisibleDelProveedor;
use App\Dominios\Solicitudes\Contratos\ReputacionDeClientes;

/**
 * Las reseñas que recibe el cliente de la cuenta (`GET
 * /api/clientes/mi/calificaciones`, ADR 0051): cada calificación que un
 * proveedor le dio, con su puntaje, etiquetas, comentario, fecha y el nombre
 * visible de quien la escribió (el operador si la escribió un operador del
 * proveedor, si no la razón social del proveedor). El cliente ya conoce a ese
 * proveedor: solo se califica un servicio adjudicado y completado. Nunca salen
 * datos de contacto ni el documento del autor. Las ocultas por moderación no
 * se muestran. Parte del cliente de la cuenta (invariante 5): nunca ve las de
 * otro. Más recientes primero, de a 20.
 */
final class ListarResenasDelCliente
{
    public const POR_PAGINA = 20;

    public function __construct(
        private readonly NombreVisibleDelProveedor $nombreVisible,
        private readonly ReputacionDeClientes $clientes,
        private readonly LecturaProveedores $proveedores,
    ) {}

    /**
     * @return array{resenas: list<array{id: int, solicitud_id: int, autor: array{nombre: string}, estrellas: int, etiquetas: list<string>, comentario: string|null, creada_en: string|null}>, pagina: int, paginas: int, total: int}
     *
     * @throws CalificacionInvalida `sinCliente` (404) si la cuenta no tiene ficha de cliente.
     */
    public function ejecutar(int $usuarioId, int $pagina = 1): array
    {
        $clienteId = $this->clientes->clienteDeLaCuenta($usuarioId) ?? throw CalificacionInvalida::sinCliente();

        $visibles = array_map(fn (EstadoCalificacion $estado): string => $estado->value, array_filter(EstadoCalificacion::cases(), fn (EstadoCalificacion $estado): bool => $estado->laVeElCliente()));

        $paginada = Calificacion::query()
            ->where('cliente_id', $clienteId)
            ->where('autor_rol', AutorCalificacion::Proveedor->value)
            ->where('sujeto_tipo', SujetoCalificacion::Cliente->value)
            ->whereIn('estado', $visibles)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::POR_PAGINA, ['*'], 'page', max(1, $pagina));

        /** @var array<int, array<int, string>> $nombres por proveedor: usuario autor => nombre visible */
        $nombres = [];
        $resenas = [];

        foreach ($paginada->getCollection() as $calificacion) {
            /** @var Calificacion $calificacion */
            $resenas[] = [
                'id' => $calificacion->id,
                'solicitud_id' => $calificacion->solicitud_id,
                'autor' => ['nombre' => $this->autor($calificacion, $nombres)],
                'estrellas' => $calificacion->estrellas,
                'etiquetas' => $calificacion->etiquetas,
                'comentario' => $calificacion->comentario,
                'creada_en' => $calificacion->created_at?->toIso8601String(),
            ];
        }

        return [
            'resenas' => $resenas,
            'pagina' => $paginada->currentPage(),
            'paginas' => $paginada->lastPage(),
            'total' => $paginada->total(),
        ];
    }

    /**
     * El nombre visible de quien escribió la calificación: el operador del
     * proveedor si la escribió él, si no la razón social del proveedor. Solo el
     * nombre: ni teléfono, ni correo, ni documento.
     *
     * @param  array<int, array<int, string>>  $nombres
     */
    private function autor(Calificacion $calificacion, array &$nombres): string
    {
        $proveedorId = $calificacion->proveedor_id;

        if ($proveedorId === null) {
            return Texto::de('calificaciones.respuestas.autor_sin_nombre');
        }

        if (! isset($nombres[$proveedorId])) {
            $proveedor = $this->proveedores->proveedor($proveedorId);
            $porUsuario = [];

            if ($proveedor !== null) {
                foreach ($this->proveedores->operadoresDe($proveedorId) as $operador) {
                    if ($operador->usuarioId !== $proveedor->usuarioTitularId && trim($operador->nombre) !== '') {
                        $porUsuario[$operador->usuarioId] = $operador->nombre;
                    }
                }

                $porUsuario[0] = $this->nombreVisible->de($proveedor);
            }

            $nombres[$proveedorId] = $porUsuario;
        }

        return $nombres[$proveedorId][$calificacion->autor_usuario_id]
            ?? $nombres[$proveedorId][0]
            ?? Texto::de('calificaciones.respuestas.autor_sin_nombre');
    }
}
