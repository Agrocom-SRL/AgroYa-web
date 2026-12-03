<?php

namespace Database\Seeders\Demo;

use App\Dominios\Calificaciones\Aplicacion\CalificarComoCliente;
use App\Dominios\Calificaciones\Aplicacion\CalificarComoProveedor;
use App\Dominios\Negociacion\Aplicacion\Mensajeria;
use App\Dominios\Negociacion\Aplicacion\Negociar;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Oferta;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Solicitudes\Aplicacion\CancelarSolicitud;
use App\Dominios\Solicitudes\Aplicacion\CrearSolicitud;
use App\Dominios\Solicitudes\Aplicacion\FinalizarPorCliente;
use App\Dominios\Solicitudes\Aplicacion\PublicarSolicitud;
use App\Dominios\Solicitudes\Aplicacion\RescindirSolicitud;
use App\Dominios\Solicitudes\Dominio\LimpiezaTerreno;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Terreno;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Ramsey\Uuid\Uuid;

/**
 * Un año de uso del marketplace: cómo se ve la app cuando ya la usaron clientes y operadores durante
 * doce meses. Se suma a {@see NegociacionDemoSeeder} (que deja una solicitud en cada estado de hoy)
 * y le da a cada cuenta un pasado:
 *
 * - `luis.antelo` y `carlos.mamani` tienen una relación de un año: servicios terminados y
 *   calificados, regateos por rondas, una vez que Carlos ganó, otras que perdió contra otro operador
 *   más barato, una que retiró su oferta y una que rescindió ya adjudicada (con su penalización).
 * - Cuatro clientes y dos operadores independientes más, que trabajan desde hace un año: solicitudes
 *   que pagan bien y se adjudican en horas, regateos, ofertas rechazadas o retiradas, servicios
 *   rescindidos y solicitudes que nadie respondió y el cliente terminó cancelando.
 * - El juego de hoy: una solicitud de Luis abierta hace unas horas en la que Jorge Vaca y Luis van
 *   por la tercera ronda. Carlos todavía no ofertó: entra a competir en vivo desde la app.
 *
 * Todo pasa por los casos de uso y las máquinas de estado reales (invariante 7), con el reloj
 * simulado en el instante de cada paso. Dos excepciones de siembra, que se restauran al terminar:
 * el plazo para calificar se amplía (lo mide la hora real, y los servicios son de hace meses) y
 * la separación de funciones del alta de proveedores se apaga, como en {@see ProveedoresDemoSeeder}.
 *
 * Idempotente: cada solicitud lleva un `uuid_cliente` determinista y cada cuenta nueva se busca por
 * su login antes de crearla.
 */
class HistorialAnualDemoSeeder extends Seeder
{
    private const DEPARTAMENTO = '07';

    /** Días de historia: las cuentas nuevas se registran un poco antes del primer servicio. */
    private const DIAS_DE_HISTORIA = 365;

    /** Operadores independientes que se suman al mercado hace un año. */
    private const OPERADORES = [
        [
            'datos' => [
                'nombre' => 'Jorge Vaca Saucedo', 'username' => 'jorge.vaca', 'email' => 'jorge@vacadrones.example',
                'telefono' => '+591 71567890', 'razon_social' => 'Vaca Drones Agrícolas', 'documento_fiscal' => '5832104019',
                'licencia_numero' => 'RPA-1650',
            ],
            'dron' => ['DJI', 'Agras T50', '1ZNBJ7C00C01J8', '50.00', '11.00'],
        ],
        [
            'datos' => [
                'nombre' => 'Daniel Rojas Céspedes', 'username' => 'daniel.rojas', 'email' => null,
                'telefono' => '+591 69012345', 'razon_social' => 'Rojas Fumigación Aérea', 'documento_fiscal' => '6129473011',
                'licencia_numero' => 'RPA-1733',
            ],
            'dron' => ['XAG', 'P100 Pro', 'XAGP100-80931', '50.00', '10.00'],
        ],
    ];

