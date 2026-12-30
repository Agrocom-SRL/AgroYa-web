<?php

namespace Database\Seeders\Catalogo;

use App\Dominios\Seguridad\Infraestructura\Eloquent\SecPermission;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecRole;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecRolePermission;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUserRole;
use Illuminate\Database\Seeder;

/**
 * Catálogo de roles y permisos (HU-01, diseño `modulos-roles` §2): corre en
 * todos los entornos, producción incluida — sin roles ni permisos no hay con
 * qué autorizar al primer usuario.
 *
 * Roles del panel (ADR 0046, punto 4): siembra solo `administrador` (id 1, todos
 * los permisos del panel, siempre); el administrador crea, edita y
 * elimina los demás desde /panel/roles con `seguridad.rol.crear|editar|eliminar`
 * (reservados al administrador: ningún preset los incluye). Los roles `cliente`,
 * `proveedor` y `operador` son de ámbito `app`: TRANSITORIOS hasta la fase A5,
 * porque el token del dispositivo aún resuelve permisos por ellos; sus
 * permisos salen de `config/permisos_app.php`.
 *
 * Sin autor explícito (`created_by`/`updated_by` quedan NULL): a diferencia
 * del seeder Demo (que sí asigna un usuario autor porque simula un flujo de
 * negocio), esto es dato de catálogo — nadie "creó" el rol `administrador`, lo
 * sembró el sistema antes de que exista ningún usuario.
 *
 * Idempotente vía `firstOrCreate`: correrlo de nuevo no duplica filas ni
 * pisa `description`/`state` si ya fueron editados a mano. La excepción es el
 * administrador, cuya matriz no se edita: cada corrida le devuelve todo el
 * catálogo del panel.
 */
class SeguridadSeeder extends Seeder
{
    /** @var array<string, string> */
    private const ROLES_DEL_PANEL = [
        'administrador' => 'Administrador del panel: ve y hace todo, incluidos usuarios, roles y configuración.',
    ];

    /**
     * Roles de app: transitorios hasta la fase A5 (el token aún resuelve
     * permisos por rol). No tienen ninguna pantalla del panel.
     *
     * @var array<string, string>
     */
    private const ROLES_DE_APP = [
        'operador' => 'Operador de dron: ofrece, ejecuta los servicios adjudicados y sube las fotos desde la app.',
        'cliente' => 'Cliente del marketplace: solicita servicios de fumigación y califica al operador.',
        'proveedor' => 'Operador del marketplace: gestiona sus drones y sus documentos desde la app.',
    ];

