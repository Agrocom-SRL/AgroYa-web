<?php

namespace Database\Seeders\Demo;

use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\TipoDocumento;
use App\Dominios\Flota\Aplicacion\CrearEquipo;
use App\Dominios\Flota\Aplicacion\RegistrarDron;
use App\Dominios\Flota\Aplicacion\ResolverAprobacionDron;
use App\Dominios\Flota\Infraestructura\Eloquent\Dron as DronMarketplace;
use App\Dominios\Operaciones\Infraestructura\Eloquent\Dron as DronOperativo;
use App\Dominios\Proveedores\Aplicacion\CambiarDisponibilidad;
use App\Dominios\Proveedores\Aplicacion\CargarDocumento;
use App\Dominios\Proveedores\Aplicacion\ProcesarVencimientos;
use App\Dominios\Proveedores\Aplicacion\RegistrarOperador;
use App\Dominios\Proveedores\Aplicacion\RegistrarProveedor;
use App\Dominios\Proveedores\Aplicacion\ResolverAprobacion;
use App\Dominios\Proveedores\Aplicacion\RevisarDocumento;
use App\Dominios\Proveedores\Dominio\Disponibilidad;
use App\Dominios\Proveedores\Dominio\RequisitosDocumentales;
use App\Dominios\Proveedores\Dominio\TipoProveedor;
use App\Dominios\Proveedores\Dominio\TipoSujeto;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Documento;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Solicitudes\Aplicacion\CambiarEstadoDeCliente;
use App\Dominios\Solicitudes\Aplicacion\RegistrarCliente;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use Database\Seeders\Catalogo\ProveedorPropioSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Marketplace: proveedores, operadores, drones, equipos y clientes con
 * datos creíbles de Santa Cruz (ADR 0028, 0029, 0032). Cubre cada estado de la
 * cola de aprobación para que el panel se vea vivo:
 *
 * - Agrocom (propio): aprobado, con dos operadores, tres drones
 *   (enlazados a los de `ope_drones`) y dos equipos.
 * - Mamani Agroservicios (independiente): aprobado, con su dron y su equipo.
 * - Fumigaciones del Oriente SRL (tercero): aprobado, con un operador pendiente,
 *   un dron pendiente y otro suspendido por el sistema por un seguro vencido.
 * - Rosa Condori (independiente): pendiente, con documentos en revisión.
 * - Servicios Aéreos Chiquitano (tercero): rechazado, con su motivo.
 * - Tres clientes.
 *
 * Todo pasa por los casos de uso reales (invariante 7): aprobar, rechazar y
 * suspender dejan su historial y sus avisos, igual que desde el panel. Los
 * centinelas son los logins; si el tercero ya existe no vuelve a sembrar.
 *
 * Contraseña de las cuentas demo: la misma del resto de la familia Demo.
 */
class ProveedoresDemoSeeder extends Seeder
{
    public const PASSWORD = '0000';

    public const CENTINELA_TERCERO = 'fumigaciones.oriente';

    private int $admin = 0;

    public function __construct(
        private readonly RegistrarProveedor $registrarProveedor,
        private readonly RegistrarOperador $registrarOperador,
        private readonly RegistrarCliente $registrarCliente,
        private readonly CambiarEstadoDeCliente $cambiarEstadoDeCliente,
        private readonly RegistrarDron $registrarDron,
        private readonly CrearEquipo $crearEquipo,
        private readonly CargarDocumento $cargarDocumento,
        private readonly RevisarDocumento $revisarDocumento,
        private readonly ResolverAprobacion $resolverAprobacion,
        private readonly ResolverAprobacionDron $resolverAprobacionDron,
        private readonly ProcesarVencimientos $procesarVencimientos,
        private readonly CambiarDisponibilidad $cambiarDisponibilidad,
    ) {}

