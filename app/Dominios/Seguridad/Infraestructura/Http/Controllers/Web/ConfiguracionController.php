<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web;

use App\Dominios\Compartido\Aplicacion\EnviarCorreoDePrueba;
use App\Dominios\Compartido\Aplicacion\GuardarConfiguracion;
use App\Dominios\Compartido\Aplicacion\ListarConfiguracionPorGrupo;
use App\Dominios\Notificaciones\Contratos\LecturaDestinatariosDeAvisosPorCorreo;
use App\Dominios\Seguridad\Aplicacion\CuentasDeRevision;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Presentacion\CascaraPanel;
use App\Dominios\Seguridad\Infraestructura\Http\Requests\ActualizarConfiguracionRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * `GET /panel/configuracion`, `POST /panel/configuracion/{grupo}` (tarea 78,
 * HU-55): llaves y tokens con que EL SISTEMA se parametriza (mapas, correo,
 * integraciones) — separado a propósito de `/panel/organizacion` (los datos
 * de LA EMPRESA). Exclusivo del administrador (permisos reservados, ADR 0046):
 * dos permisos propios, `seguridad.configuracion.ver`/`.editar`, que ninguna
 * otra lista `PERMISOS_*` de `SeguridadSeeder` referencia.
 *
 * El modelo (`Configuracion`) y sus casos de uso viven en `Compartido`
 * (`plt_configuraciones`, tarea 78: "es plataforma, no negocio") — este
 * controlador los consume directo, mismo criterio que ya usan todos los
 * modelos `sec_*` con `ModeloDominio`/`RegistraBitacora` de ese mismo módulo:
 * `Compartido` es la plataforma transversal, no una vertical de negocio con
 * la que haya que cruzar por `Contratos/` (ADR 0003, `tests/Unit/ArquitecturaModulosTest.php`
 * excluye a `Compartido` de esa regla a propósito).
 *
 * NUNCA pasa un valor secreto a la vista: {@see ListarConfiguracionPorGrupo}
 * ya entrega el estado ("configurada"/"sin configurar") y, como mucho, los
 * últimos 4 caracteres — el corazón de la tarea. Este controlador es un
 * adaptador delgado (ADR 0008) que no toca ese contrato.
 */
final class ConfiguracionController
{
    private const PERMISO_VER = 'seguridad.configuracion.ver';

    private const PERMISO_EDITAR = 'seguridad.configuracion.editar';

    private const PERMISO_REVISION = 'seguridad.cuenta_revision.gestionar';

