# Política de verificación de proveedores, operadores y drones

**Agrocom SRL · Vigente** · Decisión: ADR 0032, ADR 0042, ADR 0046, ADR 0047 · Especificación: `docs/especificacion/marketplace.md` §4.3, §5.2, §9.1

## Quién se verifica

Hay dos apps y dos tipos de cuenta: **cliente** y **proveedor** (el operador). Cada app admite solo su tipo; cada cuenta se identifica por su celular (único por tipo de cuenta) y tiene su propia verificación y su propia aprobación; el registro no pide usuario ni contraseña (ADR 0082). Quien es cliente y quiere ser proveedor se registra de nuevo en la app del operador; no hay conversión de una cuenta en otra.

Cualquiera puede registrarse, entrar y ver las pantallas de su app. Pero **sin la cuenta aprobada** el cliente no publica solicitudes ni acepta o contraoferta ofertas, y el proveedor no ofrece, contraoferta ni acepta. El proveedor que aún no está aprobado no ve el mapa, ni lotes, clientes o ubicaciones: ve solo un número, «hay N solicitudes abiertas que no puedes ver hasta que te aprueben», que puede filtrar por departamento, para saber cuántos trabajos está perdiendo.

**Teléfono y correo.** Quien se registra da su **teléfono**, que es su dato de referencia para entrar, y un **correo de respaldo**. El teléfono es único por tipo de cuenta: no hay dos cuentas de cliente con el mismo teléfono ni dos de proveedor; el mismo teléfono sí puede estar en una cuenta de cliente y una de proveedor. Quien se registra con un teléfono (o un documento) que ya tiene cuenta de ese tipo ve «Ya tienes una cuenta de cliente. Inicia sesión; si te falta completar algo, como la selfie o los documentos, la app te lo pide al entrar»; no se crea otra cuenta. Una persona tiene a lo sumo una cuenta de cada tipo y no se registra dos veces en el mismo.

**Qué prueba el correo y qué no prueba el teléfono.** La cuenta se crea y se entra con un código que llega al correo (ADR 0089): eso prueba que la persona controla ese correo. El teléfono es obligatorio pero no se verifica: que sea único evita cuentas repetidas, pero **no prueba que quien se registra sea su dueño**; alguien podría registrar el teléfono de otra persona. El control real de identidad es la aprobación de un administrador con la selfie y el documento; la revisión muestra el teléfono como no verificado, y el administrador puede comprobarlo a mano (llamando o escribiendo al número) antes de aprobar, sobre todo a los proveedores, cuyo teléfono ve el cliente tras adjudicar. Quien crea que alguien registró su teléfono o su documento escribe a la oficina: el administrador compara y elimina la cuenta falsa.

**Sin contraseña; recuperar el acceso.** Las cuentas de las apps no tienen usuario ni contraseña: se entra con el correo y el código que llega a él (ADR 0089). Quien pierde la sesión vuelve a pedir el código; quien perdió su correo pide a la oficina que le cargue otro desde el panel. No hay página web de restablecimiento. Quien ya tiene cuenta y le falta completar el registro (por ejemplo, subir documentos) inicia sesión y la app le indica el siguiente paso; no se registra otra vez.

**Cuentas separadas, verificaciones separadas.** Quien ya es cliente y se registra además como proveedor sube de nuevo **todo**: la selfie con cámara, el documento y lo propio del proveedor. No se reutiliza nada de la otra cuenta; solo pueden compartir el mismo teléfono. Los datos de la persona (nombres, apellidos, documento) se enlazan por el documento y no se duplican.

**Términos y privacidad.** Al registrarse se acepta la versión vigente de los términos y de la política de privacidad; se guarda qué versión y cuándo, por cuenta, y se pide aceptar de nuevo cuando cambian.

## Siguiente paso del registro (proveedor)

Quien se registró y dejó el registro a medias inicia sesión y `GET /api/proveedores/mi` le dice qué sigue en `siguiente_paso`. Para un proveedor `pendiente` es el primer paso sin cumplir de esta lista:

1. `subir_documentos`: le faltan documentos obligatorios del proveedor (`documentos_faltantes`).
2. `registrar_dron`: los documentos están al día y no tiene ningún dron registrado.
3. `subir_fotos_dron`: tiene un dron, pero ninguno con al menos una foto subida (ADR 0091); una foto en revisión o aprobada cuenta, una rechazada no.
4. `en_revision`: todo subido; espera a un administrador.

