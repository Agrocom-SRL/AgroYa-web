# Sitio público de AgroYa

Inicio (`/`, para quien no tiene sesión en el panel), soporte (`/soporte`) y eliminación de cuenta (`/eliminar-cuenta`), más los términos y la privacidad que ya existían. Vistas en `resources/views/sitio/`, plantilla `components/templates/sitio-layout`, texto en `lang/es/sitio.php`.

## Rendimiento y accesibilidad

- Hoja propia `resources/css/sitio.css` (sin Bootstrap ni íconos del panel) y JS inicial de ~1,5 KB comprimido.
- La escena 3D (`resources/js/sitio/escena/`) es un fragmento aparte (three.js, ~150 KB comprimido) que se descarga solo después de la carga: en escritorio cuando el navegador queda libre; en teléfonos, con la primera interacción. No se carga con «reducir movimiento», sin WebGL, con WebGL por software, con ahorro de datos o 2G, ni si el contenedor está oculto; si el equipo no llega a ~12 cuadros por segundo se retira sola. En todos esos casos queda la foto de respaldo.
- El acceso al panel (`templates/auth-layout`) usa la misma escena en modo `fondo` detrás de los textos de la galería.
- Colores: `tokens/primitives/brand.css` y, solo para el paisaje, `tokens/primitives/escena.css`.

## Datos de la empresa

Cada dato que muestra el sitio vive en un solo lugar del panel, todo en Sistema › Organización (`/panel/organizacion`):

| Dato | Pestaña | Tabla |
|---|---|---|
| Razón social y NIT | Facturación | `sec_datos_fiscales` (`razon_social_fiscal`, `nit`) |
| Nombre, correo, teléfono y dirección | Organización | `sec_datos_empresa` (`nombre`, `email`, `telefono`, `direccion`) |
| WhatsApp de soporte, ciudad, dominio público y las 4 fichas de tienda | Sitio público | `sec_datos_sitio` (fila única, todo opcional) |

`sec_datos_sitio` guarda solo lo que no existe en otra tabla. No hay «correo de soporte» ni «teléfono de soporte» propios: el sitio usa el correo y el teléfono de la empresa, para no tener dos campos que digan casi lo mismo. Organización no tiene ciudad, por eso la ciudad está en «Sitio público». La pestaña «Sitio público» muestra, en solo lectura y con enlace a su pestaña, lo que el sitio toma de las otras dos.

Se eligió una pestaña de Organización y no una página propia en el menú: los datos de la empresa ya viven ahí, con sus permisos (`seguridad.organizacion.ver` abre; `seguridad.organizacion.editar`, reservado al administrador, guarda las tres pestañas). No hay permiso ni ítem de menú nuevos.

El sitio y las páginas legales los leen por `DatosPublicosDeLaEmpresa`, que junta las tres filas en una caché sin vencimiento. `GuardarDatosEmpresa`, `GuardarDatosFiscales` y `GuardarDatosSitio` la olvidan al guardar. Un dato vacío cae a su valor de entorno (`config/legal.php`, `config/sitio.php`) y, si tampoco hay, no se muestra. Si una tabla no existe todavía, el sitio usa los valores de entorno y no guarda nada en caché.

## Modelo 3D de Blender

Si existe `public/modelos/dron.glb`, la escena lo usa en lugar del dron procedimental. Contrato (detalle en `resources/js/sitio/escena/dron.js`): glTF binario, Y arriba, frente hacia +Z, origen en el centro del cuerpo; hélices con nombre `rotor*`; boquillas (pueden ser vacíos) con nombre `boquilla*`; materiales Principled BSDF; menos de ~1,5 MB, sin Draco ni animaciones. La escala se normaliza sola.

## Procedencia de imágenes

| Archivo (`public/`) | Origen | Licencia |
|---|---|---|
| `images/sitio/escena-*` | `agrocom-field/assets/imagenes/portada_operador_dron_fumigando*.jpg` | Por verificar (ver `FUENTES.md` de la app) |
| `images/sitio/cliente-*` | `perfil_cliente_campo.jpg` | Por verificar |
| `images/sitio/operador-*` | `perfil_operador_dron.jpg` | Por verificar |
| `images/sitio/preparacion-*` | `operador_cargando_dron.jpg` | Por verificar |
| `ilustraciones/*.svg` | Storyset (Freepik), vía `agrocom-field/assets/ilustraciones/` | Gratuita con atribución: el pie dice «Ilustraciones de Storyset» |

Las fotos se convirtieron a AVIF, WebP y JPEG en dos anchos. Antes de publicar el sitio fuera del equipo hay que confirmar la licencia de uso comercial de cada foto, igual que para las fichas de las tiendas.
