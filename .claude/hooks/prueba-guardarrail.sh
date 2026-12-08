#!/usr/bin/env bash
#
# Prueba de los guardarraíles. Se corre a mano:
#
#   .claude/hooks/prueba-guardarrail.sh
#
# Un guardarraíl que se puede apagar sin querer no es un guardarraíl, y estos
# son la única barrera que queda de pie cuando el ciclo corre de noche. Prueba
# los dos hooks: `guardarrail-bash.sh` (comandos) y `guardarrail-archivos.sh`
# (escritura de archivos).
#
# Los casos de git corren sobre repos temporales: un remoto, una carpeta
# principal en develop y un worktree en feature/*, como en el trabajo real.
#
# Los casos peligrosos se arman por partes para que este archivo no dispare
# los hooks al escribirse o al leerse.
#
set -uo pipefail
cd "$(dirname "$0")/../.." || exit 1
RAIZ=$PWD

HOOK_BASH=$RAIZ/.claude/hooks/guardarrail-bash.sh
HOOK_ARCHIVOS=$RAIZ/.claude/hooks/guardarrail-archivos.sh
fallos=0

# --- Repos temporales ----------------------------------------------------
T=$(mktemp -d "${TMPDIR:-/tmp}/prueba-guardarrail.XXXXXX") || exit 1
trap 'rm -rf "$T"' EXIT
export GIT_AUTHOR_NAME=t GIT_AUTHOR_EMAIL=t@t GIT_COMMITTER_NAME=t GIT_COMMITTER_EMAIL=t@t
G=git
GL="$G -c commit.gpgsign=false"
$G init -q --bare "$T/remoto.git"
$G init -q -b develop "$T/principal"
(
    cd "$T/principal" || exit 1
    echo base > base.txt && $G add . && $GL commit -qm base
    $G remote add origin "$T/remoto.git" && $G push -q origin develop
    $G branch master && $G push -q origin master
    $G fetch -q origin
    $G branch --set-upstream-to=origin/develop develop >/dev/null
    # feature/subida: subida al remoto, sin commits propios pendientes.
    $G branch feature/subida && $G push -q origin feature/subida
    # feature/sin-subir: commit que no está en ningún remoto.
    $G checkout -q -b feature/sin-subir && echo x > solo-local.txt && $G add . && $GL commit -qm local
    # feature/squash: su contenido entra a develop con otro commit (squash).
    $G checkout -q develop && $G checkout -q -b feature/squash && echo s > squash.txt && $G add . && $GL commit -qm sq
    $G checkout -q develop && echo s > squash.txt && $G add . && $GL commit -qm 'squash de feature/squash' && $G push -q origin develop
    $G worktree add -q -b feature/x "$T/wt"
    $G worktree add -q "$T/wt-master" master
) || { echo "no se pudo armar el repo temporal"; exit 1; }
PRINCIPAL="$T/principal"   # en develop
WT="$T/wt"                 # en feature/x, la principal sigue en develop
WTM="$T/wt-master"         # en master

# El hook, cuando deja pasar, no imprime nada y sale 0. "pasa" es esa ausencia.
# comando · variables de entorno opcionales "CLAVE=valor CLAVE=valor" · cwd (por defecto el worktree)
decision_bash() {
    local salida cwd="${3:-$WT}"
    salida=$(printf '%s' "$1" | jq -Rs --arg c "$cwd" '{cwd:$c,tool_input:{command:.}}' |
             env ${2:-} "$HOOK_BASH" 2>/dev/null |
             jq -r '.hookSpecificOutput.permissionDecision // empty' 2>/dev/null)
    printf '%s' "${salida:-pasa}"
}

# archivo · contenido (Write) · variables de entorno "CLAVE=valor CLAVE=valor"
decision_archivo() {
    local ruta="$1" contenido="$2" env="${3:-}" salida
    salida=$(env $env sh -c 'jq -cn --arg r "$1" --arg c "$2" "{tool_input:{file_path:\$r,content:\$c}}"' _ "$ruta" "$contenido" |
             env $env "$HOOK_ARCHIVOS" 2>/dev/null |
             jq -r '.hookSpecificOutput.permissionDecision // empty' 2>/dev/null)
    printf '%s' "${salida:-pasa}"
}

