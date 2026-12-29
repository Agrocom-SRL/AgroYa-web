# ADR 0116 — Acciones manuales sobre una cuenta: suspender, vetar, eliminar y escribirle

**Estado:** Aceptada · **Fecha:** 2026-12-29 · **Decide:** el dueño · **Relacionada con:** ADR 0047 (eliminación), ADR 0066, ADR 0111.

## Decisión

1. Desde la página de la cuenta en Mercado › Calificaciones un administrador puede suspender, vetar, eliminar y escribirle. Cada acción tiene permiso propio (por defecto solo el Administrador), pide motivo o texto, queda en `ind_acciones` y en la bitácora, y nadie la aplica a sí mismo ni a una cuenta del panel. Ninguna ocurre sola.
2. **Suspender** usa el caso de uso de la ficha, indefinido o hasta una fecha. `cuentas:reactivar-suspendidas` (cada cinco minutos, idempotente) levanta las cumplidas.
3. **Vetar** suspende la cuenta, la deja sin acceso, cierra sus sesiones y aparatos, e impide registrar en cualquiera de las dos apps su celular, correo o documento. Con un trabajo en marcha no se puede. La respuesta al registro es neutra, con salida a Soporte, y no menciona el veto. Cambiar el celular o el correo de otra cuenta por uno vetado se rechaza igual.
4. Los identificadores se guardan **5 años** solo como HMAC-SHA256 con la clave de la aplicación: celulares y documentos tienen pocos valores posibles y un hash simple se revierte. Luego `vetos:purgar` los borra, salvo renovación con motivo. Cambiar `APP_KEY` deja sin efecto los vetos vigentes. Eliminar la cuenta no los borra.
5. **Quitar el veto** borra las huellas y devuelve el acceso; la cuenta sigue suspendida hasta que se la reactive en su ficha.
6. **Eliminar** es solo para cuentas inactivas, sin trabajo en marcha, reclamo abierto ni penalización por decidir, escribiendo el nombre. Usa la anonimización de la eliminación propia, sin los 7 días de arrepentimiento, y no veta.
7. **Escribirle**: hasta 500 caracteres de texto plano, a la campana y como push (tipo `mensaje_del_administrador`); la persona responde por Ayuda y soporte.

## Por decidir

- Si la persona ya tiene una cuenta en la otra app, el veto no la toca.
- Una cuenta vetada y luego eliminada sigue bloqueada, pero sale de la lista y desde el panel ya no se puede renovar ni quitar su veto.
- El veto suspende en vez de dar de baja, porque la baja no tiene vuelta y «Quitar veto» la necesita.
- `docs/politicas/eliminacion_de_cuenta.md` dice que selfie y documento se borran al ejecutar la eliminación y que no hay registro antifraude; `docs/politicas/tiendas-y-privacidad.md` todavía habla de 90 días o 12 meses y de un registro antifraude de 12 o 36 meses. El veto agrega un registro de 5 años que ninguna de las dos preveía. El texto legal público y la ficha de privacidad de las tiendas deben actualizarse.