    /** Clientes que usan la app desde hace un año: tipo, nombre, login, razón social, NIT, teléfono y contacto de la empresa. */
    private const CLIENTES = [
        ['empresa', 'Hernán Chávez Moreno', 'hacienda.chane', 'Hacienda Chané SA', '1045672019', '+591 3 9233140', 'Encargado de campo'],
        ['persona', 'Ana Roca Justiniano', 'ana.roca', null, null, '+591 77345612', null],
        ['empresa', 'Silvia Guzmán Pinto', 'agricola.guarayos', 'Agrícola Guarayos SRL', '1052319026', '+591 3 9671180', 'Gerente'],
        ['persona', 'Pedro Justiniano Áñez', 'pedro.justiniano', null, null, '+591 75512098', null],
    ];

    /** Terrenos de los clientes nuevos: cliente, nombre, provincia, municipio, latitud, longitud, hectáreas y cultivo. */
    private const TERRENOS = [
        ['hacienda.chane', 'Chané Norte', '0710', 'Montero', '-17.2510', '-63.3020', '300', 'Soya'],
        ['hacienda.chane', 'Chané Sur', '0710', 'Montero', '-17.2890', '-63.2810', '250', 'Maíz'],
        ['ana.roca', 'Parcela Roca', '0702', 'Warnes', '-17.4870', '-63.1450', '45', 'Soya'],
        ['agricola.guarayos', 'Bloque A', '0711', 'San Julián', '-16.8810', '-62.6400', '500', 'Soya'],
        ['agricola.guarayos', 'Bloque B', '0711', 'Cuatro Cañadas', '-17.3310', '-62.5410', '350', 'Girasol'],
        ['pedro.justiniano', 'El Tajibo', '0703', 'San Ignacio de Velasco', '-16.3950', '-60.9810', '80', 'Maíz'],
    ];

    /** Los que ofertan en el año, en el orden en que se reparten las solicitudes de los demás clientes. */
    private const ROTACION = ['jorge.vaca', 'daniel.rojas', 'rodrigo.suarez', 'marcelo.terrazas', 'carlos.mamani'];

    /** Clientes de la rotación del año, con el terreno de cada uno. */
    private const CLIENTES_DEL_ANIO = [
        ['hacienda.chane', 'Chané Norte'],
        ['ana.roca', 'Parcela Roca'],
        ['agricola.guarayos', 'Bloque A'],
        ['pedro.justiniano', 'El Tajibo'],
        ['agro.sanrafael', 'Las Palmas'],
        ['hacienda.chane', 'Chané Sur'],
        ['coop.valle.grande', 'Lote Este'],
        ['agricola.guarayos', 'Bloque B'],
    ];

    /** Cómo termina cada solicitud de la rotación; se recorre en orden y vuelve a empezar. */
    private const DESENLACES = ['buen_pago', 'regateo', 'sin_respuesta', 'rechazo', 'buen_pago', 'retiro', 'regateo', 'rescision', 'buen_pago', 'cliente_rescinde', 'regateo', 'rechazo'];

    /** @var array<string, int> login => id de usuario */
    private array $usuarios = [];

    /** @var array<string, Terreno> "login|terreno" => terreno */
    private array $terrenos = [];

    private ?Carbon $origenReal = null;

    public function __construct(
        private readonly CrearSolicitud $crear,
        private readonly PublicarSolicitud $publicar,
        private readonly CancelarSolicitud $cancelar,
        private readonly Negociar $negociar,
        private readonly Mensajeria $mensajeria,
        private readonly FinalizarPorCliente $finalizar,
        private readonly RescindirSolicitud $rescindir,
        private readonly CalificarComoCliente $calificarComoCliente,
        private readonly CalificarComoProveedor $calificarComoProveedor,
    ) {}

