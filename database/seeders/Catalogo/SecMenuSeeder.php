<?php

namespace Database\Seeders\Catalogo;

use App\Dominios\Seguridad\Infraestructura\Eloquent\SecMenu;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecPermission;
use Illuminate\Database\Seeder;

/**
 * Catálogo del menú de tres niveles del panel (módulos raíz en el riel de nivel
 * 1, ítems hijos en el sidebar de nivel 2), según
 * `docs/especificacion/marketplace.md` §10.4: Inicio, Mercado, Cuentas, Verificación,
 * Atención, Seguridad y Sistema. El mercado de fumigación es de negociación: no hay trabajos
 * internos, cuadrillas, bases, personal propio, baterías ni fichas de dron.
 *
 * Corre en todos los entornos, producción incluida — igual que
 * `SeguridadSeeder`, del que depende (necesita `sec_permisos` sembrado).
 * Sin autor explícito (`created_by`/`updated_by` NULL): dato de catálogo.
 *
 * `label`/`descripcion` guardan CLAVES de `lang/es/menu.php` (ADR 0013).
 * `ruta` guarda nombres de ruta Laravel.
 *
 * Idempotente: `firstOrCreate` sobre `(label, padre_id)`. Una base ya sembrada
 * recibe el orden nuevo, Calificaciones movida a Mercado y las entradas retiradas dadas de baja
 * (soft delete, invariante 8): `Seeder::run()` nunca borra lo que ya no siembra.
 */
class SecMenuSeeder extends Seeder
{
    /** Entradas de módulos y pantallas que el marketplace no tiene (hojas primero, raíces después). */
    private const RETIRADAS = [
        // El mapa de Mercado (ADR 0069) lo reemplaza Inicio › Mapas (ADR 0080).
        'menu.solicitudes.items.mapa',
        // Operación interna: trabajos, sesiones, pausas, cuadrillas.
        'menu.operacion.items.orden_trabajo',
        'menu.operacion.items.trabajos',
        'menu.operacion.items.cuadrillas',
        'menu.operacion.items.seguimiento_vuelos',
        'menu.operacion.items.sesiones',
        'menu.operacion.items.pausas',
        'menu.operacion.items.mezclas',
        'menu.operacion.items.evidencias',
        'menu.operacion.items.ordenes',
        'menu.operacion.items.estadias',
        'menu.operacion.items.programacion',
        // Recursos propios: drones operativos, baterías, bases, personal, fichas.
        'menu.recursos.items.drones',
        'menu.recursos.items.baterias',
        'menu.recursos.items.bases',
        'menu.recursos.items.personal',
        'menu.recursos.items.personas',
        'menu.recursos.items.fichas_dron',
        'menu.recursos.items.vehiculos',
        'menu.recursos.items.generadores',
        'menu.recursos.items.equipos_trabajo',
        // Reportes técnicos y alertas operativas.
        'menu.reportes.items.tecnicos',
        'menu.reportes.items.alertas',
        'menu.reportes.items.comerciales',
        // Mantenimiento, finanzas y comercial retirados antes.
        'menu.mantenimiento.items.ordenes',
        'menu.mantenimiento.items.planes',
        'menu.mantenimiento.items.repuestos',
        'menu.mantenimiento.items.stock',
        'menu.financiero.items.gastos',
        'menu.financiero.items.combustible',
        'menu.financiero.items.rendiciones',
        'menu.financiero.items.devengos',
        'menu.financiero.items.planilla',
        'menu.financiero.items.anticipos',
        'menu.financiero.items.tarifas',
        'menu.financiero.items.facturas',
        'menu.comercial.items.campanias',
        'menu.comercial.items.clientes',
        'menu.comercial.items.contratos',
        'menu.comercial.items.propiedades',
        'menu.comercial.items.lotes',
        'menu.comercial.items.cultivos',
        'menu.comercial.items.reportes_cliente',
        // Tableros retirados con el cambio de enfoque.
        'menu.solicitudes.items.tablero',
        'menu.operacion.items.tablero',
        // Páginas del panel eliminadas (también su código): las apps salen por Play
        // Store y App Store, así que no hay versiones ni lista de dispositivos; el
        // auxiliar ya no existe; el equipo (operador + dron) no se administra desde una
        // pantalla.
        'menu.seguridad.items.dispositivos',
        'menu.seguridad.items.versiones_apk',
        'menu.sistema.items.versiones_apk',
        'menu.proveedores.items.auxiliares',
        'menu.proveedores.items.equipos_flota',
        // Zonas: el concepto está retirado (el mercado no tiene zonas ni restricción
        // geográfica; la pantalla, su ruta y su código ya no existen). Da de baja las
        // filas de menú que una base ya sembrada conserva.
        'menu.catalogos.items.zonas',
        'menu.sistema.items.zonas',
        // Cuentas sin celular verificado (ADR 0082 y 0086): con el acceso solo por código de correo
        // (ADR 0089) el celular ya no se verifica; la página y su código ya no existen.
        'menu.sistema.items.informe_cuentas_sin_telefono',
        // Proveedores (ADR 0096, F5): su ficha se absorbe en la de Operadores; sus rutas GET quedan
        // como redirección 301 (`database/migrations/2027_02_01_100000_retira_proveedores_del_menu.php`
        // hace lo mismo en una base ya sembrada).
        'menu.cuentas.items.proveedores',
        // Los módulos raíz, al final: ya sin hijos vivos.
        'menu.catalogos.label',
        'menu.operacion.label',
        'menu.recursos.label',
        'menu.reportes.label',
        'menu.mantenimiento.label',
        'menu.financiero.label',
        'menu.comercial.label',
    ];

