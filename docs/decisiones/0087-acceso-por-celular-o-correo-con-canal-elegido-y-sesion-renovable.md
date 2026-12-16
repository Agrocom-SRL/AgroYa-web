# ADR 0087 — Acceso por celular o correo, con canal elegido, y sesión que no vence mientras se use

**Estado:** Aceptada · **Fecha:** 2026-12-16 · **Decide:** el dueño · **Complementa:** ADR 0086 (código por SMS o por correo, sin WhatsApp) · **Modifica:** la invariante 10 de `CLAUDE.md` («el celular es el identificador») · **Relacionada con:** ADR 0046 (cuentas separadas por app, contacto único por tipo de cuenta). Contraparte en la app: ADR 0049 de `AgroYa`.

## Contexto

El ADR 0086 dejó el código por SMS o por correo, pero la cuenta de app seguía identificada solo por su celular, y el SMS en producción espera a Firebase Phone Auth (paso 3). Mientras tanto una persona sin SMS no puede registrarse ni entrar. Además el token de dispositivo caducaba a los 30 días de emitido aunque la persona usara la app todos los días.

## Decisión

1. **La cuenta de app se identifica por su celular o su correo verificado.** Cada cuenta tiene al menos uno de los dos. El celular es único por tipo de cuenta (ya lo era) y el correo también (índice `sec_usuarios_email_tipo_cuenta_activo_unique`, ya existente). `sec_usuarios.correo_verificado_en` marca el correo probado con un código, como `telefono_verificado_en` el celular.
2. **`POST /api/verificacion-celular/iniciar` recibe `telefono` o `correo`, exactamente uno, y `canal` opcional (`sms` | `correo`).** El canal tiene que corresponder al destino (`sms` con `telefono`, `correo` con `correo`); si falta, sale del destino. La verificación guarda el destino en `sec_verificaciones_telefono.telefono` o `.correo` (en minúsculas). `confirmar` no cambia: entrega el `token_de_verificacion` atado al destino y a la app.
3. **Registro.** `POST /api/clientes/registro-por-celular` y `POST /api/proveedores/registro-por-celular` aceptan, además del token, `telefono` y `correo` opcionales. El contacto verificado sale del token y queda verificado; el otro, si viene, se guarda **sin verificar** (se verificará desde el perfil, paso 4). Un correo o celular ya registrado en ese tipo de cuenta responde `409 cuenta_ya_registrada`, como hoy.
4. **Ingreso.** `POST /api/sesion/por-celular` busca la cuenta por el contacto del token: el celular por `telefono`, el correo por `email`. Al abrir la sesión ese contacto queda verificado. Si la cuenta tiene los dos contactos verificados, la persona elige por dónde recibe el código simplemente escribiendo uno u otro en `iniciar`: el servidor no revela qué contactos tiene una cuenta. `falta` informa `telefono` y/o `correo` si la cuenta no los tiene.
5. **Anti-sondeo y límites.** `iniciar` responde igual para cualquier celular o correo, tenga o no cuenta. Límites: por IP (5 por minuto, 20 por hora), por destino (5 por hora por celular normalizado y 5 por hora por correo en minúsculas) y 30 segundos entre envíos al mismo destino y app. El límite por cuenta queda cubierto por el de destino: una cuenta tiene a lo sumo dos destinos, así que recibe a lo sumo 10 códigos por hora; un límite propio por cuenta exigiría buscar la cuenta en `iniciar` y abriría una diferencia de tiempos entre destinos con y sin cuenta.
6. **Sesión con vencimiento por inactividad.** Sanctum ya no caduca el token por su fecha de emisión (`sanctum.expiration = null`). `expires_at` se fija al emitir en `ahora + SANCTUM_INACTIVIDAD_MINUTOS` (129600, 90 días) y **cada petición autenticada lo corre** a `ahora + 90 días` (en el mismo `saveQuietly` que ya escribía `last_used_at`). Un token que pasa 90 días sin usarse vence (`401`). La sesión se cierra además al cerrar sesión, al eliminar la cuenta o al revocarla desde el panel. `POST /api/auth/renovar` se mantiene (rota el token) pero ya no es necesario para seguir con la sesión. Se eligió el vencimiento deslizante sobre un endpoint de renovación porque no exige que la app recuerde renovar y no amplía la vida de un token que nadie usa.

## Paso 3: SMS con Firebase Phone Auth (diseño del contrato)

Con Firebase la app envía y valida el SMS y la API recibe un ID token de Firebase en lugar de un código propio. El contrato de este ADR se pensó para no rehacer endpoints:

- El canal `sms` dejará de pasar por `iniciar`/`confirmar`: la app pedirá a Firebase el SMS y llamará a un canje del ID token (previsto: `POST /api/verificacion-celular/firebase` con `firebase_id_token` y `app`) que verifica firma, emisor y audiencia, saca el teléfono y responde **el mismo `token_de_verificacion`** que hoy entrega `confirmar`.
- Así `POST /api/sesion/por-celular` y los dos registros siguen iguales: siempre canjean un `token_de_verificacion`, venga de un código por correo o de un ID token de Firebase.
- El canal `correo` sigue con el código del servidor.

## Consecuencias

- Hasta el paso 3, en producción el canal `sms` sigue respondiendo `503 canal_no_disponible`; el acceso por correo funciona con el SMTP configurado (Configuración > Correo).
- Nueva variable `SANCTUM_INACTIVIDAD_MINUTOS`; `SANCTUM_EXPIRATION` deja de usarse. Los tokens ya emitidos con `expires_at` a 30 días se renuevan en su próximo uso.
- Pendiente (paso 4): agregar y verificar el otro contacto desde el perfil.
