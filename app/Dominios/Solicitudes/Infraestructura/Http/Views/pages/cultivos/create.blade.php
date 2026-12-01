{{--
    Page: cultivos/create (GET /panel/cultivos/crear, panel.cultivos.create)
    Alta de un cultivo: el formulario vive en `_formulario.blade.php`, compartido con `edit.blade.php`.
    Gateada por `solicitudes.cultivo.gestionar`, verificado en el controlador.
--}}
<x-templates.panel-shell :title="__('solicitudes.cultivos.crear_titulo')" :tema="$tema">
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
        :vista-actual="__('solicitudes.cultivos.crear_titulo')"
    >
        @include('solicitudes::pages.cultivos._formulario')
    </x-templates.panel-layout>
</x-templates.panel-shell>
