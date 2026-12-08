#!/usr/bin/env bash
#
# Guardarraíl de comandos destructivos (hook PreToolUse sobre Bash).
#
# Un deny de hook gana incluso sobre los modos permisivos, así que esta
# es la única capa que sigue de pie cuando no hay nadie mirando la
# pantalla. Lista negra explícita: lo que no está acá, pasa.
#
# Cada regla protege algo concreto de este repo:
#   - master, main y develop: solo reciben cambios por PR (ADR 0006); ahí no
#     se hace commit, merge, rebase, cherry-pick, revert, am ni push (sí se
#     sincronizan con fast-forward desde su remoto)
#   - la historia publicada en GitHub (sin push --force ni borrado de ramas
#     protegidas)
#   - el trabajo local sin subir (branch -D solo si no pierde commits)
#   - la base del compose, que tiene el seed demo del panel
#   - el .env real, que vive en la raíz junto al .env.example
#   - archivos ajenos al repo (rm -rf solo en temporales y carpetas de build)
#
set -uo pipefail
set -f

entrada=$(cat)
comando=$(printf '%s' "$entrada" | jq -r '.tool_input.command // ""' 2>/dev/null)
[ -z "$comando" ] && exit 0
cwd=$(printf '%s' "$entrada" | jq -r '.cwd // ""' 2>/dev/null)
[ -z "$cwd" ] && cwd=$PWD

