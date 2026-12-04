<?php

namespace App\Console\Commands;

use App\Console\Demo\AltaDeCuentasDemo;
use App\Dominios\Proveedores\Infraestructura\Http\Requests\RegistrarProveedorRequest;
use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUsuarioInterno;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\RegistrarClienteRequest;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Ramsey\Uuid\Uuid;
use RuntimeException;
use Throwable;

/**
 * Datos de prueba completos para desarrollar y recorrer el marketplace a mano: dos clientes
 * (`cliente1`, `cliente2`) y dos proveedores independientes con su operador (`operador1`,
 * `operador2`), todos aprobados y «verificados por la oficina» (igual que `agroya:cuentas-demo`,
 * ADR 0046 punto 19), con terrenos en Santa Cruz y tres solicitudes en distinto punto del ciclo:
 * una abierta sin ofertas, una abierta con ofertas de los dos operadores y una adjudicada con
 * chat. Todo pasa por los casos de uso del dominio (`RegistrarCliente`, `RegistrarProveedor`,
 * `Negociar`, `Mensajeria`…) — nunca un `estado = ...` ni un insert directo (invariantes 7 y 12
 * de CLAUDE.md).
 *
 *   docker compose exec app php artisan agroya:demo --clave=<contraseña>
 *
 * - Sin prefijo en el usuario (`cliente1`, no `demo.cliente1`): estas cuentas son para
 *   desarrollar, no para la revisión de las tiendas. Se reconocen por el documento reservado de
 *   su persona (prefijo `DEMO`, {@see AltaDeCuentasDemo::esCuentaReservada()}), que es lo que
 *   protege de tocar por error una cuenta real con el mismo nombre de usuario.
 * - Las cuatro comparten la contraseña de `--clave` (mínimo 8 caracteres): nunca se imprime, no
 *   se guarda en ningún lado propio del comando y la bitácora nunca guarda la columna `password`.
 * - Idempotente: cada terreno, solicitud, oferta y mensaje nace con un UUID determinístico
 *   (`Uuid::uuid5` sobre una clave fija, invariante 1 de CLAUDE.md), así que correrlo otra vez no
 *   duplica nada; una cuenta que ya existe no se toca, salvo `--restablecer-clave`.
 * - Una sola transacción (como `agroya:cuentas-demo`): si algo falla, no queda nada, tampoco los
 *   archivos que se alcanzaron a guardar.
 */
final class DemoCommand extends Command
{
    private const string USUARIO_CLIENTE_1 = 'cliente1';

    private const string USUARIO_CLIENTE_2 = 'cliente2';

    private const string USUARIO_OPERADOR_1 = 'operador1';

    private const string USUARIO_OPERADOR_2 = 'operador2';

    // Números y correos reservados para datos de prueba: no son de ninguna persona real.
    private const string TELEFONO_CLIENTE_1 = '69900001';

    private const string TELEFONO_CLIENTE_2 = '69900002';

    private const string TELEFONO_OPERADOR_1 = '69900003';

    private const string TELEFONO_OPERADOR_2 = '69900004';

    private const string CORREO_CLIENTE_1 = 'cliente1.demo@agrocom.example';

    private const string CORREO_CLIENTE_2 = 'cliente2.demo@agrocom.example';

    private const string CORREO_OPERADOR_1 = 'operador1.demo@agrocom.example';

    private const string CORREO_OPERADOR_2 = 'operador2.demo@agrocom.example';

    // Documentos reservados (ninguna persona real los tiene): identifican estos datos como de demostración.
    private const string DOCUMENTO_CLIENTE_1 = 'DEMO-CLI-001';

    private const string DOCUMENTO_CLIENTE_2 = 'DEMO-CLI-002';

    private const string DOCUMENTO_OPERADOR_1 = 'DEMO-OPE-001';

    private const string DOCUMENTO_OPERADOR_2 = 'DEMO-OPE-002';

    private const string SERIE_DRON_1 = 'DEMO-DRN-001';

    private const string SERIE_DRON_2 = 'DEMO-DRN-002';

    // Santa Cruz (`database/seeders/Catalogo/UbicacionesSeeder.php`): tres provincias distintas.
    private const string DEPARTAMENTO = '07';

    private const string PROVINCIA_WARNES = '0702';

    private const string PROVINCIA_ANDRES_IBANEZ = '0701';

    private const string PROVINCIA_OBISPO_SANTISTEVAN = '0710';

    /** Espacio fijo para los UUID deterministas de esta corrida (`Uuid::uuid5`, invariante 1 de CLAUDE.md). */
    private const string ESPACIO_UUID = 'b6b6e9c2-3f1e-4a9d-9e8b-7c2f4a6d8b31';

