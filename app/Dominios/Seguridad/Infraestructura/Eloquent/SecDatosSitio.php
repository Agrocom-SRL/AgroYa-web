<?php

namespace App\Dominios\Seguridad\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use App\Dominios\Seguridad\Aplicacion\DatosPublicosDeLaEmpresa;

/**
 * Datos que solo usa el sitio público (Organización › «Sitio público»): WhatsApp
 * de soporte, ciudad, dominio público y fichas de las apps en las tiendas. Fila
 * única, todo opcional. Razón social y NIT son de {@see SecDatosFiscales};
 * nombre, correo, teléfono y dirección, de {@see SecDatosEmpresa}. El sitio los
 * junta en {@see DatosPublicosDeLaEmpresa}.
 *
 * No son secretos: `RegistraBitacora` audita los valores completos.
 *
 * @property string|null $whatsapp_soporte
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
        'whatsapp_soporte',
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