    public function run(): void
    {
        CuentasDemo::exigirEntornoDeDemostracion();

        $this->admin = (int) Auth::guard('interno')->id();

        if ($this->admin === 0 || Proveedor::query()->whereHas('operadores')->where('razon_social', 'Fumigaciones del Oriente SRL')->exists()) {
            return;
        }

        $this->call(ProveedorPropioSeeder::class);

        // La demo tiene un solo administrador, que registra y aprueba: sin esto
        // la separación de funciones (quien registra no aprueba lo suyo) frenaría
        // la siembra. Solo vale mientras siembra; en el panel sigue vigente.
        $separar = config('proveedores.separar_funciones');
        config(['proveedores.separar_funciones' => false]);

        try {
            $this->agrocom();
            $this->independienteAprobado();
            $this->terceroAprobado();
            $this->independientePendiente();
            $this->terceroRechazado();
            $this->clientes();

            // Un seguro que venció ayer: el proceso diario lo marca y suspende al dron.
            $this->procesarVencimientos->ejecutar();
        } finally {
            config(['proveedores.separar_funciones' => $separar]);
        }
    }

    /** Agrocom: titular el admin de la plataforma, que ya tiene sesión en la siembra. */
    private function agrocom(): void
    {
        $propio = Proveedor::query()->where('tipo', TipoProveedor::Propio->value)->firstOrFail();
        $propio->usuario_titular_id = $this->admin;
        $propio->documento_fiscal = '1018273029';
        $propio->telefono = '+591 3 3512000';
        $propio->save();

        $this->documentosYAprobacion(TipoSujeto::Proveedor, $propio->id);

        [$rodrigo, $valeria] = DB::transaction(function (): array {
            $rodrigo = $this->registrarOperador->ejecutar($this->admin, [
                'nombre' => 'Rodrigo Suárez Peña', ...CuentasDemo::credenciales('rodrigo.suarez'), 'email' => 'rodrigo.suarez@agrocom.example',
                'telefono' => CuentasDemo::telefono('rodrigo.suarez'), 'licencia_numero' => 'RPA-1180', 'licencia_vence' => now()->addMonths(14)->toDateString(),
                'categoria_habilitacion' => 'RPAS agrícola',
            ]);
            $valeria = $this->registrarOperador->ejecutar($this->admin, [
                'nombre' => 'Valeria Montaño Roca', ...CuentasDemo::credenciales('valeria.montano'), 'email' => null,
                'telefono' => CuentasDemo::telefono('valeria.montano'), 'licencia_numero' => 'RPA-1204', 'licencia_vence' => now()->addMonths(11)->toDateString(),
                'categoria_habilitacion' => 'RPAS agrícola',
            ]);

            CuentasDemo::normalizar('rodrigo.suarez', $rodrigo->usuario_id);
            CuentasDemo::normalizar('valeria.montano', $valeria->usuario_id);

            return [$rodrigo, $valeria];
        });

        foreach ([$rodrigo, $valeria] as $operador) {
            $this->documentosYAprobacion(TipoSujeto::Operador, $operador->id);
        }

        // Valeria se marca ocupada: no recibe avisos de nuevas solicitudes, pero sigue viendo el mapa.
        $this->cambiarDisponibilidad->propia($valeria->usuario_id, Disponibilidad::Ocupado);

        // Los tres drones de la flota operativa de Agrocom entran al marketplace
        // enlazados a su fila de `ope_drones` (la ejecución en el lote los usa).
        $drones = [];
        foreach ([
            ['AG-02', 'DJI', 'Agras T30', '1ZNBJ4A00B00K9', '30.00', '9.00', 212],
            ['AG-07', 'DJI', 'Agras T50', '1ZNBJ7C00C00F3', '50.00', '11.00', 148],
            ['AG-09', 'DJI', 'Agras T60', '1ZNBJ9D00D00R2', '60.00', '12.00', 64],
        ] as [$identificador, $marca, $modelo, $serie, $litros, $ancho, $ciclos]) {
            $dron = $this->registrarDron->ejecutar($this->admin, [
                'marca' => $marca, 'modelo' => $modelo, 'numero_serie' => $serie,
                'capacidad_tanque_l' => $litros, 'ancho_pasada_m' => $ancho,
            ]);

            DronMarketplace::query()->whereKey($dron->id)->update([
                'ope_dron_id' => DronOperativo::query()->where('identificador', $identificador)->value('id'),
                'ciclos_bateria' => $ciclos,
            ]);

            $this->documentosYAprobacion(TipoSujeto::Dron, $dron->id);
            $drones[$identificador] = $dron;
        }

        $desde = now()->subMonth()->toDateString();
        $this->crearEquipo->ejecutar($this->admin, $rodrigo->id, $drones['AG-02']->id, $desde);
        $this->crearEquipo->ejecutar($this->admin, $valeria->id, $drones['AG-07']->id, $desde);
    }

