# Respaldo programado de la base

Objetivos (ADR 0056, controles CP-9 y CP-10 del NIST):

- **RPO 6 horas**: como mucho se pierden las últimas 6 horas de escritura.
- **RTO 2 horas**: desde que se decide restaurar hasta que la app responde con los datos restaurados.

Además del respaldo previo a cada despliegue ([`despliegue.md`](despliegue.md)), que es en claro, local y sirve para deshacer una migración, el contenedor 119 corre un respaldo programado que es el que protege contra la pérdida del servidor.

## Cómo funciona

| Pieza | Archivo |
|---|---|
| Script de respaldo | `deploy/servidor/respaldar-base` |
| Servicio y temporizador (cada 6 h, 00/06/12/18 UTC) | `deploy/servidor/agrocom-respaldo.service`, `.timer` |
| Configuración, sin secretos | `deploy/servidor/respaldo.conf.ejemplo` → `/etc/agrocom/respaldo.conf` |
| Claves públicas de cifrado | `deploy/servidor/destinatarios.age` → `/etc/agrocom/destinatarios.age` |
| Prueba de restauración | `deploy/servidor/probar-restauracion`, `agrocom-prueba-restauracion.service`, `.timer` |

Cada corrida:

1. Lee `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` y `DB_PASSWORD` de `~/agrocom-api.env` sin ejecutarlo.
2. Corre `mariadb-dump --single-transaction --routines --triggers --no-tablespaces` con el usuario de la app, desde la imagen oficial `mariadb:10.11.13` fijada por digest (la misma de `docker-compose.prod.yml`). La clave viaja en `MYSQL_PWD` por el entorno del proceso, nunca en la línea de comandos ni en el log.
3. Comprime con `gzip` y cifra con `age` para las claves públicas de `destinatarios.age`. El volcado en claro no toca el disco. La clave privada no está en el servidor: quien se lleve un respaldo no puede leerlo.
4. Comprueba que el volcado terminó (`-- Dump completed`); si no, descarta el archivo y sale con error.
5. Guarda en `/var/backups/agrocom/`: `recientes/` (los 4 últimos, 24 h), `diarios/` (el primero de cada día, 7) y `semanales/` (el primero de cada semana ISO, 4), con enlaces duros. Nada vive más de **30 días** (`respaldos.retencion_dias`, ADR 0047), aunque la retención semanal diera para más.
6. Replica la carpeta con `rclone sync` en `RESPALDO_DESTINO`, fuera del servidor. `sync` también borra allá lo podado aquí.

Códigos de salida: `0` bien; `3` respaldo local bien pero sin copia externa (destino sin configurar o la copia falló); cualquier otro, error y sin respaldo nuevo. Con `3` o error el servicio queda en `failed` y se ve en `systemctl --failed`.

## Instalación (una vez, en el contenedor 119)