caso() {
    local esperado="$1" nombre="$2" real="$3"
    if [ "$real" = "$esperado" ]; then
        printf '\033[32m  ✓ %-62s %s\033[0m\n' "$nombre" "$real"
    else
        printf '\033[31m  ✗ %-62s esperaba %s, dio %s\033[0m\n' "$nombre" "$esperado" "$real"
        fallos=$((fallos + 1))
    fi
}

ECHO_ANTES='echo encabezado del script
'
ENV_REAL='.env'

printf '\n\033[1m── guardarrail-bash.sh · historia y secretos · tiene que denegar ──\033[0m\n'
caso deny "push a develop, con echo antes"       "$(decision_bash "${ECHO_ANTES}$G push origin develop")"
caso deny "reset en duro, con echo antes"        "$(decision_bash "${ECHO_ANTES}$G reset --hard origin/develop")"
caso deny "push forzado, con echo antes"         "$(decision_bash "${ECHO_ANTES}$G push --force origin feature/x")"
caso deny "push forzado corto -f"                "$(decision_bash "$G push -f origin feature/x")"
caso deny "clean -fdx, con echo antes"           "$(decision_bash "${ECHO_ANTES}$G clean -fdx")"
caso deny "filter-branch"                        "$(decision_bash "$G filter-branch --all")"
caso deny "reflog expire"                        "$(decision_bash "$G reflog expire --expire=now --all")"
caso deny "lectura del .env, con echo antes"     "$(decision_bash "${ECHO_ANTES}cat $ENV_REAL")"
caso deny "escritura del .env"                   "$(decision_bash "echo X=1 > $ENV_REAL")"
caso deny "borrado del .env"                     "$(decision_bash "rm $ENV_REAL")"
caso deny "echo encadenado con push"             "$(decision_bash "echo x && $G push origin develop")"
caso deny "echo con sustitución y push"          "$(decision_bash "echo \$($G push origin develop)")"

printf '\n\033[1m── guardarrail-bash.sh · base de datos · tiene que denegar ──\033[0m\n'
caso deny "migrate:fresh, con echo antes"        "$(decision_bash "${ECHO_ANTES}php artisan migrate:fresh")"
caso deny "db:wipe, con echo antes"              "$(decision_bash "${ECHO_ANTES}php artisan db:wipe")"
caso deny "volumen del compose, echo antes"      "$(decision_bash "${ECHO_ANTES}docker compose down -v")"
caso deny "borrado de volumen Docker"            "$(decision_bash "docker volume rm agrocom-mariadb-data")"
caso deny "DDL destructivo, con echo antes"      "$(decision_bash "${ECHO_ANTES}mariadb -e 'DROP TABLE sec_usuarios'")"

printf '\n\033[1m── guardarrail-bash.sh · lectura y datos · tiene que dejar pasar ──\033[0m\n'
caso pasa "solo un echo"                         "$(decision_bash 'echo hola')"
caso pasa "echo que MENCIONA un destructivo"     "$(decision_bash "echo 'no uses $G reset --hard nunca'")"
caso pasa "printf que menciona push a develop"   "$(decision_bash "printf 'no hagas $G push origin develop\n'")"
caso pasa "grep que menciona un borrado"         "$(decision_bash 'grep -rn "rm -rf" docs/')"
caso pasa "grep que menciona migrate:fresh"      "$(decision_bash "grep -rn 'migrate:fresh' docs/")"
caso pasa "artisan migrate normal"               "$(decision_bash 'php artisan migrate')"
caso pasa "varias líneas de echo"                "$(decision_bash 'echo uno
echo dos')"
caso pasa "heredoc con un destructivo en el cuerpo" "$(decision_bash "$G commit -F - <<'MSG'
nota: no uses $G reset --hard ni $G push origin develop
MSG")"
caso pasa "lectura del .env.example"             "$(decision_bash "cat ${ENV_REAL}.example")"
caso pasa "push forzado con lease a una rama feature" "$(decision_bash "$G push --force-with-lease origin feature/x")"

