# ADR 0083 — Cambio obligatorio de contraseña en el primer ingreso al panel

**Estado:** Aceptada · **Fecha:** 2026-12-15 · **Decide:** el dueño · **Relacionada con:** ADR 0004 (acceso del panel), ADR 0082 (las apps entran con el celular verificado).

## Contexto

Con la entrada de las apps por celular (ADR 0082) se retiran las cuentas demo: la base se siembra solo con la cuenta del panel `admin`, con la contraseña de carga `0000`. Una contraseña conocida por todos no puede quedar en uso.

## Decisión

1. `sec_usuarios.contrasena_cambiada_en` (timestamp, nullable) registra cuándo la cuenta eligió su propia contraseña. NULL obliga a cambiarla. Toda cuenta sembrada o creada por un administrador nace con NULL, sin tocar los seeders.
2. El middleware `contrasena.cambiada` (`ExigirCambioDeContrasena`) va en el grupo de rutas autenticadas del panel (`routes/web.php`). Con la columna en NULL, cualquier página del panel redirige a `GET /panel/cambiar-contrasena` (con `Accept: application/json`, 409). Quedan fuera la pantalla de cambio, su POST, el cierre de sesión, el selector de rol y las preferencias de tema y zona horaria.
3. La pantalla pide la contraseña actual, la nueva y su confirmación. La nueva tiene mínimo 8 caracteres y no puede ser la actual ni `0000`. Al guardar se marca la fecha, se cierran las otras sesiones y se regenera la sesión.
4. Cambiar la contraseña desde «Mi perfil» o con el enlace de recuperación por correo también marca la fecha.
5. La API de las apps nunca usa el middleware: las cuentas de app no tienen contraseña (ADR 0082).

## Consecuencias

- El primer ingreso de `admin` termina en «Cambia tu contraseña» y no abre otra página hasta cambiarla. Después no se vuelve a pedir.
- La factory de cuentas llena la columna por defecto; `debeCambiarContrasena()` arma la cuenta pendiente.
