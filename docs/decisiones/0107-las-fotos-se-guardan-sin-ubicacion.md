# ADR 0107 — Las fotos se guardan sin ubicación

**Estado:** aceptada · **Fecha:** 2026-12-28 · **Modifica:** [ADR 0070](0070-formatos-amplios-y-pdf-en-los-documentos-de-identidad.md), punto 7 (las fotos del dron y del terreno conservaban su original) y [ADR 0050](0050-organizacion-de-medios-derivados-limites-y-descarga-auditada.md), punto 4 · **Extiende:** [ADR 0104](0104-fotos-de-avance-y-cierre-por-el-administrador.md), que ya lo hacía con las fotos de avance.

## Contexto

La privacidad publicada dice que la única ubicación que guarda el servidor es la de las propiedades. Una foto de teléfono puede llevar las coordenadas en sus metadatos, y las del dron, del terreno, del chat, de soporte y de perfil se guardaban como llegaban. Las apps las recomprimen antes de subirlas, pero lo que se sube por el panel u otro cliente no pasa por ahí. El original se entrega a otras personas.

## Decisión

1. **Toda foto que ve otra persona se guarda reescrita desde sus píxeles** (`GuardarFotoSinMetadatos`): dron (app y panel), terreno, avance, chat, soporte y perfil. Sin EXIF, GPS, XMP ni comentarios, a su tamaño y con la orientación aplicada.
2. **JPG, PNG y WebP conservan su formato;** HEIC, HEIF, AVIF y GIF quedan en JPG con su primer cuadro. La calidad es la que traía la foto, con 92 como máximo.
3. **Si el servidor no la puede leer, la rechaza** con 422 y no guarda nada. También rechaza lo que no es una imagen de esa lista, aunque ImageMagick supiera abrirlo.
4. **El hash, el peso y el tipo guardados son los del archivo limpio.** El tope de peso se mide sobre lo que se sube.
5. **Los documentos de identidad no cambian:** conservan el original, que solo ve quien los revisa.
6. **Las fotos anteriores se limpian con `medios:quitar-ubicacion`.** Sin `--aplicar` solo cuenta. No está programado: lo corre una persona, con un respaldo de los archivos hecho antes ([`despliegue.md`](../seguridad/despliegue.md)). Limpia solo las que llevan ubicación.

## Consecuencias

- Mientras no se corra el comando, las fotos anteriores que lleven ubicación la conservan.
- Un GIF animado del dron o del terreno queda en una imagen fija.
- La foto guardada no es una copia exacta de la que se tomó y no conserva la fecha de la toma.
- El comando no detecta un EXIF comprimido dentro de un PNG.

## Alternativas descartadas

- **Confiar en la compresión de las apps.** No cubre el panel ni otro cliente.
- **Borrar solo la etiqueta GPS.** La ubicación también viaja en el XMP y en las notas del fabricante.
- **Limpiar las anteriores en una migración.** Borra originales sin respaldo y sin que nadie lo decida.
