# ADR 0090 — Dron sin número de serie, año ni ancho de pasada

**Estado:** Aceptada · **Fecha:** 2026-12-17 · **Decide:** el dueño · **Modifica:** ADR 0029 (flota del marketplace: ficha del dron) · **Relacionada con:** ADR 0046 (verificación del proveedor), ADR 0055 (MariaDB, invariante 15). Contraparte en la app: ADR 0054 de `AgroYa`.

## Contexto

Al registrar su dron, el operador cargaba marca, modelo, número de serie, año, capacidad del tanque y ancho de pasada. En las pruebas en producción el dueño decidió que la plataforma no necesita el número de serie, el año ni el ancho de pasada: la identidad del dron la confirma el administrador con sus fotos obligatorias (incluida la de la placa) y nadie decide nada con esos tres datos. Pedirlos solo alarga el registro.

## Decisión

1. **El dron de la flota (`flo_drones`) deja de tener `numero_serie`, `anio` y `ancho_pasada_m`.** No son obligatorios ni opcionales: no existen.
2. **API.** `POST /api/proveedores/drones` y `PUT /api/proveedores/drones/{id}` reciben solo `marca`, `modelo` y `capacidad_tanque_l`; si llegan los campos retirados se ignoran. El esquema `Dron` ya no los devuelve, y la comparación de ofertas deja de enviar `dron.anio`.
3. **Sin unicidad de serie.** Se retiran el único `flo_drones_numero_serie_activo_unique`, su columna generada y el error `numero_serie_duplicado`.
4. **Nombre del dron.** En avisos, bitácora y aprobaciones el dron se nombra «marca modelo» (antes «marca modelo (serie)»). El buscador del panel busca por marca y modelo.
5. **Panel.** El alta manual, el listado y el detalle de drones ya no muestran ni piden la serie, el año ni el ancho de pasada (se quita el indicador de ancho de pasada y el subtítulo con la serie).
6. **Migraciones.** `2027_01_18_100000_crea_respaldo_flo_drones` copia los tres valores de cada dron a `respaldo_flo_drones` (invariante 15: ya hay datos reales). `2027_01_18_100100_retira_serie_anio_y_ancho_de_flo_drones` quita el único y su columna generada, el CHECK del ancho en MariaDB y las tres columnas; su `down()` las devuelve como nullable con los valores del respaldo y vuelve a crear el único.

## Fuera de alcance

- **`LimitesEfectivos` (Operaciones)** conserva `ancho_pasada_m`: es un parámetro de vuelo de la Orden de Trabajo del sistema anterior, no un dato del dron de la flota.
- **`man_drones.numero_serie` (Mantenimiento)** se queda: es la ficha técnica del sistema anterior, independiente de `flo_drones` y sin uso desde la flota.
- La foto obligatoria de la placa de serie (`placa_serie`) sigue: es evidencia para la aprobación, no un dato que se carga.

## Consecuencias

- El registro del dron es más corto en la app y en el panel.
- No hay forma automática de detectar el mismo dron registrado dos veces: lo detecta el administrador con las fotos al aprobar.
- La app deja de pedir y mostrar los tres campos en su propio cambio (ADR 0054 de `AgroYa`), después de este.