    private function independienteAprobado(): void
    {
        $this->independienteConEquipo([
            'nombre' => 'Carlos Mamani Quispe', 'username' => 'carlos.mamani',
            'email' => 'carlos@mamaniagro.example', 'telefono' => '+591 70012345',
            'razon_social' => 'Mamani Agroservicios', 'documento_fiscal' => '4521897012',
            'licencia_numero' => 'RPA-2291', 'licencia_vence' => now()->addMonths(18)->toDateString(),
        ], ['DJI', 'Agras T40', '1WNDH2K00A0417', '40.00', '11.00'], now()->subWeeks(3)->toDateString());
    }

    /**
     * Un proveedor independiente aprobado, con su dron aprobado y su equipo vigente desde `$equipoDesde`.
     * Lo usa también {@see HistorialAnualDemoSeeder} para los operadores que trabajan desde hace un año.
     *
     * @param  array{nombre: string, username: string, email: ?string, telefono: string, razon_social: string, documento_fiscal: string, licencia_numero: string, licencia_vence: string}  $datos
     * @param  array{0: string, 1: string, 2: string, 3: string, 4: string}  $dron  marca, modelo, serie, litros y ancho de pasada
     */
    public function independienteConEquipo(array $datos, array $dron, string $equipoDesde): Proveedor
    {
        $this->admin = (int) Auth::guard('interno')->id();

        // Reanudable: si una siembra anterior se cortó a mitad del alta, completa lo que falta.
        $clave = $datos['username'];
        $proveedor = DB::transaction(function () use ($clave, $datos): Proveedor {
            $usuarioId = CuentasDemo::id($clave);
            $proveedor = $usuarioId === null
                ? $this->registrarProveedor->ejecutar(['tipo' => 'independiente', 'categoria_habilitacion' => 'RPAS agrícola', ...$datos, ...CuentasDemo::credenciales($clave), 'telefono' => CuentasDemo::telefono($clave)])
                : Proveedor::query()->where('usuario_titular_id', $usuarioId)->firstOrFail();

            // Siempre, exista o no la cuenta: repara una que hubiera quedado con el usuario temporal.
            CuentasDemo::normalizar($clave, $proveedor->usuario_titular_id);

            return $proveedor;
        });

        $operador = $proveedor->operadores()->firstOrFail();

        if ($proveedor->estado !== EstadoAprobacion::Aprobado) {
            $this->documentosYAprobacion(TipoSujeto::Proveedor, $proveedor->id);
        }

        if ($operador->estado !== EstadoAprobacion::Aprobado) {
            $this->documentosYAprobacion(TipoSujeto::Operador, $operador->id);
        }

        if (DronMarketplace::query()->where('dueno_proveedor_id', $proveedor->id)->doesntExist()) {
            [$marca, $modelo, $serie, $litros, $ancho] = $dron;
            $registrado = $this->registrarDron->ejecutar($proveedor->usuario_titular_id, [
                'marca' => $marca, 'modelo' => $modelo, 'numero_serie' => $serie,
                'capacidad_tanque_l' => $litros, 'ancho_pasada_m' => $ancho,
            ]);
            $this->documentosYAprobacion(TipoSujeto::Dron, $registrado->id);

            $this->crearEquipo->ejecutar($proveedor->usuario_titular_id, $operador->id, $registrado->id, $equipoDesde);
        }

        return $proveedor;
    }

