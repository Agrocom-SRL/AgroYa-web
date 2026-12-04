<?php

namespace App\Dominios\Flota\Dominio;

/** Por qué un equipo no puede recibir ofertas hoy (especificación §5.2 y §6, elegibilidad). */
enum MotivoNoApto: string
{
    case ProveedorNoAprobado = 'proveedor_no_aprobado';
    case OperadorNoAprobado = 'operador_no_aprobado';
    case DronNoAprobado = 'dron_no_aprobado';
    case DocumentosOperadorVencidos = 'documentos_operador_incompletos';
    case FueraDeVigencia = 'fuera_de_vigencia';
}
