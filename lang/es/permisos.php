<?php

use App\Dominios\Seguridad\Infraestructura\Http\Presentacion\EtiquetaDePermiso;

/**
 * Catálogo de nombres legibles del RBAC (ADR 0013): un nombre humano por cada
 * código de `sec_permisos` (`database/seeders/Catalogo/SeguridadSeeder.php`,
 * constante `PERMISOS`) y un nombre humano por cada módulo de esos códigos
 * (el primer segmento, `modulo.entidad.accion`).
 *
 * Es un arreglo PLANO, no anidado: las claves de permiso llevan puntos
 * (`seguridad.usuario.ver`) y `__('permisos.seguridad.usuario.ver')` las
 * interpretaría como tres niveles de anidación en vez de una sola clave. Por
 * eso nadie llama `__()` con un código de permiso — el punto único de lectura
 * es {@see EtiquetaDePermiso},
 * que lee `trans('permisos.nombres')` y `trans('permisos.modulos')` (dos
 * segmentos, sin conflicto) y cae al código técnico si falta la entrada.
 *
 * Nunca «proveedor» ni «dueño»: toda cuenta de campo es un operador. Nunca
 * «terreno»: es una propiedad. Tuteo neutro, infinitivo y concreto.
 *
 * Un permiso nuevo en `SeguridadSeeder::PERMISOS` sin su entrada acá rompe
 * `tests/Unit/Seguridad/EtiquetasDePermisosTest.php`.
 */