    public function run(): void
    {
        // Inicio (ADR 0080): módulo con dos ítems, el tablero de siempre y el mapa general. Antes era un acceso directo
        // (módulo sin hijos con ruta propia): se le quita esa ruta y ese permiso, que pasan al ítem Tablero.
        $inicio = $this->modulo('inicio', 'home', 0);
        $this->desconectarRutaDeModulo($inicio);
        $mercado = $this->modulo('solicitudes', 'storefront', 1);
        // Cuentas (reorganización del panel, fase 1): es la fila del viejo módulo Proveedores, renombrada con su mismo id.
        $this->renombrarModulo('proveedores', 'cuentas');
        $cuentas = $this->modulo('cuentas', 'manage_accounts', 2);
        // Verificación: las bandejas de revisión de identidad de todas las cuentas.
        $verificacion = $this->modulo('verificacion', 'verified_user', 3);
        $atencion = $this->modulo('atencion', 'support_agent', 4);
        $seguridad = $this->modulo('seguridad', 'admin_panel_settings', 5);
        $sistema = $this->modulo('sistema', 'tune', 6);

        // Las pantallas que cambian de módulo conservan su fila (id, permiso y
        // bitácora intactos). El tablero vivía dentro de Mercado y de
        // «Operación»: su fila vieja se da de baja y Inicio ocupa su lugar.
        $this->mover('menu.solicitudes.items.clientes', 'menu.cuentas.items.clientes', $cuentas, 1);
        $this->mover('menu.solicitudes.items.reclamos', 'menu.atencion.items.reclamos', $atencion, 2);
        // Calificaciones vivió en Atención; opinar de un servicio es parte del
        // mercado y va en Mercado. Conserva su fila (id, permiso y bitácora).
        $this->mover('menu.atencion.items.calificaciones', 'menu.solicitudes.items.calificaciones', $mercado, 3);
        $this->mover('menu.seguridad.items.organizacion', 'menu.sistema.items.organizacion', $sistema, 2);
        $this->mover('menu.seguridad.items.configuracion', 'menu.sistema.items.configuracion', $sistema, 3);
        $this->mover('menu.solicitudes.items.avisos', 'menu.sistema.items.avisos', $sistema, 4);
        // Fase 1 de la reorganización del panel (`docs/diseno/reorganizacion-panel.md`): las cuentas juntas en Cuentas y la
        // cola de documentos en Verificación. La migración `2027_01_23_100000_reorganiza_el_menu_en_cuentas_y_verificacion` hace
        // lo mismo en una base ya sembrada.
        $this->mover('menu.atencion.items.clientes', 'menu.cuentas.items.clientes', $cuentas, 1);
        $this->mover('menu.proveedores.items.operadores', 'menu.cuentas.items.operadores', $cuentas, 2);
        $this->mover('menu.proveedores.items.proveedores', 'menu.cuentas.items.proveedores', $cuentas, 3);
        $this->mover('menu.proveedores.items.drones_flota', 'menu.cuentas.items.drones', $cuentas, 4);
        $this->mover('menu.proveedores.items.documentos', 'menu.verificacion.items.documentos', $verificacion, 1);
        $this->mover('menu.atencion.items.solicitudes_datos', 'menu.verificacion.items.cambios_de_datos', $verificacion, 2);
        $this->retirarEntradas(self::RETIRADAS);

        $this->item($inicio, 'inicio', 'tablero', 'dashboard', 1, ruta: 'panel.dashboard', codigoPermiso: 'seguridad.dashboard.ver');
        // Mismo permiso del listado de solicitudes: el mapa es esa lista vista sobre el terreno (ADR 0069 y 0080).
        $this->item($inicio, 'inicio', 'mapas', 'map', 2, ruta: 'panel.inicio.mapa.index', codigoPermiso: 'solicitudes.solicitud.ver');

        // Mercado (ADR 0027, 0031, 0033, 0039): el ciclo de la solicitud y su
        // medición. Cada ítem va gateado por el permiso de LISTADO (`ver`);
        // cancelar rige el botón de cada pantalla, no la visibilidad del ítem.
        // Las solicitudes primero (lo que se atiende a diario), luego las métricas y,
        // al final, lo que opinan los clientes y proveedores de cada servicio.
        $this->item($mercado, 'solicitudes', 'solicitudes', 'request_quote', 1, ruta: 'panel.solicitudes.index', codigoPermiso: 'solicitudes.solicitud.ver');
        // Mapa general (ADR 0080): el mapa de solicitudes y propiedades, accesible también desde Mercado con el mismo permiso de ver solicitudes.
        $this->item($mercado, 'solicitudes', 'mapa', 'map', 2, ruta: 'panel.inicio.mapa.index', codigoPermiso: 'solicitudes.solicitud.ver');
        $this->item($mercado, 'solicitudes', 'metricas', 'insights', 3, ruta: 'panel.metricas.index', codigoPermiso: 'metricas.panel.ver');
        $this->item($mercado, 'solicitudes', 'calificaciones', 'star', 5, ruta: 'panel.calificaciones.index', codigoPermiso: 'calificaciones.calificacion.ver');
        $this->item($mercado, 'solicitudes', 'sanciones', 'gavel', 7, ruta: 'panel.sanciones.index', codigoPermiso: 'calificaciones.sancion.ver');
        // Catálogo que la app del cliente usa como sugerencias al describir un terreno.
        $this->item($mercado, 'solicitudes', 'cultivos', 'grass', 6, ruta: 'panel.cultivos.index', codigoPermiso: 'solicitudes.cultivo.ver');

        // Cuentas: cada tipo de cuenta de las apps con su ficha (datos, estado y aprobación, documentos y contacto).
        // Proveedores (ADR 0096, F5) ya no es un ítem visible: su ficha se absorbe en la de Operadores y sus rutas
        // GET quedan como redirección 301 (no se siembran acá). Aprobar, suspender y eliminar rigen los botones
        // de la ficha, no la visibilidad del ítem.
        $this->item($cuentas, 'cuentas', 'clientes', 'agriculture', 1, ruta: 'panel.cuentas.clientes.index', codigoPermiso: 'solicitudes.cliente.ver');
        $this->item($cuentas, 'cuentas', 'operadores', 'sports_esports', 2, ruta: 'panel.cuentas.operadores.index', codigoPermiso: 'proveedores.operador.ver');
        // Propiedades (ADR 0096, F7): los terrenos del cliente, con sus fotos y sus solicitudes. Ocupa el
        // orden que dejó libre Proveedores al retirarse del menú (F5).
        $this->item($cuentas, 'cuentas', 'propiedades', 'landscape', 3, ruta: 'panel.cuentas.propiedades.index', codigoPermiso: 'solicitudes.propiedad.ver');
        $this->item($cuentas, 'cuentas', 'drones', 'airplanemode_active', 4, ruta: 'panel.cuentas.drones.index', codigoPermiso: 'flota.dron.ver');

        // Verificación: la cola de revisión de la selfie y el documento de todas las cuentas, con los permisos
        // `verificacion.documento.*` (ADR 0096, F4).
        $this->item($verificacion, 'verificacion', 'documentos', 'folder_open', 1, ruta: 'panel.verificacion.documentos.index', codigoPermiso: 'verificacion.documento.ver');
        // Cambios de datos personales (ADR 0088): lo que las personas piden corregir después de su única edición; se
        // revisa contra su identidad, como los documentos.
        // Fotos de drones (ADR 0096, F2b y F4; ADR 0091): la cola de las fotos de todos los drones, las que esperan
        // revisión primero, con el permiso propio `verificacion.foto_dron.ver`.
        $this->item($verificacion, 'verificacion', 'fotos_de_drones', 'photo_library', 2, ruta: 'panel.verificacion.fotos-de-drones.index', codigoPermiso: 'verificacion.foto_dron.ver');
        $this->item($verificacion, 'verificacion', 'cambios_de_datos', 'manage_accounts', 3, ruta: 'panel.verificacion.cambios-de-datos.index', codigoPermiso: 'seguridad.solicitud_datos.ver');

        // Atención: lo que las personas piden o reportan: tickets de soporte, reclamos y reportes del chat.
        $this->item($atencion, 'atencion', 'soporte', 'support_agent', 1, ruta: 'panel.soporte.index', codigoPermiso: 'soporte.ticket.ver');
        $this->item($atencion, 'atencion', 'reclamos', 'report', 2, ruta: 'panel.reclamos.index', codigoPermiso: 'reclamos.reclamo.ver');
        // Reportes del chat (ADR 0047): lo que las personas reportan de una conversación, para moderar.
        $this->item($atencion, 'atencion', 'reportes_chat', 'flag', 3, ruta: 'panel.reportes-chat.index', codigoPermiso: 'negociacion.reporte.ver');

        // Seguridad: quién es (usuarios), qué puede (permisos) y qué hizo (bitácora).
        $this->item($seguridad, 'seguridad', 'usuarios', 'group', 1, ruta: 'panel.usuarios.index', codigoPermiso: 'seguridad.usuario.ver');
        $this->item($seguridad, 'seguridad', 'roles', 'shield_person', 2, ruta: 'panel.roles.index', codigoPermiso: 'seguridad.rol.ver');
        $this->item($seguridad, 'seguridad', 'bitacora', 'history', 3, ruta: 'panel.bitacora.index', codigoPermiso: 'seguridad.bitacora.ver');

        // Sistema: la organización, los avisos del sistema (una herramienta de
        // auditoría: ven los de todas las cuentas) y la configuración, que se toca poco.
        $this->item($sistema, 'sistema', 'organizacion', 'apartment', 1, ruta: 'panel.organizacion.index', codigoPermiso: 'seguridad.organizacion.ver');
        $this->item($sistema, 'sistema', 'avisos', 'notifications_active', 2, ruta: 'panel.avisos.index', codigoPermiso: 'notificaciones.aviso.ver');
        $this->item($sistema, 'sistema', 'configuracion', 'tune', 3, ruta: 'panel.configuracion.index', codigoPermiso: 'seguridad.configuracion.ver');
        // Editor de documentos legales versionados (ADR 0099 punto 7): términos, privacidad, eliminación de
        // cuenta, preguntas frecuentes y soporte.
        $this->item($sistema, 'sistema', 'legal', 'gavel', 4, ruta: 'panel.organizacion.legal.index', codigoPermiso: 'seguridad.legal.ver');
    }

