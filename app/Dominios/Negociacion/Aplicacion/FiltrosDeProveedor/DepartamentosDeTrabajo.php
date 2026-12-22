<?php

namespace App\Dominios\Negociacion\Aplicacion\FiltrosDeProveedor;

use App\Dominios\Negociacion\Dominio\Excepciones\NegociacionInvalida;

/**
 * «Departamentos donde trabajo» (ADR 0099, B): los códigos de dos dígitos del catálogo donde el operador acepta trabajo. Una
 * solicitud le avisa solo si es de uno de ellos o si el cliente la amplió a otros departamentos. Sin declarar nada (cuenta que
 * aún no eligió), `null` o una lista vacía (quitar todos) no restringe: avisa de cualquier departamento, igual que si nunca
 * hubiera elegido. Reemplaza a los departamentos excluidos y a las macrorregiones.
 */
final class DepartamentosDeTrabajo implements FiltroDeProveedor
{
    public const string CLAVE = 'departamentos_trabajo';

    public function clave(): string
    {
        return self::CLAVE;
    }

    public function tipo(): string
    {
        return 'departamentos';
    }

    public function porDefecto(): mixed
    {
        return [];
    }

    public function normalizar(mixed $valor): mixed
    {
        if ($valor === null || $valor === []) {
            return null;
        }

        if (! is_array($valor) || ! array_is_list($valor)) {
            throw NegociacionInvalida::dato('filtro_invalido', 'nuevas_solicitudes.'.self::CLAVE);
        }

        $codigos = [];

        foreach ($valor as $codigo) {
            if (! is_string($codigo) || preg_match('/^\d{2}$/', $codigo) !== 1) {
                throw NegociacionInvalida::dato('filtro_invalido', 'nuevas_solicitudes.'.self::CLAVE);
            }

            $codigos[$codigo] = $codigo;
        }

        return array_values($codigos);
    }

    public function admite(mixed $valor, SolicitudParaAviso $solicitud): bool
    {
        $departamento = $solicitud->departamentoCodigo;

        return $solicitud->ampliaAOtrosDepartamentos || $departamento === null || in_array($departamento, (array) $valor, true);
    }
}