    public function run(): void
    {
        if (SecUser::query()->where('username', 'luis.antelo')->doesntExist()) {
            $this->command?->warn('Faltan las cuentas de la demo: corre primero ProveedoresDemoSeeder y NegociacionDemoSeeder.');

            return;
        }

        // Corrido solo (sin DemoSeeder), la autoría y la bitácora necesitan al admin con sesión.
        if (Auth::guard('interno')->id() === null) {
            $admin = SecUser::query()->where('username', 'miguelo')->first() ?? SecUser::query()->orderBy('id')->first();
            Auth::guard('interno')->setUser($admin);
        }

        $this->origen();

        $plazo = config('calificaciones.plazo_dias');
        $separar = config('proveedores.separar_funciones');
        config(['calificaciones.plazo_dias' => self::DIAS_DE_HISTORIA + 30, 'proveedores.separar_funciones' => false]);

        try {
            $this->cuentasNuevas();
            $this->cargarUsuarios();
            $this->terrenosNuevos();

            $this->antelo();
            $this->anioDeLosDemas();
            $this->juegoDeHoy();
        } finally {
            Carbon::setTestNow();
            config(['calificaciones.plazo_dias' => $plazo, 'proveedores.separar_funciones' => $separar]);
        }

        $this->command?->info('Historial de un año sembrado.');
    }

    // ── Luis Antelo y Carlos Mamani: un año de trabajo juntos ────────────────