    private function terceroAprobado(): void
    {
        $proveedor = DB::transaction(function (): Proveedor {
            $proveedor = $this->registrarProveedor->ejecutar([
                'tipo' => 'tercero', 'nombre' => 'Jhonny Salvatierra Rivero', ...CuentasDemo::credenciales(self::CENTINELA_TERCERO),
                'email' => 'gerencia@fumigacionesoriente.example', 'telefono' => CuentasDemo::telefono(self::CENTINELA_TERCERO),
                'razon_social' => 'Fumigaciones del Oriente SRL', 'documento_fiscal' => '1023456028',
            ]);
            CuentasDemo::normalizar(self::CENTINELA_TERCERO, (int) $proveedor->usuario_titular_id);

            return $proveedor;
        });
        $titular = (int) $proveedor->usuario_titular_id;

        $this->documentosYAprobacion(TipoSujeto::Proveedor, $proveedor->id);

        [$marcelo, $ivan] = DB::transaction(function () use ($titular): array {
            $marcelo = $this->registrarOperador->ejecutar($titular, [
                'nombre' => 'Marcelo Terrazas Aguilera', ...CuentasDemo::credenciales('marcelo.terrazas'), 'email' => null, 'telefono' => CuentasDemo::telefono('marcelo.terrazas'),
                'licencia_numero' => 'RPA-1977', 'licencia_vence' => now()->addMonths(9)->toDateString(), 'categoria_habilitacion' => 'RPAS agrícola',
            ]);
            $ivan = $this->registrarOperador->ejecutar($titular, [
                'nombre' => 'Iván Cuéllar Soliz', ...CuentasDemo::credenciales('ivan.cuellar'), 'email' => null, 'telefono' => CuentasDemo::telefono('ivan.cuellar'),
                'licencia_numero' => 'RPA-2350', 'licencia_vence' => now()->addMonths(20)->toDateString(), 'categoria_habilitacion' => 'RPAS agrícola',
            ]);
            CuentasDemo::normalizar('marcelo.terrazas', $marcelo->usuario_id);
            CuentasDemo::normalizar('ivan.cuellar', $ivan->usuario_id);

            return [$marcelo, $ivan];
        });
        $this->documentosYAprobacion(TipoSujeto::Operador, $marcelo->id);
        // Iván todavía no cargó la cédula completa: queda pendiente con la selfie que ya subió, en revisión.
        $this->subirDocumentos(TipoSujeto::Operador, $ivan->id, ['selfie']);

        $uno = $this->registrarDron->ejecutar($titular, [
            'marca' => 'DJI', 'modelo' => 'Agras T40', 'numero_serie' => '1WNDH2K00A0522', 'capacidad_tanque_l' => '40.00', 'ancho_pasada_m' => '11.00',
        ]);
        $dos = $this->registrarDron->ejecutar($titular, [
            'marca' => 'DJI', 'modelo' => 'Agras T25', 'numero_serie' => '1WNDH1G00A0188', 'capacidad_tanque_l' => '25.00', 'ancho_pasada_m' => '7.50',
        ]);
        $tres = $this->registrarDron->ejecutar($titular, [
            'marca' => 'XAG', 'modelo' => 'P100 Pro', 'numero_serie' => 'XAGP100-77412', 'capacidad_tanque_l' => '50.00', 'ancho_pasada_m' => '10.00',
        ]);

        // El tercer dron queda pendiente: una foto aprobada y dos por revisar, para recorrer la revisión del panel.
        $this->fotosDelDron($tres->id, ['frontal' => 'aprobada', 'lateral' => 'en_revision', 'placa_serie' => 'en_revision']);
        $this->documentosYAprobacion(TipoSujeto::Dron, $uno->id);
        $this->documentosYAprobacion(TipoSujeto::Dron, $dos->id);
        // El P100 Pro todavía espera revisión: sus fotos están cargadas, sin revisar.

        $this->crearEquipo->ejecutar($titular, $marcelo->id, $uno->id, now()->subWeeks(5)->toDateString());

        // El encargado marca a Marcelo «en trabajo» (está fumigando): la app del operador lo muestra como cambio de su empresa.
        $this->cambiarDisponibilidad->deUnOperador($titular, $marcelo->id, Disponibilidad::EnTrabajo);
    }

    private function independientePendiente(): void
    {
        $proveedor = DB::transaction(function (): Proveedor {
            $proveedor = $this->registrarProveedor->ejecutar([
                'tipo' => 'independiente', 'nombre' => 'Rosa Condori Vargas', ...CuentasDemo::credenciales('rosa.condori'),
                'email' => null, 'telefono' => CuentasDemo::telefono('rosa.condori'),
                'razon_social' => 'Condori Drones Agrícolas', 'documento_fiscal' => '6718342015',
                'licencia_numero' => 'RPA-2488', 'licencia_vence' => now()->addMonths(16)->toDateString(),
                'categoria_habilitacion' => 'RPAS agrícola',
            ]);
            CuentasDemo::normalizar('rosa.condori', $proveedor->usuario_titular_id);

            return $proveedor;
        });

        $this->subirDocumentos(TipoSujeto::Proveedor, $proveedor->id, ['selfie', 'cedula_anverso', 'cedula_reverso']);
        $this->subirDocumentos(TipoSujeto::Operador, $proveedor->operadores()->firstOrFail()->id, ['selfie', 'cedula_anverso', 'cedula_reverso']);
    }