Requisitos: Docker (ya instalado para el despliegue), `age` y `rclone` (`apt install age rclone`). `USUARIO` es el usuario del despliegue, `agrocom-despliegue` ([`despliegue.md`](despliegue.md#3-usuario-dedicado-env-y-carpetas)), dueño de `~/agrocom-api.env` y miembro del grupo `docker`.

1. **Par de claves, en la máquina del dueño (no en el servidor):**

   ```bash
   age-keygen -o respaldo.key        # imprime «Public key: age1...»
   ```

   Guarda `respaldo.key` fuera del servidor y una segunda copia en un lugar físico distinto (gestor de contraseñas o medio offline). Sin ella los respaldos no se pueden leer. Agrega la línea `age1...` a `deploy/servidor/destinatarios.age` por PR.

2. **Destino externo**: elige un almacenamiento fuera del Proxmox (otro servidor por SFTP, un bucket S3 o compatible, Backblaze B2…) y configúralo como remoto de rclone **con el usuario del servicio**: `sudo -u USUARIO -H rclone config`. El destino no debe conservar versiones de archivos borrados más de 30 días (sin versionado, o con una regla de ciclo de vida).

3. **Archivos**, desde un checkout del tag desplegado, o desde los archivos de su release verificados con `cosign verify-blob` y `sha256sum --check` como en el paso 5 de [`despliegue.md`](despliegue.md#5-descargar-y-verificar-los-archivos-del-servidor) (agregando `respaldar-base`, `probar-restauracion`, `destinatarios.age`, `respaldo.conf.ejemplo`, `agrocom-respaldo.service` y `agrocom-respaldo.timer` a la descarga y quitando el prefijo `deploy/servidor/` de los comandos):

   ```bash
   sudo install -d -m 755 /opt/agrocom/respaldo /etc/agrocom
   sudo install -m 755 deploy/servidor/respaldar-base deploy/servidor/probar-restauracion /opt/agrocom/respaldo/
   sudo install -m 644 deploy/servidor/destinatarios.age /etc/agrocom/destinatarios.age
   sed "s/@USUARIO@/USUARIO/" deploy/servidor/respaldo.conf.ejemplo | sudo tee /etc/agrocom/respaldo.conf >/dev/null
   sudoedit /etc/agrocom/respaldo.conf          # RESPALDO_DESTINO=<remoto>:<ruta>
   sudo install -d -m 700 -o USUARIO /var/backups/agrocom
   sed "s/@USUARIO@/USUARIO/" deploy/servidor/agrocom-respaldo.service | sudo tee /etc/systemd/system/agrocom-respaldo.service >/dev/null
   sudo install -m 644 deploy/servidor/agrocom-respaldo.timer /etc/systemd/system/
   sudo systemctl daemon-reload
   sudo systemctl enable --now agrocom-respaldo.timer
   ```

4. **Primera corrida y comprobación:**

   ```bash
   sudo systemctl start agrocom-respaldo.service
   systemctl status agrocom-respaldo.service      # «respaldar-base: agrocom-...age (...) en N s» y «copiado a ...»
   systemctl list-timers agrocom-respaldo.timer
   ```

Cuando cambien los scripts o las claves públicas en el repo, se repite el paso 3 con los archivos nuevos.

## Prueba mensual de restauración

Corre donde está la clave privada (la máquina del dueño u otro equipo con Docker, `age` y `rclone` con acceso de lectura al destino), nunca en el contenedor 119:

```bash
./deploy/servidor/probar-restauracion --identidad ~/ruta/respaldo.key
```

Trae el respaldo más reciente del destino externo, levanta una MariaDB 10.11.13 descartable con la configuración de producción, descifra y carga el volcado en un solo flujo, cuenta tablas y migraciones y anota en `~/agrocom-restauraciones.log` la fecha, el archivo, los segundos y `OK`, `EXCEDE_RTO` o `FALLA`. El tiempo medido incluye la descarga: es la parte del RTO que depende de los datos. Para automatizarla en ese equipo se instalan `agrocom-prueba-restauracion.service` y `.timer` (primer lunes de cada mes) reemplazando `@USUARIO@` y `@IDENTIDAD@`.

Un resultado `EXCEDE_RTO` o `FALLA` se trata como incidente: el RTO declarado deja de ser cierto hasta corregirlo.

## Restaurar producción desde el respaldo programado

1. En la máquina con la clave privada: `rclone copyto <destino>/recientes/<archivo> .` y `age --decrypt -i respaldo.key <archivo> | gunzip > respaldo.sql`.
2. Copiar `respaldo.sql` al contenedor 119 por la red privada y seguir el paso «Datos» de [`despliegue.md`](despliegue.md#rollback) (app detenida, carga con el servicio `cliente`, base vaciada antes si hay tablas nuevas).
3. Borrar `respaldo.sql` de ambos equipos al terminar.
4. Reaplicar las eliminaciones de cuenta posteriores al respaldo (ADR 0047, punto 12). Hoy no hay herramienta para hacerlo (`bin/reaplicar-eliminaciones` está pendiente y el ADR 0047 figura «Parcial»): hasta que exista, se revisan a mano las eliminaciones ejecutadas desde la fecha del respaldo en la bitácora.
