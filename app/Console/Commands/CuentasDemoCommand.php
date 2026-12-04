<?php

namespace App\Console\Commands;

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\TipoDocumento;
use App\Dominios\Compartido\Infraestructura\Eloquent\BitacoraObserver;
use App\Dominios\Flota\Aplicacion\CrearEquipo;
use App\Dominios\Flota\Aplicacion\GestionarFotosDeDron;
use App\Dominios\Flota\Aplicacion\RegistrarDron;
use App\Dominios\Flota\Aplicacion\ResolverAprobacionDron;
use App\Dominios\Proveedores\Aplicacion\CargarDocumento;
use App\Dominios\Proveedores\Aplicacion\RegistrarProveedor;
use App\Dominios\Proveedores\Aplicacion\ResolverAprobacion;
use App\Dominios\Proveedores\Aplicacion\RevisarDocumento;
use App\Dominios\Proveedores\Dominio\RequisitosDocumentales;
use App\Dominios\Proveedores\Dominio\TipoSujeto;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Proveedores\Infraestructura\Http\Requests\RegistrarProveedorRequest;
use App\Dominios\Seguridad\Aplicacion\RevocarTokensDeCuenta;
use App\Dominios\Seguridad\Contratos\LecturaUsuariosPorRol;
use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUsuarioInterno;
use App\Dominios\Solicitudes\Aplicacion\CambiarEstadoDeCliente;
use App\Dominios\Solicitudes\Aplicacion\CrearSolicitud;
use App\Dominios\Solicitudes\Aplicacion\GestionarTerrenos;
use App\Dominios\Solicitudes\Aplicacion\PublicarSolicitud;
use App\Dominios\Solicitudes\Aplicacion\RegistrarCliente;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\RegistrarClienteRequest;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Cuentas de revisión de las tiendas (`docs/politicas/tiendas-y-privacidad.md` §1.10): una cuenta de
 * cliente y una de proveedor independiente (app operador), aprobadas y «verificadas por la oficina»,
 * con un dron aprobado y su equipo, más una solicitud abierta del cliente para que el operador tenga
 * algo que ofertar. El dueño lo corre una vez en producción:
 *
 *   docker compose exec app php artisan agroya:cuentas-demo --telefono-cliente=... --telefono-operador=...
 *
 * Todo pasa por los mismos casos de uso que el alta a mano del panel ({@see RegistrarCliente},
 * {@see RegistrarProveedor}) y la aprobación, con el administrador de la plataforma autenticado como
 * autor, así `created_by`, los historiales y la bitácora quedan como en el panel. Las cuentas son
 * visibles como cualquier otra (decisión del dueño): no hay marca de aislamiento.
 *
 * - Idempotente: una cuenta se reconoce por su teléfono y su tipo; si existe, no se toca (salvo
 *   `--restablecer-clave`), y no se crea otra solicitud si el cliente ya tiene una abierta.
 * - Una sola transacción: si algo falla no queda nada, tampoco los archivos que se alcanzaron a guardar.
 * - Las contraseñas se generan al azar y se muestran una sola vez; la bitácora nunca guarda la columna
 *   `password` ({@see BitacoraObserver}).
 */
final class CuentasDemoCommand extends Command
{
    /** Prefijo del usuario de las cuentas demo: protege de restablecer la clave de una cuenta real. */
    private const PREFIJO_USUARIO = 'demo.';

    private const DEPARTAMENTO = '07'; // Santa Cruz

    private const PROVINCIA = '0702'; // Warnes

    private const HECTAREAS_TERRENO = '120.0000';

    private const HECTAREAS_SOLICITUD = '80.0000';

    private const PRECIO_HA = '85.0000';

    protected $signature = 'agroya:cuentas-demo
        {--telefono-cliente= : Teléfono de la cuenta de cliente (referencia para entrar)}
        {--telefono-operador= : Teléfono de la cuenta de proveedor (app operador)}
        {--correo-cliente= : Correo de respaldo de la cuenta de cliente}
        {--correo-operador= : Correo de respaldo de la cuenta de proveedor}
        {--admin= : Usuario del administrador que figura como autor (por defecto, el primero)}
        {--restablecer-clave : Genera contraseñas nuevas si las cuentas ya existen}';

    protected $description = 'Crea (una vez) las cuentas demo de cliente y de operador para la revisión de las tiendas';

    /** @var list<array{0: ?string, 1: string}> archivos guardados en esta corrida (disco, `null` = el de medios, y ruta), para borrarlos si falla. */
    private array $archivos = [];