    private function terceroRechazado(): void
    {
        $proveedor = DB::transaction(function (): Proveedor {
            $proveedor = $this->registrarProveedor->ejecutar([
                'tipo' => 'tercero', 'nombre' => 'Alberto Hurtado Cruz', ...CuentasDemo::credenciales('alberto.hurtado'),
                'email' => null, 'telefono' => CuentasDemo::telefono('alberto.hurtado'),
                'razon_social' => 'Servicios Aéreos Chiquitano', 'documento_fiscal' => '1029384027',
            ]);
            CuentasDemo::normalizar('alberto.hurtado', $proveedor->usuario_titular_id);

            return $proveedor;
        });

        $this->resolverAprobacion->ejecutar(
            TipoSujeto::Proveedor,
            $proveedor->id,
            AccionAprobacion::Rechazar,
            $this->admin,
            'La foto de la cédula del titular está borrosa y no se lee. Cárgala de nuevo y reenvía.',
        );
    }

    private function clientes(): void
    {
        foreach ([
            ['empresa', 'Rosario Antelo Vaca', 'agro.sanrafael', 'Agropecuaria San Rafael SRL', '1029384027', '+591 76543210', [
                ['nombre' => 'Rosario Antelo Vaca', 'telefono' => '+591 76543210', 'cargo' => 'Gerente', 'es_principal' => true],
                ['nombre' => 'Mario Suárez Rojas', 'telefono' => '+591 71234567', 'cargo' => 'Encargado de campo'],
            ]],
            ['persona', 'Luis Antelo Ribera', 'luis.antelo', null, null, '+591 72288410', []],
            ['empresa', 'Gonzalo Parada Egüez', 'coop.valle.grande', 'Cooperativa Agrícola Valle Grande', '1034556021', '+591 3 9452216', [
                ['nombre' => 'Gonzalo Parada Egüez', 'telefono' => '+591 3 9452216', 'cargo' => 'Presidente'],
            ]],
        ] as [$tipo, $nombre, $username, $razonSocial, $documento, $telefono, $contactos]) {
            $this->clienteAprobado($tipo, $nombre, $username, $razonSocial, $documento, $telefono, $contactos);
        }
    }

    /**
     * Un cliente aprobado, listo para publicar. Idempotente por razón social (o nombre, si es persona).
     * Lo usa también {@see HistorialAnualDemoSeeder} para los clientes que usan la app desde hace un año.
     *
     * @param  list<array<string, mixed>>  $contactos
     */
    public function clienteAprobado(string $tipo, string $nombre, string $username, ?string $razonSocial, ?string $documento, string $telefono, array $contactos = []): Cliente
    {
        $this->admin = (int) Auth::guard('interno')->id();

        $existente = Cliente::query()->where('razon_social', $razonSocial ?? $nombre)->first();

        if ($existente !== null) {
            // Siempre normaliza: repara una cuenta que hubiera quedado con el usuario temporal.
            CuentasDemo::normalizar($username, $existente->usuario_id);

            return $existente;
        }

        $cliente = DB::transaction(function () use ($tipo, $nombre, $username, $razonSocial, $documento, $contactos): Cliente {
            $cliente = $this->registrarCliente->ejecutar([
                'tipo' => $tipo, 'nombre' => $nombre, ...CuentasDemo::credenciales($username), 'email' => null,
                'razon_social' => $razonSocial, 'documento_fiscal' => $documento, 'telefono' => CuentasDemo::telefono($username), 'contactos' => $contactos,
            ]);
            CuentasDemo::normalizar($username, $cliente->usuario_id);

            return $cliente;
        });

        // Un cliente nace pendiente (ADR 0046): los de la demo ya están aprobados, para recorrer la negociación.
        $this->cambiarEstadoDeCliente->ejecutar($cliente->id, AccionAprobacion::Aprobar, null, $this->admin);

        return $cliente;
    }

