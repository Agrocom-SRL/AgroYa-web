<?php

namespace App\Dominios\Seguridad\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use App\Dominios\Seguridad\Aplicacion\AsignarRolesUsuario;
use App\Dominios\Seguridad\Aplicacion\EmitirTokenDispositivo;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Contratos\VetosDeCuentas;
use App\Dominios\Seguridad\Dominio\Excepciones\EmisionDirectaDeTokenNoPermitida;
use App\Dominios\Seguridad\Dominio\TipoUsuario;
use App\Dominios\Seguridad\Infraestructura\Http\IdentidadOperarioTokenSanctum;
use Database\Factories\SecUserFactory;
use DateTimeInterface;
use Illuminate\Auth\Authenticatable;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * Cuenta de acceso (ADR 0004; HU-01 diseño `modulos-roles` §5): un usuario,
 * un login, múltiples roles vía `sec_usuario_roles`. Autenticación por
 * `username` + password, nunca correo (memoria del proyecto).
 *
 * `persona_id` (interno) y `contrato_id` (portal) son atributos planos con
 * FK real en la base pero **sin** `belongsTo` Eloquent: cruzar hacia
 * `Personal`/`Comercial` con una relación violaría el ADR 0003 (un módulo no
 * importa modelos Eloquent ajenos). Quien necesite la persona u contrato
 * completo los resuelve por el Contrato/evento del módulo dueño, no por acá
 * (ADR 0011, extensión 26/8/2026, punto 5).
 *
 * Implementa `Authenticatable` directo (no extiende
 * `Illuminate\Foundation\Auth\User`) porque ya extiende `ModeloDominio` —
 * PHP no permite herencia múltiple de clases. La sesión persistente
 * ("Recordarme" del login) usa el `remember_token` estándar del trait
 * `Authenticatable`: la columna existe desde la migración
 * `2026_09_09_130001` y ya no se anula `getRememberTokenName()` — hacerlo
 * dejaba la casilla del login como decoración.
 *
 * Los roles se navegan vía `HasMany` hacia `SecUserRole` (no `belongsToMany`
 * con `->using()`): el pivote es un modelo Eloquent propio auditado
 * (extiende `ModeloDominio`, no la clase `Pivot` de Laravel — diseño
 * `modulos-roles` §5), y los stubs de tipos de `BelongsToMany::using()`
 * exigen que el pivote sea subtipo de `Pivot`, cosa que rompería el
 * requisito de auditoría/soft-delete si se cumpliera. `HasMany` no tiene esa
 * restricción y, de paso, aplica el soft-delete scope de `SecUserRole`
 * automáticamente (con el pivote implícito había que repetirlo a mano vía
 * `wherePivotNull`).
 *
 * @property int $id
 * @property string $name
 * @property string|null $username
 * @property string|null $email
 * @property string|null $password
 * @property TipoUsuario $type Heredado (`interno` | `cliente`): sin uso desde `tipo_cuenta`; se elimina en la reconsolidación.
 * @property TipoCuenta $tipo_cuenta `panel`, `cliente` o `proveedor` (ADR 0046): una cuenta tiene un solo tipo para siempre.
 * @property string|null $telefono Teléfono de la cuenta en E.164: único por tipo de cuenta (ADR 0046). No prueba posesión mientras `telefono_verificado_en` sea nulo.
 * @property Carbon|null $telefono_verificado_en Vestigio de antes del retiro del SMS (ADR 0089): el celular ya no se verifica y queda como dato de contacto sin verificar; el código de acceso va solo por correo.
 * @property Carbon|null $correo_verificado_en Cuándo se probó la posesión del correo con un código (ADR 0087); nulo mientras no.
 * @property Carbon|null $datos_editados_en Cuándo gastó su única edición directa de los datos personales (ADR 0088); nulo mientras le quede.
 * @property Carbon|null $email_verificado_en Cuándo se probó la posesión del correo de respaldo.
 * @property Carbon|null $mayoria_declarada_en Cuándo declaró ser mayor de 18 años al registrarse desde la app; nulo en las altas de la oficina.
 * @property Carbon|null $contrasena_cambiada_en Cuándo la cuenta del panel eligió su propia contraseña; nulo obliga a cambiarla en el primer ingreso (ADR 0083).
 * @property int|null $persona_legada_id Vínculo con `per_personas` (personal anterior), sin FK, hasta su retiro.
 * @property int|null $persona_id `sec_personas.id` en las cuentas de app; nulo en las de panel.
 * @property bool $persona_datos_difieren Los datos de persona enviados al registrarse no coinciden con los que ya estaban: lo revisa el administrador.
 * @property string|null $foto_perfil_ref
 * @property bool $state
 */