printf '\n\033[1m── rama efectiva: worktree en feature/x con la carpeta principal en develop ──\033[0m\n'
caso pasa "commit desde el worktree (cwd del JSON)"          "$(decision_bash "$G commit -m x")"
caso pasa "push de la rama feature desde el worktree"        "$(decision_bash "$G push -u origin feature/x")"
caso pasa "git -C worktree commit, cwd en la principal"     "$(decision_bash "$G -C $WT commit -m x" "" "$PRINCIPAL")"
caso pasa "cd worktree && push feature, cwd en la principal" "$(decision_bash "cd $WT && $G push -u origin feature/x" "" "$PRINCIPAL")"
caso deny "commit en la carpeta principal (develop)"         "$(decision_bash "$G commit -m x" "" "$PRINCIPAL")"
caso deny "push desde la carpeta principal (develop)"        "$(decision_bash "$G push -u origin feature/x" "" "$PRINCIPAL")"
caso deny "git -C principal commit, cwd en el worktree"      "$(decision_bash "$G -C $PRINCIPAL commit -m x")"
caso deny "cd principal && commit, cwd en el worktree"       "$(decision_bash "cd $PRINCIPAL && $G commit -m x")"
caso deny "commit en master"                                 "$(decision_bash "$G commit -m x" "" "$WTM")"
caso deny "commit en develop ya no pide confirmación (deny)" "$(decision_bash "$G commit --amend -m x" "" "$PRINCIPAL")"
caso deny "merge sin fast-forward en develop"                "$(decision_bash "$G merge feature/x" "" "$PRINCIPAL")"
caso deny "merge --no-ff en develop"                         "$(decision_bash "$G merge --no-ff feature/x" "" "$PRINCIPAL")"
caso deny "merge --ff-only de otra rama en develop"          "$(decision_bash "$G merge --ff-only feature/x" "" "$PRINCIPAL")"
caso deny "merge --ff-only de origin/master en develop"      "$(decision_bash "$G merge --ff-only origin/master" "" "$PRINCIPAL")"
caso deny "rebase en develop"                                "$(decision_bash "$G rebase feature/x" "" "$PRINCIPAL")"
caso deny "cherry-pick en develop"                           "$(decision_bash "$G cherry-pick abc123" "" "$PRINCIPAL")"
caso deny "revert en develop"                                "$(decision_bash "$G revert HEAD" "" "$PRINCIPAL")"
caso deny "am en develop"                                    "$(decision_bash "$G am parche.patch" "" "$PRINCIPAL")"
caso deny "pull sin --ff-only en develop"                    "$(decision_bash "$G pull" "" "$PRINCIPAL")"
caso deny "pull --rebase en develop"                         "$(decision_bash "$G pull --rebase" "" "$PRINCIPAL")"
caso deny "pull --ff-only de otra rama en develop"           "$(decision_bash "$G pull --ff-only origin feature/subida" "" "$PRINCIPAL")"

printf '\n\033[1m── sincronizar develop y master con fast-forward ──\033[0m\n'
caso pasa "pull --ff-only en develop"                        "$(decision_bash "$G pull --ff-only" "" "$PRINCIPAL")"
caso pasa "pull --ff-only origin develop en develop"         "$(decision_bash "$G pull --ff-only origin develop" "" "$PRINCIPAL")"
caso pasa "merge --ff-only origin/develop en develop"        "$(decision_bash "$G merge --ff-only origin/develop" "" "$PRINCIPAL")"
caso pasa "git -C principal pull --ff-only, cwd en el worktree" "$(decision_bash "$G -C $PRINCIPAL pull --ff-only")"
caso pasa "fetch en develop"                                 "$(decision_bash "$G fetch origin" "" "$PRINCIPAL")"
caso pasa "pull --ff-only en master"                         "$(decision_bash "$G pull --ff-only" "" "$WTM")"
caso pasa "merge --ff-only origin/master en master"          "$(decision_bash "$G merge --ff-only origin/master" "" "$WTM")"