    /**
     * Carga los documentos obligatorios del sujeto, los aprueba y lo aprueba.
     */
    private function documentosYAprobacion(TipoSujeto $sujeto, int $id): void
    {
        $documentos = $this->subirDocumentos($sujeto, $id, RequisitosDocumentales::POR_DEFECTO[$sujeto->value]);

        foreach ($documentos as $documento) {
            $this->revisarDocumento->aprobar($documento->id, $this->admin);
        }

        if ($sujeto === TipoSujeto::Dron) {
            // Un dron no se aprueba sin las fotos obligatorias aprobadas.
            $this->fotosDelDron($id, array_fill_keys((array) config('flota.fotos_obligatorias'), 'aprobada'));
            $this->resolverAprobacionDron->ejecutar($id, AccionAprobacion::Aprobar, $this->admin);
        } else {
            $this->resolverAprobacion->ejecutar($sujeto, $id, AccionAprobacion::Aprobar, $this->admin);
        }
    }

    /**
     * @param  list<string>  $tipos
     * @return list<Documento>
     */
    private function subirDocumentos(TipoSujeto $sujeto, int $id, array $tipos): array
    {
        $vencen = [];
        $cargados = [];

        foreach ($tipos as $tipo) {
            $cargados[] = $this->cargarDocumento->ejecutar(
                $sujeto,
                $id,
                TipoDocumento::from($tipo),
                $this->archivoDemo($tipo),
                isset($vencen[$tipo]) ? now()->addMonths($vencen[$tipo])->toDateString() : null,
                $this->admin,
            );
        }

        return $cargados;
    }

    /**
     * Las fotos que el proveedor sube del dron, en el disco privado y con el estado que se pide.
     * Una imagen real y liviana por foto, para verla desde el panel.
     *
     * @param  array<string, string>  $estados  tipo de foto → estado (`aprobada`, `en_revision`, `rechazada`)
     */
    private function fotosDelDron(int $dronId, array $estados): void
    {
        foreach ($estados as $tipo => $estado) {
            if (DB::table('flo_dron_fotos')->where('dron_id', $dronId)->where('tipo', $tipo)->whereNull('deleted_at')->exists()) {
                continue;
            }

            $imagen = imagecreatetruecolor(640, 480);
            imagefilledrectangle($imagen, 0, 0, 640, 480, imagecolorallocate($imagen, 70, 90, 100));
            imagefilledrectangle($imagen, 0, 340, 640, 480, imagecolorallocate($imagen, 120, 130, 120));
            imagestring($imagen, 5, 20, 20, "Dron {$dronId} - {$tipo}", imagecolorallocate($imagen, 255, 255, 255));

            $ruta = "drones/{$dronId}/fotos/{$tipo}-demo.jpg";
            $temporal = (string) tempnam(sys_get_temp_dir(), 'dron-demo-');
            imagejpeg($imagen, $temporal, 70);
            Storage::disk('local')->put($ruta, (string) file_get_contents($temporal));

            DB::table('flo_dron_fotos')->insert([
                'dron_id' => $dronId,
                'tipo' => $tipo,
                'archivo' => $ruta,
                'estado' => $estado,
                'revisado_por' => $estado === 'en_revision' ? null : $this->admin,
                'revisado_en' => $estado === 'en_revision' ? null : now(),
                'created_by' => $this->admin,
                'updated_by' => $this->admin,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /** Una foto liviana por documento: alcanza para verla desde el panel. */
    private function archivoDemo(string $tipo): UploadedFile
    {
        $imagen = imagecreatetruecolor(640, 400);
        imagefilledrectangle($imagen, 0, 0, 640, 400, imagecolorallocate($imagen, 225, 228, 220));
        imagestring($imagen, 5, 24, 24, "Documento de demostracion: {$tipo}", imagecolorallocate($imagen, 40, 50, 40));

        $ruta = (string) tempnam(sys_get_temp_dir(), 'doc-demo-');
        imagejpeg($imagen, $ruta, 70);

        return new UploadedFile($ruta, "{$tipo}-demo.jpg", 'image/jpeg', null, true);
    }
}
