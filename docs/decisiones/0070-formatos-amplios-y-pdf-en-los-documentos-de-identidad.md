# ADR 0070 — Formatos amplios y PDF en los documentos de identidad

**Estado:** aceptada, revisable · **Fecha:** 2026-12-10 · **Decide:** el dueño · **Sustituye:** ADR 0053 en el formato de los documentos («fotos JPG, PNG o WebP; no PDF») y el mismo punto del ADR 0054 · **Relacionados:** ADR 0046 (verificación), ADR 0050 (medios y derivados), ADR 0056 (pipeline), ADR 0047 (eliminación de cuenta). **Zona crítica:** archivos de personas y documentos de identidad.

## Contexto

La cédula y la selfie solo se aceptaban como JPG, PNG o WebP de hasta 8 MB. En la práctica hay quien solo tiene su documento escaneado en PDF, los iPhone guardan HEIC por defecto, algunos teléfonos Android producen AVIF o HEIF, y una foto de gama alta pasa de los 8 MB. El rechazo no protege nada: la revisión humana sigue siendo el control real.

## Decisión

1. **Formatos aceptados.** Documentos (cédula anverso y reverso, documento de identidad del cliente): `jpg`, `jpeg`, `png`, `webp`, `heic`, `heif`, `avif`, `gif` y `pdf`. La **selfie solo imagen** (los mismos menos `pdf`). La lista vive en `config/proveedores.php` (`documento_extensiones`, `imagen_extensiones`) y la leen las validaciones de la API y del panel y las apps en `GET /api/medios/limites` (campo `documentos`).
2. **Se valida el contenido, no el nombre.** `mimes` de Laravel obtiene la extensión del contenido real del archivo (finfo): un ejecutable renombrado `.jpg` se rechaza con 422. El servidor nombra el archivo guardado; nunca se usa el nombre que trae.
3. **Tamaño: un archivo por petición, 50 MB por archivo** (`proveedores.documento_max_kb`, 51200, `PROVEEDORES_DOCUMENTO_MAX_KB`). Se acompaña de `upload_max_filesize 50M`, `post_max_size 60M` y `memory_limit 768M` en `docker/uploads.ini` y de `client_max_body_size 60m` en `docker/nginx.conf`. La subida de varios archivos desde el panel son varias peticiones independientes (ADR siguiente de la función): una que falla no tira a las demás.
4. **El original se conserva** tal como llegó (con su metadato) en el disco privado; solo lo ve quien revisa, con permiso, y cada acceso queda en la bitácora (ADR 0050). Para mostrar se usan los derivados que ya existen: **miniatura** (320 px) y **tamaño medio** (960 px), siempre WebP (JPEG si falta soporte), generados en la cola `medios`:
   - JPG, PNG y WebP: GD, como hasta ahora.
   - **HEIC, HEIF, AVIF, GIF y la primera página de un PDF**, y las fotos que pasan del límite de megapíxeles de GD: Imagick. El derivado se rasteriza de la primera página o cuadro, con la orientación aplicada, fondo blanco y **sin metadatos (EXIF, incluida la ubicación GPS, y perfiles)**.
5. **Imagick en la imagen.** `Dockerfile` y `Dockerfile.prod` instalan `imagick` (PECL 3.8.0) sobre ImageMagick 7 de Debian con `libheif` (plugins `libde265`, `aomdec` y `dav1d`), `libavif` y Ghostscript. `docker/imagemagick-policy.xml` reemplaza la política de ImageMagick: solo los coders de los formatos aceptados (el PDF solo de lectura, vía Ghostscript), sin rutas `@`, sin delegados ni URL, y límites de memoria, área y tiempo.
6. **Sin Imagick no hay 500.** Si falta la extensión o el formato en su ImageMagick, el archivo se guarda igual, no se genera derivado, se deja un aviso `medios.sin_imagick` en el log y `ArchivoDeMedio` marca `tiene_vista_previa: false` (la ficha muestra el ícono del tipo y los botones abrir y descargar). Un archivo dañado o fuera de la política se trata igual (`medios.derivado_fallido`, sin contenido ni nombre). En el host de desarrollo sin Imagick, las pruebas de estos formatos se omiten con `skip` condicionado a la extensión.
7. **Las versiones y el reemplazo** (antes y después de aprobada la cuenta) no son de este ADR: los define el ADR de versiones de documentos.

## Consecuencias

- Contrato aditivo: `documentos` en `GET /api/medios/limites`; el tope de un documento sube de 8 MB a 50 MB; `/api/proveedores/documentos` y `/api/verificacion/documento` aceptan los formatos nuevos; `PUT /api/verificacion/selfie` y `tipo=selfie` aceptan HEIC, HEIF, AVIF y GIF pero no PDF. Una app anterior que envíe solo JPG, PNG o WebP sigue funcionando.
- La imagen pesa más (Imagick, libheif, Ghostscript). Ghostscript y los decodificadores de imágenes son superficie de ataque: por eso la política cierra el resto de los coders y el proceso corre en la cola, sin red, con límites. El escaneo de Trivy del release cubre estas dependencias.
- Con un proxy delante del contenedor hay que subir también su tope de cuerpo a 60 MB o más (ver `docs/seguridad/despliegue.md`).