printf '\n\033[1m── push: el destino se compara como token exacto ──\033[0m\n'
for rama in develop master main; do
    caso deny "push origin $rama"                            "$(decision_bash "$G push origin $rama")"
    caso deny "push origin HEAD:$rama"                       "$(decision_bash "$G push origin HEAD:$rama")"
    caso deny "push origin +$rama"                           "$(decision_bash "$G push origin +$rama")"
    caso deny "push origin refs/heads/$rama"                 "$(decision_bash "$G push origin refs/heads/$rama")"
    caso deny "push origin HEAD:refs/heads/$rama"            "$(decision_bash "$G push origin HEAD:refs/heads/$rama")"
    caso deny "borrar $rama con --delete"                    "$(decision_bash "$G push origin --delete $rama")"
    caso deny "borrar $rama con :$rama"                      "$(decision_bash "$G push origin :$rama")"
done
caso deny "push --all"                                       "$(decision_bash "$G push --all origin")"
caso deny "push --mirror"                                    "$(decision_bash "$G push --mirror origin")"
caso pasa "borrar remota dependabot/.../develop/..."         "$(decision_bash "$G push origin --delete dependabot/npm_and_yarn/develop/lodash-4.17")"
caso pasa "borrar remota con :dependabot/.../develop/..."    "$(decision_bash "$G push origin :dependabot/pub/develop/dio-5")"
caso pasa "borrar una rama feature remota"                   "$(decision_bash "$G push origin --delete feature/subida")"
caso pasa "rama cuyo nombre contiene develop"                "$(decision_bash "$G push -u origin feature/develop-algo")"
caso pasa "HEAD:feature/develop-fix"                         "$(decision_bash "$G push origin HEAD:feature/develop-fix")"
caso pasa "develop como origen hacia una rama feature"       "$(decision_bash "$G push origin develop:feature/copia")"
caso pasa "rama master-algo"                                 "$(decision_bash "$G push origin fix/master-algo")"

printf '\n\033[1m── git branch -D ──\033[0m\n'
caso pasa "-D de una rama ya subida (sin commits locales)"   "$(decision_bash "$G branch -D feature/subida")"
caso pasa "-D de una rama cuyo contenido ya está en origin/develop (squash)" "$(decision_bash "$G branch -D feature/squash")"
caso pasa "-D de una rama que no existe"                     "$(decision_bash "$G branch -D feature/no-existe")"
caso deny "-D de una rama con commits sin subir"             "$(decision_bash "$G branch -D feature/sin-subir")"
caso deny "-D con echo antes, rama con commits sin subir"    "$(decision_bash "${ECHO_ANTES}$G branch -D feature/sin-subir")"
caso deny "-D de develop"                                    "$(decision_bash "$G branch -D develop")"
caso deny "-D de master"                                     "$(decision_bash "$G branch -D master")"
caso deny "-D con comodín"                                   "$(decision_bash "$G branch -D 'feature/*'")"
caso pasa "branch -d no entra en la regla"                   "$(decision_bash "$G branch -d feature/subida")"

