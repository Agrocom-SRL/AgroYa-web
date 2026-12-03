<?php

namespace App\Dominios\Seguridad\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use App\Dominios\Seguridad\Aplicacion\DatosPublicosDeLaEmpresa;

/**
 * Datos públicos de la empresa (Sistema › Datos de la empresa): razón social,
 * NIT, canales de soporte, domicilio, ciudad, dirección web y fichas de las
 * apps en las tiendas. Fila única, todo opcional. Los lee el sitio público
 * por {@see DatosPublicosDeLaEmpresa}.
 *
 * No son secretos: `RegistraBitacora` audita los valores completos.
 *
 * @property string|null $razon_social
 * @property string|null $nit
 * @property string|null $correo_soporte
 * @property string|null $telefono_soporte
 * @property string|null $whatsapp_soporte
 * @property string|null $direccion
 * @property string|null $ciudad
 * @property string|null $url_publica
 * @property string|null $play_cliente_url
 * @property string|null $play_operador_url
 * @property string|null $appstore_cliente_url
 * @property string|null $appstore_operador_url
 */
final class SecDatosSitio extends ModeloDominio
{
    use RegistraBitacora;

    /** Los campos editables, en el orden del formulario. */
    public const CAMPOS = [
        'razon_social',
        'nit',
        'correo_soporte',
        'telefono_soporte',
        'whatsapp_soporte',
        'direccion',
        'ciudad',
        'url_publica',
        'play_cliente_url',
        'play_operador_url',
        'appstore_cliente_url',
        'appstore_operador_url',
    ];

    protected $table = 'sec_datos_sitio';

    /** @var list<string> */
    protected $fillable = self::CAMPOS;
}
