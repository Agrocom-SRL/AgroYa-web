# Flujo de trabajo — GitFlow simplificado

Ver el porqué en `docs/decisiones/0006-gitflow-simplificado.md`. Esta es la versión operativa.

## Ramas

- **`master`**: rama estable. No despliega por sí sola: un tag `vX.Y.Z` sobre `master` dispara `release.yml`, que publica la imagen firmada y crea el release en borrador; publicarlo es la aprobación, y el contenedor 119 lo despliega solo, tras verificar la firma (ADR 0017 y 0056, `docs/seguridad/despliegue.md`).
- **`develop`**: rama de integración. Todo cambio (`feature/*`, `fix/*`, `bugfix/*`) se mergea acá primero, por PR. `master` recibe solo el PR de release desde `develop`.
- **`feature/<nombre-corto>`**: una por tarea de la cola (`docs/gestion/cola_tareas.md`). Nace de `develop`, muere mergeada a `develop`. El nombre son 2–3 palabras de **la función del proyecto** que construye (`feature/sync-idempotente`, `feature/ordenes-offline`), nunca de la actividad ni del número de tarea.
- **`fix/<nombre-corto>`** (o `bugfix/<nombre-corto>`): corrección puntual. Nace de `develop` y entra a `develop` por PR, igual que una `feature/*`; llega a `master` con el siguiente release.

No hay `release/*` ni `hotfix/*` — un solo desarrollador no necesita esa ceremonia.

## Flujo de una historia de usuario

```
git checkout develop
git pull
git checkout -b feature/nombre-de-la-hu
# implementar, con tests del criterio de aceptación primero
git push -u origin feature/nombre-de-la-hu
# abrir PR contra develop
```

## Antes de pushear

```
./bin/verify
```

Verifica lo afectado por tu diff contra `origin/develop` (Pint sobre lo tocado,
Larastan, las pruebas que el selector elige más el humo mínimo, y los assets si el
diff los toca) en el contenedor con PHP 8.3, y devuelve 0 solo si todo pasa. La suite
completa es `./bin/verify --todo` y corre sola en CI en el release a `master` y de
noche. Detalle en `docs/gestion/ci-por-impacto.md` y
`docs/gestion/automatizacion_desarrollo.md`.

El PR es el punto de revisión — propio y del agente de IA — antes de integrar, aunque el desarrollo sea en solitario. Se mergea cuando: la suite está en verde, el criterio de aceptación de la HU/TE tiene test, y (si toca sync, estados o dinero) se revisó línea por línea.

El merge no es manual: `.github/workflows/auto-merge.yml` integra el PR con
squash en cuanto el check `laravel-tests` queda verde. Un PR en **draft** queda
excluido a propósito (el job se saltea los borradores) — es la forma de decir
"esto espera revisión". Al marcarlo *Ready for review* el auto-merge corre.

Excepción: un PR que toca una ruta crítica (`.github/rutas-criticas.txt`: pipeline,
guardarraíles de los agentes, migraciones, contenedores y despliegue, compuertas de
la CI y autenticación) no se integra solo. Queda con la etiqueta
`requiere-fusion-manual` y el dueño lee el diff y lo fusiona (ADR 0056).

`develop` se mergea a `master` cuando un conjunto de features está listo para desplegarse — no automáticamente en cada PR a develop.

## Un PR = una HU

La unidad de entrega es la historia de usuario o la tarea técnica completa, con
todos sus criterios de aceptación cubiertos — no el commit, y no el pedazo que
entró en una sesión de trabajo. Mientras se avance sobre el mismo objetivo se
suman commits a la misma rama y al mismo PR. Un PR nuevo se abre cuando cambia
el objetivo.

Vale abrir el PR a mitad de camino si sirve para ver el avance, siempre que sea
**en borrador**: el auto-merge se saltea los borradores, así que no se integra
hasta marcarlo *Ready for review*.

## Commits

En español, imperativo: `agrega validación de solape en sesiones`, `corrige cálculo de hectárea acumulada en relevo`.

**Sin trailer `Co-Authored-By`.** Decisión explícita del usuario; desde el
1/9/2026 está aplicada mecánicamente con `includeCoAuthoredBy: false` en
`.claude/settings.json`, para que no dependa de que cada sesión se acuerde.