class SecUser extends ModeloDominio implements AuthenticatableContract, CanResetPasswordContract
{
    use Authenticatable;

    /**
     * Reset de contraseña por correo (tarea 66, ADR 0004 ampliación
     * 9/9/2026), solo para el panel: `getEmailForPasswordReset()` (default del
     * trait) ya lee `$this->email`, que es exactamente la columna de este
     * modelo — sin override. `sendPasswordResetNotification()` SÍ se
     * sobrescribe, pero en `SecUsuarioInterno` (la cuenta de panel), no acá:
     * `Password::broker('interno')` resuelve el usuario a través de ese
     * subtipo, así que solo una cuenta de panel puede pedir el enlace. Las
     * cuentas de app recuperan su acceso desde la app (fase A10).
     */
    use CanResetPassword;

    /**
     * Trait de Sanctum, obligatorio y no decorativo: `Guard::supportsTokens()`
     * comprueba literalmente que el modelo autenticable lo use
     * (`in_array(HasApiTokens::class, class_uses_recursive(...))`) — sin él
     * ningún token de dispositivo autentica. De acá se usan `withAccessToken()`
     * y `currentAccessToken()`; `tokens()` se sobrescribe abajo y
     * `createToken()` queda sellado.
     */
    use HasApiTokens;

    /** @use HasFactory<SecUserFactory> */
    use HasFactory;

    /**
     * Requerido por `CanResetPassword::sendPasswordResetNotification()`
     * (llama a `$this->notify()`) y por la notificación misma, que este
     * modelo dispara sobre sí — sin este trait, `notify()` no existe.
     */
    use Notifiable;

    /**
     * Bitácora de auditoría transversal (ADR 0007, invariante 9 de
     * CLAUDE.md): la cuenta lleva la misma columna `state` que los catálogos
     * de rol/permiso (activa/desactiva el acceso de todo el sistema), así
     * que la regla de `tests/Unit/BitacoraAuditoriaTest.php` la exige acá
     * también. `password` nunca entra al antes/después: ver
     * `BitacoraObserver::COLUMNAS_SENSIBLES`.
     */
    use RegistraBitacora;

    protected $table = 'sec_usuarios';

    /** Mientras es `true`, la bitácora no guarda el correo del antes/después (lo activa el cambio del correo de respaldo desde la app). */
    public bool $ocultarCorreoEnBitacora = false;

    /** @return list<string> */
    public function columnasSensiblesBitacora(): array
    {
        return $this->ocultarCorreoEnBitacora ? ['email'] : [];
    }

