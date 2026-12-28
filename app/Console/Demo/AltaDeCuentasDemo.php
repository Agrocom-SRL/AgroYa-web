<?php

namespace App\Console\Demo;

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\TipoDocumento;
use App\Dominios\Flota\Aplicacion\GestionarFotosDeDron;
use App\Dominios\Flota\Aplicacion\RegistrarDron;
use App\Dominios\Flota\Aplicacion\ResolverAprobacionDron;
use App\Dominios\Negociacion\Aplicacion\Mensajeria;
use App\Dominios\Negociacion\Aplicacion\Negociar;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Mensaje;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Oferta;
use App\Dominios\Proveedores\Aplicacion\RegistrarProveedor;
use App\Dominios\Proveedores\Aplicacion\ResolverAprobacion;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Seguridad\Aplicacion\RevocarTokensDeCuenta;
use App\Dominios\Seguridad\Contratos\AceptacionesLegales;
use App\Dominios\Seguridad\Contratos\LecturaUsuariosPorRol;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecPersona;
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
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Terreno;
use App\Dominios\Verificacion\Aplicacion\CargarDocumento;
use App\Dominios\Verificacion\Aplicacion\RevisarDocumento;
use App\Dominios\Verificacion\Dominio\RequisitosDocumentales;
use App\Dominios\Verificacion\Dominio\TipoSujeto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use RuntimeException;
use Throwable;

/**
 * Lo que comparten los comandos de cuentas demo (`agroya:cuentas-demo` y `agroya:demo`): el alta de un
 * cliente y de un proveedor independiente con los mismos casos de uso que el alta a mano del panel, su
 * aprobación «verificada por la oficina» (archivos marcador en lugar de selfie y documento, ADR 0046
 * punto 19), el dron aprobado con su equipo, los terrenos y las solicitudes publicadas.
 *
 * Todo corre dentro de {@see self::enNombreDe()}: el administrador queda autenticado en el guard del
 * panel (así `created_by`, los historiales y la bitácora lo registran como autor), una sola transacción
 * envuelve la corrida y, si algo falla, se borran también los archivos que alcanzaron a guardarse.
 */
final class AltaDeCuentasDemo
{
    /** @var list<array{0: ?string, 1: string}> archivos guardados en esta corrida (disco, `null` = el de medios, y ruta). */
    private array $archivos = [];

    /** @var list<string> imágenes marcador generadas en el directorio temporal. */
    private array $temporales = [];

    public function __construct(
        private readonly LecturaUsuariosPorRol $roles,
        private readonly RegistrarCliente $registrarCliente,
        private readonly CambiarEstadoDeCliente $cambiarEstadoDeCliente,
        private readonly RegistrarProveedor $registrarProveedor,
        private readonly CargarDocumento $cargarDocumento,
        private readonly RevisarDocumento $revisarDocumento,
        private readonly ResolverAprobacion $resolverAprobacion,
        private readonly RegistrarDron $registrarDron,
        private readonly GestionarFotosDeDron $fotosDeDron,
        private readonly ResolverAprobacionDron $resolverAprobacionDron,
        private readonly GestionarTerrenos $terrenos,
        private readonly CrearSolicitud $crearSolicitud,
        private readonly PublicarSolicitud $publicarSolicitud,
        private readonly RevocarTokensDeCuenta $revocarTokens,
        private readonly AlmacenDeMedios $almacen,
        private readonly Negociar $negociar,
        private readonly Mensajeria $mensajeria,
        private readonly AceptacionesLegales $aceptaciones,
    ) {}

    /** @return list<int> los ids de las cuentas con el rol `administrador`. */
    public function idsDeAdministradores(): array
    {
        return array_map('intval', $this->roles->idsConRol('administrador'));
    }

    /** El administrador activo del panel que figura como autor: el pedido o, si no se pide, el primero. */
    public function administrador(?string $usuario): ?SecUsuarioInterno
    {
        $pedido = trim((string) $usuario);

        return SecUsuarioInterno::query()
            ->whereIn('id', $this->idsDeAdministradores())
            ->when($pedido !== '', fn ($consulta) => $consulta->where('username', $pedido))
            ->orderBy('id')
            ->first();
    }

    /**
     * Corre el trabajo como el administrador, en una transacción. Si falla, no queda nada: ni filas ni archivos.
     *
     * @template T
     *
     * @param  callable(): T  $trabajo
     * @return T
     *
     * @throws Throwable lo que haya fallado, después de deshacer la corrida.
     */
    public function enNombreDe(SecUsuarioInterno $admin, callable $trabajo): mixed
    {
        $this->archivos = [];
        $this->temporales = [];

        Auth::guard('interno')->setUser($admin);

        // ADR 0046, punto 20: el administrador puede aprobar lo que él mismo dio de alta. La regla vieja
        // («quien registra no aprueba») sigue en `proveedores.separar_funciones`; se apaga solo durante el alta.
        $separar = config('proveedores.separar_funciones');
        config(['proveedores.separar_funciones' => false]);

        DB::beginTransaction();

        try {
            $resultado = $trabajo();
            DB::commit();

            return $resultado;
        } catch (Throwable $excepcion) {
            DB::rollBack();
            $this->borrarArchivosAcumulados();

            throw $excepcion;
        } finally {
            $this->archivos = [];
            config(['proveedores.separar_funciones' => $separar]);
            Auth::guard('interno')->forgetUser();
            array_map(static fn (string $temporal): bool => @unlink($temporal), $this->temporales);
            $this->temporales = [];
        }
    }