    /** @var array<string, string> */
    private const PERMISOS = [
        // Seguridad: cuentas, roles, dispositivos, organización, configuración y bitácora.
        'seguridad.usuario.ver' => 'Ver el listado y la ficha de los usuarios',
        'seguridad.usuario.crear' => 'Crear una cuenta del panel y asignarle su rol (solo el administrador)',
        'seguridad.usuario.editar' => 'Editar los datos y el rol de una cuenta del panel (solo el administrador)',
        'seguridad.usuario.bloquear' => 'Bloquear o desbloquear el acceso de un usuario (no lo elimina)',
        'seguridad.usuario.eliminar' => 'Eliminar un usuario',
        'seguridad.usuario.asignar_rol_administrador' => 'Asignar o quitar el rol administrador a una cuenta del panel',
        'seguridad.rol.ver' => 'Ver el catálogo de roles y qué permisos tiene cada uno',
        'seguridad.rol.crear' => 'Crear un rol nuevo (nace sin permisos)',
        'seguridad.rol.editar' => 'Editar nombre, descripción y estado de un rol',
        'seguridad.rol.eliminar' => 'Eliminar un rol sin usuarios asignados',
        'seguridad.rol.asignar_permiso' => 'Otorgar y quitar permisos a un rol',
        'seguridad.dashboard.ver' => 'Ver el tablero del mercado',
        'seguridad.organizacion.ver' => 'Ver los datos de la empresa (Organización)',
        'seguridad.organizacion.editar' => 'Editar los datos fiscales de la empresa (pestaña Facturación)',
        // Documentos legales versionados (ADR 0099 punto 7): los crea también la migración
        // 2027_02_06_100030, que solo los asigna si los roles ya existen; en una base nueva
        // el administrador los recibe de este catálogo.
        'seguridad.legal.ver' => 'Ver los documentos legales versionados y su historial de versiones',
        'seguridad.legal.editar' => 'Crear un borrador de un documento legal y publicar una versión',
        'seguridad.configuracion.ver' => 'Ver la configuración del sistema (claves y tokens)',
        'seguridad.configuracion.editar' => 'Editar la configuración del sistema (claves y tokens)',
        'seguridad.cuenta_revision.gestionar' => 'Gestionar las cuentas de revisión de las tiendas',
        // Solicitudes de cambio de datos personales (ADR 0088, segundo paso): la cola del panel.
        'seguridad.solicitud_datos.ver' => 'Ver las solicitudes de cambio de datos personales, con el antes y el después',
        'seguridad.solicitud_datos.resolver' => 'Aprobar (aplica los datos) o rechazar con motivo una solicitud de cambio de datos personales',
        'seguridad.bitacora.ver' => 'Ver la bitácora de auditoría (quién hizo qué, cuándo y en qué zona horaria)',
        // Sesiones de dispositivos del usuario (ADR 0096 F6): ver y cerrar sesiones desde el panel.
        // Son datos de seguridad de la cuenta (sesiones, términos aceptados, eliminación), no el
        // expediente comercial que ya ve `*.cliente.ver` / `*.operador.ver` — permiso aparte.
        'seguridad.sesion.ver' => 'Ver las sesiones de dispositivo, los términos aceptados y el estado de eliminación de una cuenta de app',
        'seguridad.sesion.cerrar' => 'Cerrar una sesión activa de un usuario (revocación auditada)',
        // Proveedores y flota en el panel (ADR 0032): aprobar, suspender y dar de baja.
        'proveedores.proveedor.crear' => 'Registrar a un operador desde el panel (queda pendiente; quien lo registra no lo aprueba)',
        'proveedores.proveedor.cambiar_celular' => 'Cargar o corregir el celular con el que entra a su app una cuenta de operador (queda sin verificar y se cierran sus sesiones)',
        'proveedores.proveedor.cambiar_correo' => 'Cargar o corregir el correo con el que entra a su app una cuenta de operador (queda sin verificar y se cierran sus sesiones)',
        'proveedores.operador.cambiar_celular' => 'Cargar o corregir el celular con el que un operador entra a su app (queda sin verificar y se cierran sus sesiones)',
        'proveedores.operador.cambiar_correo' => 'Cargar o corregir el correo con el que un operador entra a su app (queda sin verificar y se cierran sus sesiones)',
        'flota.dron.crear' => 'Registrar a mano el dron de un operador (queda pendiente)',
        'proveedores.proveedor.ver' => 'Ver el listado y la ficha de operadores',
        'proveedores.proveedor.aprobar' => 'Aprobar o rechazar a un operador y rehabilitar a uno suspendido',
        'proveedores.proveedor.suspender' => 'Suspender a un operador, con motivo',
        'proveedores.proveedor.dar_baja' => 'Eliminar a un operador, con motivo',
        'proveedores.operador.ver' => 'Ver el listado y la ficha de operadores',
        'proveedores.operador.aprobar' => 'Aprobar o rechazar a un operador y rehabilitar a uno suspendido',
        'proveedores.operador.suspender' => 'Suspender a un operador, con motivo',
        'proveedores.operador.marcar_agrocom' => 'Marcar o quitar a un operador del equipo Agrocom',
        'proveedores.operador.dar_baja' => 'Eliminar a un operador, con motivo',
        'verificacion.documento.ver' => 'Ver los documentos por revisar y abrir su archivo en el visor (acceso restringido; cada apertura del original queda en la bitácora)',
        'verificacion.documento.descargar' => 'Descargar el ORIGINAL de un documento (queda en la bitácora: quién, qué y cuándo)',
        'verificacion.documento.eliminar' => 'Eliminar un documento, con motivo (borrado lógico: se retira el archivo y queda constancia en la bitácora de quién y cuándo, sin el contenido)',
        'verificacion.documento.cargar_oficina' => 'Subir desde la oficina los documentos de identidad de un cliente o un operador (quedan marcados como subidos por la oficina)',
        'verificacion.documento.revisar' => 'Aprobar o rechazar un documento, con motivo en el rechazo',
        'flota.dron.ver' => 'Ver el listado y la ficha de drones del marketplace',
        'flota.dron.aprobar' => 'Aprobar o rechazar un dron y rehabilitar a uno suspendido',
        'flota.dron.suspender' => 'Suspender un dron, con motivo',
        'flota.dron.dar_baja' => 'Eliminar un dron, con motivo',
        'verificacion.foto_dron.ver' => 'Ver la bandeja de fotos de drones que esperan revisión',
        'verificacion.foto_dron.revisar' => 'Aprobar o rechazar las fotos de un dron, con motivo en el rechazo',
        // Marketplace, lado app (token de dispositivo): lo que cada rol hace sobre lo SUYO. El alcance lo hacen los casos de uso; el permiso es la puerta.
        'proveedores.cuenta.gestionar' => 'Gestionar su propia cuenta de operador desde la app: drones y documentos',
        'proveedores.disponibilidad.gestionar' => 'Cambiar su propia disponibilidad (disponible, ocupado, en trabajo) para recibir o no avisos de nuevas solicitudes desde la app',
        'proveedores.cuenta.ver' => 'Ver, solo lectura, la cuenta de operador a la que pertenece y los drones de sus equipos desde la app',
        'proveedores.documento.cargar' => 'Cargar los documentos propios o de lo que uno registró',
        'solicitudes.cliente.gestionar' => 'Gestionar su propio perfil de cliente desde la app',
        'solicitudes.terreno.gestionar' => 'Registrar y consultar sus propias propiedades desde la app',
        'solicitudes.solicitud.gestionar' => 'Crear, consultar, publicar y cancelar sus propias solicitudes de servicio desde la app',
        // Solicitudes y clientes en el panel (ADR 0027): consulta, cancelación e intervención con motivo.
        'solicitudes.solicitud.ver' => 'Ver el listado y la ficha de las solicitudes de servicio',
        'solicitudes.solicitud.cancelar' => 'Cancelar una solicitud de servicio desde el panel, con motivo',
        // Lo crea y otorga también la migración 2027_02_15_100100, para las instalaciones existentes (ADR 0104).
        'solicitudes.solicitud.finalizar' => 'Finalizar desde el panel un trabajo que el operador no marcó como terminado, con motivo',
        'solicitudes.cliente.crear' => 'Registrar a un cliente desde el panel (persona o empresa con sus contactos)',
        'solicitudes.cliente.cambiar_celular' => 'Cargar o corregir el celular con el que un cliente entra a su app (queda sin verificar y se cierran sus sesiones)',
        'solicitudes.cliente.cambiar_correo' => 'Cargar o corregir el correo con el que un cliente entra a su app (queda sin verificar y se cierran sus sesiones)',
        'solicitudes.cliente.ver' => 'Ver el listado y la ficha de los clientes del marketplace',
        'solicitudes.cliente.aprobar' => 'Aprobar o rechazar a un cliente pendiente, con motivo en el rechazo',
        'solicitudes.cliente.suspender' => 'Suspender a un cliente o reactivarlo, con motivo',
        'solicitudes.propiedad.ver' => 'Ver el listado y la ficha de las propiedades de los clientes, con sus fotos',
        'solicitudes.propiedad.crear' => 'Registrar a mano una propiedad de un cliente que ya existe',
        'solicitudes.solicitud.ver_seguimiento' => 'Ver el chat entre el cliente y el operador de una solicitud',
        'solicitudes.cultivo.ver' => 'Ver el catálogo de cultivos que la app del cliente sugiere',
        'solicitudes.cultivo.gestionar' => 'Crear, renombrar, activar, desactivar y eliminar cultivos del catálogo',
        'notificaciones.aviso.ver' => 'Ver los avisos que el sistema envía a clientes, operadores y administradores',
        'solicitudes.solicitud.intervenir' => 'Cerrar la negociación de un operador sobre una solicitud, con motivo',
        // Negociación oferta-demanda (`negociacion-contrato.md`), lado app. El alcance lo hacen los casos de uso (un id ajeno es 404).
        'negociacion.mercado.ver' => 'Ver el mapa de solicitudes abiertas y su detalle antes de ofertar desde la app',
        'negociacion.oferta.proveedor' => 'Ofertar, contraofertar, aceptar, rechazar y retirar ofertas, y cancelar un servicio adjudicado, desde la app del operador',
        'negociacion.oferta.cliente' => 'Comparar las ofertas de sus solicitudes, contraofertar, aceptar y rechazar, desde la app del cliente',
        'negociacion.mensaje.usar' => 'Leer y escribir mensajes con la otra parte de un servicio adjudicado desde la app',
        'negociacion.preferencias.gestionar' => 'Activar o desactivar los avisos de la cuenta, y las nuevas solicitudes, desde la app',
        // Moderación del chat (ADR 0047, puntos 15 a 17): la cola de reportes del panel. Reportar y bloquear, desde la app, usan `negociacion.mensaje.usar`.
        'negociacion.reporte.ver' => 'Ver los reportes del chat y leer lo reportado mientras están abiertos',
        'negociacion.preferentes.gestionar' => 'Ver y cambiar la configuración de las solicitudes preferentes',
        'negociacion.reporte.resolver' => 'Resolver un reporte del chat: sin lugar, advertencia, ocultar el contenido o suspender la cuenta, con motivo',
        // Calificaciones (ADR 0031 y 0039): lado app y cola de moderación del panel.
        'calificaciones.calificacion.calificar_proveedor' => 'Calificar al operador de un servicio completado desde la app',
        'calificaciones.calificacion.calificar_cliente' => 'Calificar en privado al cliente de un servicio completado desde la app',
        'calificaciones.calificacion.ver_recibidas' => 'Ver las calificaciones que recibe su cuenta de operador desde la app',
        'calificaciones.calificacion.reportar' => 'Reportar desde la app una calificación recibida que considera abusiva',
        'calificaciones.calificacion.ver' => 'Ver las calificaciones y las que esperan moderación',
        'calificaciones.calificacion.moderar' => 'Ocultar o restablecer una calificación, con causa y motivo',
        'seguridad.cuenta.vetar' => 'Vetar una cuenta de las apps y quitar o renovar el veto',
        'seguridad.cuenta.eliminar' => 'Eliminar desde el panel una cuenta inactiva de las apps',
        'seguridad.cuenta.escribir' => 'Escribirle a una cuenta de las apps por la campana y push',
        'calificaciones.sancion.ver' => 'Ver las penalizaciones provisionales por rescisión y las restricciones de cuenta',
        'calificaciones.sancion.resolver' => 'Exonerar, confirmar o trasladar una penalización, y confirmar, rechazar o levantar una restricción de cuenta',
        // Reclamos (ADR 0033 y 0039): lado app, cola y resolución en el panel.
        'reclamos.reclamo.gestionar_cliente' => 'Abrir, argumentar, retirar y apelar un reclamo de su servicio desde la app del cliente',
        'reclamos.reclamo.gestionar_proveedor' => 'Abrir, argumentar, retirar y apelar un reclamo de su cuenta de operador desde la app',
        'reclamos.reclamo.ver' => 'Ver los reclamos, sus mensajes y su resolución',
        'reclamos.reclamo.atender' => 'Atender un reclamo, pedir información a las partes y escribirles como soporte',
        'reclamos.reclamo.resolver' => 'Resolver un reclamo o su apelación, con resultado, reembolso y motivo',
        // Tickets de soporte (ADR 0057): lado app, bandeja y atención en el panel.
        'soporte.ticket.gestionar' => 'Escribir a soporte, seguir el hilo, responder, cerrar y reabrir sus propios tickets desde la app',
        'soporte.ticket.ver' => 'Ver los tickets de soporte, su hilo y sus capturas',
        'soporte.ticket.atender' => 'Atender un ticket de soporte: tomarlo, responder, cerrarlo y reabrirlo',
        // Métricas del mercado en el panel (especificación §14).
        'metricas.panel.ver' => 'Ver las métricas del mercado: solicitudes, aceptación, calificación, tiempos de adjudicación e ingresos',
    ];