    /**
     * Da de baja (soft delete) las entradas del menú con esas claves de
     * `lang/es/menu.php`, una por una para que cada `delete()` pase por el
     * observer de bitácora.
     *
     * @param  list<string>  $labels
     */
    private function retirarEntradas(array $labels): void
    {
        SecMenu::query()
            ->whereIn('label', $labels)
            ->get()
            ->each(fn (SecMenu $entrada) => $entrada->delete());
    }

    /** Inicio dejó de ser un acceso directo: su fila ya no lleva ruta ni permiso propios (los lleva cada ítem). */
    private function desconectarRutaDeModulo(SecMenu $modulo): void
    {
        if ($modulo->ruta !== null || $modulo->permiso_id !== null) {
            $modulo->ruta = null;
            $modulo->permiso_id = null;
            $modulo->save();
        }
    }

    /** Renombra la fila de un módulo raíz (mismo id) si la clave nueva todavía no existe. */
    private function renombrarModulo(string $claveVieja, string $claveNueva): void
    {
        $fila = SecMenu::query()->whereNull('padre_id')->where('label', "menu.{$claveVieja}.label")->first();

        if ($fila === null || SecMenu::query()->whereNull('padre_id')->where('label', "menu.{$claveNueva}.label")->exists()) {
            return;
        }

        $fila->label = "menu.{$claveNueva}.label";
        $fila->descripcion = "menu.{$claveNueva}.descripcion";
        $fila->icono = 'manage_accounts';
        $fila->save();
    }

