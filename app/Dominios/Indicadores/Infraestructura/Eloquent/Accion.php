<?php

namespace App\Dominios\Indicadores\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use Illuminate\Database\Eloquent\Model;

/** Lo que un administrador hizo sobre una cuenta: quién, cuándo, con qué motivo o texto. */
final class Accion extends Model
{
    use RegistraBitacora;

    protected $table = 'ind_acciones';

    protected $guarded = [];

    protected $casts = ['hasta' => 'datetime', 'cumplida_en' => 'datetime', 'created_at' => 'datetime'];
}