    private function antelo(): void
    {
        // La primera vez: Carlos pide más, Luis regatea y Carlos acepta su precio.
        $this->historia('antelo-01', 'luis.antelo', 'Lote Sur', 110, '115', 330, [
            ['oferta', 3, 'carlos.mamani', '125', 'Con el T40 terminamos en un día.'],
            ['cliente', 6, 'carlos.mamani', '118', 'Es la primera vez que trabajamos: ¿me haces 118?'],
            ['acepta', 9, 'carlos.mamani'],
            ['chat', 12, 'p', 'carlos.mamani', 'Don Luis, ¿le parece el jueves a primera hora?'],
            ['chat', 13, 'c', 'carlos.mamani', 'Sí, el jueves. El portón queda abierto.'],
            ['finaliza', 110],
            ['califica', 114, 'carlos.mamani', 5, ['puntualidad', 'cobertura_pareja'], 'Llegó a la hora y dejó todo parejo.', 5, ['acceso_lote', 'claridad_pedido'], 'Cliente claro y con buen acceso.'],
        ]);

        // Ya se conocen: Carlos acepta el precio propuesto de entrada.
        $this->historia('antelo-02', 'luis.antelo', 'La Esperanza', 60, '120', 290, [
            ['oferta', 2, 'carlos.mamani', null, 'Acepto su precio, como la vez pasada.'],
            ['acepta', 4, 'carlos.mamani'],
            ['chat', 6, 'c', 'carlos.mamani', 'Gracias Carlos. Esta vez es soya, ya está en R1.'],
            ['finaliza', 100],
            ['califica', 103, 'carlos.mamani', 5, ['comunicacion'], 'Siempre avisa antes de venir.', 5, ['claridad_pedido'], null],
        ]);

        // Precio bajo: Jorge regatea y Luis lo rechaza; Carlos ofrece en el medio y se queda con el trabajo.
        $this->historia('antelo-03', 'luis.antelo', 'Estancia El Cerro', 180, '105', 250, [
            ['oferta', 4, 'jorge.vaca', '130', 'Son 6 km de tierra: el traslado cuesta.'],
            ['cliente', 9, 'jorge.vaca', '112'],
            ['operador', 14, 'jorge.vaca', '124'],
            ['rechaza', 18, 'jorge.vaca'],
            ['oferta', 20, 'carlos.mamani', '118', 'Puedo ir el lunes si no llueve.'],
            ['acepta', 23, 'carlos.mamani'],
            ['chat', 26, 'p', 'carlos.mamani', 'Llovió anoche: el camino no da. ¿Movemos al miércoles?'],
            ['chat', 27, 'c', 'carlos.mamani', 'Sí, miércoles. Que se seque el camino.'],
            ['finaliza', 140],
            ['califica', 143, 'carlos.mamani', 4, ['cobertura_pareja'], 'Buen trabajo, se atrasó por la lluvia.', 4, ['acceso_lote'], 'El camino de acceso es complicado con lluvia.'],
        ]);

        // Carlos acepta, queda adjudicado y después rescinde: recibe la penalización.
        $this->historia('antelo-04', 'luis.antelo', 'Lote Sur', 100, '112', 212, [
            ['oferta', 2, 'carlos.mamani', null],
            ['acepta', 5, 'carlos.mamani'],
            ['chat', 7, 'c', 'carlos.mamani', 'Perfecto, te espero el sábado.'],
            ['rescinde', 40, 'carlos.mamani', 'Se me quemó un motor del dron y el repuesto tarda dos semanas.'],
        ]);

        // Luis vuelve a publicar el mismo lote y lo toma Daniel.
        $this->historia('antelo-05', 'luis.antelo', 'Lote Sur', 100, '112', 208, [
            ['oferta', 3, 'daniel.rojas', null, 'Puedo ir esta misma semana.'],
            ['acepta', 6, 'daniel.rojas'],
            ['finaliza', 90],
            ['califica', 94, 'daniel.rojas', 5, ['puntualidad'], 'Resolvió rápido cuando más lo necesitaba.', 5, ['claridad_pedido'], null],
        ]);

        // Muy barata: nadie la respondió y Luis la canceló dos semanas después.
        $this->historia('antelo-06', 'luis.antelo', 'La Esperanza', 65, '95', 170, [
            ['cancela', 14 * 24, 'Nadie ofertó a ese precio; la próxima subo el precio.'],
        ]);

        // Paga bien: tres ofertas en pocas horas y Luis elige a Carlos.
        $this->historia('antelo-07', 'luis.antelo', 'La Esperanza', 65, '128', 150, [
            ['oferta', 1, 'jorge.vaca', null],
            ['oferta', 2, 'carlos.mamani', null, 'Voy mañana mismo.'],
            ['oferta', 3, 'rodrigo.suarez', null],
            ['acepta', 4, 'carlos.mamani'],
            ['finaliza', 60],
            ['califica', 64, 'carlos.mamani', 5, ['puntualidad', 'orden_lote'], null, 5, ['acceso_lote'], null],
        ]);

        // El regateo más largo: cuatro rondas y Carlos acepta 119.
        $this->historia('antelo-08', 'luis.antelo', 'Estancia El Cerro', 200, '110', 110, [
            ['oferta', 2, 'carlos.mamani', '128', 'Son 200 ha y 6 km de tierra.'],
            ['cliente', 7, 'carlos.mamani', '115', 'Con el volumen te debería alcanzar.'],
            ['operador', 12, 'carlos.mamani', '122'],
            ['cliente', 16, 'carlos.mamani', '119', 'Última: 119 y te paso el lote del año que viene.'],
            ['acepta', 19, 'carlos.mamani'],
            ['chat', 22, 'p', 'carlos.mamani', 'Trato hecho, don Luis. Entramos el martes.'],
            ['finaliza', 130],
            ['califica', 134, 'carlos.mamani', 5, ['cobertura_pareja', 'comunicacion'], 'Duro para negociar, pero cumple.', 5, ['claridad_pedido'], 'Negocia firme y paga al día.'],
        ]);

        // Carlos pierde: Marcelo ofrece por debajo y Luis lo elige.
        $this->historia('antelo-09', 'luis.antelo', 'Lote Sur', 120, '118', 75, [
            ['oferta', 2, 'carlos.mamani', '122'],
            ['oferta', 4, 'marcelo.terrazas', '114', 'Tenemos el equipo en Montero esta semana.'],
            ['acepta', 6, 'marcelo.terrazas'],
            ['finaliza', 96],
            ['califica', 100, 'marcelo.terrazas', 3, [], 'Quedaron franjas sin cubrir en la cabecera.', 5, ['acceso_lote'], null],
        ]);

        // Carlos oferta y retira (se le cruzó otro trabajo); Jorge se queda con el servicio.
        $this->historia('antelo-10', 'luis.antelo', 'La Esperanza', 65, '120', 45, [
            ['oferta', 2, 'carlos.mamani', '130'],
            ['retira', 8, 'carlos.mamani'],
            ['oferta', 10, 'jorge.vaca', null],
            ['acepta', 12, 'jorge.vaca'],
            ['finaliza', 80],
            ['califica', 84, 'jorge.vaca', 4, ['puntualidad'], null, 4, [], null],
        ]);

        // El último servicio juntos, hace tres semanas.
        $this->historia('antelo-11', 'luis.antelo', 'Estancia El Cerro', 150, '116', 22, [
            ['oferta', 1, 'carlos.mamani', null, 'Como siempre, don Luis.'],
            ['acepta', 3, 'carlos.mamani'],
            ['finaliza', 72],
            ['califica', 75, 'carlos.mamani', 5, ['puntualidad', 'cobertura_pareja', 'comunicacion'], 'Ya es nuestro operador de confianza.', 5, ['acceso_lote', 'claridad_pedido'], null],
        ]);
    }

