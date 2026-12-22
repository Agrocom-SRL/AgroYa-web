{{--
    Page: propiedades/create (GET /panel/cuentas/propiedades/crear, panel.cuentas.propiedades.create)
    Alta a mano de una propiedad de un cliente que ya existe: el formulario real
    vive en `_formulario.blade.php`.

    Datos esperados (ver PropiedadesController::create()): la cáscara de
    CascaraPanel, más $clientes (array<int, string>, id => razón social) y
    $clienteElegido (?int).

    Gateada por `solicitudes.propiedad.crear`, verificado server-side.
--}}
<x-templates.panel-shell :title="__('solicitudes.propiedades.registrar_titulo')" :tema="$tema">
    <x-templates.panel-layout
        :menu="$menu"
        :roles="$roles"
        :rol-activo-id="$rolActivoId"
        :active-role-label="$activeRoleLabel"
        :user-name="$userName"
        :zona-horaria="$zonaHoraria ?? null"
        :notifications="$notifications"
        :menu-badges="$menuBadges"
        :version="$version"
        :vista-actual="__('solicitudes.propiedades.registrar_titulo')"
    >
        @include('solicitudes::pages.propiedades._formulario')
    </x-templates.panel-layout>
</x-templates.panel-shell>
