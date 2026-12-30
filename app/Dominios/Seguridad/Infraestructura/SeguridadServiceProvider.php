<?php

namespace App\Dominios\Seguridad\Infraestructura;

use App\Dominios\Indicadores\Contratos\IndicadoresDeCuentas;
use App\Dominios\Indicadores\Contratos\RefrescoAlGuardar;
use App\Dominios\Seguridad\Aplicacion\AnonimizarCuentaDeSeguridad;
use App\Dominios\Seguridad\Aplicacion\BuscarEnElPanel;
use App\Dominios\Seguridad\Aplicacion\CambiarCelularDeCuenta;
use App\Dominios\Seguridad\Aplicacion\CambiarCorreoDeCuenta;
use App\Dominios\Seguridad\Aplicacion\CodigosDeVerificacion;
use App\Dominios\Seguridad\Aplicacion\ConsultarActividadDeCuentas;
use App\Dominios\Seguridad\Aplicacion\DatosPublicosDeLaEmpresa;
use App\Dominios\Seguridad\Aplicacion\EjecutarEliminacionesDeCuenta;
use App\Dominios\Seguridad\Aplicacion\EliminacionDeContactosDeReferencia;
use App\Dominios\Seguridad\Aplicacion\EliminarCuentaDesdeElPanel;
use App\Dominios\Seguridad\Aplicacion\EliminarMiCuenta;
use App\Dominios\Seguridad\Aplicacion\GestionarContactosDeReferencia;
use App\Dominios\Seguridad\Aplicacion\GestionarFotoDePerfil;
use App\Dominios\Seguridad\Aplicacion\MaquinaEstados\MaquinaEstadosEliminacion;
use App\Dominios\Seguridad\Aplicacion\ObtenerAceptacionesDeUsuario;
use App\Dominios\Seguridad\Aplicacion\ObtenerEliminacionDeUsuario;
use App\Dominios\Seguridad\Aplicacion\ObtenerSesionesDeUsuario;
use App\Dominios\Seguridad\Aplicacion\PreferenciasDeApp;
use App\Dominios\Seguridad\Aplicacion\RevocarTokensDeCuenta;
use App\Dominios\Seguridad\Aplicacion\TokensDeVerificacionDeTelefono;
use App\Dominios\Seguridad\Aplicacion\VetarCuentas;
use App\Dominios\Seguridad\Contratos\AceptacionesLegales;
use App\Dominios\Seguridad\Contratos\ActividadDeCuentas;
use App\Dominios\Seguridad\Contratos\AltaDeContactosDeReferencia;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Contratos\BandejaDeCambiosDeDatos;
use App\Dominios\Seguridad\Contratos\CambioDeCelular;
use App\Dominios\Seguridad\Contratos\CambioDeCorreo;
use App\Dominios\Seguridad\Contratos\CanalesDeAvisoDeCuenta;
use App\Dominios\Seguridad\Contratos\ConfirmacionDePenalizacionesPorEliminacion;
use App\Dominios\Seguridad\Contratos\CuentasDeRevisionDeTiendas;
use App\Dominios\Seguridad\Contratos\CuentasPorContacto;
use App\Dominios\Seguridad\Contratos\CuentasVigentes;
use App\Dominios\Seguridad\Contratos\DatosPublicosEmpresa;
use App\Dominios\Seguridad\Contratos\EliminacionPorAdministrador;
use App\Dominios\Seguridad\Contratos\EnviadorDeCodigo;
use App\Dominios\Seguridad\Contratos\FotosDePerfil;
use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
use App\Dominios\Seguridad\Contratos\LecturaAceptacionesDeUsuario;
use App\Dominios\Seguridad\Contratos\LecturaContactosDeReferencia;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Seguridad\Contratos\LecturaEliminacionDeUsuario;
use App\Dominios\Seguridad\Contratos\LecturaSesionesDeUsuario;
use App\Dominios\Seguridad\Contratos\LecturaUsuariosPorRol;
use App\Dominios\Seguridad\Contratos\RegistroCuentas;
use App\Dominios\Seguridad\Contratos\VerificacionPreviaDeTelefono;
use App\Dominios\Seguridad\Contratos\VetosDeCuentas;
use App\Dominios\Seguridad\Dominio\NumeroDeTelefono;
use App\Dominios\Seguridad\Infraestructura\Codigos\EnviadorEnrutado;
use App\Dominios\Seguridad\Infraestructura\Console\ContarEliminacionesAtrasadasCommand;
use App\Dominios\Seguridad\Infraestructura\Console\EjecutarEliminacionesDeCuentaCommand;
use App\Dominios\Seguridad\Infraestructura\Console\LimpiarVerificacionesDeTelefonoCommand;
use App\Dominios\Seguridad\Infraestructura\Console\PurgarVetosCommand;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecTokenDispositivo;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUsuarioApp;
use App\Dominios\Seguridad\Infraestructura\Http\AutorizacionPanelWebSesion;
use App\Dominios\Seguridad\Infraestructura\Http\IdentidadOperarioTokenSanctum;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ResolverRolActivo;
use App\Dominios\Seguridad\Infraestructura\Http\Presentacion\PermisoVista;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Events\TokenAuthenticated;
use Laravel\Sanctum\Sanctum;