    protected $signature = 'agroya:demo
        {--clave= : Contraseña común de las cuatro cuentas demo (mínimo 8 caracteres)}
        {--admin= : Usuario del administrador que figura como autor (por defecto, el primero)}
        {--restablecer-clave : Cambia la contraseña de las cuentas que ya existen y cierra sus sesiones}';

    protected $description = 'Crea datos de prueba completos (dos clientes, dos operadores, terrenos y solicitudes en distinto estado) para desarrollar el marketplace a mano';

    public function handle(AltaDeCuentasDemo $alta): int
    {
        if ($alta->idsDeAdministradores() === []) {
            $this->error(__('ui.consola.cuentas_demo.sin_administrador'));

            return self::FAILURE;
        }

        $admin = $alta->administrador((string) $this->option('admin'));

        if ($admin === null) {
            $this->error(__('ui.consola.cuentas_demo.administrador_no_encontrado', ['usuario' => trim((string) $this->option('admin'))]));

            return self::FAILURE;
        }

        $clave = (string) $this->option('clave');
        $validador = Validator::make(['clave' => $clave], ['clave' => ['required', 'string', 'min:8', 'max:100']], [], ['clave' => __('ui.consola.demo.etiqueta_clave')]);

        if ($validador->fails()) {
            $this->error(__('ui.consola.demo.clave_invalida', ['error' => $validador->errors()->first('clave')]));

            return self::FAILURE;
        }

        // Una cuenta que ya exista con uno de estos usuarios y no sea de demostración no se toca: se detiene
        // todo el comando antes de escribir nada (misma idea que `telefono_ajeno` de `agroya:cuentas-demo`).
        foreach ([self::USUARIO_CLIENTE_1, self::USUARIO_CLIENTE_2, self::USUARIO_OPERADOR_1, self::USUARIO_OPERADOR_2] as $username) {
            $existente = SecUser::query()->where('username', $username)->first();

            if ($existente !== null && ! $alta->esCuentaReservada($existente)) {
                $this->error(__('ui.consola.demo.cuenta_ajena', ['usuario' => $username]));

                return self::FAILURE;
            }
        }

        $this->line(__('ui.consola.cuentas_demo.autor', ['usuario' => $admin->username]));

        try {
            $mensajes = $alta->enNombreDe($admin, fn (): array => $this->construir($alta, $admin, $clave));
        } catch (Throwable $excepcion) {
            $this->error(__('ui.consola.cuentas_demo.fallo', ['error' => $excepcion->getMessage()]));

            return self::FAILURE;
        }

        foreach ($mensajes as $mensaje) {
            $this->info($mensaje);
        }

        $this->warn(__('ui.consola.demo.advertencia'));

        return self::SUCCESS;
    }

