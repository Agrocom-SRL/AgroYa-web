# ADR 0115 — Clientes y operadores son solo personas

**Estado:** aceptada · **Fecha:** 2026-12-29 · **Decide:** el dueño · **Enmienda:** ADR 0046 (empresa con encargado y operadores), 0096 (empresa de referencia opcional), 0101 (tipo `tercero`) y 0109

## Contexto

Las cuentas de las apps guardaban razón social, empresa y documento fiscal, y la razón social era además el nombre visible, que no se actualizaba al corregir el nombre de la persona.

## Decisión

1. Un cliente y un operador son una persona. Se retiran `tipo` (persona o empresa), `empresa` y `documento_fiscal` de los usuarios, y `razon_social` pasa a `nombre`, que sigue al nombre de la persona.
2. No se crean proveedores `tercero`. El heredado con un solo operador, que es su titular, pasa a `independiente`. Los demás siguen funcionando y `php artisan proveedores:revisar-terceros` los lista para que la oficina decida.
3. En un `tercero`, las apps muestran a la persona operadora que atiende (nombre, teléfono, contactos y foto, nunca los del titular), y un operador vinculado ve su propio nombre y teléfono. Solo el panel muestra a la persona titular.
4. El proveedor `propio` (Agrocom) y los datos de la titular no cambian.
5. No hay delegación de ofertas: nunca se implementó y se retira de la documentación.

## Despliegue

- **Respalda la base ANTES de migrar.** El borrado no se deshace: `down()` recrea las columnas vacías.
- **La cola se deja terminar antes de migrar.** Las migraciones no borran ni editan trabajos en cola: con la API cerrada (`php artisan down`) se espera a que `jobs` quede vacía (`php artisan queue:work --stop-when-empty`) y recién ahí se migra.
- Se redacta por el origen del dato, nunca buscando un texto: en la bitácora, solo las filas de la ficha del usuario (tabla e id) y las claves `razon_social`, `documento_fiscal`, `empresa` y `tipo`; en los avisos, el parámetro con el nombre según la clase de aviso y el registro del que habla; la cuenta llamada igual que la razón social toma el nombre de su persona.
- **Lo que no se toca:** frases ya armadas y texto libre (motivos, chat, soporte), correos ya enviados, la clave `name` de la bitácora de cuentas y la caché, que no guarda fichas. Los respaldos anteriores rotan según `respaldos.retencion_dias`.
- Sin persona registrada no se inventa un nombre: lo listan `php artisan clientes:revisar-nombres` y `php artisan proveedores:revisar-terceros`.
- Cada migración se puede repetir tras un corte.
- Servidor y apps salen juntos, con versión mínima nueva: no hay compatibilidad con la app 1.0.3.
