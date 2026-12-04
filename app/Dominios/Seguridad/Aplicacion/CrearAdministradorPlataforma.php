<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Compartido\Infraestructura\Eloquent\IndiceUnico;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraAutoria;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use App\Dominios\Seguridad\Contratos\LecturaUsuariosPorRol;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Dominio\Excepciones\AdministradorYaExiste;
use App\Dominios\Seguridad\Dominio\Excepciones\CatalogoDeRolesIncompleto;
use App\Dominios\Seguridad\Dominio\Excepciones\UsuarioDuplicado;
use App\Dominios\Seguridad\Dominio\PermisosReservados;
use App\Dominios\Seguridad\Dominio\TipoUsuario;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecRole;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUserRole;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Alta de una cuenta de panel con el rol `administrador` (ADR 0046, punto 4;
 * `PermisosReservados::ID_ROL_ADMINISTRADOR`) SIN pasar por
 * {@see AsignarRolesUsuario}: ese caso de uso exige un `$actor` ya
 * autenticado con el permiso `seguridad.usuario.asignar_rol_administrador`
 * — que es exactamente lo que no existe todavía la primera vez que se
 * arranca una instalación nueva en producción (donde `DatabaseSeeder` no
 * siembra `AdminPlataformaSeeder`, que es solo `local`/`staging`). Es una
 * operación de infraestructura (el comando `agroya:crear-admin`, corrido
 * por quien tiene acceso al servidor), no una acción del panel: igual que
 * `AdminPlataformaSeeder` y `SeguridadSeeder`, no hay actor autenticado y
 * `created_by`/`updated_by` quedan en NULL por
 * {@see RegistraAutoria}
 * (`Auth::id()` no resuelve nada desde consola) — la bitácora de
 * {@see RegistraBitacora}
 * igual registra el alta, sin autor.
 *
 * Mismas garantías de fondo que {@see AsignarRolesUsuario}: cuenta de panel
 * (`tipo_cuenta = panel`, `type = interno`, sin `persona_id`), con
 * exactamente un rol, el del sistema.
 */
final class CrearAdministradorPlataforma
{
    public function __construct(
        private readonly LecturaUsuariosPorRol $usuariosPorRol,
    ) {}

    /** Si ya existe una cuenta de panel activa con el rol administrador. */
    public function hayAdministradorActivo(): bool
    {
        return $this->usuariosPorRol->idsConRol(PermisosReservados::ROL_ADMINISTRADOR) !== [];
    }

    /**
     * @throws AdministradorYaExiste si ya hay un administrador activo y
     *                               `$permitirOtro` es `false`.
     * @throws CatalogoDeRolesIncompleto si el catálogo no sembró el rol
     *                                   `administrador` todavía.
     * @throws UsuarioDuplicado si `$username`, `$email` o `$telefono` ya
     *                          pertenecen a otra cuenta viva.
     */
    public function ejecutar(
        string $username,
        string $name,
        string $password,
        ?string $email,
        ?string $telefono,
        bool $permitirOtro,
    ): SecUser {
        if (! $permitirOtro && $this->hayAdministradorActivo()) {
            throw AdministradorYaExiste::activo();
        }

        $rol = SecRole::query()->where('name', PermisosReservados::ROL_ADMINISTRADOR)->first();

        if ($rol === null) {
            throw CatalogoDeRolesIncompleto::faltaRol(PermisosReservados::ROL_ADMINISTRADOR);
        }

        return DB::transaction(function () use ($username, $name, $password, $email, $telefono, $rol): SecUser {
            $usuario = new SecUser([
                'name' => $name,
                'username' => $username,
                'email' => $email,
                'password' => $password,
                'type' => TipoUsuario::Interno,
                'tipo_cuenta' => TipoCuenta::Panel,
                'telefono' => $telefono,
                'persona_id' => null,
            ]);

            try {
                $usuario->save();
            } catch (QueryException $excepcion) {
                $this->relanzarComoDuplicado($excepcion, $username, $email, $telefono);
            }

            (new SecUserRole([
                'usuario_id' => $usuario->id,
                'rol_id' => $rol->id,
            ]))->save();

            return $usuario->refresh();
        });
    }

    /**
     * Misma traducción que {@see AsignarRolesUsuario::relanzarComoDuplicado()}
     * (ver ahí el porqué de los dos formatos de mensaje por driver), con
     * `telefono` sumado porque esta alta sí lo acepta.
     *
     * @throws UsuarioDuplicado si la violación corresponde a `username`, `email` o `telefono`.
     * @throws QueryException si la violación no es una de las contempladas.
     */
    private function relanzarComoDuplicado(QueryException $excepcion, string $username, ?string $email, ?string $telefono): never
    {
        $mensaje = $excepcion->getMessage();

        if (IndiceUnico::violado($mensaje, IndiceUnico::SEC_USUARIOS_USERNAME)) {
            throw UsuarioDuplicado::porUsername($username);
        }

        if ($email !== null && IndiceUnico::violado($mensaje, IndiceUnico::SEC_USUARIOS_EMAIL_TIPO_CUENTA)) {
            throw UsuarioDuplicado::porEmail($email);
        }

        if ($telefono !== null && IndiceUnico::violado($mensaje, IndiceUnico::SEC_USUARIOS_TELEFONO_TIPO_CUENTA)) {
            throw UsuarioDuplicado::porTelefono($telefono);
        }

        throw $excepcion;
    }
}
