<?php

namespace App\Dominios\Verificacion\Dominio;

use App\Dominios\Compartido\Dominio\TipoDocumento;
use DateTimeImmutable;

/**
 * Documentos obligatorios por sujeto (política de verificación, ADR 0032) y la
 * regla de cuáles faltan. Pura: recibe el catálogo de requisitos (que la capa
 * de aplicación lee de la configuración, porque «el catálogo de documentos se
 * ajusta por parámetro») y los documentos del sujeto como datos simples.
 */
final class RequisitosDocumentales
{
    /** @var array<string, list<string>> Requisitos de la política vigente. */
    public const array POR_DEFECTO = [
        'proveedor' => ['selfie', 'cedula_anverso', 'cedula_reverso'],
        'operador' => ['selfie', 'cedula_anverso', 'cedula_reverso'],
        'dron' => [],
        'cliente' => ['selfie', 'cedula_anverso', 'cedula_reverso'],
    ];

    /**
     * Documentos históricos que cubren un requisito vigente (ADR 0098): el `documento_identidad` (carnet, licencia de
     * conducir o pasaporte) que un administrador aprobó a un cliente antes de pedir la cédula por los dos lados sigue
     * valiendo por el anverso y el reverso. Solo cuenta si está aprobado y vigente: uno en revisión o rechazado no cubre nada.
     *
     * @var array<string, array<string, string>>
     */
    public const array SUSTITUTOS = [
        'cliente' => [
            'cedula_anverso' => 'documento_identidad',
            'cedula_reverso' => 'documento_identidad',
        ],
    ];

    /** @param  array<string, list<string>>  $porSujeto */
    public function __construct(private readonly array $porSujeto = self::POR_DEFECTO) {}

    /** @return list<TipoDocumento> */
    public function paraSujeto(TipoSujeto $sujeto): array
    {
        return array_map(
            static fn (string $valor): TipoDocumento => TipoDocumento::from($valor),
            $this->porSujeto[$sujeto->value] ?? [],
        );
    }

    /**
     * Requisitos sin un documento aprobado y vigente a `$hoy`.
     *
     * @param  list<array{tipo: string, estado: string, vence_en: ?string}>  $documentos
     * @return list<TipoDocumento>
     */
    public function faltantes(TipoSujeto $sujeto, array $documentos, DateTimeImmutable $hoy): array
    {
        $vigentes = [];

        foreach ($documentos as $documento) {
            if (self::estaVigente($documento['estado'], self::venceEnQueAplica($documento), $hoy)) {
                $vigentes[$documento['tipo']] = true;
            }
        }

        $sustitutos = self::SUSTITUTOS[$sujeto->value] ?? [];

        return array_values(array_filter(
            $this->paraSujeto($sujeto),
            static fn (TipoDocumento $tipo): bool => ! isset($vigentes[$tipo->value])
                && ! (isset($sustitutos[$tipo->value]) && isset($vigentes[$sustitutos[$tipo->value]])),
        ));
    }

    /**
     * Requisitos que cubre un documento histórico aprobado y vigente ({@see self::SUSTITUTOS}): no se piden ni se muestran como pendientes.
     *
     * @param  list<array{tipo: string, estado: string, vence_en: ?string}>  $documentos
     * @return list<string> valores de `TipoDocumento`
     */
    public function cubiertosPorHistoricos(TipoSujeto $sujeto, array $documentos, DateTimeImmutable $hoy): array
    {
        $sustitutos = self::SUSTITUTOS[$sujeto->value] ?? [];
        $cubiertos = [];

        foreach ($sustitutos as $requisito => $historico) {
            foreach ($documentos as $documento) {
                if ($documento['tipo'] === $historico && self::estaVigente($documento['estado'], self::venceEnQueAplica($documento), $hoy)) {
                    $cubiertos[] = $requisito;
                    break;
                }
            }
        }

        return $cubiertos;
    }

    /** Un documento cuenta solo si está aprobado y no venció (el día de vencimiento aún vale). */
    public static function estaVigente(string $estado, ?string $venceEn, DateTimeImmutable $hoy): bool
    {
        if ($estado !== EstadoDocumento::Aprobado->value) {
            return false;
        }

        return $venceEn === null || $venceEn >= $hoy->format('Y-m-d');
    }

    /**
     * El `vence_en` que de verdad aplica a un documento (ADR 0100, punto 15): si su tipo no vence —hoy, ningún
     * documento de identidad vence—, un `vence_en` que haya quedado grabado de antes no cuenta para nada, ni para
     * marcarlo vencido ni para pedirlo de nuevo. Un tipo retirado del catálogo (`tryFrom` no lo reconoce, como la
     * licencia de conducir histórica) no se toca: conserva su `vence_en` tal cual llegó.
     *
     * @param  array{tipo: string, estado: string, vence_en: ?string}  $documento
     */
    private static function venceEnQueAplica(array $documento): ?string
    {
        $tipo = TipoDocumento::tryFrom($documento['tipo']);

        return ($tipo === null || $tipo->vence()) ? $documento['vence_en'] : null;
    }
}
