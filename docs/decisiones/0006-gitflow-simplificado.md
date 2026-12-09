# ADR 0006 — Branching: GitFlow simplificado

**Estado:** Aceptada · **Reemplaza:** el trunk-based (`main` + ramas cortas `feat/...`/`fix/...`) de la definición técnica inicial.

## Contexto

El proyecto lo desarrolla una sola persona con agentes de IA como implementadores. El GitFlow clásico (main + develop + feature/\* + release/\* + hotfix/\*) está pensado para coordinar equipos con ciclos de release formales; para un solo desarrollador, `release/*` y `hotfix/*` agregan ceremonia sin nadie a quien coordinar. Al mismo tiempo, trunk-based puro pierde la separación entre "lo que ya está integrado" y "lo que ya está en producción", que sigue siendo útil incluso trabajando solo, porque las apps de campo (`agroya`) dependen del contrato de API estable en producción, no de lo que esté a medio integrar.

## Decisión

**GitFlow simplificado**, en ambos repositorios (`agroya-web` y `agroya`):

- **`master`**: rama estable. En `agroya-web`, cada merge a `master` dispara el deploy continuo (staging → producción), tal como ya definía `definicion_tecnica_repos_modulos_stack.md`. En `agroya`, cada merge a `master` puede recibir un tag SemVer + `versionCode` Android (`1.4.0+17`) cuando corresponde publicar una versión candidata.
- **`develop`**: rama de integración. Todo cambio entra acá primero, por PR.
- **`feature/*`**: una por historia de usuario o tarea técnica, nace de `develop`, muere mergeada a `develop` por PR.
- **`fix/*` y `bugfix/*`**: para correcciones puntuales; siguen el mismo camino que `feature/*`: nacen de `develop` y entran a `develop` por PR. El auto-merge no distingue por nombre de rama.
- **Release**: `master` recibe solo el PR de `develop` cuando lo integrado está listo para publicarse. No hay ningún flujo de `master` hacia `develop`.
- **Sin `release/*` ni `hotfix/*` formales** — no hay equipo esperando una rama de release; una corrección urgente es una `fix/*` corta que entra a `develop` y sale a `master` con el siguiente release.
- **Todo por Pull Request**, aunque el desarrollo sea en solitario: el PR es el punto en el que el desarrollador y el agente de IA revisan el diff antes de integrar — no es una formalidad de equipo, es el mecanismo de control de calidad.
- **Merge automatizado sin el "Enable auto-merge" nativo de GitHub**: esa característica requiere repositorio público en el plan Free (o cualquier visibilidad en planes de pago); `agroya-web` es privado, así que no está disponible sin cambiar de plan. En su lugar, `.github/workflows/auto-merge.yml` espera a que los checks requeridos terminen y mergea directamente por `gh pr merge` — mismo resultado (nadie hace el merge a mano), sin depender del plan de la organización.
- **Commits en español, imperativo**: `agrega validación de solape en sesiones` (heredado de la convención ya definida en los documentos legacy).

## Alternativas descartadas

- **Trunk-based puro** (la propuesta original): sin `develop`, pierde la frontera entre integrado y desplegado, que sigue teniendo valor porque `agroya` depende del contrato de API en producción.
- **GitFlow completo** (con `release/*` y `hotfix/*`): ceremonia de coordinación de equipo que no aporta valor con un solo desarrollador.

## Consecuencias

- La tarea TE-01 (Sprint 1) crea `develop` desde `master` en ambos repositorios como parte del esqueleto inicial.
- El primer commit de cada repo (esqueleto Laravel/Flutter, CI) se integra en `develop` y se mergea a `master` recién cuando la suite está en verde y el entorno de staging responde.