    /**
     * Borra del disco los archivos que esta corrida alcanzó a guardar antes de fallar. Es un
     * método aparte (y no un `foreach` dentro de {@see self::enNombreDe()}) para que el análisis
     * estático no confunda el reset de `$this->archivos` al entrar a esa función con que la lista
     * siga vacía después de correr `$trabajo()` — un callable opaco que la llena por fuera, desde
     * los métodos de alta de esta misma clase.
     */
    private function borrarArchivosAcumulados(): void
    {
        foreach ($this->archivos as [$disco, $ruta]) {
            $this->almacen->borrar($ruta, $disco);
        }
    }

    /**
     * Registra al cliente como en el alta del panel y lo aprueba con el motivo dado.
     *
     * @param  array<string, mixed>  $datos  los del alta del panel ({@see RegistrarCliente::ejecutar()})
     */
    public function clienteAprobado(array $datos, int $adminId, string $motivo): Cliente
    {
        $cliente = $this->registrarCliente->ejecutar($datos);
        $this->cambiarEstadoDeCliente->ejecutar($cliente->id, AccionAprobacion::Aprobar, $motivo, $adminId);
        // Una cuenta demo entra directo: sin esto vería la aceptación única del primer ingreso (ADR 0108).
        $this->aceptaciones->registrarAlCrearCuenta((int) $cliente->usuario_id, TipoCuenta::Cliente, null, null);

        return $cliente;
    }

    /**
     * Registra al proveedor independiente como en el alta del panel y hace lo que el administrador hace en el
     * panel: carga y aprueba la verificación (archivos marcador), aprueba al proveedor y a su operador, y
     * registra y aprueba el dron con dos fotos. El equipo operador + dron lo arma solo el sistema al
     * registrar y al aprobar el dron (ADR 0101, `GarantizaEquipoDeIndependiente`); armarlo también
     * acá chocaría con ese equipo ya abierto. La disponibilidad nace `disponible` y, sin preferencias
     * guardadas, el operador recibe avisos de todos los departamentos.
     *
     * @param  array<string, mixed>  $datos  los del alta del panel ({@see RegistrarProveedor::ejecutar()})
     */
    public function operadorAprobado(array $datos, int $adminId, string $motivo): Proveedor
    {
        $proveedor = $this->registrarProveedor->ejecutar($datos);
        $operador = $proveedor->operadores()->firstOrFail();
        $titularId = (int) $proveedor->usuario_titular_id;
        $this->aceptaciones->registrarAlCrearCuenta($titularId, TipoCuenta::Proveedor, null, null);
        $disco = (string) config('proveedores.disco_documentos', 'local');

        // Los documentos de identidad se cargan solo como `operador`: ya no existe documento con sujeto
        // `proveedor` (ADR 0101, enmienda del 2026-12-22), y la equivalencia cubre a la fila de proveedor.
        foreach (RequisitosDocumentales::POR_DEFECTO[TipoSujeto::Operador->value] as $tipo) {
            $documento = $this->cargarDocumento->ejecutar(TipoSujeto::Operador, $operador->id, TipoDocumento::from($tipo), $this->marcador("verificada-por-la-oficina-{$tipo}"), null, $adminId);
            $this->archivos[] = [$disco, (string) $documento->archivo_ref];
            $this->revisarDocumento->aprobar($documento->id, $adminId);
        }

        // ADR 0096, punto 2 (aprobación única): este proveedor es independiente, así que aprobar a su
        // operador aprueba en el mismo paso a su fila de proveedor (misma persona, `ResolverAprobacion`
        // sincroniza las dos). Una sola llamada — repetirla por el otro lado, ya aprobado, fallaría
        // (`TransicionDeAprobacionInvalida`: no hay "aprobar" desde "aprobado").
        $this->resolverAprobacion->ejecutar(TipoSujetoProveedor::Operador, $operador->id, AccionAprobacion::Aprobar, $adminId, $motivo);

        $dron = $this->registrarDron->ejecutarParaProveedor($proveedor->id, $adminId, [
            'marca' => 'DJI',
            'modelo' => 'Agras T40',
            'capacidad_tanque_l' => '40.00',
        ]);

        // Las fotos del dron las sube su titular (es el único camino del dominio), sin tipo (ADR 0091); las revisa el administrador.
        foreach ([1, 2] as $numero) {
            $foto = $this->fotosDeDron->subir($titularId, $dron->id, $this->marcador("dron-{$numero}"));
            $this->archivos[] = [null, (string) DB::table('flo_dron_fotos')->where('id', $foto['id'])->value('archivo')];
            $this->fotosDeDron->revisar($adminId, (int) $foto['id'], true, null);
        }

        $this->resolverAprobacionDron->ejecutar($dron->id, AccionAprobacion::Aprobar, $adminId, $motivo);

        return $proveedor;
    }

