<?php

namespace App\Dominios\Seguridad\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use Illuminate\Database\Eloquent\Model;

final class SecVeto extends Model
{
    use RegistraBitacora;

    protected $table = 'sec_vetos';

    protected $guarded = [];

    protected $casts = ['vetada_en' => 'datetime', 'vence_en' => 'datetime', 'retirado_en' => 'datetime'];
}