    /**
     * Permisos retirados del catálogo. Una base ya sembrada conserva la fila y
     * sus asignaciones, así que `run()` las da de baja de forma explícita
     * antes de sembrar:
     *
     * - `comercial.campo.*`: `Campo` deja de ser una entidad (ADR 0020).
     * - `finanzas.*`, `inventario.*` y `mantenimiento.*`: el marketplace no lleva
     *   planilla, contabilidad interna, inventario ni mantenimiento de flota
     *   (ADR 0029 y 0035).
     * - `operaciones.(trabajo|sesion|alerta|dron|pausa).*` y `personal.*`: el
     *   panel ya no administra trabajos, sesiones, pausas, alertas, drones
     *   operativos, bases, personal ni cuadrillas; la negociación y el
     *   seguimiento del servicio los ve el administrador en las solicitudes.
     * - `distribucion.version.autorizar`: las apps salen por Play Store y App
     *   Store; el panel ya no sube ni autoriza versiones del APK.
     * - `seguridad.dispositivo.*` y `flota.equipo.ver`: el panel ya no tiene las
     *   páginas Dispositivos ni Equipos; el token por dispositivo del login y el
     *   equipo (operador + dron) de la solicitud siguen en la API.
     * - `proveedores.auxiliar.*`: el auxiliar ya no existe en el sistema.
     * - `seguridad.usuario.asignar_rol_dueno`: el rol `dueno` sale del panel;
     *   lo reemplaza `seguridad.usuario.asignar_rol_administrador` (ADR 0046).
     * - `solicitudes.zona.*`: el mercado no tiene zonas (ADR 0045, punto 1); la
     *   pantalla Zonas y el catálogo se retiraron.
     * - `negociacion.seguimiento.*`, `negociacion.evidencia.subir`,
     *   `negociacion.pago.confirmar` y `negociacion.precio_final.confirmar`: la
     *   ejecución (inicio, avance, fotos, cierre, ubicación), el pago confirmado y el
     *   precio final por hectáreas ejecutadas salieron de la API (ADR 0052).
     * - `proveedores.documento.{ver,revisar,descargar,eliminar,cargar_oficina}` y
     *   `flota.dron.revisar_foto`: pasan a `verificacion.documento.*` y
     *   `verificacion.foto_dron.revisar` (ADR 0096, F4); la migración
     *   `unifica_los_permisos_de_verificacion` copia los otorgamientos vivos al
     *   permiso nuevo antes de dar de baja el viejo, así que ningún rol pierde acceso.
     * - `proveedores.operador.crear`: ya no se suman operadores a una cuenta (ADR 0117).
     *
     * @var list<string>
     */
    private const PERMISOS_RETIRADOS = [
        'proveedores.operador.crear',
        'negociacion.seguimiento.registrar',
        'negociacion.seguimiento.ver',
        'negociacion.evidencia.subir',
        'negociacion.pago.confirmar',
        'negociacion.precio_final.confirmar',
        'solicitudes.zona.ver',
        'solicitudes.zona.gestionar',
        'seguridad.usuario.asignar_rol_dueno',
        'seguridad.usuario.portal',
        'distribucion.version.autorizar',
        'seguridad.dispositivo.ver',
        'seguridad.dispositivo.revocar',
        'flota.equipo.ver',
        'proveedores.auxiliar.ver',
        'proveedores.auxiliar.aprobar',
        'proveedores.auxiliar.suspender',
        'proveedores.auxiliar.dar_baja',
        'proveedores.auxiliar.registrar',
        'operaciones.trabajo.crear',
        'operaciones.trabajo.editar',
        'comercial.cliente.ver',
        'comercial.cliente.crear',
        'comercial.cliente.editar',
        'comercial.cliente.eliminar',
        'comercial.propiedad.ver',
        'comercial.propiedad.crear',
        'comercial.propiedad.editar',
        'comercial.propiedad.eliminar',
        'comercial.contrato.ver',
        'comercial.contrato.crear',
        'comercial.contrato.editar',
        'comercial.contrato.cambiar_estado',
        'comercial.lote.ver',
        'comercial.lote.crear',
        'comercial.lote.editar',
        'comercial.lote.eliminar',
        'comercial.cultivo.ver',
        'comercial.cultivo.crear',
        'comercial.cultivo.editar',
        'comercial.cultivo.eliminar',
        'operaciones.orden.ver',
        'operaciones.orden.crear',
        'operaciones.orden.editar',
        'operaciones.orden.activar',
        'operaciones.orden.eliminar',
        'operaciones.orden.pausar',
        'operaciones.orden.cerrar',
        'operaciones.orden.cancelar',
        'operaciones.orden.asignar_equipos',
        'operaciones.estadia.ver',
        'operaciones.estadia.crear',
        'operaciones.estadia.editar',
        'operaciones.estadia.eliminar',
        'comercial.factura.ver',
        'comercial.factura.crear',
        'comercial.reporte.ver',
        'campania.campania.ver',
        'campania.campania.crear',
        'campania.campania.editar',
        'campania.campania.cambiar_estado',
        'campania.campania.eliminar',
        'comercial.campo.ver',
        'comercial.campo.crear',
        'comercial.campo.editar',
        'comercial.campo.eliminar',
        'finanzas.anticipo.crear',
        'finanzas.anticipo.eliminar',
        'finanzas.anticipo.ver',
        'finanzas.combustible.crear',
        'finanzas.combustible.eliminar',
        'finanzas.combustible.ver',
        'finanzas.devengo.ver',
        'finanzas.gasto.crear',
        'finanzas.gasto.eliminar',
        'finanzas.gasto.ver',
        'finanzas.planilla.aprobar',
        'finanzas.planilla.generar',
        'finanzas.planilla.ver',
        'finanzas.rendicion.aprobar',
        'finanzas.rendicion.crear',
        'finanzas.rendicion.presentar',
        'finanzas.rendicion.ver',
        'finanzas.tarifa.crear',
        'finanzas.tarifa.editar',
        'finanzas.tarifa.eliminar',
        'finanzas.tarifa.ver',
        'inventario.movimiento.crear',
        'inventario.movimiento.ver',
        'inventario.repuesto.crear',
        'inventario.repuesto.editar',
        'inventario.repuesto.eliminar',
        'inventario.repuesto.ver',
        'mantenimiento.generador.crear',
        'mantenimiento.generador.editar',
        'mantenimiento.generador.eliminar',
        'mantenimiento.generador.ver',
        'mantenimiento.orden.cerrar',
        'mantenimiento.orden.crear',
        'mantenimiento.orden.editar',
        'mantenimiento.orden.ver',
        'mantenimiento.plan.crear',
        'mantenimiento.plan.editar',
        'mantenimiento.plan.eliminar',
        'mantenimiento.plan.ver',
        'mantenimiento.vehiculo.crear',
        'mantenimiento.vehiculo.editar',
        'mantenimiento.vehiculo.eliminar',
        'mantenimiento.vehiculo.ver',
        'operaciones.trabajo.ver',
        'operaciones.trabajo.eliminar',
        'operaciones.sesion.validar',
        'operaciones.alerta.ver',
        'operaciones.alerta.atender',
        'operaciones.dron.ver',
        'operaciones.dron.crear',
        'operaciones.dron.editar',
        'operaciones.dron.eliminar',
        'operaciones.pausa.ver',
        'operaciones.pausa.registrar',
        'personal.base.ver',
        'personal.base.crear',
        'personal.base.editar',
        'personal.base.eliminar',
        'personal.persona.ver',
        'personal.persona.crear',
        'personal.persona.editar',
        'personal.persona.eliminar',
        'personal.persona.desempenio',
        'personal.equipo_trabajo.ver',
        'personal.equipo_trabajo.crear',
        'personal.equipo_trabajo.editar',
        'personal.equipo_trabajo.eliminar',
        'mantenimiento.bateria.ver',
        'mantenimiento.bateria.crear',
        'mantenimiento.bateria.editar',
        'mantenimiento.bateria.eliminar',
        'mantenimiento.ficha_dron.ver',
        'mantenimiento.ficha_dron.crear',
        'mantenimiento.ficha_dron.editar',
        'mantenimiento.ficha_dron.eliminar',
        // Permisos de verificación unificados (ADR 0096, F4): ver nota de arriba.
        'proveedores.documento.ver',
        'proveedores.documento.descargar',
        'proveedores.documento.eliminar',
        'proveedores.documento.cargar_oficina',
        'proveedores.documento.revisar',
        'flota.dron.revisar_foto',
    ];