    // ── Los demás clientes y operadores durante el año ──────────────────────────

    private function anioDeLosDemas(): void
    {
        $indice = 0;

        // Tres solicitudes por mes, de hace once meses a hace uno.
        for ($mes = 11; $mes >= 1; $mes--) {
            for ($vez = 0; $vez < 3; $vez++, $indice++) {
                [$cliente, $terreno] = self::CLIENTES_DEL_ANIO[$indice % count(self::CLIENTES_DEL_ANIO)];
                $desenlace = self::DESENLACES[$indice % count(self::DESENLACES)];
                $a = self::ROTACION[$indice % count(self::ROTACION)];
                $b = self::ROTACION[($indice + 2) % count(self::ROTACION)];
                $hace = $mes * 30 + 3 + $vez * 9;
                $hectareas = [45, 80, 120, 150, 200, 250][$indice % 6];

                [$precio, $pasos] = $this->desenlace($desenlace, $a, $b, $indice);

                $this->historia("anio-{$indice}", $cliente, $terreno, min($hectareas, (int) $this->terrenos["{$cliente}|{$terreno}"]->hectareas), $precio, $hace, $pasos);
            }
        }
    }

    /**
     * El precio propuesto y los pasos de cada desenlace del año.
     *
     * @return array{0: string, 1: list<array<int, mixed>>}
     */
    private function desenlace(string $desenlace, string $a, string $b, int $indice): array
    {
        $estrellas = [5, 4, 5, 3, 5, 4][$indice % 6];

        return match ($desenlace) {
            'buen_pago' => ['138', [
                ['oferta', 1, $a, null, 'Acepto su precio. Puedo ir mañana.'],
                ['oferta', 2, $b, null],
                ['acepta', 3, $a],
                ['chat', 5, 'p', $a, 'Buen día. Confirmo para mañana a las 7.'],
                ['finaliza', 72],
                ['califica', 75, $a, 5, ['puntualidad'], 'Rápido y prolijo.', 5, ['claridad_pedido'], null],
            ]],
            'regateo' => ['106', [
                ['oferta', 3, $a, '126', 'A ese precio no me cubre el combustible.'],
                ['cliente', 8, $a, '112'],
                ['operador', 13, $a, '118'],
                ['acepta', 17, $a],
                ['finaliza', 110],
                ['califica', 114, $a, $estrellas, $estrellas >= 4 ? ['cobertura_pareja'] : [], $estrellas >= 4 ? null : 'Llegó un día tarde.', 4, [], null],
            ]],
            'sin_respuesta' => ['88', [
                ['cancela', 16 * 24, 'Nadie respondió; lo hicimos con la fumigadora terrestre.'],
            ]],
            'rechazo' => ['110', [
                ['oferta', 2, $a, '142'],
                ['rechaza', 7, $a],
                ['oferta', 20, $b, null, 'Puedo a su precio.'],
                ['acepta', 23, $b],
                ['finaliza', 100],
                ['califica', 104, $b, $estrellas, ['comunicacion'], null, 5, ['acceso_lote'], null],
            ]],
            'retiro' => ['115', [
                ['oferta', 2, $a, null],
                ['retira', 9, $a],
                ['oferta', 14, $b, '120', 'Puedo esta semana.'],
                ['acepta', 18, $b],
                ['finaliza', 96],
                ['califica', 100, $b, 5, ['puntualidad'], null, 5, [], null],
            ]],
            'rescision' => ['116', [
                ['oferta', 2, $a, null],
                ['acepta', 5, $a],
                ['rescinde', 30, $a, 'Tuvimos un accidente con el dron y no llegamos a la fecha.'],
            ]],
            'cliente_rescinde' => ['118', [
                ['oferta', 2, $a, null],
                ['acepta', 5, $a],
                ['rescinde', 28, 'cliente', 'La lluvia adelantó la cosecha y ya no hace falta fumigar.'],
            ]],
        };
    }

