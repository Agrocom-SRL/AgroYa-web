# ADR 0087 — Acceso por celular o correo, con canal elegido, y sesión que no vence mientras se use

> **Retirado:** el dueño descartó SMS y WhatsApp el 2026-12-21; rige el [ADR 0089](0089-acceso-solo-con-codigo-por-correo.md). Lo que este ADR dice del código por SMS o por WhatsApp se conserva solo como historia.

**Estado:** Aceptada · **Reemplazado en parte por ADR 0089** (el SMS se retira; el código va solo por correo) · **Fecha:** 2026-12-16 · **Decide:** el dueño · **Complementa:** ADR 0086 (código por SMS o por correo, sin WhatsApp) · **Modifica:** la invariante 10 de `CLAUDE.md` («el celular es el identificador») · **Relacionada con:** ADR 0046 (cuentas separadas por app, contacto único por tipo de cuenta). Contraparte en la app: ADR 0049 de `AgroYa`.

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
- Paso 4 (agregar y verificar el otro contacto desde el perfil): ver la enmienda del paso 4.

## Enmienda (2026-12-16): paso 3, SMS con Firebase Phone Auth

**Decide:** el dueño. Contraparte en la app: ADR 0049 de `AgroYa`.

1. **La API no envía SMS.** La app envía y valida el SMS con el SDK de Firebase Phone Auth (proyecto `agroya-b37c8`, `FIREBASE_PROJECT_ID`) y obtiene un ID token.
2. **El servidor decide el modo.** `POST /api/verificacion-celular/iniciar` responde `202` con `modo`: con `correo`, `{modo: "codigo", verificacion_id, expira_en, reenviar_en}` (sin cambios en el resto); con `telefono` (canal `sms` o sin canal), solo `{modo: "firebase"}`, sin crear verificación ni buscar la cuenta, igual para cualquier celular válido (anti-sondeo). Los límites de `iniciar` siguen igual.
3. **Canje.** `POST /api/verificacion-celular/firebase` con `{firebase_id_token, app}` responde `200 {token_de_verificacion, token_vence_en}`, el mismo token que `confirmar`, atado al `phone_number` normalizado y a la app; `sesion/por-celular` y los registros no cambian. Deja una fila confirmada en `sec_verificaciones_telefono` (canal `sms`, `codigo_hash` aleatorio). Errores: `422 firebase_token_invalido` (mismo cuerpo para cualquier motivo), `429` (5 por minuto y 20 por hora por IP; 5 por hora por celular, contado después de verificar el token), `503 canal_no_disponible` con el acceso apagado o sin poder leer las claves de Google.
4. **Verificación del ID token**, sin SDK de Admin ni credencial de servicio: firma RS256 con las claves públicas de `securetoken@system.gserviceaccount.com` elegidas por `kid` y cacheadas según `Cache-Control: max-age`; `aud` = proyecto; `iss` = `https://securetoken.google.com/<proyecto>`; `exp` futuro, `iat` y `auth_time` pasados (60 s de tolerancia); `auth_time` no más viejo que `FIREBASE_ANTIGUEDAD_MAXIMA_MINUTOS` (10); `sub` no vacío; `firebase.sign_in_provider = phone`; `phone_number` presente. Interfaz `VerificadorDeTokenDeFirebase`; implementación `VerificadorDeTokenDeFirebaseConGoogle`.
5. **Librería:** `firebase/php-jwt` ^7 (la que documenta Google para PHP, sin dependencias, mantenida; la 6.x tiene un aviso de seguridad). Se descartó `kreait/firebase-php`: trae el SDK de Admin completo y una credencial que verificar un ID token no necesita.
6. **Desarrollo:** se retiran `EnviadorDeSmsFalso` y `VERIFICACION_SMS_FALSO`. En `local`/`testing`, `FIREBASE_VERIFICADOR_FALSO=true` usa `VerificadorDeTokenDeFirebaseFalso`, que acepta `prueba:+591XXXXXXXX` sin red; en otro entorno se ignora. En simulador también sirven los números de prueba de Firebase (el token real se verifica igual, con red).
7. **Rutas con sesión** (`/api/cuenta/telefono/verificacion` y `/api/cuenta/eliminacion/codigo`): siguen con el código propio; por `sms` responden `503 canal_no_disponible` (salvo modo de desarrollo) y por correo funcionan. La variante con `firebase_id_token` queda para el paso 4 (perfil).

## Enmienda (2026-12-16): paso 4, contactos de recuperación en el perfil

**Decide:** el dueño. Contraparte en la app: ADR 0049 de `AgroYa`.

1. **La persona agrega, cambia y verifica su correo o su celular desde el perfil** para recuperar la cuenta si pierde uno de los dos. El contacto nuevo reemplaza al anterior del mismo tipo y queda verificado; sigue siendo único por tipo de cuenta (`409 correo_en_uso` / `telefono_en_uso`, sin datos de la otra cuenta).
2. **Correo con código del servidor:** `POST /api/cuenta/correo/verificacion` (`correo`) y `POST /api/cuenta/correo/verificacion/confirmar` (`correo`, `codigo`). El código (propósito `verificar_correo`) queda atado al correo: el HMAC lo incluye. Marca `correo_verificado_en` (y `email_verificado_en`). Si reemplaza a un correo verificado, el anterior recibe el aviso `CorreoDeRespaldoCambiado`. Sobre un cambio de celular no se avisa: no hay a dónde (la API no envía SMS) y no se inventa un aviso nuevo.
3. **Celular con Firebase:** `POST /api/cuenta/telefono/verificacion/firebase` (`firebase_id_token`) verifica el ID token con el mismo verificador del paso 3 y deja su `phone_number` como celular verificado. No revoca las sesiones (a diferencia del cambio que hace la oficina): lo hace la propia persona probando el número.
4. **Nunca sin contacto verificado:** `PATCH /api/cuenta/mis-datos` con `correo_respaldo` deja el correo sin verificar (también `correo_verificado_en`, que antes quedaba puesto) y responde `422 ultimo_contacto_verificado` si era el único contacto verificado. No hay ruta para quitar un contacto.
5. **Eliminar la cuenta con Firebase:** con canal `sms` y el acceso por celular activo, `POST /api/cuenta/eliminacion/codigo` responde `202 {modo: firebase, …}` sin enviar nada (con `correo`, `modo: codigo`), y `POST /api/cuenta/eliminacion` acepta `firebase_id_token` en lugar de `codigo` (exactamente uno); el celular del token tiene que ser el de la cuenta (`422 codigo_invalido` si no).
6. **Límites:** correo, por IP 5 por minuto y 20 por hora, por correo 5 por hora y por cuenta 10 por hora, más el cupo de códigos de la cuenta (3 por hora, 10 por día); celular, por IP los del canje y 5 por hora por celular y por cuenta.
7. **La sesión** (`UsuarioCampo`) expone `telefono` y `correo` junto a `telefono_verificado` y `correo_verificado`.