/**
 * Registra lo que el módulo `Seguridad` necesita exponer al framework y que
 * no se resuelve por convención (Eloquent y casos de uso ya se resuelven
 * solos vía autoload/constructor injection, sin necesitar esto).
 *
 * Primer `ServiceProvider` por módulo del proyecto — ADR 0003 preveía este
 * patrón ("cada módulo registra su propio ServiceProvider") sin haberlo
 * necesitado todavía. Nace acá porque las páginas Blade del panel (`pages/`,
 * `docs/diseno/sistema_diseno_panel.md` §3 nota de `pages/`: "son las
 * vistas reales bajo `Infraestructura/Http/` de cada módulo, ADR 0008 — no
 * le corresponde a `design-ui`") viven físicamente dentro de este módulo
 * (`Infraestructura/Http/Views/`), no bajo `resources/views/` — Blade
 * necesita que algo le informe esa ruta adicional. Un namespace de vista
 * (`seguridad::pages.dashboard`, etc.) en vez de agregar la ruta a secas
 * (`View::addLocation`) evita colisiones de nombre con vistas de otro módulo
 * que en el futuro adopte el mismo patrón.
 *
 * También registra la directiva `@puede('codigo.del.permiso')`, con la que
 * cualquier vista oculta un control sin permiso — ver {@see PermisoVista}
 * para por qué la decisión vive en una sola clase y por qué es fail-closed.
 *
 * Y, desde HU-03, el cableado de Sanctum para el token por dispositivo — ver
 * {@see self::configurarTokensDeDispositivo()}.
 */