    /** @var list<string> imágenes marcador generadas en el directorio temporal, que se borran al terminar. */
    private array $temporales = [];

    /** @var list<list<string>> filas de la tabla final: app, usuario, teléfono, contraseña. */
    private array $claves = [];

    public function handle(
        LecturaUsuariosPorRol $roles,
        RegistrarCliente $registrarCliente,
        CambiarEstadoDeCliente $cambiarEstadoDeCliente,
        RegistrarProveedor $registrarProveedor,
        CargarDocumento $cargarDocumento,
        RevisarDocumento $revisarDocumento,
        ResolverAprobacion $resolverAprobacion,
        RegistrarDron $registrarDron,
        GestionarFotosDeDron $fotosDeDron,
        ResolverAprobacionDron $resolverAprobacionDron,
        CrearEquipo $crearEquipo,
        GestionarTerrenos $terrenos,
        CrearSolicitud $crearSolicitud,
        PublicarSolicitud $publicarSolicitud,
        RevocarTokensDeCuenta $revocarTokens,
        AlmacenDeMedios $almacen,
    ): int {
        // La instancia del comando se reutiliza dentro de un mismo proceso (Artisan::call): nada de una corrida anterior.
        $this->archivos = [];
        $this->temporales = [];
        $this->claves = [];

        $admin = $this->administrador($roles);

        if ($admin === null) {
            return self::FAILURE;
        }

        $telefonos = $this->telefonos();

        if ($telefonos === null) {
            return self::FAILURE;
        }

        [$telefonoCliente, $telefonoOperador] = $telefonos;

        $cuentaCliente = $this->cuentaExistente($telefonoCliente, TipoCuenta::Cliente);
        $cuentaOperador = $this->cuentaExistente($telefonoOperador, TipoCuenta::Proveedor);

        foreach ([[$cuentaCliente, $telefonoCliente, 'app_cliente'], [$cuentaOperador, $telefonoOperador, 'app_operador']] as [$cuenta, $telefono, $app]) {
            if ($cuenta !== null && ! str_starts_with($cuenta->username, self::PREFIJO_USUARIO)) {
                $this->error(__('ui.consola.cuentas_demo.telefono_ajeno', ['telefono' => $telefono, 'app' => __("ui.consola.cuentas_demo.{$app}"), 'usuario' => $cuenta->username]));

                return self::FAILURE;
            }
        }

        $correos = $this->correos($cuentaCliente === null, $cuentaOperador === null);

        if ($correos === null) {
            return self::FAILURE;
        }

        $datosCliente = $cuentaCliente === null ? $this->datosCliente($telefonoCliente, (string) $correos['cliente'], $admin->id) : null;
        $datosProveedor = $cuentaOperador === null ? $this->datosProveedor($telefonoOperador, (string) $correos['operador'], $admin->id) : null;

        if (! $this->valida($datosCliente, [...RegistrarClienteRequest::reglasDeRegistro(), 'email' => ReglasDeContacto::reglasDeAutorregistro(TipoCuenta::Cliente)['email']])
            || ! $this->valida($datosProveedor, [...RegistrarProveedorRequest::reglasDeRegistro(), 'email' => ReglasDeContacto::reglasDeAutorregistro(TipoCuenta::Proveedor)['email']])) {
            return self::FAILURE;
        }

        $this->line(__('ui.consola.cuentas_demo.autor', ['usuario' => $admin->username]));

        // El administrador de la plataforma queda autenticado en el guard del panel: `RegistraAutoria`
        // y la bitácora lo registran como autor, igual que un alta desde /panel.
        Auth::guard('interno')->setUser($admin);

        // ADR 0046, punto 20: el administrador puede aprobar lo que él mismo dio de alta. La regla vieja
        // («quien registra no aprueba») sigue en `proveedores.separar_funciones`; se apaga solo durante el alta.
        $separar = config('proveedores.separar_funciones');
        config(['proveedores.separar_funciones' => false]);

        $mensajes = [];
        DB::beginTransaction();

        try {
            if ($datosCliente !== null) {
                $cliente = $registrarCliente->ejecutar($datosCliente);
                $cambiarEstadoDeCliente->ejecutar($cliente->id, AccionAprobacion::Aprobar, $this->motivo(), $admin->id);
                $this->anotarClave('app_cliente', $datosCliente['username'], $telefonoCliente, $datosCliente['password']);
                $mensajes[] = __('ui.consola.cuentas_demo.cuenta_creada', ['app' => __('ui.consola.cuentas_demo.app_cliente'), 'usuario' => $datosCliente['username']]);
                $clienteUsuarioId = (int) $cliente->usuario_id;
            } else {
                /** @var SecUser $cuentaCliente */
                $clienteUsuarioId = (int) $cuentaCliente->id;
                $mensajes[] = $this->existente($cuentaCliente, 'app_cliente', $telefonoCliente, $revocarTokens);
            }

            if ($datosProveedor !== null) {
                $proveedor = $registrarProveedor->ejecutar($datosProveedor);
                $this->altaDelOperador($proveedor, $admin->id, $cargarDocumento, $revisarDocumento, $resolverAprobacion, $registrarDron, $fotosDeDron, $resolverAprobacionDron, $crearEquipo);
                $this->anotarClave('app_operador', $datosProveedor['username'], $telefonoOperador, $datosProveedor['password']);
                $mensajes[] = __('ui.consola.cuentas_demo.cuenta_creada', ['app' => __('ui.consola.cuentas_demo.app_operador'), 'usuario' => $datosProveedor['username']]);
            } else {
                /** @var SecUser $cuentaOperador */
                $mensajes[] = $this->existente($cuentaOperador, 'app_operador', $telefonoOperador, $revocarTokens);
            }

            $mensajes[] = $this->solicitud($clienteUsuarioId, $terrenos, $crearSolicitud, $publicarSolicitud);

            DB::commit();
        } catch (Throwable $excepcion) {
            DB::rollBack();
            $this->borrarArchivos($almacen);
            $this->error(__('ui.consola.cuentas_demo.fallo', ['error' => $excepcion->getMessage()]));

            return self::FAILURE;
        } finally {
            config(['proveedores.separar_funciones' => $separar]);
            Auth::guard('interno')->forgetUser();
            array_map(static fn (string $temporal): bool => @unlink($temporal), $this->temporales);
            $this->temporales = [];
        }

        foreach ($mensajes as $mensaje) {
            $this->info($mensaje);
        }

        if ($this->claves === []) {
            $this->line(__('ui.consola.cuentas_demo.sin_claves'));
        } else {
            $this->table((array) __('ui.consola.cuentas_demo.columnas'), $this->claves);
            $this->warn(__('ui.consola.cuentas_demo.claves_una_vez'));
        }

        $this->warn(__('ui.consola.cuentas_demo.advertencia'));

        return self::SUCCESS;
    }