    // ── El juego de hoy: la negociación que Carlos encuentra abierta ─────────

    private function juegoDeHoy(): void
    {
        $this->historia('juego-hoy', 'luis.antelo', 'La Esperanza', 60, '118', 0, [
            ['oferta', 1, 'jorge.vaca', '135', 'Puedo ir el fin de semana.'],
            ['cliente', 3, 'jorge.vaca', '122', 'Me parece alto; ¿te acercas a 122?'],
            ['operador', 5, 'jorge.vaca', '129', 'Lo mínimo que puedo es 129.'],
        ], horasAtras: 8, ventana: [4, 8]);
    }

    // ── Piezas ───────────────────────────────────────────────────────────────

    /**
     * Crea y publica la solicitud con el reloj en «hace `$dias` días» (más `$horasAtras`) y recorre
     * sus pasos, cada uno a las horas indicadas desde la publicación.
     *
     * @param  list<array<int, mixed>>  $pasos
     * @param  array{0: int, 1: int}|null  $ventana  días desde la publicación; por defecto del día 2 al 5
     */
    private function historia(string $clave, string $cliente, string $terreno, int $hectareas, string $precio, int $dias, array $pasos, int $horasAtras = 0, ?array $ventana = null): void
    {
        $uuid = $this->uuid($clave);

        if (SolicitudServicio::query()->where('uuid_cliente', $uuid)->exists()) {
            return;
        }

        $inicio = $this->origen()->copy()->subDays($dias)->subHours($horasAtras);
        $ventana ??= [2, 5];
        Carbon::setTestNow($inicio);

        $usuario = $this->usuarios[$cliente];
        $tipo = ['herbicida', 'fungicida', 'insecticida'][crc32($clave) % 3];

        [$solicitud] = $this->crear->ejecutar($usuario, [
            'uuid_cliente' => $uuid,
            'terreno_id' => $this->terrenos["{$cliente}|{$terreno}"]->id,
            'tipo_aplicacion' => $tipo,
            'hectareas_solicitadas' => (string) $hectareas,
            'producto_indicado' => ['herbicida' => 'Glifosato 480 SL, 2 L/ha', 'fungicida' => 'Triazol + estrobilurina, 0,8 L/ha', 'insecticida' => 'Clorantraniliprol, 0,1 L/ha'][$tipo],
            'ventana_desde' => $inicio->copy()->addDays($ventana[0])->toDateString(),
            'ventana_hasta' => $inicio->copy()->addDays($ventana[1])->toDateString(),
            'precio_ha_propuesto' => $precio,
            'urgente' => false,
            'tipo_insumo' => 'liquido',
            'productos' => [$tipo],
            'numero_aplicaciones' => 1,
        ]);

        $id = $this->publicar->ejecutar($usuario, $solicitud->id)->id;

        /** @var array<string, Oferta> $ultimas */
        $ultimas = [];

        foreach ($pasos as $numero => $paso) {
            Carbon::setTestNow($inicio->copy()->addHours((int) $paso[1]));
            $pasoUuid = $this->uuid("{$clave}:{$numero}");

            $this->paso($id, $cliente, $paso, $pasoUuid, $ultimas);
        }

        Carbon::setTestNow();
    }