    /** @return list<string> los mensajes informativos de la corrida. */
    private function construir(AltaDeCuentasDemo $alta, SecUsuarioInterno $admin, string $clave): array
    {
        $mensajes = [];

        [$cliente1, $mensajes[]] = $this->cuentaCliente($alta, $admin, $clave, self::USUARIO_CLIENTE_1, self::TELEFONO_CLIENTE_1, self::CORREO_CLIENTE_1, 'Cliente Demo Uno', 'Ana', 'Rojas Camacho', self::DOCUMENTO_CLIENTE_1, '1988-04-12');
        [$cliente2, $mensajes[]] = $this->cuentaCliente($alta, $admin, $clave, self::USUARIO_CLIENTE_2, self::TELEFONO_CLIENTE_2, self::CORREO_CLIENTE_2, 'Cliente Demo Dos', 'Luis', 'Gutiérrez Paz', self::DOCUMENTO_CLIENTE_2, '1979-11-03');
        [$operador1, $mensajes[]] = $this->cuentaOperador($alta, $admin, $clave, self::USUARIO_OPERADOR_1, self::TELEFONO_OPERADOR_1, self::CORREO_OPERADOR_1, 'Operador Demo Uno Drones', 'Marco', 'Fernández Suárez', self::DOCUMENTO_OPERADOR_1, '1990-06-20', self::SERIE_DRON_1);
        [$operador2, $mensajes[]] = $this->cuentaOperador($alta, $admin, $clave, self::USUARIO_OPERADOR_2, self::TELEFONO_OPERADOR_2, self::CORREO_OPERADOR_2, 'Operador Demo Dos Drones', 'Elena', 'Vaca Montaño', self::DOCUMENTO_OPERADOR_2, '1992-02-09', self::SERIE_DRON_2);

        $terrenoNorte = $alta->terreno($cliente1, $this->datosTerreno('Lote Demo Norte', '60.0000', 'Soya', self::PROVINCIA_WARNES, 'Warnes'), $this->uuid('terreno:cliente1:norte'));
        $terrenoSur = $alta->terreno($cliente1, $this->datosTerreno('Lote Demo Sur', '35.0000', 'Maíz', self::PROVINCIA_ANDRES_IBANEZ, 'Cotoca'), $this->uuid('terreno:cliente1:sur'));
        $terrenoMontero = $alta->terreno($cliente2, $this->datosTerreno('Lote Demo Montero', '90.0000', 'Sorgo', self::PROVINCIA_OBISPO_SANTISTEVAN, 'Montero'), $this->uuid('terreno:cliente2:montero'));

        $solicitudSinOfertas = $alta->solicitudAbierta($cliente1, $terrenoNorte, $this->datosSolicitud('50.0000', '85.0000', 2, 4), $this->uuid('solicitud:1:sin-ofertas'));
        $mensajes[] = __('ui.consola.demo.solicitud_creada', ['id' => $solicitudSinOfertas->id, 'estado' => __('ui.consola.demo.estado_abierta_sin_ofertas')]);

        $solicitudAdjudicable = $alta->solicitudAbierta($cliente1, $terrenoSur, $this->datosSolicitud('30.0000', '95.0000', 3, 5), $this->uuid('solicitud:2:adjudicada'));
        $solicitudConOfertas = $alta->solicitudAbierta($cliente2, $terrenoMontero, $this->datosSolicitud('70.0000', '100.0000', 2, 6), $this->uuid('solicitud:3:con-ofertas'));

        // Solicitud 3: los dos operadores ofertan y nadie responde todavía (queda `con_ofertas`).
        $alta->ofertar($operador1, $solicitudConOfertas->id, $this->uuid('oferta:3:operador1'), '110.0000', __('ui.consola.demo.nota_contraoferta'));
        $alta->ofertar($operador2, $solicitudConOfertas->id, $this->uuid('oferta:3:operador2'));
        $mensajes[] = __('ui.consola.demo.solicitud_creada', ['id' => $solicitudConOfertas->id, 'estado' => __('ui.consola.demo.estado_con_ofertas')]);

        // Solicitud 2: el operador 1 acepta el precio propuesto y el cliente 1 adjudica.
        $oferta = $alta->ofertar($operador1, $solicitudAdjudicable->id, $this->uuid('oferta:2:operador1'));
        $alta->aceptarOferta($cliente1, $oferta->id);
        $mensajes[] = __('ui.consola.demo.solicitud_creada', ['id' => $solicitudAdjudicable->id, 'estado' => __('ui.consola.demo.estado_adjudicada')]);

        // Chat entre el cliente y el proveedor adjudicado (solo se escribe desde `adjudicada`, `Mensajeria::soloLectura()`).
        $alta->mensaje($cliente1, $solicitudAdjudicable->id, $this->uuid('mensaje:2:1'), __('ui.consola.demo.mensajes.1'));
        $alta->mensaje($operador1, $solicitudAdjudicable->id, $this->uuid('mensaje:2:2'), __('ui.consola.demo.mensajes.2'));
        $alta->mensaje($cliente1, $solicitudAdjudicable->id, $this->uuid('mensaje:2:3'), __('ui.consola.demo.mensajes.3'));
        $mensajes[] = __('ui.consola.demo.chat_creado', ['id' => $solicitudAdjudicable->id]);

        return $mensajes;
    }

    /**
     * Da de alta al cliente (o lo deja tal cual si ya existe) y devuelve su `usuario_id`.
     *
     * @return array{0: int, 1: string}
     */
    private function cuentaCliente(AltaDeCuentasDemo $alta, SecUsuarioInterno $admin, string $clave, string $username, string $telefono, string $correo, string $nombre, string $nombres, string $apellidos, string $documento, string $fechaNacimiento): array
    {
        $existente = SecUser::query()->where('username', $username)->first();

        if ($existente !== null) {
            return [(int) $existente->id, $this->tratarExistente($alta, $existente, $clave, $username, __('ui.consola.demo.app_cliente'))];
        }

        $datos = [
            'tipo' => 'persona',
            'nombre' => $nombre,
            'username' => $username,
            'email' => $correo,
            'password' => $clave,
            'telefono' => $telefono,
            'razon_social' => null,
            'documento_fiscal' => null,
            'documento_tipo' => 'ci',
            'documento_numero' => $documento,
            'nombres' => $nombres,
            'apellidos' => $apellidos,
            'fecha_nacimiento' => $fechaNacimiento,
            'contactos' => [],
            'registrado_por' => $admin->id,
        ];

        $this->exigirValido($datos, [...RegistrarClienteRequest::reglasDeRegistro(), 'email' => ReglasDeContacto::reglasDeAutorregistro(TipoCuenta::Cliente)['email']]);

        $cliente = $alta->clienteAprobado($datos, $admin->id, $this->motivo());

        return [(int) $cliente->usuario_id, __('ui.consola.demo.cuenta_creada', ['app' => __('ui.consola.demo.app_cliente'), 'usuario' => $username])];
    }

