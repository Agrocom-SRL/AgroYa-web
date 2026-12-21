<?php

namespace Tests\Feature\Panel;

use App\Dominios\Negociacion\Infraestructura\Eloquent\Reporte;
use App\Dominios\Reclamos\Infraestructura\Eloquent\Reclamo;
use App\Dominios\Soporte\Dominio\ParteDeTicket;
use App\Dominios\Soporte\Infraestructura\Eloquent\Ticket;
use Tests\DatabaseTestCase;

/**
 * Filtro Cliente / Operador en las pantallas de Atención (Soporte, Reclamos, Reportes del chat).
 * ADR 0096 F3.
 */
class AtencionFiltrosTest extends DatabaseTestCase
{
    public function test_soporte_filtra_por_tipo_de_cuenta(): void
    {
        // Preparar: 2 tickets, uno de cliente y uno de proveedor
        Ticket::factory()
            ->count(1)
            ->create(['tipo_cuenta' => ParteDeTicket::Cliente]);
        Ticket::factory()
            ->count(1)
            ->create(['tipo_cuenta' => ParteDeTicket::Proveedor]);

        // Actuar: filtrar por cliente
        $respuesta = $this->actingAs($this->administrador(), 'interno')
            ->get(route('panel.soporte.index', ['tipo_cuenta' => 'cliente']));

        // Verificar: solo ve el de cliente
        $respuesta->assertStatus(200);
        $respuesta->assertViewIs('soporte::pages.soporte.index');
        $this->assertCount(1, $respuesta['tickets']);
        $this->assertEquals(ParteDeTicket::Cliente, $respuesta['tickets'][0]->tipo_cuenta);
    }

    public function test_reclamos_filtra_por_quien_lo_abrió(): void
    {
        // Preparar: 2 reclamos, uno abierto por cliente y uno por proveedor
        Reclamo::factory()
            ->count(1)
            ->create(['abierta_por_rol' => 'cliente']);
        Reclamo::factory()
            ->count(1)
            ->create(['abierta_por_rol' => 'proveedor']);

        // Actuar: filtrar por proveedor
        $respuesta = $this->actingAs($this->administrador(), 'interno')
            ->get(route('panel.reclamos.index', ['abierta_por' => 'proveedor']));

        // Verificar: solo ve el del proveedor
        $respuesta->assertStatus(200);
        $respuesta->assertViewIs('reclamos::pages.reclamos.index');
        $this->assertCount(1, $respuesta['reclamos']);
        $this->assertEquals('proveedor', $respuesta['reclamos'][0]->abierta_por_rol);
    }

    public function test_reportes_del_chat_filtra_por_quién_reportó(): void
    {
        // Preparar: 2 reportes, uno de cliente y uno de proveedor
        Reporte::factory()
            ->count(1)
            ->create(['reportante_rol' => 'cliente']);
        Reporte::factory()
            ->count(1)
            ->create(['reportante_rol' => 'proveedor']);

        // Actuar: filtrar por cliente
        $respuesta = $this->actingAs($this->administrador(), 'interno')
            ->get(route('panel.reportes-chat.index', ['reportante_por' => 'cliente']));

        // Verificar: solo ve el del cliente
        $respuesta->assertStatus(200);
        $respuesta->assertViewIs('negociacion::pages.reportes-chat.index');
        $this->assertCount(1, $respuesta['reportes']);
        $this->assertEquals('cliente', $respuesta['reportes'][0]->reportante_rol);
    }

    public function test_soporte_sin_filtro_ve_ambos_tipos(): void
    {
        // Preparar: 2 tickets, uno de cliente y uno de proveedor
        Ticket::factory()
            ->count(1)
            ->create(['tipo_cuenta' => ParteDeTicket::Cliente]);
        Ticket::factory()
            ->count(1)
            ->create(['tipo_cuenta' => ParteDeTicket::Proveedor]);

        // Actuar: sin filtro
        $respuesta = $this->actingAs($this->administrador(), 'interno')
            ->get(route('panel.soporte.index'));

        // Verificar: ve ambos
        $respuesta->assertStatus(200);
        $this->assertCount(2, $respuesta['tickets']);
    }
}
