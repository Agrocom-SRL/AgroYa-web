{{--
    Page: cultivos/edit (GET /panel/cultivos/{cultivo}/editar, panel.cultivos.edit)
    Edición del nombre de un cultivo: mismo formulario que el alta.
    Gateada por `solicitudes.cultivo.gestionar`, verificado en el controlador.
--}}
<x-templates.panel-shell :title="__('solicitudes.cultivos.editar_titulo', ['cultivo' => $cultivo->nombre])" :tema="$tema">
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
        :vista-actual="__('solicitudes.cultivos.editar_titulo', ['cultivo' => $cultivo->nombre])"
    >
        @include('solicitudes::pages.cultivos._formulario')
    </x-templates.panel-layout>
</x-templates.panel-shell>