    /**
     * @param  array<int, mixed>  $paso
     * @param  array<string, Oferta>  $ultimas  la última oferta de cada operador en la negociación
     */
    private function paso(int $id, string $cliente, array $paso, string $uuid, array &$ultimas): void
    {
        $clienteId = $this->usuarios[$cliente];

        switch ($paso[0]) {
            case 'oferta':
                [, , $operador, $precioHa] = $paso;
                $ultimas[$operador] = $this->negociar->ofertar($this->usuarios[$operador], $id, array_filter([
                    'uuid_cliente' => $uuid,
                    'tipo' => $precioHa === null ? 'acepta_propuesta' : 'contraoferta',
                    'precio_ha' => $precioHa,
                    'nota' => $paso[4] ?? null,
                ], fn ($valor) => $valor !== null))[0];
                break;

            case 'cliente':
                [, , $operador, $precioHa] = $paso;
                $ultimas[$operador] = $this->negociar->contraofertar(Negociar::LADO_CLIENTE, $clienteId, $ultimas[$operador]->id, $precioHa, $paso[4] ?? null, $uuid)[0];
                break;

            case 'operador':
                [, , $operador, $precioHa] = $paso;
                $ultimas[$operador] = $this->negociar->contraofertar(Negociar::LADO_PROVEEDOR, $this->usuarios[$operador], $ultimas[$operador]->id, $precioHa, $paso[4] ?? null, $uuid)[0];
                break;

            case 'acepta':
                // Acepta quien tiene el turno: el operador si la última la escribió el cliente, y al revés.
                $oferta = $ultimas[$paso[2]];
                $esDelCliente = $oferta->autor === Negociar::LADO_CLIENTE;
                $this->negociar->aceptar(
                    $esDelCliente ? Negociar::LADO_PROVEEDOR : Negociar::LADO_CLIENTE,
                    $esDelCliente ? $this->usuarios[$paso[2]] : $clienteId,
                    $oferta->id,
                );
                break;

            case 'rechaza':
                $this->negociar->rechazar(Negociar::LADO_CLIENTE, $clienteId, $ultimas[$paso[2]]->id);
                break;

            case 'retira':
                $this->negociar->retirar(Negociar::LADO_PROVEEDOR, $this->usuarios[$paso[2]], $ultimas[$paso[2]]->id);
                break;

            case 'chat':
                [, , $autor, $operador, $texto] = $paso;
                $this->mensajeria->enviar($autor === 'c' ? $clienteId : $this->usuarios[$operador], $id, $uuid, $texto);
                break;

            case 'finaliza':
                $this->finalizar->ejecutar($clienteId, $id);
                break;

            case 'rescinde':
                [, , $quien, $motivo] = $paso;
                $this->rescindir->ejecutar($quien === 'cliente' ? $clienteId : $this->usuarios[$quien], $id, $motivo);
                break;

            case 'cancela':
                $this->cancelar->porCliente($clienteId, $id, $paso[2]);
                break;

            case 'califica':
                [, , $operador, $alProveedor, $etiquetasProveedor, $comentarioProveedor, $alCliente, $etiquetasCliente, $comentarioCliente] = $paso;
                $this->calificarComoCliente->ejecutar($clienteId, $id, [[
                    'uuid_cliente' => $this->uuid("{$uuid}:proveedor"), 'sujeto_tipo' => 'proveedor',
                    'estrellas' => $alProveedor, 'etiquetas' => $etiquetasProveedor, 'comentario' => $comentarioProveedor,
                ]]);
                $this->calificarComoProveedor->ejecutar($this->usuarios[$operador], $id, [
                    'uuid_cliente' => $this->uuid("{$uuid}:cliente"),
                    'estrellas' => $alCliente, 'etiquetas' => $etiquetasCliente, 'comentario' => $comentarioCliente,
                ]);
                break;
        }
    }

