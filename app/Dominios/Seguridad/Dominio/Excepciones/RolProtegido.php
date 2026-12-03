<?php

namespace App\Dominios\Seguridad\Dominio\Excepciones;

use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use App\Dominios\Seguridad\Aplicacion\AsignarPermisosRol;
use DomainException;

/**
 * Una operación sobre el catálogo de roles dejaría el sistema en un estado
 * del que no se puede volver desde el panel. No es falta de permiso
 * ({@see PermisoDenegado}): el actor está autorizado, la operación misma es
 * la que no puede existir.
 *
 * Son las formas de tirar la llave adentro de la casa que la pantalla
 * de roles hace posibles por primera vez — antes roles y permisos solo se
 * tocaban por seeder, donde el error se corrige editando el archivo y
 * volviendo a sembrar. Desde el panel no hay tal salida: si el último rol que
 * puede administrar permisos se queda sin ese permiso, nadie puede volver a
 * otorgárselo, y recuperar el sistema exige acceso al servidor.
 *
 * `DomainException` y no `AuthorizationException`: el controlador la traduce
 * a un mensaje de vuelta en la pantalla (`withErrors`), no a un 403 — el
 * usuario tiene todo el derecho de estar ahí, lo que pidió es lo que no se
 * puede hacer.
 */
final class RolProtegido extends DomainException
{
    /**
     * El conjunto de roles vivos que pueden administrar permisos no puede
     * quedar vacío: sin ninguno, la pantalla de roles queda inaccesible para
     * todo el mundo y no hay forma de revertirlo desde el panel.
     */
    public static function porUltimaLlave(string $codigoPermiso): self
    {
        return new self(Texto::de('seguridad.errores.rol_protegido_ultima_llave', ['permiso' => $codigoPermiso]));
    }

    /**
     * Quitarse a uno mismo, desde el rol con el que está operando, el permiso
     * de ver o administrar roles. El middleware `ResolverRolActivo` revalida
     * los permisos en CADA request, así que el efecto es inmediato: el
     * siguiente clic ya sería un 403 sobre la pantalla que se está usando.
     */
    public static function porRolActivoPropio(string $codigoPermiso): self
    {
        return new self(Texto::de('seguridad.errores.rol_protegido_rol_activo_propio', ['permiso' => $codigoPermiso]));
    }

    /**
     * Último rol vivo que tiene otorgado un permiso. Sin esta guarda el
     * permiso queda huérfano, y como nadie puede otorgar un permiso que no
     * tiene (la guarda anti-escalada de {@see AsignarPermisosRol}),
     * ningún rol podría recuperarlo: el permiso queda muerto en el catálogo
     * aunque el código lo siga exigiendo, y la pantalla que lo pide se vuelve
     * inalcanzable para siempre.
     */
    public static function porUltimoPortadorDelPermiso(string $codigoPermiso): self
    {
        return new self(Texto::de('seguridad.errores.rol_protegido_ultimo_portador', ['permiso' => $codigoPermiso]));
    }

    /**
     * Permiso reservado al administrador (`PermisosReservados`: usuarios,
     * roles, configuración, «ver como», carga de verificación) que se quiere
     * otorgar a otro rol: ningún otro rol los tiene.
     */
    public static function porPermisoReservado(string $codigoPermiso, string $nombreRol): self
    {
        return new self(Texto::de('seguridad.errores.rol_protegido_permiso_reservado', [
            'permiso' => $codigoPermiso,
            'rol' => $nombreRol,
        ]));
    }

    /** Roles con cuentas vivas detrás: dar de baja el rol las dejaría sin él. */
    public static function porTenerUsuarios(string $nombreRol, int $cantidad): self
    {
        $clave = $cantidad === 1
            ? 'seguridad.errores.rol_protegido_tiene_usuarios_uno'
            : 'seguridad.errores.rol_protegido_tiene_usuarios_varios';

        return new self(Texto::de($clave, ['rol' => $nombreRol, 'cantidad' => $cantidad]));
    }

    /** Dar de baja o desactivar el rol con el que se está operando. */
    public static function porSerElRolActivo(string $nombreRol): self
    {
        return new self(Texto::de('seguridad.errores.rol_protegido_es_rol_activo', ['rol' => $nombreRol]));
    }

    /** La matriz del administrador no se edita: tiene todos los permisos del panel. */
    public static function porMatrizDelAdministrador(): self
    {
        return new self(Texto::de('seguridad.errores.rol_protegido_matriz_administrador'));
    }

    /**
     * El rol del sistema (el administrador, id 1) no se elimina, no se renombra y
     * no se desactiva: es el que sostiene todo el panel.
     */
    public static function porRolDelSistema(string $nombreRol): self
    {
        return new self(Texto::de('seguridad.errores.rol_protegido_rol_del_sistema', ['rol' => $nombreRol]));
    }

    /** Un rol de las apps no es del panel: no se crea, edita ni elimina desde acá. */
    public static function porRolQueNoEsDelPanel(string $nombreRol): self
    {
        return new self(Texto::de('seguridad.errores.rol_protegido_no_es_del_panel', ['rol' => $nombreRol]));
    }

    /** Ya hay un rol con ese nombre (sin distinguir mayúsculas), también uno eliminado. */
    public static function porNombreDuplicado(string $nombreRol): self
    {
        return new self(Texto::de('seguridad.errores.rol_protegido_nombre_duplicado', ['rol' => $nombreRol]));
    }

    /** Quitarle el rol administrador a la única cuenta activa que lo tiene dejaría el sistema sin administrador. */
    public static function porUltimoAdministrador(): self
    {
        return new self(Texto::de('seguridad.errores.rol_protegido_ultimo_administrador'));
    }

    /** Una cuenta de panel tiene un solo rol, y es de ámbito panel. */
    public static function porUnSoloRolDelPanel(): self
    {
        return new self(Texto::de('seguridad.errores.rol_protegido_un_solo_rol'));
    }

    /** Los permisos de las apps no son del panel: no se otorgan a un rol del panel. */
    public static function porPermisoDeApp(string $codigoPermiso): self
    {
        return new self(Texto::de('seguridad.errores.rol_protegido_permiso_de_app', ['permiso' => $codigoPermiso]));
    }

    /** El panel no cambia el tipo ni el rol de una cuenta de app. */
    public static function porCuentaDeApp(): self
    {
        return new self(Texto::de('seguridad.errores.rol_protegido_cuenta_de_app'));
    }
}