return [

    'nombres' => [
        // Seguridad: cuentas del panel, roles, dispositivos, organización, configuración y bitácora.
        'seguridad.usuario.ver' => 'Ver los usuarios del panel',
        'seguridad.usuario.crear' => 'Crear una cuenta del panel',
        'seguridad.usuario.editar' => 'Editar los datos y el rol de una cuenta del panel',
        'seguridad.usuario.bloquear' => 'Bloquear o desbloquear el acceso de un usuario del panel',
        'seguridad.usuario.eliminar' => 'Eliminar un usuario del panel',
        'seguridad.usuario.asignar_rol_administrador' => 'Asignar o quitar el rol administrador a una cuenta del panel',
        'seguridad.cuenta.vetar' => 'Vetar una cuenta de las apps y quitar o renovar el veto',
        'seguridad.cuenta.eliminar' => 'Eliminar una cuenta inactiva de las apps',
        'seguridad.cuenta.escribir' => 'Escribirle a una cuenta de las apps',
        'seguridad.rol.ver' => 'Ver el catálogo de roles y sus permisos',
        'seguridad.rol.crear' => 'Crear un rol nuevo',
        'seguridad.rol.editar' => 'Editar el nombre, la descripción y el estado de un rol',
        'seguridad.rol.eliminar' => 'Eliminar un rol sin usuarios asignados',
        'seguridad.rol.asignar_permiso' => 'Otorgar o quitar permisos a un rol',
        'seguridad.dashboard.ver' => 'Ver el tablero de inicio',
        'seguridad.organizacion.ver' => 'Ver los datos de la empresa',
        'seguridad.organizacion.editar' => 'Editar los datos fiscales de la empresa',
        'seguridad.legal.ver' => 'Ver los documentos legales y su historial de versiones',
        'seguridad.legal.editar' => 'Crear un borrador y publicar una versión de un documento legal',
        'seguridad.configuracion.ver' => 'Ver la configuración del sistema',
        'seguridad.configuracion.editar' => 'Editar la configuración del sistema',
        'seguridad.cuenta_revision.gestionar' => 'Gestionar las cuentas de revisión de las tiendas',
        'seguridad.solicitud_datos.ver' => 'Ver las solicitudes de cambio de datos personales',
        'seguridad.solicitud_datos.resolver' => 'Aprobar o rechazar una solicitud de cambio de datos personales',
        'seguridad.bitacora.ver' => 'Ver la bitácora de auditoría',
        'seguridad.sesion.ver' => 'Ver las sesiones de dispositivo abiertas de una cuenta',
        'seguridad.sesion.cerrar' => 'Cerrar una sesión de dispositivo abierta',

        // Operadores y drones del mercado: altas, aprobación, suspensión y baja.
        'proveedores.proveedor.crear' => 'Registrar a un operador desde el panel',
        'proveedores.proveedor.cambiar_celular' => 'Cambiar el celular con el que un operador entra a su app',
        'proveedores.proveedor.cambiar_correo' => 'Cambiar el correo con el que un operador entra a su app',
        'proveedores.operador.cambiar_celular' => 'Cambiar el celular con el que un operador entra a su app',
        'proveedores.operador.cambiar_correo' => 'Cambiar el correo con el que un operador entra a su app',
        'flota.dron.crear' => 'Registrar a mano el dron de un operador',
        'proveedores.proveedor.ver' => 'Ver el listado y la ficha de operadores',
        'proveedores.proveedor.aprobar' => 'Aprobar o rechazar a un operador y rehabilitar a uno suspendido',
        'proveedores.proveedor.suspender' => 'Suspender a un operador, con motivo',
        'proveedores.proveedor.dar_baja' => 'Eliminar a un operador, con motivo',
        'proveedores.operador.ver' => 'Ver el listado y la ficha de operadores',
        'proveedores.operador.aprobar' => 'Aprobar o rechazar a un operador y rehabilitar a uno suspendido',
        'proveedores.operador.suspender' => 'Suspender a un operador, con motivo',
        'proveedores.operador.marcar_agrocom' => 'Marcar o quitar a un operador del equipo Agrocom',
        'proveedores.operador.dar_baja' => 'Eliminar a un operador, con motivo',
        'flota.dron.ver' => 'Ver el listado y la ficha de drones del mercado',
        'flota.dron.aprobar' => 'Aprobar o rechazar un dron y rehabilitar a uno suspendido',
        'flota.dron.suspender' => 'Suspender un dron, con motivo',
        'flota.dron.dar_baja' => 'Eliminar un dron, con motivo',

        // Verificación: documentos de identidad y fotos de dron en revisión.
        'verificacion.documento.ver' => 'Ver los documentos por revisar y abrir su archivo',
        'verificacion.documento.descargar' => 'Descargar el original de un documento',
        'verificacion.documento.eliminar' => 'Eliminar un documento, con motivo',
        'verificacion.documento.cargar_oficina' => 'Subir desde la oficina los documentos de identidad de un cliente o un operador',
        'verificacion.documento.revisar' => 'Aprobar o rechazar un documento, con motivo en el rechazo',
        'verificacion.foto_dron.ver' => 'Ver la bandeja de fotos de drones que esperan revisión',
        'verificacion.foto_dron.revisar' => 'Aprobar o rechazar las fotos de un dron, con motivo en el rechazo',

        // Marketplace del lado app (cuenta propia): lo que cada cuenta hace sobre lo suyo.
        'proveedores.cuenta.gestionar' => 'Gestionar su propia cuenta de operador desde la app',
        'proveedores.disponibilidad.gestionar' => 'Cambiar su propia disponibilidad para recibir avisos de solicitudes',
        'proveedores.cuenta.ver' => 'Ver, solo lectura, la cuenta de operador a la que pertenece desde la app',
        'proveedores.documento.cargar' => 'Cargar sus propios documentos o los de lo que registró',
        'solicitudes.cliente.gestionar' => 'Gestionar su propio perfil de cliente desde la app',
        'solicitudes.terreno.gestionar' => 'Registrar y consultar sus propias propiedades desde la app',
        'solicitudes.solicitud.gestionar' => 'Crear, consultar, publicar y cancelar sus propias solicitudes de servicio',

        // Clientes y solicitudes en el panel: consulta, cancelación e intervención con motivo.
        'solicitudes.solicitud.ver' => 'Ver el listado y la ficha de las solicitudes de servicio',
        'solicitudes.solicitud.cancelar' => 'Cancelar una solicitud de servicio, con motivo',
        'solicitudes.solicitud.finalizar' => 'Finalizar un trabajo que el operador no marcó como terminado, con motivo',
        'solicitudes.cliente.crear' => 'Registrar a un cliente desde el panel',
        'solicitudes.cliente.cambiar_celular' => 'Cambiar el celular con el que un cliente entra a su app',
        'solicitudes.cliente.cambiar_correo' => 'Cambiar el correo con el que un cliente entra a su app',
        'solicitudes.cliente.ver' => 'Ver el listado y la ficha de los clientes del mercado',
        'solicitudes.cliente.aprobar' => 'Aprobar o rechazar a un cliente pendiente, con motivo en el rechazo',
        'solicitudes.cliente.suspender' => 'Suspender a un cliente o reactivarlo, con motivo',
        'solicitudes.propiedad.ver' => 'Ver el listado y la ficha de las propiedades de los clientes, con sus fotos',
        'solicitudes.propiedad.crear' => 'Registrar a mano una propiedad de un cliente que ya existe',
        'solicitudes.solicitud.ver_seguimiento' => 'Ver el chat entre el cliente y el operador de una solicitud',
        'solicitudes.cultivo.ver' => 'Ver el catálogo de cultivos que sugiere la app del cliente',
        'solicitudes.cultivo.gestionar' => 'Crear, renombrar, activar, desactivar y eliminar cultivos del catálogo',
        'solicitudes.solicitud.intervenir' => 'Cerrar la negociación de un operador sobre una solicitud, con motivo',

        // Sistema: avisos del sistema.
        'notificaciones.aviso.ver' => 'Ver los avisos que el sistema envía a clientes, operadores y administradores',

        // Negociación oferta-demanda, lado app, y moderación del chat en el panel.
        'negociacion.mercado.ver' => 'Ver el mapa de solicitudes abiertas y su detalle antes de ofertar',
        'negociacion.oferta.proveedor' => 'Ofertar, contraofertar, aceptar, rechazar y retirar ofertas, y cancelar un servicio adjudicado, como operador',
        'negociacion.oferta.cliente' => 'Comparar ofertas, contraofertar, aceptar y rechazar, como cliente',
        'negociacion.mensaje.usar' => 'Leer y escribir mensajes con la otra parte de un servicio adjudicado',
        'negociacion.preferencias.gestionar' => 'Activar o desactivar los avisos de la cuenta y de nuevas solicitudes',
        'negociacion.preferentes.gestionar' => 'Configurar las solicitudes preferentes',
        'negociacion.reporte.ver' => 'Ver los reportes del chat y leer lo reportado mientras están abiertos',
        'negociacion.reporte.resolver' => 'Resolver un reporte del chat, con motivo',

        // Calificaciones: lado app y cola de moderación en el panel.
        'calificaciones.calificacion.calificar_proveedor' => 'Calificar al operador de un servicio completado',
        'calificaciones.calificacion.calificar_cliente' => 'Calificar en privado al cliente de un servicio completado',
        'calificaciones.calificacion.ver_recibidas' => 'Ver las calificaciones que recibe como operador',
        'calificaciones.calificacion.reportar' => 'Reportar una calificación recibida que considera abusiva',
        'calificaciones.calificacion.ver' => 'Ver las calificaciones y las que esperan moderación',
        'calificaciones.calificacion.moderar' => 'Ocultar o restablecer una calificación, con causa y motivo',
        'calificaciones.sancion.ver' => 'Ver las penalizaciones provisionales y las restricciones de cuenta',
        'calificaciones.sancion.resolver' => 'Decidir una penalización o una restricción de cuenta',

        // Reclamos: lado app y cola de resolución en el panel.
        'reclamos.reclamo.gestionar_cliente' => 'Abrir, argumentar, retirar y apelar un reclamo como cliente',
        'reclamos.reclamo.gestionar_proveedor' => 'Abrir, argumentar, retirar y apelar un reclamo como operador',
        'reclamos.reclamo.ver' => 'Ver los reclamos, sus mensajes y su resolución',
        'reclamos.reclamo.atender' => 'Atender un reclamo y escribir a las partes como soporte',
        'reclamos.reclamo.resolver' => 'Resolver un reclamo o su apelación, con resultado y motivo',

        // Tickets de soporte: lado app, bandeja y atención en el panel.
        'soporte.ticket.gestionar' => 'Escribir a soporte, seguir, cerrar y reabrir sus propios tickets',
        'soporte.ticket.ver' => 'Ver los tickets de soporte, su hilo y sus capturas',
        'soporte.ticket.atender' => 'Atender un ticket de soporte: tomarlo, responder, cerrarlo y reabrirlo',

        // Métricas del mercado.
        'metricas.panel.ver' => 'Ver las métricas del mercado',
    ],

    /**
     * Nombre legible del primer segmento de un código de permiso
     * (`modulo.entidad.accion`). No es el módulo del MENÚ (ver
     * `lang/es/menu.php`): agrupa por el prefijo del código técnico, que es
     * lo que necesita cualquier pantalla que recorra el catálogo plano.
     */
    'modulos' => [
        'seguridad' => 'Seguridad',
        'proveedores' => 'Operadores',
        'flota' => 'Drones',
        'verificacion' => 'Verificación',
        'solicitudes' => 'Clientes y solicitudes',
        'notificaciones' => 'Avisos',
        'negociacion' => 'Negociación',
        'calificaciones' => 'Calificaciones',
        'reclamos' => 'Reclamos',
        'soporte' => 'Soporte',
        'metricas' => 'Métricas',
    ],

    /**
     * Etiquetas cortas de chips de acción (última palabra de un código de
     * permiso): 1 a 3 palabras legibles sin guiones bajos ni términos
     * retirados de la vista (proveedor, dueño, terreno). Si falta una entrada,
     * EtiquetaDePermiso::accion() genera humanizado del último segmento
     * (guiones bajos → espacios, primer carácter mayúscula).
     */
    'acciones' => [
        // Seguridad
        'seguridad.usuario.crear' => 'Crear',
        'seguridad.usuario.editar' => 'Editar',
        'seguridad.usuario.bloquear' => 'Bloquear',
        'seguridad.usuario.eliminar' => 'Eliminar',
        'seguridad.usuario.asignar_rol_administrador' => 'Asignar rol',
        'seguridad.rol.crear' => 'Crear',
        'seguridad.rol.editar' => 'Editar',
        'seguridad.rol.eliminar' => 'Eliminar',
        'seguridad.rol.asignar_permiso' => 'Asignar permiso',
        'seguridad.organizacion.editar' => 'Editar',
        'seguridad.legal.editar' => 'Editar',
        'seguridad.configuracion.editar' => 'Editar',
        'seguridad.solicitud_datos.resolver' => 'Resolver',
        'seguridad.sesion.cerrar' => 'Cerrar',

        // Operadores
        'proveedores.proveedor.crear' => 'Crear',
        'proveedores.proveedor.cambiar_celular' => 'Cambiar celular',
        'proveedores.proveedor.cambiar_correo' => 'Cambiar correo',
        'proveedores.operador.cambiar_celular' => 'Cambiar celular',
        'proveedores.operador.cambiar_correo' => 'Cambiar correo',
        'proveedores.proveedor.aprobar' => 'Aprobar',
        'proveedores.proveedor.suspender' => 'Suspender',
        'proveedores.proveedor.dar_baja' => 'Eliminar',
        'proveedores.operador.aprobar' => 'Aprobar',
        'proveedores.operador.suspender' => 'Suspender',
        'proveedores.operador.marcar_agrocom' => 'Equipo Agrocom',
        'proveedores.operador.dar_baja' => 'Eliminar',
        'proveedores.documento.cargar' => 'Cargar',

        // Drones
        'flota.dron.crear' => 'Crear',
        'flota.dron.aprobar' => 'Aprobar',
        'flota.dron.suspender' => 'Suspender',
        'flota.dron.dar_baja' => 'Eliminar',

        // Verificación
        'verificacion.documento.descargar' => 'Descargar',
        'verificacion.documento.eliminar' => 'Eliminar',
        'verificacion.documento.cargar_oficina' => 'Cargar documentos',
        'verificacion.documento.revisar' => 'Revisar',
        'verificacion.foto_dron.revisar' => 'Revisar',

        // Clientes y solicitudes
        'solicitudes.solicitud.cancelar' => 'Cancelar',
        'solicitudes.solicitud.finalizar' => 'Finalizar trabajo',
        'solicitudes.cliente.crear' => 'Crear',
        'solicitudes.cliente.cambiar_celular' => 'Cambiar celular',
        'solicitudes.cliente.cambiar_correo' => 'Cambiar correo',
        'solicitudes.cliente.aprobar' => 'Aprobar',
        'solicitudes.cliente.suspender' => 'Suspender',
        'seguridad.cuenta.vetar' => 'Vetar',
        'seguridad.cuenta.eliminar' => 'Eliminar',
        'seguridad.cuenta.escribir' => 'Escribir',
        'solicitudes.propiedad.crear' => 'Crear',
        'solicitudes.solicitud.ver_seguimiento' => 'Ver seguimiento',
        'solicitudes.solicitud.intervenir' => 'Intervenir',
        'solicitudes.cultivo.gestionar' => 'Gestionar',

        // Negociación
        'negociacion.preferentes.gestionar' => 'Gestionar',
        'negociacion.reporte.resolver' => 'Resolver',

        // Calificaciones
        'calificaciones.calificacion.calificar_proveedor' => 'Calificar',
        'calificaciones.calificacion.calificar_cliente' => 'Calificar',
        'calificaciones.calificacion.reportar' => 'Reportar',
        'calificaciones.calificacion.moderar' => 'Moderar',
        'calificaciones.sancion.resolver' => 'Resolver',

        // Reclamos
        'reclamos.reclamo.gestionar_cliente' => 'Gestionar',
        'reclamos.reclamo.gestionar_proveedor' => 'Gestionar',
        'reclamos.reclamo.atender' => 'Atender',
        'reclamos.reclamo.resolver' => 'Resolver',

        // Soporte
        'soporte.ticket.atender' => 'Atender',
    ],

];