    /** El administrador activo del panel que figura como autor: el pedido con `--admin` o el primero. */
    private function administrador(LecturaUsuariosPorRol $roles): ?SecUsuarioInterno
    {
        $ids = $roles->idsConRol('administrador');

        if ($ids === []) {
            $this->error(__('ui.consola.cuentas_demo.sin_administrador'));

            return null;
        }

        $pedido = trim((string) $this->option('admin'));
        $admin = SecUsuarioInterno::query()
            ->whereIn('id', $ids)
            ->when($pedido !== '', fn ($consulta) => $consulta->where('username', $pedido))
            ->orderBy('id')
            ->first();

        if ($admin === null) {
            $this->error(__('ui.consola.cuentas_demo.administrador_no_encontrado', ['usuario' => $pedido]));
        }

        return $admin;
    }

    /** @return array{0: string, 1: string}|null los dos teléfonos en E.164, o `null` si falta o no es válido alguno. */
    private function telefonos(): ?array
    {
        $crudos = $this->pedir(['telefono-cliente' => 'pregunta_telefono_cliente', 'telefono-operador' => 'pregunta_telefono_operador']);

        if ($crudos === null) {
            return null;
        }

        $normalizados = [];

        foreach ($crudos as $opcion => $crudo) {
            $validador = Validator::make(['telefono' => $crudo], ['telefono' => ['required', 'string', 'max:30', ReglasDeContacto::reglaTelefono()]]);

            if ($validador->fails()) {
                $this->error(__('ui.consola.cuentas_demo.dato_invalido', ['campo' => "--{$opcion}", 'error' => $validador->errors()->first()]));

                return null;
            }

            $normalizados[] = (string) ReglasDeContacto::telefono($crudo);
        }

        return [$normalizados[0], $normalizados[1]];
    }