    private function modulo(string $clave, string $icono, int $orden): SecMenu
    {
        $fila = SecMenu::query()->firstOrCreate(
            ['label' => "menu.{$clave}.label", 'padre_id' => null],
            [
                'descripcion' => "menu.{$clave}.descripcion",
                'icono' => $icono,
                'ruta' => null,
                'orden' => $orden,
                'permiso_id' => null,
            ],
        );

        // El orden y el ícono de los módulos también se sincronizan (Cuentas y Verificación entraron en medio del riel).
        if ($fila->orden !== $orden || $fila->icono !== $icono) {
            $fila->orden = $orden;
            $fila->icono = $icono;
            $fila->save();
        }

        return $fila;
    }

    /**
     * Mueve un ítem YA COLGADO de un módulo a otro, conservando la fila —su
     * id, su ruta, su permiso y su bitácora— y renombrando la etiqueta al
     * namespace del módulo nuevo. Distinto de {@see migrar()}, que sube una
     * raíz suelta (`padre_id` nulo) del catálogo plano viejo: acá el ítem ya
     * cuelga de un módulo y lo que cambia es de cuál.
     *
     * Busca por el label viejo sin filtrar por padre y sale sin hacer nada si
     * no lo encuentra: en una base ya movida —o recién sembrada— el `item()`
     * que sigue la resuelve por el label nuevo, así que correr el seeder dos
     * veces no duplica el ítem ni deja el viejo colgando. Se guarda con
     * `save()`, no con un `update()` masivo, para que la mutación pase por el
     * observer de bitácora (invariante 9).
     */
    private function mover(string $labelViejo, string $labelNuevo, SecMenu $padre, int $orden): void
    {
        $fila = SecMenu::query()->where('label', $labelViejo)->first();

        if ($fila === null) {
            return;
        }

        $fila->label = $labelNuevo;
        $fila->padre_id = $padre->id;
        $fila->orden = $orden;
        $fila->save();
    }