    /**
     * Roles retirados del catálogo. Una base ya sembrada conserva la fila del
     * rol, sus permisos y sus asignaciones a usuarios, así que `run()` las da
     * de baja de forma explícita (soft delete, fila por fila):
     *
     * - `auxiliar`: el auxiliar ya no es un rol del sistema (ni usuario móvil ni
     *   cuenta del panel).
     * - `dueno`, `encargado_operaciones`, `jefe_campo`, `soporte`,
     *   `admin_plataforma` y `operario`: el panel siembra un solo rol,
     *   `administrador` (ADR 0046, punto 4). La migración
     *   `dos_roles_de_panel_y_ambito_de_roles_y_permisos` ya pasó a
     *   `administrador` a las cuentas que los tenían; esto cubre una base que
     *   los trae de nuevo (un restablecimiento, un seeder previo).
     *
     * @var list<string>
     */
    private const ROLES_RETIRADOS = [
        'auxiliar',
        'dueno',
        'encargado_operaciones',
        'jefe_campo',
        'soporte',
        'admin_plataforma',
        'operario',
    ];

    public function run(): void
    {
        foreach (self::PERMISOS_RETIRADOS as $codigoRetirado) {
            $this->retirarPermiso($codigoRetirado);
        }

        $permisos = collect(self::PERMISOS)->mapWithKeys(
            fn (string $description, string $code) => [$code => $this->permiso($code, $description)],
        );

        $roles = collect(self::ROLES_DEL_PANEL)->mapWithKeys(
            fn (string $description, string $name) => [$name => $this->rol($name, $description, 'panel')],
        )->merge(collect(self::ROLES_DE_APP)->mapWithKeys(
            fn (string $description, string $name) => [$name => $this->rol($name, $description, 'app')],
        ));

        // Los retirados se dan de baja con sus cuentas ya pasadas a administrador
        // (por la migración); si una base trae cuentas con un rol retirado y
        // todavía sin administrador, se las pasa antes de dar de baja el rol.
        foreach (self::ROLES_RETIRADOS as $nombreRetirado) {
            $this->retirarRol($nombreRetirado, $roles['administrador']);
        }

        // Administrador: todo el catálogo del panel, siempre. Su matriz no se
        // edita (AsignarPermisosRol lo rechaza), así que cada corrida repone lo que falte.
        $this->asignarTodo(
            $roles['administrador'],
            $permisos->filter(fn (SecPermission $permiso, string $codigo): bool => ! $this->esDeApp($codigo))->values()->all(),
        );

        // Roles de app (transitorios hasta A5): sus permisos salen de config/permisos_app.php.
        foreach (self::ROLES_DE_APP as $nombre => $_) {
            $this->asignar($roles[$nombre], $permisos->only(config("permisos_app.{$nombre}", []))->values()->all());
        }

        // El operador no entra al tablero del panel: una base ya sembrada
        // conserva ese otorgamiento y hay que quitarlo.
        $this->quitarAsignacion($roles['operador'], 'seguridad.dashboard.ver');
    }