printf '\n\033[1m── rm -rf ──\033[0m\n'
caso pasa "en el scratchpad (/tmp)"                          "$(decision_bash 'rm -rf /tmp/claude-501/algo')"
caso pasa "en /private/tmp"                                  "$(decision_bash 'rm -rf /private/tmp/claude-501/algo')"
caso pasa "en .claude/worktrees/ (relativa)"                 "$(decision_bash 'rm -rf .claude/worktrees/agent-1')"
caso pasa "en .claude/worktrees/ (absoluta)"                 "$(decision_bash "rm -rf $WT/.claude/worktrees/agent-1")"
caso pasa "node_modules/"                                    "$(decision_bash 'rm -rf node_modules')"
caso pasa "public/build/"                                    "$(decision_bash 'rm -rf public/build')"
caso pasa "public/build/ con ruta absoluta"                  "$(decision_bash "rm -rf $WT/public/build/assets")"
caso pasa "storage/framework/cache/"                         "$(decision_bash 'rm -rf storage/framework/cache')"
caso pasa "varias rutas permitidas"                          "$(decision_bash 'rm -rf node_modules public/build /tmp/x')"
caso deny "fuera del repo"                                   "$(decision_bash "${ECHO_ANTES}rm -rf /Users/alguien/cosas")"
caso deny "código del repo (app/)"                                  "$(decision_bash 'rm -rf app')"
caso deny "todo .claude/worktrees/"                          "$(decision_bash 'rm -rf .claude/worktrees')"
caso deny "comodín en .claude/worktrees/"                    "$(decision_bash 'rm -rf .claude/worktrees/*')"
caso deny "comodín en /tmp"                                  "$(decision_bash 'rm -rf /tmp/*')"
caso deny "node_modules/ de una carpeta que no es un repo"          "$(decision_bash "rm -rf /var/empty/node_modules")"
caso deny "escape con .. desde node_modules"                 "$(decision_bash 'rm -rf node_modules/../app')"
caso deny "una ruta permitida y otra no"                     "$(decision_bash 'rm -rf node_modules app')"
caso deny "storage/ completo"                                "$(decision_bash 'rm -rf storage')"
caso deny "public/ completo"                                 "$(decision_bash 'rm -rf public')"
caso deny "el home"                                          "$(decision_bash 'rm -rf ~')"
caso deny "variable sin resolver"                            "$(decision_bash 'rm -rf $DIR/node_modules')"
caso pasa "rm sin -r no entra en la regla"                   "$(decision_bash 'rm -f /Users/alguien/x.txt')"

printf '\n\033[1m── guardarrail-archivos.sh · tiene que denegar ──\033[0m\n'
caso deny "escritura del .env real"              "$(decision_archivo "$PWD/.env" 'ALGO=1')"
caso deny "CLAUDE.md, incluso de noche descongelado" \
    "$(decision_archivo "$PWD/CLAUDE.md" 'nueva invariante' 'AGROCOM_TURNO_NOCHE=1 AGROCOM_DESCONGELA=claude,tests,decisiones,github')"
caso deny "tests/ de noche sin descongelar"       "$(decision_archivo "$PWD/tests/AlgoTest.php" 'contenido' 'AGROCOM_TURNO_NOCHE=1')"
caso deny ".claude/ de noche sin descongelar"    "$(decision_archivo "$PWD/.claude/agents/nuevo.md" 'contenido' 'AGROCOM_TURNO_NOCHE=1')"
caso deny "docs/decisiones/ de noche sin descongelar" "$(decision_archivo "$PWD/docs/decisiones/0099-x.md" 'contenido' 'AGROCOM_TURNO_NOCHE=1')"
caso deny ".github/ de noche sin descongelar"    "$(decision_archivo "$PWD/.github/workflows/ci.yml" 'contenido' 'AGROCOM_TURNO_NOCHE=1')"

printf '\n\033[1m── guardarrail-archivos.sh · tiene que dejar pasar ──\033[0m\n'
caso pasa "escritura del .env.example"            "$(decision_archivo "$PWD/.env.example" 'ALGO=1')"
caso pasa "código normal de noche, fuera de las zonas congeladas" \
    "$(decision_archivo "$PWD/app/Algo.php" 'contenido' 'AGROCOM_TURNO_NOCHE=1')"
caso pasa "tests/ de noche con descongela=tests"  "$(decision_archivo "$PWD/tests/AlgoTest.php" 'contenido' 'AGROCOM_TURNO_NOCHE=1 AGROCOM_DESCONGELA=tests')"
caso pasa "tests/ de día, sin turno noche"        "$(decision_archivo "$PWD/tests/AlgoTest.php" 'contenido')"

printf '\n'
if [ "$fallos" -eq 0 ]; then
    printf '\033[32m✓ Los guardarraíles responden como deben.\033[0m\n'
    exit 0
fi
printf '\033[31m✗ %s caso(s) mal. Los guardarraíles NO están protegiendo lo que dicen proteger.\033[0m\n' "$fallos"
exit 1