    /** @return array{cliente: ?string, operador: ?string}|null los correos de las cuentas que hay que crear. */
    private function correos(bool $cliente, bool $operador): ?array
    {
        $pedidos = array_filter([
            'correo-cliente' => $cliente ? 'pregunta_correo_cliente' : null,
            'correo-operador' => $operador ? 'pregunta_correo_operador' : null,
        ]);

        $valores = $this->pedir($pedidos);

        return $valores === null ? null : [
            'cliente' => $valores['correo-cliente'] ?? null,
            'operador' => $valores['correo-operador'] ?? null,
        ];
    }

    /**
     * Lee cada opción; la que falta se pregunta, salvo sin interacción: ahí se falla nombrando las que faltan.
     *
     * @param  array<string, string>  $opciones  opción → clave de la pregunta
     * @return array<string, string>|null
     */
    private function pedir(array $opciones): ?array
    {
        $valores = [];
        $faltan = [];

        foreach ($opciones as $opcion => $pregunta) {
            $valor = trim((string) $this->option($opcion));

            if ($valor === '' && $this->input->isInteractive()) {
                $valor = trim((string) $this->ask(__("ui.consola.cuentas_demo.{$pregunta}")));
            }

            if ($valor === '') {
                $faltan[] = "--{$opcion}";

                continue;
            }

            $valores[$opcion] = $valor;
        }

        if ($faltan !== []) {
            $this->error(__('ui.consola.cuentas_demo.faltan_opciones', ['opciones' => implode(', ', $faltan)]));

            return null;
        }

        return $valores;
    }

    /** La cuenta viva de ese tipo con ese teléfono (único por tipo, ADR 0046 punto 25). */
    private function cuentaExistente(string $telefono, TipoCuenta $tipo): ?SecUser
    {
        return SecUser::query()->where('telefono', $telefono)->where('tipo_cuenta', $tipo->value)->first();
    }

    /**
     * Mismas reglas que el alta real (más el correo de respaldo obligatorio, como en el autorregistro).
     *
     * @param  array<string, mixed>|null  $datos
     * @param  array<string, mixed>  $reglas
     */
    private function valida(?array $datos, array $reglas): bool
    {
        if ($datos === null) {
            return true;
        }

        $validador = Validator::make($datos, $reglas);

        if ($validador->fails()) {
            foreach ($validador->errors()->messages() as $campo => $errores) {
                $this->error(__('ui.consola.cuentas_demo.dato_invalido', ['campo' => $campo, 'error' => $errores[0]]));
            }

            return false;
        }

        return true;
    }

    /**
     * @return array{tipo: string, nombre: string, username: string, email: string, password: string, telefono: string, razon_social: null, documento_fiscal: null, contactos: list<array{nombre: string, telefono: string}>, registrado_por: int}
     */
    private function datosCliente(string $telefono, string $correo, int $adminId): array
    {
        return [
            'tipo' => 'persona',
            'nombre' => 'Revisor Tiendas Cliente',
            'username' => self::PREFIJO_USUARIO.'cliente.'.self::digitos($telefono),
            'email' => $correo,
            'password' => self::claveAlAzar(),
            'telefono' => $telefono,
            'razon_social' => null,
            'documento_fiscal' => null,
            'contactos' => [],
            'registrado_por' => $adminId,
        ];
    }

    /**
     * El documento de la persona y el NIT son valores reservados de prueba (`DEMO` + los dígitos del teléfono):
     * no son de una persona real y no chocan con otro par de cuentas demo.
     *
     * @return array{tipo: string, nombre: string, username: string, email: string, password: string, telefono: string, razon_social: string, nombres: string, apellidos: string, documento_tipo: string, documento_numero: string, documento_identidad: string, fecha_nacimiento: string, documento_fiscal: string, registrado_por: int}
     */
    private function datosProveedor(string $telefono, string $correo, int $adminId): array
    {
        $reservado = 'DEMO'.self::digitos($telefono);

        return [
            'tipo' => 'independiente',
            'nombre' => 'Revisor Tiendas Operador',
            'username' => self::PREFIJO_USUARIO.'operador.'.self::digitos($telefono),
            'email' => $correo,
            'password' => self::claveAlAzar(),
            'telefono' => $telefono,
            'razon_social' => 'Revisor Tiendas Drones',
            'nombres' => 'Revisor',
            'apellidos' => 'Tiendas Operador',
            'documento_tipo' => 'ci',
            'documento_numero' => $reservado,
            'documento_identidad' => $reservado,
            'fecha_nacimiento' => '1990-01-01',
            'documento_fiscal' => $reservado,
            'registrado_por' => $adminId,
        ];
    }