    /** Si el código lo ejerce una cuenta de app (config/permisos_app.php). */
    private function esDeApp(string $codigo): bool
    {
        foreach ((array) config('permisos_app', []) as $codigos) {
            if (in_array($codigo, $codigos, true)) {
                return true;
            }
        }

        return false;
    }

    private function rol(string $name, string $description, string $ambito): SecRole
    {
        // `withTrashed()`: un rol eliminado desde el panel (uno creado por el administrador, por ejemplo) sigue
        // ocupando su nombre —el índice único no lo libera—, así que sembrar de nuevo no lo
        // resucita ni intenta crearlo otra vez.
        $rol = SecRole::withTrashed()->firstOrCreate(
            ['name' => $name],
            ['description' => $description, 'ambito' => $ambito, 'state' => true],
        );

        // El ámbito es del catálogo, no editable: se corrige en una base que ya traía el rol.
        if ($rol->ambito !== $ambito) {
            $rol->ambito = $ambito;
            $rol->save();
        }

        return $rol;
    }

    private function permiso(string $code, string $description): SecPermission
    {
        $ambito = $this->esDeApp($code) ? 'app' : 'panel';

        $permiso = SecPermission::query()->firstOrCreate(
            ['code' => $code],
            ['description' => $description, 'ambito' => $ambito, 'state' => true],
        );

        if ($permiso->ambito !== $ambito) {
            $permiso->ambito = $ambito;
            $permiso->save();
        }

        return $permiso;
    }

