<?php

namespace App\Dominios\Solicitudes\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use Illuminate\Support\Carbon;

/**
 * Foto del avance de un trabajo (`sol_solicitud_avances`, ADR 0104): la sube el operador y la ve el cliente. El archivo
 * vive en el disco privado; al quitarla se borra el archivo y la fila queda marcada.
 *
 * @property int $id
 * @property string $uuid_cliente
 * @property int $solicitud_id
 * @property int $autor_usuario_id
 * @property string $archivo
 * @property string $hash
 * @property int $bytes
 * @property string|null $comentario
 * @property Carbon|null $avisado_en
 */
class AvanceDelTrabajo extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'sol_solicitud_avances';

    /** @var list<string> */
    protected $fillable = ['uuid_cliente', 'solicitud_id', 'autor_usuario_id', 'archivo', 'hash', 'bytes', 'comentario', 'avisado_en'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['solicitud_id' => 'integer', 'autor_usuario_id' => 'integer', 'bytes' => 'integer', 'avisado_en' => 'datetime'];
    }
}