Los pasos 2 y 3 los pide solo el titular que opera drones propios (proveedor independiente o tercero). El operador de una empresa nunca los recibe, porque no registra un dron suyo, y Agrocom (proveedor propio) carga sus drones por la oficina. Los demás valores son `corregir` (rechazado), `suspendido`, `baja` y `listo` (aprobado). Los documentos del dron y del operador los revisa el administrador; no son un paso de la app.

## Verificación de identidad (cliente y proveedor)

La persona sube, desde la app de su cuenta:

1. **Una selfie tomada con la cámara en ese momento.** La app no permite elegirla de la galería, y es distinta de la foto de perfil. Solo la ve quien revisa; las otras partes ven únicamente la insignia «Verificado».
2. **La cédula de identidad, por los dos lados** (`cedula_anverso` y `cedula_reverso`), fotografiada con la cámara. Es lo mismo para el cliente y para el proveedor (ADR 0098): ya no se aceptan la licencia de conducir ni el pasaporte. El cliente aprobado antes del ADR 0098 con su documento de identidad anterior (`documento_identidad`: carnet, licencia o pasaporte) lo conserva: ese documento aprobado sigue valiendo por los dos lados y no se le pide la cédula; al cliente pendiente o rechazado sí.

Quien revisa compara la selfie con el documento y con los datos declarados, y aprueba o rechaza con motivo. Un rechazo permite reenviar; lo ya revisado no se reescribe, se envía uno nuevo. **Cada cuenta sube su propia selfie y su propio documento**, aunque la persona ya esté verificada con su otra cuenta: así se prueba que quien maneja esta cuenta es la persona. Si la otra cuenta ya está aprobada, la ficha muestra su selfie y su documento al lado de los nuevos para que la comparación sea rápida. La selfie y el documento los ve solo quien tiene el permiso sensible para revisarlos, y cada vez que alguien los abre queda registrado quién, cuándo y de qué verificación.

## Qué más se verifica

Los documentos que se piden son solo dos, y se suben como imagen (JPG, PNG, WebP, HEIC, HEIF, AVIF o GIF) o, la cédula, también como PDF (la selfie solo imagen), de hasta 50 MB por archivo y un archivo por envío, con fecha de vencimiento opcional (ADR 0053 y 0070):

Cada archivo es una versión del requisito (ADR 0073): con la cuenta aprobada, subir uno nuevo no reemplaza al vigente; queda pendiente de verificación y la oficina lo compara y lo aprueba o rechaza sin que cambie el estado de la cuenta.

| Documento | Código | Exigencia |
|---|---|---|
| Selfie del operador (con la cámara de la app) | `selfie` | Obligatoria, para el proveedor y para cada operador |
| Cédula de identidad, anverso | `cedula_anverso` | Obligatoria, para el proveedor y para cada operador |
| Cédula de identidad, reverso | `cedula_reverso` | Obligatoria, para el proveedor y para cada operador |

| Sujeto | Qué se pide |
|---|---|
| Proveedor | Las fotos de su selfie y de su cédula de identidad, anverso y reverso (obligatorias); documento fiscal si es empresa y domicilio de operación como datos del registro |
| Operador | Las fotos de su selfie y de su cédula de identidad, anverso y reverso (obligatorias) |
| Cliente | Las fotos de su selfie y de su cédula de identidad, anverso y reverso (obligatorias, ADR 0098), las mismas que el operador, por `PUT /api/verificacion/selfie` y `PUT /api/verificacion/documento` con `tipo` |
| Dron | Marca, modelo, capacidad del tanque y las fotos del equipo que el proveedor elija (al menos una; ADR 0091). El dron no lleva documentos: no hay matrícula, habilitación ni seguro |

La identidad del titular y del operador la cubre además la verificación de identidad (selfie y documento). El operador registra nombres, apellidos, teléfono y foto de perfil como parte de los datos de su persona. Un proveedor puede aprobarse con su cédula, su verificación de identidad aprobada, un operador y un dron con al menos una foto aprobada; el catálogo de documentos se ajusta por parámetro (`proveedores.documentos_requeridos`).

Un cliente o un proveedor puede ser una empresa y cargar, de forma opcional, logo, NIT, razón social y nombre comercial.

## Proceso

1. El solicitante carga su verificación de identidad y las tres fotos de respaldo: selfie y cédula, anverso y reverso (ADR 0054). La cuenta queda `pendiente`.
2. Un administrador revisa la verificación y cada documento y los aprueba o rechaza con motivo.
3. Un cliente con su verificación aprobada pasa a `aprobado` y puede publicar y aceptar ofertas. Un proveedor con su verificación aprobada, al menos un operador y un dron aprobados (el dron con al menos una foto aprobada) pasa a `aprobado`, ve el mapa de solicitudes abiertas y puede ofertar. Mientras no está aprobado, el proveedor no ve el mapa de solicitudes abiertas.
4. Los proveedores propios pasan por el mismo proceso.