    /**
     * Lo que el administrador hace en el panel con un proveedor independiente: carga y aprueba la verificación
     * (un archivo marcador, ADR 0046 punto 19), aprueba al proveedor y a su operador, registra y aprueba el dron
     * con sus fotos obligatorias y arma el equipo operador + dron. La disponibilidad nace `disponible` y, sin
     * preferencias guardadas, el operador recibe avisos de todos los departamentos.
     */
    private function altaDelOperador(
        Proveedor $proveedor,
        int $adminId,
        CargarDocumento $cargarDocumento,
        RevisarDocumento $revisarDocumento,
        ResolverAprobacion $resolverAprobacion,
        RegistrarDron $registrarDron,
        GestionarFotosDeDron $fotosDeDron,
        ResolverAprobacionDron $resolverAprobacionDron,
        CrearEquipo $crearEquipo,
    ): void {
        $operador = $proveedor->operadores()->firstOrFail();
        $titularId = (int) $proveedor->usuario_titular_id;
        $disco = (string) config('proveedores.disco_documentos', 'local');

        foreach ([[TipoSujeto::Proveedor, $proveedor->id], [TipoSujeto::Operador, $operador->id]] as [$sujeto, $id]) {
            foreach (RequisitosDocumentales::POR_DEFECTO[$sujeto->value] as $tipo) {
                $documento = $cargarDocumento->ejecutar($sujeto, $id, TipoDocumento::from($tipo), $this->marcador("verificada-por-la-oficina-{$tipo}"), null, $adminId);
                $this->archivos[] = [$disco, (string) $documento->archivo_ref];
                $revisarDocumento->aprobar($documento->id, $adminId);
            }

            $resolverAprobacion->ejecutar($sujeto, $id, AccionAprobacion::Aprobar, $adminId, $this->motivo());
        }

        $dron = $registrarDron->ejecutarParaProveedor($proveedor->id, $adminId, [
            'marca' => 'DJI',
            'modelo' => 'Agras T40',
            'numero_serie' => 'DEMO-'.self::digitos((string) $proveedor->telefono),
            'capacidad_tanque_l' => '40.00',
            'ancho_pasada_m' => '11.00',
            'anio' => 2024,
        ]);

        // Las fotos del dron las sube su titular (es el único camino del dominio); las revisa el administrador.
        foreach ((array) config('flota.fotos_obligatorias') as $tipo) {
            $foto = $fotosDeDron->subir($titularId, $dron->id, (string) $tipo, $this->marcador("dron-{$tipo}"));
            $this->archivos[] = [null, (string) DB::table('flo_dron_fotos')->where('id', $foto['id'])->value('archivo')];
            $fotosDeDron->revisar($adminId, (int) $foto['id'], true, null);
        }

        $resolverAprobacionDron->ejecutar($dron->id, AccionAprobacion::Aprobar, $adminId, $this->motivo());

        // El equipo lo arma el titular del proveedor (el caso de uso parte de su cuenta); la bitácora registra al administrador.
        $crearEquipo->ejecutar($titularId, $operador->id, $dron->id, Carbon::today()->toDateString());
    }

    /** Una solicitud abierta del cliente demo, con su terreno en Santa Cruz, salvo que ya tenga una. */
    private function solicitud(int $clienteUsuarioId, GestionarTerrenos $terrenos, CrearSolicitud $crearSolicitud, PublicarSolicitud $publicarSolicitud): string
    {
        $cliente = Cliente::query()->where('usuario_id', $clienteUsuarioId)->firstOrFail();

        $abierta = SolicitudServicio::query()
            ->where('cliente_id', $cliente->id)
            ->whereIn('estado', [EstadoSolicitud::Abierta->value, EstadoSolicitud::ConOfertas->value])
            ->orderBy('id')
            ->first();

        if ($abierta !== null) {
            return __('ui.consola.cuentas_demo.solicitud_existente', ['id' => $abierta->id]);
        }

        if ($cliente->estado !== EstadoAprobacion::Aprobado) {
            return __('ui.consola.cuentas_demo.solicitud_omitida', ['estado' => $cliente->estado->value]);
        }

        $terreno = $terrenos->crear($clienteUsuarioId, [
            'uuid_cliente' => (string) Str::uuid(),
            'nombre' => 'Lote demo',
            'hectareas' => self::HECTAREAS_TERRENO,
            'cultivo' => 'Soya',
            'referencias_acceso' => __('ui.consola.cuentas_demo.referencias_terreno'),
            'departamento_codigo' => self::DEPARTAMENTO,
            'provincia_codigo' => self::PROVINCIA,
            'municipio' => 'Warnes',
        ]);

        [$solicitud] = $crearSolicitud->ejecutar($clienteUsuarioId, [
            'uuid_cliente' => (string) Str::uuid(),
            'terreno_id' => $terreno->id,
            'tipo_aplicacion' => 'herbicida',
            'tipo_insumo' => 'liquido',
            'hectareas_solicitadas' => self::HECTAREAS_SOLICITUD,
            'cultivo' => 'Soya',
            'aporta_producto' => 'cliente',
            'ventana_desde' => Carbon::today()->addWeeks(3)->toDateString(),
            'ventana_hasta' => Carbon::today()->addWeeks(5)->toDateString(),
            'precio_ha_propuesto' => self::PRECIO_HA,
            'observaciones' => __('ui.consola.cuentas_demo.observaciones_solicitud'),
        ]);

        $abierta = $publicarSolicitud->ejecutar($clienteUsuarioId, $solicitud->id);

        return __('ui.consola.cuentas_demo.solicitud_creada', ['id' => $abierta->id]);
    }

