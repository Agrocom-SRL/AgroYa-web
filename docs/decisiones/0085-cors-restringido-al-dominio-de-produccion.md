# ADR 0085 — CORS restringido al dominio de producción

**Estado:** Aceptada · **Fecha:** 2026-12-16 · **Decide:** el dueño · **Relacionada con:** ADR 0084 (dominio oficial `agroya.com.bo`, panel, API y socket en el mismo host), ADR 0008 (tokens de dispositivo).

> **Enmienda (2026-12-22, el dueño):** producción se sirve en **`https://app.agroya.com.bo`**: panel, API, socket y páginas legales. Donde este ADR fija `agroya.com.bo` como host de la aplicación (`APP_URL`, `CORS_ALLOWED_ORIGINS`, `REVERB_ALLOWED_ORIGINS`, `LEGAL_SITIO`, `API_BASE_URL`, `REVERB_HOST`) se lee `app.agroya.com.bo`. El dominio raíz es otro sitio. El resto de la decisión no cambia.

## Contexto

- El repositorio no tenía `config/cors.php`, así que regía el valor por defecto de Laravel: `paths` `api/*` y `sanctum/csrf-cookie`, cualquier origen (`*`), cualquier método y cualquier cabecera. Cualquier página web podía llamar a la API desde el navegador de un usuario.
- Los clientes de la API no necesitan CORS abierto: las apps Flutter son nativas y no envían `Origin`; el panel y Swagger UI (`/api/documentation`) se sirven desde el mismo host que la API (ADR 0084). El socket Reverb ya limita los orígenes con `REVERB_ALLOWED_ORIGINS`.
- La API autentica con tokens Bearer (Sanctum por token); no usa el modo SPA ni `/sanctum/csrf-cookie`.
- Las apps solo envían las cabeceras `Authorization` y `Accept` (más `Content-Type` del cliente HTTP), revisado en `lib/` de la rama `develop` del repositorio `AgroYa` el 2026-12-16.

## Decisión

1. **`config/cors.php` propio**, aplicado solo a `api/*` (incluye `/api/broadcasting/auth`). No se expone `sanctum/csrf-cookie`.
2. **Orígenes desde `CORS_ALLOWED_ORIGINS`**: orígenes completos con esquema, separados por comas. Vacía, vale solo el origen de `APP_URL` (esquema, host y puerto, sin ruta). Un valor sin esquema o `*` se descarta: **nunca se permite cualquier origen**. Producción: `https://agroya.com.bo`.
3. Métodos `GET`, `POST`, `PUT`, `PATCH`, `DELETE`, `OPTIONS`; cabeceras `Authorization`, `Content-Type`, `Accept`, `X-Requested-With`; `supports_credentials` en `false`; `max_age` 3600.

## Consecuencias

- Un navegador en otro origen ya no puede leer respuestas de la API. Las apps nativas y el panel no cambian.
- En local basta el valor por defecto (`APP_URL=http://localhost:8000`). Un origen distinto que llame a la API desde el navegador (p. ej. un servidor de desarrollo en otro puerto) se agrega a `CORS_ALLOWED_ORIGINS`.
- Con un solo origen permitido, la librería de CORS responde siempre ese origen fijo en `Access-Control-Allow-Origin`, también ante un origen ajeno; el navegador bloquea igual. Con varios, a un origen ajeno no le responde la cabecera.
- Si una app agrega una cabecera propia a sus peticiones y alguna vez corre en un navegador, hay que sumarla a `allowed_headers`.
- La variable figura en `.env.example`, `docs/seguridad/produccion-variables.ejemplo` y `docs/seguridad/puesta-en-marcha.md` (§ «Mudanza al servidor nuevo»). Lo cubre `tests/Feature/Seguridad/CorsRestringidoTest.php`.