    /**
     * Un terreno del cliente en el catálogo real de ubicaciones. Con `$uuidCliente` (determinístico, de
     * {@see Uuid::uuid5()}) correrlo otra vez no duplica: devuelve el terreno ya creado.
     *
     * @param  array{nombre: string, hectareas: string, cultivo: string, departamento_codigo: string, provincia_codigo: string, municipio: string, referencias_acceso: string}  $datos
     */
    public function terreno(int $clienteUsuarioId, array $datos, ?string $uuidCliente = null): Terreno
    {
        return $this->terrenos->crear($clienteUsuarioId, ['uuid_cliente' => $uuidCliente ?? (string) Str::uuid(), ...$datos]);
    }

    /**
     * Crea la solicitud sobre el terreno y la publica: queda `abierta`. Con `$uuidCliente` determinístico,
     * correrlo otra vez no duplica la solicitud; si ya se publicó (o fue más allá) en una corrida anterior,
     * no reintenta la transición `borrador` → `abierta` (ya no es válida) y devuelve la solicitud tal cual está.
     *
     * @param  array<string, mixed>  $datos  hectáreas, precio, tipo de aplicación, ventana, observaciones…
     */
    public function solicitudAbierta(int $clienteUsuarioId, Terreno $terreno, array $datos, ?string $uuidCliente = null): SolicitudServicio
    {
        [$solicitud, $creadaAhora] = $this->crearSolicitud->ejecutar($clienteUsuarioId, [
            'uuid_cliente' => $uuidCliente ?? (string) Str::uuid(),
            'terreno_id' => $terreno->id,
            'tipo_aplicacion' => 'herbicida',
            'tipo_insumo' => 'liquido',
            'cultivo' => $terreno->cultivo,
            'aporta_producto' => 'cliente',
            ...$datos,
        ]);

        if (! $creadaAhora && $solicitud->estado !== EstadoSolicitud::Borrador) {
            return $solicitud;
        }

        return $this->publicarSolicitud->ejecutar($clienteUsuarioId, $solicitud->id);
    }

    /**
     * La primera oferta del proveedor sobre la solicitud: acepta el precio propuesto tal cual, o contraoferta
     * con `$precioHa`. Con `$uuidCliente` determinístico, correrlo otra vez no duplica la negociación.
     */
    public function ofertar(int $proveedorUsuarioId, int $solicitudId, string $uuidCliente, ?string $precioHa = null, ?string $nota = null): Oferta
    {
        [$oferta] = $this->negociar->ofertar($proveedorUsuarioId, $solicitudId, array_filter([
            'uuid_cliente' => $uuidCliente,
            'tipo' => $precioHa === null ? 'acepta_propuesta' : 'contraoferta',
            'precio_ha' => $precioHa,
            'nota' => $nota,
        ], static fn (mixed $valor): bool => $valor !== null));

        return $oferta;
    }

    /** El cliente acepta la oferta vigente de la contraparte: adjudica la solicitud. Aceptar dos veces no hace nada. */
    public function aceptarOferta(int $clienteUsuarioId, int $ofertaId): Oferta
    {
        return $this->negociar->aceptar(Negociar::LADO_CLIENTE, $clienteUsuarioId, $ofertaId);
    }

    /** Un mensaje de texto en el chat de la solicitud adjudicada. Con `$uuidCliente` determinístico no se duplica. */
    public function mensaje(int $usuarioId, int $solicitudId, string $uuidCliente, string $texto): Mensaje
    {
        [$mensaje] = $this->mensajeria->enviar($usuarioId, $solicitudId, $uuidCliente, $texto);

        return $mensaje;
    }

    /**
     * `true` si la persona de la cuenta tiene un documento reservado de datos de demostración
     * (prefijo `DEMO`, ver la clase que llama): protege de tocar por error una cuenta real que
     * casualmente usa el mismo nombre de usuario (`--restablecer-clave` de `agroya:demo`).
     */
    public function esCuentaReservada(SecUser $cuenta): bool
    {
        if ($cuenta->persona_id === null) {
            return false;
        }

        $documento = SecPersona::query()->find($cuenta->persona_id)?->documento_numero;

        return $documento !== null && str_starts_with($documento, 'DEMO');
    }

    /** Cambia la contraseña de la cuenta y cierra sus sesiones en dispositivos. */
    public function restablecerClave(SecUser $cuenta, string $clave): void
    {
        $cuenta->password = $clave;
        $cuenta->save();
        $this->revocarTokens->ejecutar($cuenta);
    }

    /** Contraseña fuerte al azar: 20 letras y números (sin símbolos, para tipearla sin errores). */
    public static function claveAlAzar(): string
    {
        return Str::password(20, symbols: false);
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
}