    /** Una cuenta demo que ya existe: no se toca, salvo `--restablecer-clave`, que la cambia y cierra sus sesiones. */
    private function existente(SecUser $cuenta, string $app, string $telefono, RevocarTokensDeCuenta $revocarTokens): string
    {
        if (! $this->option('restablecer-clave')) {
            return __('ui.consola.cuentas_demo.cuenta_existente', ['app' => __("ui.consola.cuentas_demo.{$app}"), 'usuario' => $cuenta->username]);
        }

        $clave = self::claveAlAzar();
        $cuenta->password = $clave;
        $cuenta->save();
        $revocarTokens->ejecutar($cuenta);
        $this->anotarClave($app, $cuenta->username, $telefono, $clave);

        return __('ui.consola.cuentas_demo.clave_restablecida', ['app' => __("ui.consola.cuentas_demo.{$app}"), 'usuario' => $cuenta->username]);
    }

    private function anotarClave(string $app, string $usuario, string $telefono, string $clave): void
    {
        $this->claves[] = [(string) __("ui.consola.cuentas_demo.{$app}"), $usuario, $telefono, $clave];
    }

    private function motivo(): string
    {
        return (string) __('ui.consola.cuentas_demo.motivo_aprobacion');
    }

    /**
     * El archivo marcador generado por el sistema (ADR 0046, punto 19): una imagen con la leyenda «Documento no
     * cargado por la persona; verificada por la oficina», para que nadie lo tome por una evidencia real.
     */
    private function marcador(string $nombre): UploadedFile
    {
        $imagen = imagecreatetruecolor(800, 480) ?: throw new RuntimeException('GD no pudo crear la imagen.');
        imagefilledrectangle($imagen, 0, 0, 800, 480, (int) imagecolorallocate($imagen, 236, 238, 232));
        $tinta = (int) imagecolorallocate($imagen, 40, 50, 40);

        // La fuente interna de GD no tiene acentos: se escribe la leyenda en ASCII, en líneas de 70 caracteres.
        $lineas = explode("\n", wordwrap(Str::ascii((string) __('ui.consola.cuentas_demo.leyenda_marcador')), 70, "\n", true));
        foreach ($lineas as $indice => $linea) {
            imagestring($imagen, 5, 24, 24 + $indice * 24, $linea, $tinta);
        }

        $ruta = (string) tempnam(sys_get_temp_dir(), 'cuenta-demo-');
        $this->temporales[] = $ruta;
        imagejpeg($imagen, $ruta, 70);
        imagedestroy($imagen);

        return new UploadedFile($ruta, "{$nombre}.jpg", 'image/jpeg', null, true);
    }

    /** Lo guardado en disco no vuelve atrás con la transacción: se borra a mano, con sus derivados. */
    private function borrarArchivos(AlmacenDeMedios $almacen): void
    {
        foreach ($this->archivos as [$disco, $ruta]) {
            $almacen->borrar($ruta, $disco);
        }

        $this->archivos = [];
    }

    /** Contraseña fuerte al azar: 20 letras y números (sin símbolos, para que el revisor la tipee sin errores). */
    private static function claveAlAzar(): string
    {
        return Str::password(20, symbols: false);
    }

    private static function digitos(string $telefono): string
    {
        return (string) preg_replace('/\D/', '', $telefono);
    }
}