## Alta desde el panel

El administrador puede crear cuentas de app desde el panel y aprobarlas él mismo, con la misma regla de una cuenta de cada tipo por persona; nadie aprueba su propia cuenta desde la app. Si la persona no tiene su documento a la mano, el administrador adjunta el que tenga o deja un archivo marcador que genera el sistema, y escribe el motivo («verificado en persona en la oficina»). La verificación queda marcada como **«cargada por administrador, sin documento de la persona»** en la ficha, la cola de revisión, el historial y la bitácora, y la app le pide a la persona completar su selfie y su documento. La marca existe para que nadie confunda una aprobación por decisión de la oficina con una verificación documental.

## Operadores de una empresa

Cada operador de una empresa tiene su **cuenta propia** de proveedor, con su verificación de identidad y su licencia, y la empresa tiene un **encargado** con su propia cuenta, que gestiona el vínculo. El vínculo se crea por invitación del encargado o por solicitud del operador con el código de la empresa, y necesita el consentimiento de los dos. El encargado puede **liberar** al operador para que trabaje por su cuenta con la misma cuenta, sin volver a registrarse como operador ni repetir su selfie y su documento; para ofrecer por su cuenta, el operador liberado completa lo que pide un proveedor independiente (dron con fotos, domicilio de operación) y un administrador lo aprueba. El cliente ve el equipo, y quién es el operador, solo después de adjudicar. En nombre de la empresa **ofrece el encargado**, con un equipo de la empresa; puede delegar la oferta a operadores concretos (opción apagada por defecto) y el operador sin delegación ve el mapa pero no ofrece (ADR 0045, punto 36; ADR 0046, punto 38).

## Equipo del servicio

El proveedor puede registrar, de forma opcional, nombre y celular de las personas que forman su equipo. Son datos informativos, sin cuenta ni verificación. El cliente los ve junto al operador solo después de adjudicar.

## Vigencia

- Avisos 30 y 7 días antes del vencimiento.
- Si el documento tiene fecha de vencimiento y vence: el sujeto queda suspendido de forma automática hasta que se cargue uno vigente.
- Un dron o operador suspendido saca a su equipo de las ofertas.

## Reverificación y baja

- Revisión anual de toda la documentación.
- Suspensión inmediata por incidente grave probado, falsedad documental o reclamo de la autoridad.
- Baja definitiva por fraude, daño intencional o reincidencia en suspensión.
- Toda suspensión o baja incluye motivo, autor y vía de apelación.
- La **baja administrativa** la decide un administrador y cierra la cuenta; no es lo mismo que la **eliminación de cuenta** que pide la persona, que anonimiza sus datos (`eliminacion_de_cuenta.md`). Una baja, una suspensión o un rechazo por fraude cuentan como antecedentes para la retención de la selfie y el documento.

## Privacidad

Los documentos, la selfie y el documento de identidad se guardan con acceso restringido a quien tiene permiso para revisarlos (ADR 0026) y no se escriben en logs ni en la bitácora (sí queda registrado cada acceso); la app borra su copia local al subirlos. **Se conservan mientras exista la cuenta.** Después: **12 meses** tras una baja administrativa, una eliminación con antecedentes (suspensión, rechazo por fraude, incidencia grave o reclamo con responsabilidad de la cuenta) o la eliminación de una cuenta falsa; **90 días** tras una eliminación voluntaria sin antecedentes, el plazo de reclamos; y 90 días las verificaciones rechazadas o reemplazadas. El motivo es prevenir la suplantación y defender a Agrocom y a la contraparte en un reclamo. Cumplido el plazo se eliminan los archivos y, si la persona ya no tiene ninguna cuenta viva ni un reclamo abierto, se anonimizan sus datos de identidad; queda solo un registro mínimo antifraude (una huella del documento con clave del servidor, el motivo y la fecha, sin imágenes ni nombre). Cada purga queda registrada en la bitácora sin los datos eliminados. El cliente ve el nombre, la foto de perfil, la calificación, el modelo y las fotos aprobadas del dron y que el proveedor está verificado, no los documentos. El teléfono y el documento del operador, y los datos de su equipo, los ve solo tras adjudicar.