    /** @var list<string> */
    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'type',
        'tipo_cuenta',
        'telefono',
        'persona_id',
        'persona_datos_difieren',
        'state',
    ];

    /** @var list<string> */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => TipoUsuario::class,
            'tipo_cuenta' => TipoCuenta::class,
            'persona_id' => 'integer',
            'persona_datos_difieren' => 'boolean',
            'telefono_verificado_en' => 'datetime',
            'correo_verificado_en' => 'datetime',
            'datos_editados_en' => 'datetime',
            'email_verificado_en' => 'datetime',
            'mayoria_declarada_en' => 'datetime',
            'contrasena_cambiada_en' => 'datetime',
            'state' => 'boolean',
            'password' => 'hashed',
        ];
    }

    /**
     * Override explícito: la resolución por convención de `HasFactory`
     * asume que los modelos viven bajo `App\Models\`, y acá viven bajo
     * `App\Dominios\...\Infraestructura\Eloquent` (ADR 0003) — sin esto,
     * Laravel buscaría la factory en un namespace que no existe.
     */
    protected static function newFactory(): SecUserFactory
    {
        return SecUserFactory::new();
    }

    /**
     * Asignaciones de rol vivas del usuario (filas de `sec_usuario_roles`, no
     * `SecRole` directo — ver {@see idsDeRoles()} y {@see tienePermiso()}
     * para las consultas útiles).
     *
     * @return HasMany<SecUserRole, $this>
     */
    public function asignacionesDeRol(): HasMany
    {
        return $this->hasMany(SecUserRole::class, 'usuario_id');
    }

    /**
     * @return list<int> IDs de los roles asignados y vivos del usuario
     *                   (`sec_usuario_roles.deleted_at IS NULL`), sin filtrar
     *                   por `sec_roles.state` — úsalo para gestionar
     *                   asignaciones (p. ej. `AsignarRolesUsuario`), no para
     *                   decidir rol activo. Para eso, ver
     *                   {@see self::idsDeRolesActivos()}.
     */
    public function idsDeRoles(): array
    {
        return $this->asignacionesDeRol()
            ->pluck('rol_id')
            ->map(static fn (int|string $id): int => (int) $id)
            ->all();
    }

    /**
     * @return list<int> IDs de los roles del usuario que además de vivos
     *                   (asignación no revocada) siguen activos en el
     *                   catálogo (`sec_roles.state = true`). Es la lista que
     *                   gobierna el rol activo de sesión (ADR 0004,
     *                   extensión 27/8/2026): un rol desactivado en el
     *                   catálogo nunca cuenta como "el único rol vivo" para
     *                   auto-activarlo, ni aparece como opción en el
     *                   selector — evita que {@see ElegirRolActivo} reciba
     *                   un id que después rechaza por catálogo, cosa que
     *                   convertiría un login válido en un error 500.
     */
    public function idsDeRolesActivos(): array
    {
        return SecRole::query()
            ->join('sec_usuario_roles', 'sec_usuario_roles.rol_id', '=', 'sec_roles.id')
            ->where('sec_usuario_roles.usuario_id', $this->id)
            ->whereNull('sec_usuario_roles.deleted_at')
            ->where('sec_roles.state', true)
            ->pluck('sec_roles.id')
            ->map(static fn (int|string $id): int => (int) $id)
            ->all();
    }

    /**
     * Tokens de dispositivo vivos del usuario (HU-03). Sobrescribe el
     * `morphMany` del trait de Sanctum por un `HasMany` sobre `usuario_id`:
     * `sec_tokens_dispositivo` no lleva las columnas polimórficas
     * `tokenable_type`/`tokenable_id` porque el único portador posible de un
     * token en este sistema es una cuenta `sec_usuarios` — con morph se perdería
     * la FK real a cambio de una flexibilidad que nadie va a usar.
     *
     * Relación dentro del mismo módulo `Seguridad`, así que no aplica la
     * restricción de relaciones cruzadas de ADR 0011 (extensión 26/8/2026,
     * punto 5).
     *
     * @return HasMany<SecTokenDispositivo, $this>
     */
    public function tokens(): HasMany
    {
        return $this->hasMany(SecTokenDispositivo::class, 'usuario_id');
    }

    /**
     * Sellado. `createToken()` no conoce el dispositivo ni el rol activo, que
     * son obligatorios en `sec_tokens_dispositivo` (invariantes 1 y 10 de
     * CLAUDE.md), y además construye un `NewAccessToken` que exige una
     * instancia del modelo de token de Sanctum — que este proyecto no usa
     * (ver {@see SecTokenDispositivo}). Se sobrescribe para que el error
     * salga con nombre en vez de como un `TypeError` del paquete.
     *
     * @param  list<string>  $abilities
     *
     * @throws EmisionDirectaDeTokenNoPermitida siempre
     */
    public function createToken(string $name, array $abilities = ['*'], ?DateTimeInterface $expiresAt = null): never
    {
        throw EmisionDirectaDeTokenNoPermitida::usar(EmitirTokenDispositivo::class);
    }

    /**
     * Preferencia de panel del usuario (tema/idioma, HU-02). Relación
     * `HasOne` dentro del mismo módulo `Seguridad` — no cruza a otro módulo,
     * así que no aplica la restricción de `belongsTo`/`hasOne` cross-módulo
     * de ADR 0011 (extensión 26/8/2026, punto 5); esa restricción rige
     * relaciones hacia modelos de *otro* módulo (ADR 0011, extensión
     * 27/8/2026, punto 8).
     *
     * @return HasOne<SecUserPreferencia, $this>
     */
    public function preferencia(): HasOne
    {
        return $this->hasOne(SecUserPreferencia::class, 'usuario_id');
    }

    /**
     * Unión de permisos de TODOS los roles vivos del usuario, sin importar
     * cuál esté activo en la sesión actual. Correcto únicamente para
     * llamadores sin contexto de sesión de panel — hoy, {@see AsignarRolesUsuario}
     * (que su propio docblock declara "no depende de `Auth::id()`", ADR
     * 0004, extensión 27/8/2026, punto 5) y, desde HU-17 (tarea 24),
     * {@see IdentidadOperarioTokenSanctum::tienePermiso()}
     * para la API de campo: un token Sanctum por dispositivo no tiene "rol
     * activo de sesión" (ese concepto es de la cookie del panel, ADR 0004
     * extensión 27/8/2026 punto 6), así que la unión es la única evaluación
     * posible ahí, no un atajo.
     *
     * Cualquier llamador con una sesión de panel autenticada (controlador,
     * middleware, componente Livewire) NUNCA debe usar este método para
     * decidir permisos — usa {@see self::tienePermisoEnRol()} pasando el rol
     * activo de la sesión de forma explícita. Se optó por un método
     * separado sin parámetro opcional (alternativa (b) de la nota técnica
     * del ADR) en vez de agregar un parámetro `?int $idRolActivo = null` a
     * este mismo método: un default `null` que cae en unión es un
     * "fail-open" fácil de heredar por olvido en un call site nuevo con
     * sesión — invariante 10 de `CLAUDE.md` es no negociable.
     *
     * Un rol o permiso desactivado a nivel de catálogo (`state = false`) no
     * cuenta. Join explícito en vez de relaciones anidadas: cada tabla
     * intermedia (`sec_usuario_roles`, `sec_rol_permisos`) es soft-deleteable
     * y un JOIN de query builder no hereda el scope de borrado lógico del
     * modelo, así que se filtra a mano igual que se filtraría con cualquier
     * otra consulta cruda sobre esas tablas.
     */
    public function tienePermiso(string $codigo): bool
    {
        return SecRole::query()
            ->join('sec_usuario_roles', 'sec_usuario_roles.rol_id', '=', 'sec_roles.id')
            ->join('sec_rol_permisos', 'sec_rol_permisos.rol_id', '=', 'sec_roles.id')
            ->join('sec_permisos', 'sec_permisos.id', '=', 'sec_rol_permisos.permiso_id')
            ->where('sec_usuario_roles.usuario_id', $this->id)
            ->whereNull('sec_usuario_roles.deleted_at')
            ->whereNull('sec_rol_permisos.deleted_at')
            ->whereNull('sec_permisos.deleted_at')
            ->where('sec_roles.state', true)
            ->where('sec_permisos.code', $codigo)
            ->where('sec_permisos.state', true)
            ->exists();
    }

    /**
     * Variante consciente del rol activo (ADR 0004, extensión 27/8/2026,
     * punto 5, alternativa (b)): evalúa el permiso SOLO dentro de `$idRol`,
     * nunca la unión de todos los roles del usuario. Sin parámetro por
     * default a propósito — todo call site con sesión de panel (login, menú,
     * cambio de rol activo, y la re-exposición de `AsignarRolesUsuario`
     * detrás de un controlador) está obligado a resolver y pasar el rol
     * activo explícitamente, nunca a heredar la unión por omisión.
     *
     * No exige que `$idRol` sea uno de los roles vivos de este usuario: esa
     * verificación es responsabilidad de quien resuelve el rol activo de la
     * sesión (middleware `ResolverRolActivo`, caso de uso `ElegirRolActivo`)
     * — acá solo se evalúa el permiso puro rol→permiso, igual que
     * {@see self::tienePermiso()} lo hace para la unión.
     */
    public function tienePermisoEnRol(string $codigo, int $idRol): bool
    {
        return SecRole::query()
            ->join('sec_rol_permisos', 'sec_rol_permisos.rol_id', '=', 'sec_roles.id')
            ->join('sec_permisos', 'sec_permisos.id', '=', 'sec_rol_permisos.permiso_id')
            ->where('sec_roles.id', $idRol)
            ->whereNull('sec_rol_permisos.deleted_at')
            ->whereNull('sec_permisos.deleted_at')
            ->where('sec_roles.state', true)
            ->where('sec_permisos.code', $codigo)
            ->where('sec_permisos.state', true)
            ->exists();
    }

    protected static function booted(): void
    {
        // Todo cambio de celular o correo pasa por el control de vetos (ADR 0116).
        static::saving(function (self $cuenta): void {
            $telefono = $cuenta->isDirty('telefono') ? $cuenta->getAttribute('telefono') : null;
            $correo = $cuenta->isDirty('email') ? $cuenta->getAttribute('email') : null;
            if ($telefono !== null || $correo !== null) {
                app(VetosDeCuentas::class)->exigirLibre($telefono, $correo, null, null);
            }
        });
    }
}