    /**
     * Otorga TODOS los permisos dados, también los que alguien quitó (fila
     * dada de baja): es el rol cuya matriz no se edita, así que "sembrar" es
     * "reponer".
     *
     * @param  list<SecPermission>  $permisos
     */
    private function asignarTodo(SecRole $rol, array $permisos): void
    {
        foreach ($permisos as $permiso) {
            $previo = SecRolePermission::withTrashed()
                ->where('rol_id', $rol->id)
                ->where('permiso_id', $permiso->id)
                ->first();

            if ($previo === null) {
                (new SecRolePermission(['rol_id' => $rol->id, 'permiso_id' => $permiso->id]))->save();

                continue;
            }

            if ($previo->trashed()) {
                $previo->restore();
            }
        }
    }

    /**
     * `withTrashed()`, no `query()`: una fila soft-deleteada (un dueño quitó
     * el permiso desde el panel, vía `AsignarPermisosRol`) YA EXISTE para
     * este par rol/permiso. Contar solo las vivas volvería a insertar el
     * otorgamiento en cada corrida —el mismo hueco que la tarea 64 pidió
     * cerrar ("no pisa en cada corrida lo que un dueño cambió")— porque el
     * índice único es parcial (`WHERE deleted_at IS NULL`) y no impide una
     * fila nueva. Sembrar es "otorgar si nunca se otorgó", nunca "reponer lo
     * que alguien quitó a propósito".
     *
     * @param  list<SecPermission>  $permisos
     */
    private function asignar(SecRole $rol, array $permisos): void
    {
        foreach ($permisos as $permiso) {
            $yaExiste = SecRolePermission::withTrashed()
                ->where('rol_id', $rol->id)
                ->where('permiso_id', $permiso->id)
                ->exists();

            if ($yaExiste) {
                continue;
            }

            (new SecRolePermission([
                'rol_id' => $rol->id,
                'permiso_id' => $permiso->id,
            ]))->save();
        }
    }