    /**
     * Da de alta al proveedor independiente con su dron y equipo (o lo deja tal cual si ya existe) y
     * devuelve el `usuario_id` de su titular (que también es el operador, por ser independiente).
     *
     * @return array{0: int, 1: string}
     */
    private function cuentaOperador(AltaDeCuentasDemo $alta, SecUsuarioInterno $admin, string $clave, string $username, string $telefono, string $correo, string $razonSocial, string $nombres, string $apellidos, string $documento, string $fechaNacimiento, string $numeroSerie): array
    {
        $existente = SecUser::query()->where('username', $username)->first();

        if ($existente !== null) {
            return [(int) $existente->id, $this->tratarExistente($alta, $existente, $clave, $username, __('ui.consola.demo.app_operador'))];
        }

        $datos = [
            'tipo' => 'independiente',
            'nombre' => $razonSocial,
            'username' => $username,
            'email' => $correo,
            'password' => $clave,
            'telefono' => $telefono,
            'razon_social' => $razonSocial,
            'nombres' => $nombres,
            'apellidos' => $apellidos,
            'documento_tipo' => 'ci',
            'documento_numero' => $documento,
            'documento_identidad' => $documento,
            'fecha_nacimiento' => $fechaNacimiento,
            'documento_fiscal' => $documento,
            'registrado_por' => $admin->id,
        ];

        $this->exigirValido($datos, [...RegistrarProveedorRequest::reglasDeRegistro(), 'email' => ReglasDeContacto::reglasDeAutorregistro(TipoCuenta::Proveedor)['email']]);

        $proveedor = $alta->operadorAprobado($datos, $admin->id, $this->motivo(), $numeroSerie);

        return [(int) $proveedor->usuario_titular_id, __('ui.consola.demo.cuenta_creada', ['app' => __('ui.consola.demo.app_operador'), 'usuario' => $username])];
    }

    /** Una cuenta que ya existe: no se toca, salvo `--restablecer-clave`, que cambia la clave y cierra sus sesiones. */
    private function tratarExistente(AltaDeCuentasDemo $alta, SecUser $cuenta, string $clave, string $username, string $app): string
    {
        if (! $this->option('restablecer-clave')) {
            return __('ui.consola.demo.cuenta_existente', ['app' => $app, 'usuario' => $username]);
        }

        $alta->restablecerClave($cuenta, $clave);

        return __('ui.consola.demo.clave_restablecida', ['app' => $app, 'usuario' => $username]);
    }

    /** @param  array<string, mixed>  $datos */
    /**
     * @param  array<string, mixed>  $datos
     * @param  array<string, mixed>  $reglas
     */
    private function exigirValido(array $datos, array $reglas): void
    {
        $validador = Validator::make($datos, $reglas);

        if ($validador->fails()) {
            throw new RuntimeException(__('ui.consola.cuentas_demo.dato_invalido', ['campo' => (string) $validador->errors()->keys()[0], 'error' => $validador->errors()->first()]));
        }
    }

    /** @return array{nombre: string, hectareas: string, cultivo: string, departamento_codigo: string, provincia_codigo: string, municipio: string, referencias_acceso: string} */
    private function datosTerreno(string $nombre, string $hectareas, string $cultivo, string $provincia, string $municipio): array
    {
        return [
            'nombre' => $nombre,
            'hectareas' => $hectareas,
            'cultivo' => $cultivo,
            'referencias_acceso' => (string) __('ui.consola.demo.referencias_terreno'),
            'departamento_codigo' => self::DEPARTAMENTO,
            'provincia_codigo' => $provincia,
            'municipio' => $municipio,
        ];
    }

    /** @return array<string, mixed> */
    private function datosSolicitud(string $hectareas, string $precioHa, int $semanasDesde, int $semanasHasta): array
    {
        return [
            'hectareas_solicitadas' => $hectareas,
            'ventana_desde' => Carbon::today()->addWeeks($semanasDesde)->toDateString(),
            'ventana_hasta' => Carbon::today()->addWeeks($semanasHasta)->toDateString(),
            'precio_ha_propuesto' => $precioHa,
            'observaciones' => __('ui.consola.demo.observaciones_solicitud'),
        ];
    }

    private function motivo(): string
    {
        return (string) __('ui.consola.demo.motivo_aprobacion');
    }

    /** Un UUID determinista para esta clave, dentro del espacio fijo de esta corrida (invariante 1 de CLAUDE.md). */
    private function uuid(string $clave): string
    {
        return Uuid::uuid5(self::ESPACIO_UUID, $clave)->toString();
    }
}