    private function migrar(string $labelViejo, string $labelNuevo, SecMenu $padre, string $icono, int $orden): void
    {
        $fila = SecMenu::query()
            ->whereNull('padre_id')
            ->where('label', $labelViejo)
            ->first();

        if ($fila === null) {
            return;
        }

        $fila->label = $labelNuevo;
        $fila->padre_id = $padre->id;
        $fila->icono = $icono;
        $fila->orden = $orden;
        $fila->save();
    }

    /**
     * `firstOrCreate` para la fila; además, si ya existía como "botón sin
     * link" (pantalla todavía no construida cuando se sembró por primera
     * vez) y esta vuelta SÍ trae `ruta`/`codigoPermiso`, completa esos dos
     * campos — nunca pisa un valor que ya estaba seteado (ni por una vuelta
     * anterior del seeder ni por una edición manual). Necesario porque el
     * catálogo de ítems se siembra completo desde el principio (quinta
     * vuelta) con placeholders para las pantallas que todavía no existían;
     * activarlas más tarde no puede depender de truncar `sec_menus` — los
     * datos demo no se borran.
     */
    private function item(
        SecMenu $padre,
        string $claveModulo,
        string $claveItem,
        string $icono,
        int $orden,
        ?string $ruta = null,
        ?string $codigoPermiso = null,
        bool $requierePersona = false,
    ): SecMenu {
        $permissionId = $codigoPermiso === null
            ? null
            : SecPermission::query()->where('code', $codigoPermiso)->value('id');

        $fila = SecMenu::query()->firstOrCreate(
            ['label' => "menu.{$claveModulo}.items.{$claveItem}", 'padre_id' => $padre->id],
            [
                'icono' => $icono,
                'ruta' => $ruta,
                'orden' => $orden,
                'permiso_id' => $permissionId,
                'requiere_persona' => $requierePersona,
            ],
        );

        // La ruta se sincroniza cuando cambia (fase 1 de la reorganización: las pantallas de Cuentas y Verificación
        // cambiaron de nombre de ruta), no solo cuando faltaba.
        $activaRuta = $ruta !== null && $fila->ruta !== $ruta;
        $activaPermiso = $fila->permiso_id === null && $permissionId !== null;
        // A diferencia de `ruta`/`permiso_id`, estas dos SÍ se sincronizan
        // siempre: no son placeholders que el catálogo va completando, son
        // propiedades de la pantalla que el seeder define — una base ya
        // sembrada tiene que recibir el cambio sin que haya que truncar
        // `sec_menus` (los datos demo no se borran).
        //
        // `orden` se sumó a esa regla al insertar "Roles y permisos" en medio
        // del grupo Seguridad: sin sincronizarlo, un ítem nuevo solo podía ir
        // al final de su grupo, porque los ya sembrados conservaban su número
        // para siempre. Este seeder es la única fuente del orden del menú (no
        // hay pantalla que lo reordene), así que pisarlo es correcto y no
        // descarta ninguna edición de nadie.
        //
        // `icono` se sumó el 17/9/2026 (cambio de "Orden de Trabajo" de
        // fact_check a work_history): sin sincronizarlo, cambiar el ícono acá
        // no se reflejaba en una base ya sembrada — mismo motivo que `orden`.
        $ajustaRequisito = $fila->requiere_persona !== $requierePersona;
        $ajustaOrden = $fila->orden !== $orden;
        $ajustaIcono = $fila->icono !== $icono;

        if ($activaRuta || $activaPermiso || $ajustaRequisito || $ajustaOrden || $ajustaIcono) {
            $fila->ruta = $ruta ?? $fila->ruta;
            $fila->permiso_id ??= $permissionId;
            $fila->requiere_persona = $requierePersona;
            $fila->orden = $orden;
            $fila->icono = $icono;
            $fila->save();
        }

        return $fila;
    }
}