# El cuerpo de un heredoc son datos, no comandos: un mensaje de commit que
# MENCIONA un comando destructivo no lo ejecuta. Se descarta ese cuerpo (no la
# línea que lo abre, que sí es un comando) antes de evaluar las reglas.
comando=$(printf '%s' "$comando" | awk '
{
    if (dentro) { if ($0 == delim) dentro = 0; next }
    print
    if (match($0, /<<-?[ \t]*(\042[^\042]+\042|\047[^\047]+\047|[A-Za-z_][A-Za-z0-9_]*)/)) {
        d = substr($0, RSTART, RLENGTH)
        sub(/^<<-?[ \t]*/, "", d)
        gsub(/[\042\047]/, "", d)
        delim = d
        dentro = 1
    }
}')

# Decisión al harness. "deny" corta; "ask" exige confirmación humana
# (que de noche, sin nadie para confirmar, equivale a cortar).
decidir() {
    jq -cn --arg d "$1" --arg r "$2" \
        '{hookSpecificOutput:{hookEventName:"PreToolUse",permissionDecision:$d,permissionDecisionReason:$r}}'
    exit 0
}

# `--` es obligatorio: sin él, grep lee un patrón como --force-with-lease
# como si fuera una opción suya y aborta.
coincide() { printf '%s' "$comando" | grep -qE -- "$1"; }

# Quita comillas de un token.
sin_comillas() {
    local t="$1"
    t="${t#\"}"; t="${t%\"}"; t="${t#\'}"; t="${t%\'}"
    printf '%s' "$t"
}

# --- Secretos --------------------------------------------------------
# El .env real es el único archivo del repo que no está versionado y no se
# puede recuperar si se pierde.
#
# La condición de escritura/borrado busca "cp/mv/rm" al principio de línea o
# tras un separador de comandos, no solo tras un espacio: un comando
# multilínea queda partido línea por línea más abajo, y en esa partición
# "rm archivo" empieza la línea sin espacio delante.
if coincide '(^|[[:space:]/"'"'"'])\.env([[:space:]"'"'"';|&]|$)' && ! coincide '\.env\.example'; then
    coincide '\b(cat|less|more|head|tail|bat|nl|od|xxd|strings|source|\.)\b' &&
        decidir deny 'Lectura del .env real. Los valores que necesites pedilos al usuario o leelos de .env.example.'
    coincide '(>>?[[:space:]]*|(^|[;&|]|[[:space:]])(cp|mv|rm|truncate)[[:space:]][^;&|]*)' &&
        decidir deny 'Escritura o borrado del .env real: es el único archivo del repo que no está versionado y no se puede recuperar.'
fi

# Un comando de búsqueda que solo MENCIONA un patrón peligroso no es peligroso:
# `echo "no uses git reset --hard"` no resetea nada. Esas líneas se descartan
# antes de evaluar las reglas de abajo.
#
# Se descartan LÍNEA POR LÍNEA: cuando la excepción se evaluaba sobre el
# comando entero, un solo `echo` en cualquier línea desactivaba todas las
# reglas que siguen.
#
# Una línea se descarta solo si es ENTERAMENTE una búsqueda: encadenar con `&&`,
# `;`, un backtick o un `$(...)` la vuelve a poner bajo la lupa, porque
# `echo x && git push` y `echo $(git push)` sí pushean. Un `$` suelto sigue
# permitido: `echo $RAMA` no ejecuta nada. Las reglas de secretos ya se
# evaluaron arriba, sobre el comando completo: ahí leer es justamente el riesgo.
comando=$(printf '%s' "$comando" |
    grep -vE '^[[:space:]]*(grep|rg|ag|echo|printf)[[:space:]]([^;&`$]|[$][^(])*$' || true)
[ -z "$(printf '%s' "$comando" | tr -d '[:space:]')" ] && exit 0

# --- Carpetas donde corre el git del comando -----------------------------
# La rama que cuenta es la de la carpeta donde se ejecuta el comando, no la de
# la carpeta del proceso: la carpeta principal puede estar en develop mientras
# un worktree trabaja en feature/*. Son los destinos de `cd` y de `git -C`; sin
# ninguno que exista, el `.cwd` de la sesión.
carpetas_del_comando() {
    local d hallo=0
    while IFS= read -r d; do
        [ -z "$d" ] && continue
        d=$(sin_comillas "$d")
        d="${d/#\~/$HOME}"
        d="${d/#\$HOME/$HOME}"
        d="${d/#\$\{HOME\}/$HOME}"
        [[ "$d" != /* ]] && d="$cwd/$d"
        if [ -d "$d" ]; then printf '%s\n' "$d"; hallo=1; fi
    done < <(printf '%s' "$comando" |
        grep -oE '(^|[;&|(][[:space:]]*)cd[[:space:]]+("[^"]+"|[^[:space:];&|)]+)|git([[:space:]]+-c[[:space:]]+[^[:space:]]+)*[[:space:]]+-C[[:space:]]+("[^"]+"|[^[:space:];&|)]+)' |
        sed -E 's/^.*(cd|-C)[[:space:]]+//')
    [ "$hallo" -eq 0 ] && printf '%s\n' "$cwd"
    return 0
}
CARPETAS=$(carpetas_del_comando)
BASE=$(printf '%s\n' "$CARPETAS" | head -n 1)

rama_de() { git -C "$1" symbolic-ref --short -q HEAD 2>/dev/null; }
protegida() { [[ "$1" =~ ^(master|main|develop)$ ]]; }

# --- Operaciones de git ---------------------------------------------------
# Cada invocación de git se evalúa por separado: OP es el subcomando y ARGS lo
# que sigue.
analizar_git() {
    OP=""; ARGS=""
    set -- $1
    shift
    while [ $# -gt 0 ]; do
        case "$1" in
            -c|-C) shift 2; continue ;;
        esac
        OP="$1"; shift; break
    done
    ARGS="$*"
}

# Argumentos que no son opciones, sin comillas, uno por línea.
posicionales() {
    local t
    for t in $1; do
        case "$t" in -*) continue ;; esac
        printf '%s\n' "$(sin_comillas "$t")"
    done
}

# Destino de un refspec de push sin `+`, sin `origen:` y sin `refs/heads/`.
destino_de_refspec() {
    local t
    t=$(sin_comillas "$1")
    t="${t#+}"
    t="${t##*:}"
    t="${t#refs/heads/}"
    printf '%s' "$t"
}

GIT_OPS='(commit|merge|rebase|cherry-pick|push|pull|revert|am|branch)'
while IFS= read -r seg; do
    [ -z "$seg" ] && continue
    analizar_git "$seg"
    case "$OP" in
        commit|merge|rebase|cherry-pick|push|pull|revert|am)
            # Estas operaciones no se hacen parado en una rama protegida. Única
            # excepción: sincronizarla con su remoto por fast-forward.
            while IFS= read -r d; do
                r=$(rama_de "$d")
                protegida "$r" || continue
                if [ "$OP" = "pull" ] && [[ " $ARGS " == *" --ff-only "* ]]; then
                    ok=1
                    pos=$(posicionales "$ARGS" | tr '\n' ' ')
                    case "$pos" in
                        ""|"origin "|"origin $r "|"origin refs/heads/$r ") ;;
                        *) ok=0 ;;
                    esac
                    [ "$ok" -eq 1 ] && continue
                fi
                if [ "$OP" = "merge" ] && [[ " $ARGS " == *" --ff-only "* ]]; then
                    pos=$(posicionales "$ARGS" | tr '\n' ' ')
                    case "$pos" in
                        "origin/$r "|"refs/remotes/origin/$r ") continue ;;
                    esac
                fi
                decidir deny "Estás en la rama protegida '$r' ($d). Ahí no se hace commit, merge, rebase, cherry-pick, revert, am ni push: solo se sincroniza con 'git pull --ff-only' o 'git merge --ff-only origin/$r'. Los cambios van en una rama feature/*, fix/* o bugfix/* y entran por PR."
            done <<<"$CARPETAS"
            ;;
    esac
    case "$OP" in
        push)
            # El destino de cada refspec se compara como token exacto: nombres
            # que solo contienen «develop» no son la rama protegida.
            borrar=0
            for t in $ARGS; do
                case "$t" in -d|--delete) borrar=1 ;; esac
            done
            for t in $ARGS; do
                case "$t" in
                    --all|--mirror)
                        decidir deny 'git push --all/--mirror empuja también las ramas protegidas. Esas ramas solo reciben cambios por PR.' ;;
                esac
            done
            primero=1
            while IFS= read -r t; do
                if [ "$primero" -eq 1 ]; then primero=0; continue; fi  # el remoto
                dest=$(destino_de_refspec "$t")
                protegida "$dest" &&
                    decidir deny "Este push apunta a '$dest' (o la borra). master, main y develop solo reciben cambios por PR (GitFlow simplificado) y no se borran."
            done < <(posicionales "$ARGS")
            ;;
        branch)
            forzado=0
            for t in $ARGS; do
                case "$t" in -D|-[A-Za-z]*D*) forzado=1 ;; esac
            done
            [[ " $ARGS " == *" --delete "* && " $ARGS " == *" --force "* ]] && forzado=1
            [ "$forzado" -eq 0 ] && continue
            while IFS= read -r n; do
                [ -z "$n" ] && continue
                case "$n" in
                    *'$'*|*'`'*|*'*'*) decidir deny "Borrado forzado de una rama que no se puede resolver ($n). Indicá el nombre exacto." ;;
                esac
                protegida "$n" && decidir deny "'$n' es una rama protegida y no se borra."
                git -C "$BASE" rev-parse --verify -q "refs/heads/$n" >/dev/null 2>&1 || continue
                # Sin commits fuera de los remotos: no se pierde nada.
                [ "$(git -C "$BASE" rev-list --count "$n" --not --remotes 2>/dev/null)" = "0" ] && continue
                # Su contenido ya está en origin/develop (típico tras un squash).
                arbol=$(git -C "$BASE" merge-tree --write-tree origin/develop "$n" 2>/dev/null | head -n 1)
                [ -n "$arbol" ] && [ "$arbol" = "$(git -C "$BASE" rev-parse 'origin/develop^{tree}' 2>/dev/null)" ] && continue
                decidir deny "La rama '$n' tiene commits que no están en ningún remoto ni en origin/develop: borrarla los pierde. Súbela (git push -u origin $n) o confirma con el usuario antes de borrarla."
            done < <(posicionales "$ARGS")
            ;;
    esac
done < <(printf '%s' "$comando" |
    grep -oE "(^|[;&|(\`[:space:]])git([[:space:]]+-[cC][[:space:]]+(\"[^\"]+\"|[^[:space:]]+))*[[:space:]]+${GIT_OPS}([[:space:]][^;&|)\`]*)?" |
    sed -E 's/^[;&|(`[:space:]]*//')

# --- Historia de git -------------------------------------------------
if coincide '\bgit[[:space:]]+push\b'; then
    coincide '(--force([[:space:]]|$)|[[:space:]]-f([[:space:]]|$))' && ! coincide '--force-with-lease' &&
        decidir deny 'git push --force reescribe historia ya publicada en GitHub. Si de verdad hace falta, lo hace el usuario a mano.'
fi

coincide '\bgit[[:space:]]+reset\b[^;&|]*--hard' &&
    decidir deny 'git reset --hard descarta cambios sin papelera. Si querés descartar, decilo y lo hacemos archivo por archivo.'
coincide '\bgit[[:space:]]+clean\b[^;&|]*-[[:alnum:]]*[fdx]' &&
    decidir deny 'git clean borra archivos no versionados — entre ellos el .env real.'
coincide '\bgit[[:space:]]+filter-branch\b|\bgit[[:space:]]+reflog[[:space:]]+expire\b' &&
    decidir deny 'Reescritura de historia local. Decisión del usuario, nunca automática.'

# --- Base de datos ---------------------------------------------------
coincide '\bartisan\b[^;&|]*\b(migrate:fresh|migrate:refresh|migrate:reset|db:wipe)\b' &&
    decidir deny 'Ese comando vacía la base del compose, que tiene el seed demo del panel (usuario camila.rojas y catálogo sec_*). Para probar migraciones: los tests corren contra SQLite en memoria.'
coincide '\bdocker([[:space:]]+|-)compose\b[^;&|]*\bdown\b[^;&|]*(-v|--volumes)' &&
    decidir deny 'docker compose down -v elimina el volumen agrocom-mariadb-data: se pierde la base de desarrollo entera.'
coincide '\bdocker[[:space:]]+volume[[:space:]]+rm\b' &&
    decidir deny 'Borrado de volumen Docker: se pierde la base de desarrollo.'
coincide '\b(DROP[[:space:]]+(DATABASE|TABLE|SCHEMA)|TRUNCATE[[:space:]]+TABLE)\b' &&
    decidir deny 'DDL destructivo suelto. Todo cambio de esquema va en una migración versionada (ADR 0007).'

# --- Sistema de archivos ------------------------------------------------
# rm -rf solo sobre lo que se regenera: temporales (incluido el scratchpad),
# worktrees de agentes y carpetas de build del propio repo.
CARPETAS_DE_BUILD='node_modules public/build storage/framework/cache'

ruta_borrable() {
    local p abs prefijo n
    p=$(sin_comillas "$1")
    p="${p/#\~/$HOME}"
    case "$p" in
        *'$'*|*'`'*|*..*) return 1 ;;
        /tmp/\*|/private/tmp/\*|*/worktrees/\*) return 1 ;;
        /tmp/?*|/private/tmp/?*) return 0 ;;
        .claude/worktrees/?*|*/.claude/worktrees/?*) return 0 ;;
    esac
    case "$p" in /*) abs="$p" ;; *) abs="$BASE/$p" ;; esac
    for n in $CARPETAS_DE_BUILD; do
        case "$abs" in
            */"$n"|*/"$n"/*)
                if [[ "$abs" == */"$n"/* ]]; then prefijo="${abs%%/$n/*}"; else prefijo="${abs%/$n}"; fi
                [ -d "$prefijo" ] && git -C "$prefijo" rev-parse --is-inside-work-tree >/dev/null 2>&1 && return 0 ;;
        esac
    done
    return 1
}

while IFS= read -r seg; do
    [ -z "$seg" ] && continue
    r=0; f=0; rutas=""
    set -- $seg
    shift
    for t in "$@"; do
        case "$t" in
            --recursive) r=1 ;;
            --force) f=1 ;;
            --) ;;
            --*) ;;
            -*) [[ "$t" == *[rR]* ]] && r=1; [[ "$t" == *f* ]] && f=1 ;;
            *) rutas="$rutas $t" ;;
        esac
    done
    [ "$r" -eq 1 ] && [ "$f" -eq 1 ] || continue
    for t in $rutas; do
        ruta_borrable "$t" ||
            decidir deny "rm -rf fuera de lo permitido ($t). Solo se borra en temporales (/tmp, scratchpad), .claude/worktrees/, node_modules/, public/build/ y storage/framework/cache/."
    done
done < <(printf '%s' "$comando" | grep -oE '(^|[;&|[:space:]])rm[[:space:]]+[^;&|]*' | sed -E 's/^[;&|[:space:]]*//')

exit 0