    /**
     * Inversa de {@see asignar()}: ahí "sembrar es otorgar si nunca se
     * otorgó, nunca reponer lo que alguien quitó"; acá es "retirar lo que ya
     * no debería estar", así que no se reusa ese método. Sacar la línea del
     * array `PERMISOS` (con `firstOrCreate`, que solo agrega) evita que una
     * instalación NUEVA cree el permiso, pero una base YA sembrada conserva
     * la fila y sus asignaciones en `sec_rol_permisos` — hay que
     * retirarlas de manera explícita.
     *
     * Soft delete (invariante 8 de CLAUDE.md): la fila de `sec_permisos` y
     * cada `sec_rol_permisos` que la referencia se borran una por una (no
     * un `update()` masivo), para que cada `delete()` pase por el observer
     * de bitácora. Idempotente: si el permiso ya está soft-deleteado (o
     * nunca existió, instalación nueva), `SecPermission::query()` no lo
     * encuentra y no hace nada.
     */
    private function retirarPermiso(string $code): void
    {
        $permiso = SecPermission::query()->where('code', $code)->first();

        if ($permiso === null) {
            return;
        }

        SecRolePermission::query()
            ->where('permiso_id', $permiso->id)
            ->get()
            ->each(fn (SecRolePermission $asignacion) => $asignacion->delete());

        $permiso->delete();
    }