    public function index(
        Request $request,
        AutorizacionPanelWeb $autorizacion,
        CascaraPanel $cascara,
        ListarConfiguracionPorGrupo $listar,
        CuentasDeRevision $revision,
        LecturaDestinatariosDeAvisosPorCorreo $avisosPorCorreo,
    ): View {
        abort_unless($autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        /** @var SecUser $usuario */
        $usuario = $request->user('interno');
        $idRolActivo = (int) $request->session()->get('sec_rol_activo_id');
        $grupoActivo = $this->grupoActivo($request);

        return view('seguridad::pages.configuracion.index', array_merge(
            $cascara->para($usuario, $idRolActivo),
            [
                'grupos' => $this->grupos($grupoActivo),
                // Los TRES sectores se listan siempre, no solo el activo: las
                // pestañas alternan por clase CSS/Bootstrap en el cliente
                // (mismo mecanismo que `/panel/organizacion`), sin recarga —
                // así que el contenido de cada una ya tiene que estar en el
                // HTML desde este único GET.
                'filasPorGrupo' => collect((array) config('configuracion.grupos'))
                    ->mapWithKeys(fn (string $grupo): array => [$grupo => $listar->ejecutar($grupo)])
                    ->all(),
                // ADR 0110: aviso visible cuando los correos del sistema no le llegan a nadie.
                'avisosSinDestinatario' => ! $avisosPorCorreo->alguienLosRecibe(),
                'puedeEditar' => $autorizacion->tienePermiso($request, self::PERMISO_EDITAR),
                // Pestaña «Cuentas de revisión» (ADR 0097): solo con su permiso; los códigos se muestran para copiarlos a las tiendas.
                'puedeGestionarRevision' => $puedeRevision = $autorizacion->tienePermiso($request, self::PERMISO_REVISION),
                'cuentasDeRevision' => $puedeRevision ? $revision->listar() : collect(),
                'revisionActivas' => $puedeRevision && $revision->activas(),
            ],
        ));
    }

    public function actualizar(
        ActualizarConfiguracionRequest $request,
        string $grupo,
        AutorizacionPanelWeb $autorizacion,
        GuardarConfiguracion $guardar,
    ): RedirectResponse {
        abort_unless($autorizacion->tienePermiso($request, self::PERMISO_EDITAR), 403);
        abort_unless(in_array($grupo, config('configuracion.grupos'), true), 404);

        $datos = $request->validated();

        // Cada clave se guarda por su cuenta: una clave inválida se descarta y se informa, sin frenar a las demás.
        $errores = $request->erroresPorClave();
        $valores = array_diff_key((array) ($datos['valores'] ?? []), $errores);

        $guardar->ejecutar($grupo, $valores);

        $respuesta = redirect()->route('panel.configuracion.index', ['grupo' => $grupo]);

        if ($errores === []) {
            return $respuesta->with('estado', __('configuracion.guardada'));
        }

        // Solo vuelve el texto de las claves inválidas (ninguna es secreta): nunca un secreto viaja a la sesión.
        return $respuesta
            ->withInput(['valores' => array_intersect_key((array) $request->input('valores', []), $errores)])
            ->withErrors(collect($errores)->mapWithKeys(fn (string $mensaje, string $clave): array => ["valores.{$clave}" => $mensaje])->all());
    }

    /**
     * `DELETE /panel/configuracion/{grupo}/{clave}`: el botón «Quitar» de un campo, con confirmación. Quita el valor
     * guardado de ESA clave (la lectura vuelve al respaldo del servidor) y vuelve a la misma pestaña. Mismas guardas
     * que {@see actualizar()}: permiso de edición, grupo del catálogo y clave de ese grupo.
     */
    public function eliminar(
        Request $request,
        string $grupo,
        string $clave,
        AutorizacionPanelWeb $autorizacion,
        GuardarConfiguracion $guardar,
    ): RedirectResponse {
        abort_unless($autorizacion->tienePermiso($request, self::PERMISO_EDITAR), 403);
        abort_unless(in_array($grupo, config('configuracion.grupos'), true), 404);

        $meta = ((array) config('configuracion.claves'))[$clave] ?? null;
        abort_unless(is_array($meta) && $meta['grupo'] === $grupo, 404);

        $guardar->eliminar($clave);

        return redirect()
            ->route('panel.configuracion.index', ['grupo' => $grupo])
            ->with('estado', __('configuracion.eliminada', ['campo' => trans('configuracion.claves')[$clave] ?? $clave]));
    }

    /**
     * `POST /panel/configuracion/correo/prueba`: envía un correo de prueba al correo de la
     * cuenta de quien pulsa el botón (no a una dirección libre: el botón no sirve de relé)
     * con la configuración YA guardada. Responde con un resultado legible, sin el mensaje
     * del servidor ni la contraseña.
     */
    public function probarCorreo(
        Request $request,
        AutorizacionPanelWeb $autorizacion,
        EnviarCorreoDePrueba $enviar,
    ): RedirectResponse {
        abort_unless($autorizacion->tienePermiso($request, self::PERMISO_EDITAR), 403);

        /** @var SecUser $usuario */
        $usuario = $request->user('interno');
        $destino = trim((string) $usuario->email);

        $resultado = $destino === ''
            ? ['ok' => false, 'categoria' => 'sin_destino']
            : $enviar->ejecutar($destino);

        return redirect()
            ->route('panel.configuracion.index', ['grupo' => 'correo'])
            ->with('correo_prueba', [
                'ok' => $resultado['ok'],
                'mensaje' => $resultado['ok']
                    ? __('configuracion.correo_prueba.exito', ['destino' => $destino])
                    : __('configuracion.correo_prueba.error.'.$resultado['categoria']),
            ]);
    }

    /** `POST /panel/configuracion/revision/interruptor`: enciende o apaga todas las cuentas de revisión (ADR 0097). */
    public function interruptorRevision(Request $request, AutorizacionPanelWeb $autorizacion, CuentasDeRevision $revision): RedirectResponse
    {
        abort_unless($autorizacion->tienePermiso($request, self::PERMISO_REVISION), 403);

        $revision->cambiarInterruptor($request->boolean('activas'));

        return $this->volverARevision(__('configuracion.revision.interruptor_guardado'));
    }

    /** `POST /panel/configuracion/revision`: agrega una cuenta de revisión con su código fijo. */
    public function agregarRevision(Request $request, AutorizacionPanelWeb $autorizacion, CuentasDeRevision $revision): RedirectResponse
    {
        abort_unless($autorizacion->tienePermiso($request, self::PERMISO_REVISION), 403);

        $datos = $request->validate([
            'correo' => ['required', 'email', 'max:190'],
            'app' => ['required', 'in:cliente,proveedor'],
            'nota' => ['nullable', 'string', 'max:200'],
        ]);

        $revision->agregar($datos['correo'], $datos['app'], $datos['nota'] ?? null);

        return $this->volverARevision(__('configuracion.revision.agregada'));
    }

    /** `POST /panel/configuracion/revision/{id}/codigo`: genera un código nuevo; el anterior deja de valer. */
    public function regenerarRevision(Request $request, int $id, AutorizacionPanelWeb $autorizacion, CuentasDeRevision $revision): RedirectResponse
    {
        abort_unless($autorizacion->tienePermiso($request, self::PERMISO_REVISION), 403);

        $revision->regenerar($id);

        return $this->volverARevision(__('configuracion.revision.regenerado'));
    }

    /** `DELETE /panel/configuracion/revision/{id}`: quita la cuenta de la lista y revoca sus sesiones. */
    public function quitarRevision(Request $request, int $id, AutorizacionPanelWeb $autorizacion, CuentasDeRevision $revision): RedirectResponse
    {
        abort_unless($autorizacion->tienePermiso($request, self::PERMISO_REVISION), 403);

        $revision->quitar($id);

        return $this->volverARevision(__('configuracion.revision.quitada'));
    }

    private function volverARevision(string $mensaje): RedirectResponse
    {
        return redirect()->route('panel.configuracion.index', ['grupo' => 'revision'])->with('estado', $mensaje);
    }

    private function grupoActivo(Request $request): string
    {
        $grupos = [...config('configuracion.grupos'), 'revision'];
        $solicitado = $request->query('grupo');

        return in_array($solicitado, $grupos, true) ? $solicitado : $grupos[0];
    }

    /**
     * @return list<array{clave: string, label: string, active: bool}>
     */
    private function grupos(string $grupoActivo): array
    {
        return array_map(
            fn (string $clave): array => [
                'clave' => $clave,
                'label' => __("configuracion.grupo_{$clave}"),
                'active' => $clave === $grupoActivo,
            ],
            config('configuracion.grupos'),
        );
    }
}
