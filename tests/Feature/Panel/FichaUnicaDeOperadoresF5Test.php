<?php

/*
 * Fase 5 de la reorganización del panel (ADR 0096): el ítem "Proveedores" desaparece del menú
 * y la ficha única de Operadores absorbe la del proveedor. Las rutas GET de Proveedores
 * redirigen con 301 Moved Permanently a la ficha del operador titular.
 */

use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;

it('redirige GET /panel/cuentas/proveedores/{id} a la ficha del operador titular con 301', function () {
    $proveedor = Proveedor::factory()
        ->withIndependiente()
        ->aprobado()
        ->create();

    $operador = Operador::query()
        ->where('proveedor_id', $proveedor->id)
        ->where('usuario_id', $proveedor->usuario_titular_id)
        ->firstOrFail();

    $this->get(route('panel.cuentas.proveedores.show', $proveedor))
        ->assertStatus(301)
        ->assertRedirect(route('panel.cuentas.operadores.show', $operador));
});

it('redirige a la cola de operadores si el proveedor no tiene titular', function () {
    $proveedor = Proveedor::factory()
        ->withTercero()
        ->pendiente()
        ->create(['usuario_titular_id' => null]);

    $this->get(route('panel.cuentas.proveedores.show', $proveedor))
        ->assertStatus(301)
        ->assertRedirect(route('panel.cuentas.operadores.index'));
});

it('el menú no expone Proveedores como ítem visible', function () {
    // F5: El ítem Proveedores está soft-deletado (deleted_at no nulo).
    $proveedoresItem = \DB::table('sec_menus')
        ->where('label', 'menu.cuentas.items.proveedores')
        ->withoutTrashed()
        ->first();

    expect($proveedoresItem)->toBeNull();
});
