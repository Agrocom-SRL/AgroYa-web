# Sitio público de AgroYa

Inicio (`/`, para quien no tiene sesión en el panel), soporte (`/soporte`) y eliminación de cuenta (`/eliminar-cuenta`), más los términos y la privacidad que ya existían. Vistas en `resources/views/sitio/`, plantilla `components/templates/sitio-layout`, texto en `lang/es/sitio.php`.

## Una sola plantilla

Las cinco páginas públicas (inicio, soporte, eliminar cuenta, términos y privacidad) usan `components/templates/sitio-layout`: misma cabecera (logo, menú y cambio de tema), mismo pie y la misma cabecera de página con el degradado suave de marca (`.s-pagina-cabecera`) en las internas. Ninguna página pública arma su propio `<html>` ni carga el CSS del panel.

- **Tema**: el mismo claro/oscuro del panel y del acceso (`data-bs-theme`, `localStorage['ag-theme']`, `atoms/tema-inicial` y `molecules/theme-toggle.js` vía `resources/js/sitio/comun.js`); cambiarlo en cualquier página vale para todo el sistema.
- **Alertas de peligro** (`sitio/_alerta-peligro`, `.s-alerta-peligro`): título rojo sobre fondo rojo suave, solo para lo que no se deshace (en eliminar cuenta: pedirla, la eliminación final y que al volver se empieza de cero).
- **Pie**: el logo de Agrocom va en una placa cuadrada clara en los dos temas; el enlace al panel dice solo «Administración» y se repite en la cabecera, fuera del menú, para que se vea también en móvil.

## Rendimiento y accesibilidad

- Hoja propia `resources/css/sitio.css` (sin Bootstrap ni íconos del panel) y JS inicial de ~1,5 KB comprimido.
- La escena 3D (`resources/js/sitio/escena/`) es un fragmento aparte (three.js, ~150 KB comprimido) que se descarga solo después de la carga: en escritorio cuando el navegador queda libre; en teléfonos, con la primera interacción. No se carga con «reducir movimiento», sin WebGL, con WebGL por software, con ahorro de datos o 2G, ni si el contenedor está oculto; si el equipo no llega a ~24 cuadros por segundo la escena baja el detalle (primero sin plantas completas ni resolución extra, luego con menos alcance y gotas) y solo si aun así no llega a ~10 se retira sola; si se pierde el contexto WebGL también se retira. En todos esos casos queda la foto de respaldo.
- El acceso al panel (`templates/auth-layout`) usa la misma escena (mismo dron y campo de Blender, átomo `escena-3d`) en modo `relato` detrás de los textos de la galería: sin scroll, el carrusel avanza el relato un capítulo por slide y vuelve a empezar al terminar (`resources/js/sitio/fondo.js`).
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

**Campo de soya de Blender.** Si existen `public/modelos/terreno.glb`, `soya.glb` y `soya_hoja_estres.webp` (rutas en `config/sitio.php`, clave `modelo_campo`), la escena los usa en lugar del campo procedimental; si falta alguno o no carga, sigue con el procedimental. Los genera `tools/blender/construir_escena.py` (ver su README). El cultivo parte «estresado» (tierra seca y soya pálida) y pasa a «protegido» (tierra húmeda y soya verde profunda) por donde pasa el dron en el capítulo 4: una máscara de 0,5 m por celda que leen el suelo, el dosel lejano y cada hoja. Las plantas reales (instancias, modelo completo y modelo reducido) solo se dibujan cerca de la cámara y del dron; lejos, un sombreador dibuja el dosel. Los archivos de `modelos/` se piden con `?v=<fecha del archivo>` y nginx los cachea un mes.

## Procedencia de imágenes

| Archivo (`public/`) | Origen | Licencia |
|---|---|---|
| `images/sitio/escena-*` | `agroya/assets/imagenes/portada_operador_dron_fumigando*.jpg` | Por verificar (ver `FUENTES.md` de la app) |
| `images/sitio/cliente-*` | `perfil_cliente_campo.jpg` | Por verificar |
| `images/sitio/operador-*` | `perfil_operador_dron.jpg` | Por verificar |
| `images/sitio/preparacion-*` | `operador_cargando_dron.jpg` | Por verificar |
| `ilustraciones/*.svg` | Storyset (Freepik), vía `agroya/assets/ilustraciones/` | Gratuita con atribución: el pie dice «Ilustraciones de Storyset» |

Las fotos se convirtieron a AVIF, WebP y JPEG en dos anchos. Antes de publicar el sitio fuera del equipo hay que confirmar la licencia de uso comercial de cada foto, igual que para las fichas de las tiendas.