    /**
     * Da de baja un rol y lo que cuelga de él: sus permisos asignados y sus
     * asignaciones a usuarios (soft delete, una por una para que cada
     * `delete()` pase por el observer de bitácora). Idempotente: si el rol ya
     * no existe, no hace nada.
     */
    private function retirarRol(string $name, SecRole $administrador): void
    {
        $rol = SecRole::query()->where('name', $name)->first();

        if ($rol === null) {
            return;
        }

        // Las cuentas del panel que lo tenían pasan a administrador antes de la baja del rol.
        if ($name !== 'auxiliar') {
            SecUserRole::query()
                ->where('rol_id', $rol->id)
                ->pluck('usuario_id')
                ->each(function (int|string $idUsuario) use ($administrador): void {
                    $tiene = SecUserRole::withTrashed()
                        ->where('usuario_id', $idUsuario)
                        ->where('rol_id', $administrador->id)
                        ->whereNull('deleted_at')
                        ->exists();

                    if (! $tiene) {
                        (new SecUserRole(['usuario_id' => (int) $idUsuario, 'rol_id' => $administrador->id]))->save();
                    }
                });
        }

        SecRolePermission::query()
            ->where('rol_id', $rol->id)
            ->get()
            ->each(fn (SecRolePermission $asignacion) => $asignacion->delete());

        SecUserRole::query()
            ->where('rol_id', $rol->id)
            ->get()
            ->each(fn (SecUserRole $asignacion) => $asignacion->delete());

        $rol->delete();
    }

    /** Quita un otorgamiento puntual (soft delete, por la bitácora de cada fila). */
    private function quitarAsignacion(SecRole $rol, string $code): void
    {
        $permisoId = SecPermission::query()->where('code', $code)->value('id');

        if ($permisoId === null) {
            return;
        }

        SecRolePermission::query()
            ->where('rol_id', $rol->id)
            ->where('permiso_id', $permisoId)
            ->get()
            ->each(fn (SecRolePermission $asignacion) => $asignacion->delete());
    }
}
