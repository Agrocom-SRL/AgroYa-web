# ADR 0097 — Cuentas de revisión de las tiendas con código fijo

**Estado:** Aceptada · **Fecha:** 2026-12-18 · **Decide:** el dueño · **Enmienda:** ADR 0089 (acceso solo con código por correo) · **Relacionada con:** ADR 0046 (cuentas separadas por app) y ADR 0007 (bitácora de auditoría).

## Contexto

Desde el ADR 0089 las dos apps se entran solo con un código de 6 dígitos que llega por correo. Los revisores de App Store y Google Play prueban la app con las credenciales que se cargan en App Store Connect y Play Console: no reciben ese correo, así que no pueden entrar y la revisión se rechaza. El código de desarrollo `000000` vale solo en `local` y `testing`, y así debe seguir.

## Decisión

1. **Pestaña «Cuentas de revisión»** en Configuración del panel. La oficina agrega y quita cuentas de revisión: correo, app (`cliente` u operador, que en el servidor es `proveedor`) y nota opcional. Cada cuenta recibe un **código fijo de 6 dígitos generado al azar** (nunca `000000`, dígitos repetidos ni secuencias consecutivas), que el panel muestra para copiarlo a la tienda y permite regenerar (el anterior deja de valer). Se guardan en `sec_cuentas_revision`.
2. **Interruptor general «Activas»**, apagado por defecto (`plt_configuraciones`, clave `revision_tiendas.activas`). Se enciende mientras dura una revisión y se apaga después.
3. **El código fijo vale solo para el correo y la app de la lista, solo con el interruptor encendido**, en cualquier entorno (también producción). A esos correos no se envía ningún correo. El flujo es el mismo de siempre (`POST /api/verificacion-celular/iniciar` y su confirmación): el contrato de la API no cambia, y se respetan la espera entre envíos, la vigencia y los 5 intentos.
4. **Bitácora.** El código se guarda cifrado (cast `encrypted`) y la bitácora no lo copia. Cada ingreso con el código fijo suma uno a `ingresos`, guarda `ultimo_ingreso_en` y deja su fila de actualización en la bitácora; agregar, regenerar y quitar también quedan en ella.
5. **Quitar** una cuenta la da de baja de la lista (borrado lógico) y revoca las sesiones de la cuenta de app de ese correo y tipo.
6. **Permiso** `seguridad.cuenta_revision.gestionar`, del administrador. La migración que crea la tabla también crea el permiso y lo otorga al rol `administrador`, porque producción no vuelve a sembrar.

## Riesgos y control

- **Un código fijo en producción es una puerta.** Se acota a los correos listados y a su app, con el interruptor apagado por defecto; un correo fuera de la lista nunca acepta un código fijo. Quien conoce el código solo entra a esa cuenta.
- **Filtración del código.** Vive cifrado en la base, no aparece en la bitácora ni en logs, se ve solo con el permiso y se regenera en un clic.
- **Uso fuera de la revisión.** Cada ingreso queda contado y auditado; apagar el interruptor o quitar la cuenta corta el acceso y las sesiones.
- **Mercado real.** Una cuenta de revisión es una cuenta normal del mercado: aislarla de las solicitudes y los avisos reales es una tarea aparte.

## Consecuencias

- La oficina enciende el interruptor y carga en cada tienda el correo y su código antes de enviar una versión a revisión.
- Las cuentas de app aprobadas y verificadas por la oficina (cliente, y operador con su proveedor independiente y un dron aprobado) las crea el comando existente `php artisan agroya:cuentas-demo --correo-cliente=… --correo-operador=…` con los mismos correos que se listan en la pestaña. Crearlas desde la propia pestaña queda revisable: el alta pide celular y cruza los módulos Solicitudes, Proveedores y Flota.