    /** Los operadores y clientes nuevos se registran antes del primer servicio del año. */
    private function cuentasNuevas(): void
    {
        $alta = app(ProveedoresDemoSeeder::class);
        Carbon::setTestNow($this->origen()->copy()->subDays(self::DIAS_DE_HISTORIA + 15));
        $equipoDesde = $this->origen()->copy()->subDays(self::DIAS_DE_HISTORIA + 10)->toDateString();

        foreach (self::OPERADORES as $operador) {
            $alta->independienteConEquipo(
                [...$operador['datos'], 'licencia_vence' => $this->origen()->copy()->addMonths(10)->toDateString()],
                $operador['dron'],
                $equipoDesde,
            );
        }

        foreach (self::CLIENTES as [$tipo, $nombre, $username, $razonSocial, $documento, $telefono, $cargo]) {
            if (SecUser::query()->where('username', $username)->doesntExist()) {
                $contactos = $cargo === null ? [] : [['nombre' => $nombre, 'telefono' => $telefono, 'cargo' => $cargo, 'es_principal' => true]];
                $alta->clienteAprobado($tipo, $nombre, $username, $razonSocial, $documento, $telefono, $contactos);
            }
        }

        Carbon::setTestNow();
    }

    private function cargarUsuarios(): void
    {
        $logins = [...self::ROTACION, 'luis.antelo', ...array_column(self::CLIENTES_DEL_ANIO, 0)];

        foreach (array_unique($logins) as $username) {
            $this->usuarios[$username] = (int) SecUser::query()->where('username', $username)->value('id');
        }

        // Los terrenos de los clientes de NegociacionDemoSeeder ya existen: se toman tal cual.
        foreach ([['luis.antelo', 'Lote Sur'], ['luis.antelo', 'La Esperanza'], ['luis.antelo', 'Estancia El Cerro'], ['agro.sanrafael', 'Las Palmas'], ['coop.valle.grande', 'Lote Este']] as [$username, $nombre]) {
            $this->terrenos["{$username}|{$nombre}"] = Terreno::query()
                ->where('cliente_id', Cliente::query()->where('usuario_id', $this->usuarios[$username])->value('id'))
                ->where('nombre', $nombre)
                ->firstOrFail();
        }
    }

    private function terrenosNuevos(): void
    {
        foreach (self::TERRENOS as $indice => [$username, $nombre, $provincia, $municipio, $latitud, $longitud, $hectareas, $cultivo]) {
            $clienteId = (int) Cliente::query()->where('usuario_id', $this->usuarios[$username])->value('id');

            $terreno = Terreno::query()->where('cliente_id', $clienteId)->where('nombre', $nombre)->first()
                ?? new Terreno(['cliente_id' => $clienteId, 'nombre' => $nombre]);

            if (! $terreno->exists) {
                $terreno->fill([
                    'hectareas' => $hectareas,
                    'cultivo' => $cultivo,
                    'referencias_acceso' => 'Entrada por el camino vecinal, portón verde.',
                    'departamento_codigo' => self::DEPARTAMENTO,
                    'provincia_codigo' => $provincia,
                    'municipio' => $municipio,
                    'comunidad' => "Comunidad {$nombre}",
                    'geometria' => $this->poligono((float) $latitud, (float) $longitud),
                    'limpieza' => LimpiezaTerreno::cases()[$indice % 3],
                    'distancia_hacienda_km' => (string) (3 + $indice * 2).'.00',
                ]);
                $terreno->save();
            }

            $this->terrenos["{$username}|{$nombre}"] = $terreno;
        }
    }

    /** Un cuadrado de ~1 km de lado alrededor del centro indicado. */
    private function poligono(float $lat, float $lng): array
    {
        $d = 0.005;

        return [
            'type' => 'Polygon',
            'coordinates' => [[
                [round($lng - $d, 6), round($lat - $d, 6)],
                [round($lng + $d, 6), round($lat - $d, 6)],
                [round($lng + $d, 6), round($lat + $d, 6)],
                [round($lng - $d, 6), round($lat + $d, 6)],
                [round($lng - $d, 6), round($lat - $d, 6)],
            ]],
        ];
    }

    private function origen(): Carbon
    {
        return $this->origenReal ??= Carbon::now();
    }

    private function uuid(string $clave): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, "agrocom-demo-historial:{$clave}")->toString();
    }
}
