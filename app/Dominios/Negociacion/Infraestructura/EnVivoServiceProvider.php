<?php

namespace App\Dominios\Negociacion\Infraestructura;

use App\Dominios\Negociacion\Contratos\OfertaVigenteDelProveedor;
use Illuminate\Support\ServiceProvider;

/** Cablea la autorización de los canales privados del socket (Reverb): el contrato de oferta vigente y `routes/channels.php`. */
final class EnVivoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OfertaVigenteDelProveedor::class, OfertaVigenteDelProveedorEloquent::class);
    }

    public function boot(): void
    {
        require base_path('routes/channels.php');
    }
}