final class SeguridadServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(VetosDeCuentas::class, VetarCuentas::class);
        $this->app->bind(EliminacionPorAdministrador::class, EliminarCuentaDesdeElPanel::class);
        $this->app->when(EliminarCuentaDesdeElPanel::class)->needs('$participantes')->giveTagged('eliminacion.participantes');
        $this->commands([PurgarVetosCommand::class]);
        $this->app->bind(CuentasVigentes::class, CuentasVigentesEloquent::class);
        $this->app->bind(ActividadDeCuentas::class, ConsultarActividadDeCuentas::class);
        $this->app->bind(CuentasDeRevisionDeTiendas::class, CuentasDeRevisionDeTiendasEloquent::class);
        // Frontera de Seguridad hacia otros módulos (ADR 0003, regla 2): un
        // controlador web de OTRO módulo (p. ej. Solicitudes) nunca
        // importa `SecUser` — pide el permiso/la cáscara por acá.
        $this->app->bind(AutorizacionPanelWeb::class, AutorizacionPanelWebSesion::class);

        // Misma frontera, para la API de campo (tarea 12): `Sincronizacion`
        // necesita saber qué persona de `Personal` firma el token sin
        // importar `SecUser`.
        $this->app->bind(IdentidadOperarioToken::class, IdentidadOperarioTokenSanctum::class);

        // Misma frontera, para `Notificaciones` (tarea 141, ADR 0025): a qué
        // cuentas avisar cuando un hecho le importa a un rol.
        $this->app->bind(LecturaUsuariosPorRol::class, LecturaUsuariosPorRolEloquent::class);

        // Misma frontera, para el marketplace (ADR 0036): `Proveedores` y
        // `Solicitudes` registran cuentas con rol y leen su nombre sin importar
        // `SecUser`.
        $this->app->bind(RegistroCuentas::class, RegistroCuentasEloquent::class);
        $this->app->bind(LecturaCuentas::class, RegistroCuentasEloquent::class);
        $this->app->bind(CuentasPorContacto::class, CuentasPorContactoEloquent::class);
        $this->app->bind(LecturaContactosDeReferencia::class, LecturaContactosDeReferenciaEloquent::class);
        $this->app->bind(AltaDeContactosDeReferencia::class, GestionarContactosDeReferencia::class);
        $this->app->tag(EliminacionDeContactosDeReferencia::class, 'eliminacion.participantes');
        // La bandeja «Cambios de datos» vive en Verificación (ADR 0096, F2a) y la consulta por este contrato.
        $this->app->bind(BandejaDeCambiosDeDatos::class, BandejaDeCambiosDeDatosEloquent::class);
        // La oficina corrige el celular de una cuenta de app desde la ficha (ADR 0086, enmienda del 2026-12-16).
        $this->app->bind(CambioDeCelular::class, CambiarCelularDeCuenta::class);
        // Y el correo, que es con lo que se entra a las apps (ADR 0089).
        $this->app->bind(CambioDeCorreo::class, CambiarCorreoDeCuenta::class);

        // Misma frontera, para `Notificaciones` (ADR 0099 punto 5 bis): los canales del aviso (sonido, vibración) que la
        // cuenta guardó junto con el tema de la app, para que `ArmarPush` los respete sin importar `SecUserPreferencia`.
        $this->app->bind(CanalesDeAvisoDeCuenta::class, PreferenciasDeApp::class);

        // Aceptación de términos y privacidad y declaración de mayoría de edad del autorregistro (ADR 0046, punto 31).
        $this->app->bind(AceptacionesLegales::class, AceptacionesLegalesEloquent::class);

        // Códigos de un solo uso (ADR 0046, punto 29): el dominio pide `EnviadorDeCodigo`; el código sale solo por correo, con
        // `Notification` (ADR 0089). En local, el SMTP es Mailpit.
        $this->app->bind(EnviadorDeCodigo::class, EnviadorEnrutado::class);

        // Verificación del teléfono «a la inversa» (retirada) (ADR 0071): el registro pide el token por el contrato y el
        // webhook responde por la Graph API.
        $this->app->bind(VerificacionPreviaDeTelefono::class, TokensDeVerificacionDeTelefono::class);

        // Eliminar mi cuenta (ADR 0047): cada módulo aporta impedimentos, efectos y anonimización etiquetando su
        // `ParticipanteDeEliminacion` con `eliminacion.participantes`; Seguridad no los conoce.
        $this->app->bind(EliminarMiCuenta::class, static fn ($app): EliminarMiCuenta => new EliminarMiCuenta(
            $app->make(CodigosDeVerificacion::class),
            $app->make(RevocarTokensDeCuenta::class),
            $app->make(MaquinaEstadosEliminacion::class),
            $app->tagged('eliminacion.participantes'),
            $app->make(ConfirmacionDePenalizacionesPorEliminacion::class),
        ));
        $this->app->bind(EjecutarEliminacionesDeCuenta::class, static fn ($app): EjecutarEliminacionesDeCuenta => new EjecutarEliminacionesDeCuenta(
            $app->tagged('eliminacion.participantes'),
            $app->make(AnonimizarCuentaDeSeguridad::class),
            $app->make(MaquinaEstadosEliminacion::class),
        ));

        // Foto de perfil de la cuenta: otros módulos piden solo su URL firmada.
        $this->app->bind(FotosDePerfil::class, GestionarFotoDePerfil::class);

        // Lectura de sesiones, aceptaciones y eliminaciones del usuario (ADR 0096 F6).
        $this->app->bind(LecturaSesionesDeUsuario::class, ObtenerSesionesDeUsuario::class);
        $this->app->bind(LecturaAceptacionesDeUsuario::class, ObtenerAceptacionesDeUsuario::class);
        $this->app->bind(LecturaEliminacionDeUsuario::class, ObtenerEliminacionDeUsuario::class);

        // Buscador global: el agregador recibe TODOS los proveedores que cada
        // módulo taggeó, sin conocer ninguno (ADR 0003, regla 2 — acá el
        // contrato viaja al revés: Seguridad no importa Comercial, es Comercial
        // el que se ofrece). Si un módulo no taggea nada, sus entidades
        // simplemente no aparecen en la búsqueda.
        $this->app->singleton(
            BuscarEnElPanel::class,
            static fn ($app): BuscarEnElPanel => new BuscarEnElPanel($app->tagged('busqueda.proveedores')),
        );
    }

    public function boot(): void
    {
        View::addNamespace('seguridad', app_path('Dominios/Seguridad/Infraestructura/Http/Views'));

        // Genera @puede / @elsepuede / @endpuede. Evalúa SIEMPRE contra el rol
        // activo de la sesión, nunca contra la unión de roles del usuario
        // (CLAUDE.md invariante 10).
        Blade::if('puede', fn (string $codigo): bool => PermisoVista::puede($codigo));

        // Datos públicos de la empresa (Sistema › Datos de la empresa) para el sitio y las páginas legales.
        $this->app->bind(DatosPublicosEmpresa::class, DatosPublicosDeLaEmpresa::class);

        View::composer(['sitio.*', 'legal.documento', 'components.templates.sitio-layout'], function ($vista): void {
            $vista->with('empresa', $this->app->make(DatosPublicosDeLaEmpresa::class)->todos());
        });

        if ($this->app->runningInConsole()) {
            $this->commands([ContarEliminacionesAtrasadasCommand::class, EjecutarEliminacionesDeCuentaCommand::class, LimpiarVerificacionesDeTelefonoCommand::class]);
        }

        $this->configurarTokensDeDispositivo();
        $this->configurarLimiteDeRegistroPublico();
        $this->configurarLimiteDeCodigosPublicos();
        $this->configurarLimitesDeVerificacionDeTelefono();
    }

    /**
     * Límites de la verificación por código de un solo uso (ADR 0086 y 0089). El inicio cuenta por IP (5 por minuto y 20
     * por hora) y por correo (5 por hora), exista o no la cuenta, así que el límite no revela nada y nadie llena de
     * códigos el correo de otra persona.
     */
    private function configurarLimitesDeVerificacionDeTelefono(): void
    {
        RateLimiter::for('verificacion-celular-inicio', function (Request $request): array {
            $limites = [
                Limit::perMinute(5)->by('verificacion-celular-inicio|minuto|'.$request->ip()),
                Limit::perHour(20)->by('verificacion-celular-inicio|hora|'.$request->ip()),
            ];

            // Por correo (ADR 0087 y 0089), con la misma normalización que el caso de uso. El celular ya no recibe códigos.
            $correo = $request->input('correo');
            if (is_string($correo) && trim($correo) !== '') {
                $limites[] = Limit::perHour(5)->by('verificacion-celular-inicio|correo|'.sha1(mb_strtolower(trim($correo))));
            }

            return $limites;
        });

        // Verificar un correo desde el perfil (ADR 0087, paso 4): por IP, por correo y por cuenta; el cupo de códigos de la
        // cuenta (CodigosDeVerificacion) se suma.
        RateLimiter::for('contacto-de-recuperacion', function (Request $request): array {
            $limites = [
                Limit::perMinute(5)->by('contacto-de-recuperacion|minuto|'.$request->ip()),
                Limit::perHour(20)->by('contacto-de-recuperacion|hora|'.$request->ip()),
                Limit::perHour(10)->by('contacto-de-recuperacion|cuenta|'.(Auth::guard('sanctum')->id() ?? $request->ip())),
            ];

            $correo = $request->input('correo');
            if (is_string($correo) && trim($correo) !== '') {
                $limites[] = Limit::perHour(5)->by('contacto-de-recuperacion|correo|'.sha1(mb_strtolower(trim($correo))));
            }

            return $limites;
        });

        RateLimiter::for('verificacion-celular-confirmar', function (Request $request): array {
            return [Limit::perHour(30)->by('verificacion-celular-confirmar|hora|'.$request->ip())];
        });

        // Entrar con el celular verificado (ADR 0086, etapa 2): el token ya prueba el teléfono; el límite por IP solo corta
        // el sondeo de tokens. Holgado porque los dispositivos de un lote comparten la IP del enlace satelital.
        RateLimiter::for('sesion-por-celular', function (Request $request): array {
            return [
                Limit::perMinute(10)->by('sesion-por-celular|minuto|'.$request->ip()),
                Limit::perHour(60)->by('sesion-por-celular|hora|'.$request->ip()),
            ];
        });
    }

    /**
     * Límite de los códigos sin sesión (`POST /api/auth/recuperar` y `/confirmar`, ADR 0046, punto 27). Cuenta por IP (5 por
     * minuto y 30 por hora) y por identificador escrito (10 cada 15 minutos), exista o no la cuenta, para que el límite no
     * revele nada y nadie agote los códigos de otra persona desde muchas IP.
     */
    private function configurarLimiteDeCodigosPublicos(): void
    {
        RateLimiter::for('codigos-publicos', function (Request $request): array {
            $crudo = trim((string) $request->input('identificador'));
            $identificador = NumeroDeTelefono::normalizar($crudo) ?? mb_strtolower($crudo);

            return [
                Limit::perMinute(5)->by('codigos-publicos|minuto|'.$request->ip()),
                Limit::perHour(30)->by('codigos-publicos|hora|'.$request->ip()),
                Limit::perMinutes(15, 10)->by('codigos-publicos|identificador|'.sha1($request->input('app').'|'.$identificador)),
            ];
        });
    }

    /**
     * Límite del registro público de clientes y proveedores (ADR 0036): son
     * endpoints sin autenticación que crean cuentas, así que sin un tope sirven
     * para llenar la base de cuentas basura. Por IP: 5 altas por minuto y 20
     * por hora (una oficina que registra a varios clientes seguidos cabe; un
     * script no).
     */
    private function configurarLimiteDeRegistroPublico(): void
    {
        RateLimiter::for('registro-publico', function (Request $request): array {
            return [
                Limit::perMinute(5)->by('registro-publico|minuto|'.$request->ip()),
                Limit::perHour(20)->by('registro-publico|hora|'.$request->ip()),
            ];
        });
    }

    /**
     * Cableado de Sanctum para el token por dispositivo (HU-03).
     *
     * `usePersonalAccessTokenModel` apunta al modelo del módulo
     * ({@see SecTokenDispositivo}, tabla `sec_tokens_dispositivo`) — sin esto,
     * Sanctum buscaría en `personal_access_tokens`, una tabla que este
     * proyecto no crea a propósito: no lleva prefijo de módulo (ADR 0011) ni
     * las columnas de auditoría y soft delete del ADR 0007.
     *
     * `authenticateAccessTokensUsing` agrega, sobre las validaciones propias
     * de Sanctum (existencia, caducidad, provider), las dos que hacen a la
     * seguridad de este sistema, revalidadas contra la base en CADA request:
     * que la cuenta siga habilitada, y que el rol con el que se emitió el
     * token siga siendo un rol vivo del usuario. Es el equivalente para la
     * app de campo de lo que {@see ResolverRolActivo} hace en el panel —
     * bloquear a alguien o revocarle un rol tiene efecto en el request
     * siguiente, sin que nadie tenga que acordarse de revocar el token a mano
     * (ADR 0004, extensión 27/8/2026, punto 2).
     */
    private function configurarTokensDeDispositivo(): void
    {
        Sanctum::usePersonalAccessTokenModel(SecTokenDispositivo::class);

        Sanctum::authenticateAccessTokensUsing(
            static function (SecTokenDispositivo $token, bool $esValidoParaSanctum): bool {
                if (! $esValidoParaSanctum) {
                    return false;
                }

                /** @var SecUsuarioApp|null $usuario */
                $usuario = $token->tokenable;

                if ($usuario === null || ! $usuario->state) {
                    return false;
                }

                // Nunca la unión de roles: el token vale por el rol con el
                // que se emitió, y solo mientras ese rol siga vivo
                // (invariante 10 de CLAUDE.md).
                return in_array($token->rol_id, $usuario->idsDeRolesActivos(), true);
            },
        );

        $this->registrarUltimoUso();
    }

    /**
     * `last_used_at` del token, escrito por nosotros y no por Sanctum
     * (`sanctum.last_used_at` está en `false` — ver el comentario largo en
     * config/sanctum.php).
     *
     * `saveQuietly()` es la pieza clave y tiene dos razones, ambas
     * suficientes por sí solas:
     *
     * 1. Sin eventos no corre `RegistraAutoria`, que llamaría a `Auth::id()`
     *    mientras el guard `sanctum` todavía está resolviendo al usuario —
     *    una re-entrada que se repite hasta agotar la memoria del proceso.
     * 2. Usar la app no es una edición del token: `updated_by` tiene que
     *    seguir diciendo quién lo emitió o lo revocó, no quién lo usó por
     *    última vez.
     */
    private function registrarUltimoUso(): void
    {
        Event::listen(static function (TokenAuthenticated $evento): void {
            // Siempre es un SecTokenDispositivo: es el único modelo de token
            // que este proyecto registra (ver usePersonalAccessTokenModel
            // arriba). El docblock del evento en Sanctum lo declara como su
            // propia clase de token, que no es la nuestra.
            /** @var SecTokenDispositivo $token */
            $token = $evento->token;

            // Vencimiento deslizante (ADR 0087): cada uso corre el vencimiento a `ahora + inactividad`.
            $token->forceFill([
                'last_used_at' => now(),
                'expires_at' => now()->addMinutes((int) config('sanctum.inactividad_minutos', 129600)),
            ])->saveQuietly();

            self::registrarActividad($token);
        });
    }

    /** Última actividad de la cuenta (ADR 0111): una escritura al día como mucho, no una por petición. */
    private static function registrarActividad(SecTokenDispositivo $token): void
    {
        /** @var SecUsuarioApp|null $usuario */
        $usuario = $token->tokenable;

        if ($usuario === null || ! array_key_exists('ultima_actividad_en', $usuario->getAttributes()) || str_starts_with((string) $usuario->getAttribute('ultima_actividad_en'), now()->toDateString())) {
            return;
        }

        $usuarioId = (int) $usuario->getKey();

        // Nunca tumba la petición de la app. La transacción es un punto de retorno si la petición ya tenía una abierta,
        // y la condición de fecha va en el UPDATE: con varias peticiones a la vez escribe una sola.
        $escritas = rescue(static fn (): int => DB::transaction(static fn (): int => DB::table('sec_usuarios')
            ->where('id', $usuarioId)
            ->whereNull('deleted_at')
            ->where(static fn ($q) => $q->whereNull('ultima_actividad_en')->orWhere('ultima_actividad_en', '<', now()->startOfDay()))
            ->update(['ultima_actividad_en' => now()])), 0);

        if ($escritas > 0) {
            RefrescoAlGuardar::despues(static fn (IndicadoresDeCuentas $indicadores) => $indicadores->refrescar($usuarioId));
        }
    }
}
