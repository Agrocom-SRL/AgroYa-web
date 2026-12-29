# ADR 0115 — Clientes y operadores son solo personas

**Estado:** aceptada · **Fecha:** 2026-12-29 · **Decide:** el dueño · **Enmienda:** ADR 0046 (empresa con encargado y operadores), 0096 (empresa de referencia opcional), 0101 (tipo `tercero`) y 0109

## Contexto

Las cuentas de las apps guardaban razón social, empresa y documento fiscal, y la razón social era además el nombre visible, que no se actualizaba al corregir el nombre de la persona.

## Decisión

1. Un cliente y un operador son una persona. Se retiran `tipo` (persona o empresa), `empresa` y `documento_fiscal` de los usuarios, y `razon_social` pasa a `nombre`, que sigue al nombre de la persona.
2. No se crean proveedores `tercero`. El heredado con un solo operador, que es su titular, pasa a `independiente`. Los demás siguen funcionando y `php artisan proveedores:revisar-terceros` los lista para que la oficina decida.
3. En un `tercero`, las apps muestran a la persona operadora que atiende, y un operador vinculado ve su propio nombre. Solo el panel muestra a la persona titular.
4. El proveedor `propio` (Agrocom) y los datos de la titular no cambian.
5. No hay delegación de ofertas: nunca se implementó y se retira de la documentación.

## Despliegue

- **Respalda la base ANTES de migrar.** El borrado no se deshace: `down()` recrea las columnas vacías.
- La migración limpia los valores retirados de las fichas, la bitácora, los avisos, los correos al administrador y la caché, y descarta los trabajos en cola que los lleven. El texto libre que escribió una persona (chat, soporte) no se toca. Los respaldos anteriores rotan según `respaldos.retencion_dias`.
- Con la caché en otro almacén que no sea la base, se vacía a mano (`php artisan cache:clear`).
- Servidor y apps salen juntos, con versión mínima nueva: no hay compatibilidad con la app 1.0.3.
