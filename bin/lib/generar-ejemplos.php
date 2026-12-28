<?php

/*
 * Genera los ejemplos reales de `docs/api/ejemplos/`: ejecuta el recorrido de
 * las apps (cliente y operador) contra la API de verdad, request por
 * request, y guarda cada intercambio como un fixture JSON.
 *
 * No va dentro de `app/`: es una herramienta de contrato, no código de
 * producción. Lo invoca `bin/generar-ejemplos`, que apunta a una base
 * MariaDB DESECHABLE con `DatabaseSeeder` y `Demo\DemoSeeder` ya corridos
 * (el script escribe en esa base: solicitudes, ofertas, sesiones).
 *
 *   php bin/lib/generar-ejemplos.php <raíz del repo> <directorio de salida>
 *
 * Las cuentas de las apps se crean como en la app (ADR 0089): correo verificado con
 * `verificacion-celular/iniciar` y `confirmar` (código `000000`, solo con
 * `VERIFICACION_MODO_DESARROLLO` en `local`) y `registro-por-celular`; el
 * administrador del `DatabaseSeeder` las aprueba con los casos de uso del panel.
 *
 * Los tokens reales se sustituyen por un marcador: un fixture nunca guarda una
 * credencial viva.
 */

use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Flota\Aplicacion\GestionarFotosDeDron;
use App\Dominios\Flota\Aplicacion\RegistrarDron;
use App\Dominios\Proveedores\Aplicacion\ResolverAprobacion;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor;
use App\Dominios\Solicitudes\Aplicacion\CambiarEstadoDeCliente;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

$raiz = $argv[1] ?? dirname(__DIR__, 2);
$salida = $argv[2] ?? $raiz.'/docs/api/ejemplos';

require $raiz.'/vendor/autoload.php';

$app = require $raiz.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

if (! app()->environment(['local', 'testing'])) {
    fwrite(STDERR, "Se niega a correr fuera de local/testing: escribe en la base.\n");
    exit(1);
}

const MARCADOR_TOKEN = '12|<token-del-dispositivo>';
const UUID_DISPOSITIVO = '6f1d0a2e-1f34-4c9f-9a8b-2b7c1d5e0f31';

const MARCADOR_TOKEN_DE_VERIFICACION = '<token-de-verificacion>';
// En `local` con `VERIFICACION_MODO_DESARROLLO` no se envía ningún correo y el código válido es este
// (`CodigosDeVerificacion::CODIGO_DE_DESARROLLO`); en cualquier otro entorno se ignora y el script se niega a correr.
const CODIGO_DE_DESARROLLO = '000000';
const CORREO_CLIENTE = 'rosario.antelo@correo.bo';
const CORREO_PROVEEDOR = 'rodrigo.suarez@correo.bo';

if (! is_dir($salida)) {
    mkdir($salida, 0775, true);
}

foreach (glob($salida.'/*.json') ?: [] as $viejo) {
    unlink($viejo);
}

$guardados = 0;
$fallos = [];

/**
 * @param  array<string, mixed>|null  $cuerpo
 * @param  array<string, UploadedFile>  $archivos
 * @return array{0: int, 1: mixed}
 */
function llamar(string $metodo, string $ruta, ?array $cuerpo = null, ?string $token = null, array $archivos = []): array
{
    global $kernel;

    app('auth')->forgetGuards();

    $servidor = ['HTTP_ACCEPT' => 'application/json'];
    if ($token !== null) {
        $servidor['HTTP_AUTHORIZATION'] = "Bearer {$token}";
    }

    if ($archivos === []) {
        $servidor['CONTENT_TYPE'] = 'application/json';
        $peticion = Request::create($ruta, $metodo, [], [], [], $servidor, $cuerpo === null ? null : json_encode($cuerpo));
    } else {
        $peticion = Request::create($ruta, $metodo, $cuerpo ?? [], [], $archivos, $servidor);
    }

    $respuesta = $kernel->handle($peticion);
    $texto = $respuesta->getContent();
    $json = json_decode((string) $texto, true);

    return [$respuesta->getStatusCode(), $json ?? ($texto === '' ? null : $texto)];
}

/**
 * Llama y guarda el intercambio como fixture. Devuelve [estado, cuerpo].
 *
 * @param  array<string, mixed>|null  $cuerpo
 * @return array{0: int, 1: mixed}
 */
function registrar(string $nombre, string $operacion, string $descripcion, string $metodo, string $ruta, ?array $cuerpo = null, ?string $token = null, ?int $esperado = null): array
{
    global $salida, $guardados, $fallos;

    [$estado, $respuesta] = llamar($metodo, $ruta, $cuerpo, $token);

    if ($esperado !== null && $estado !== $esperado) {
        $fallos[] = "{$nombre}: se esperaba {$esperado} y llegó {$estado} ".substr(json_encode($respuesta, JSON_UNESCAPED_UNICODE) ?: '', 0, 300);

        return [$estado, $respuesta];
    }

    $fixture = [
        'operationId' => $operacion,
        'descripcion' => $descripcion,
        'peticion' => array_filter([
            'metodo' => $metodo,
            'ruta' => $ruta,
            'autenticada' => $token !== null,
            'cuerpo' => $cuerpo === null ? null : sinTokenDeVerificacion($cuerpo),
        ], static fn ($valor) => $valor !== null),
        'respuesta' => [
            'estado' => $estado,
            'cuerpo' => sanear($respuesta),
        ],
    ];

    file_put_contents(
        "{$salida}/{$nombre}.json",
        json_encode($fixture, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION)."\n",
    );
    $guardados++;

    return [$estado, $respuesta];
}

/**
 * Como {@see registrar()}, pero con un archivo de imagen (multipart). Guarda el intercambio sin el binario.
 *
 * @param  array<string, mixed>  $cuerpo
 * @return array{0: int, 1: mixed}
 */
function registrarFoto(string $nombre, string $operacion, string $descripcion, string $metodo, string $ruta, array $cuerpo, string $token, int $esperado, int $rojo = 90): array
{
    global $salida, $guardados, $fallos;

    $archivo = tempnam(sys_get_temp_dir(), 'foto');
    $lienzo = imagecreatetruecolor(320, 240);
    imagefill($lienzo, 0, 0, imagecolorallocate($lienzo, $rojo, 140, 60));
    imagejpeg($lienzo, $archivo, 70);

    [$estado, $respuesta] = llamar($metodo, $ruta, $cuerpo, $token, ['archivo' => new UploadedFile($archivo, 'foto.jpg', 'image/jpeg', null, true)]);

    if ($estado !== $esperado) {
        $fallos[] = "{$nombre}: se esperaba {$esperado} y llegó {$estado} ".substr(json_encode($respuesta, JSON_UNESCAPED_UNICODE) ?: '', 0, 300);

        return [$estado, $respuesta];
    }

    file_put_contents("{$salida}/{$nombre}.json", json_encode([
        'operationId' => $operacion,
        'descripcion' => $descripcion,
        'peticion' => ['metodo' => $metodo, 'ruta' => $ruta, 'autenticada' => true, 'cuerpo' => $cuerpo === [] ? null : $cuerpo, 'multipart' => ['archivo' => 'foto.jpg (image/jpeg)']],
        'respuesta' => ['estado' => $estado, 'cuerpo' => sanear($respuesta)],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION)."\n");
    $guardados++;

    return [$estado, $respuesta];
}

/** Una imagen de prueba lista para un caso de uso que pide `UploadedFile`; no genera ningún fixture. */
function imagenDePrueba(int $rojo = 90): UploadedFile
{
    $archivo = tempnam(sys_get_temp_dir(), 'foto');
    $lienzo = imagecreatetruecolor(320, 240);
    imagefill($lienzo, 0, 0, imagecolorallocate($lienzo, $rojo, 140, 60));
    imagejpeg($lienzo, $archivo, 70);

    return new UploadedFile($archivo, 'foto.jpg', 'image/jpeg', null, true);
}

/** Sustituye toda credencial viva por el marcador. */
function sanear(mixed $valor): mixed
{
    if (is_array($valor)) {
        foreach ($valor as $clave => $interno) {
            $valor[$clave] = match (true) {
                $clave === 'token' && is_string($interno) => MARCADOR_TOKEN,
                $clave === 'token_de_verificacion' && is_string($interno) => MARCADOR_TOKEN_DE_VERIFICACION,
                default => sanear($interno),
            };
        }
    }

    return $valor;
}

/**
 * El token de verificación de la petición es de un solo uso, pero el fixture tampoco lo guarda.
 *
 * @param  array<string, mixed>  $cuerpo
 * @return array<string, mixed>
 */
function sinTokenDeVerificacion(array $cuerpo): array
{
    if (isset($cuerpo['token_de_verificacion']) && is_string($cuerpo['token_de_verificacion'])) {
        $cuerpo['token_de_verificacion'] = MARCADOR_TOKEN_DE_VERIFICACION;
    }

    return $cuerpo;
}

/**
 * Verifica un correo como lo hace la app (ADR 0089): `verificacion-celular/iniciar` y `confirmar` con el código de
 * desarrollo. Con `$prefijo` guarda los dos intercambios como fixtures. Devuelve el token de verificación (un solo uso).
 */
function verificarCorreo(string $correo, string $app, ?string $prefijo = null): string
{
    $iniciar = ['correo' => $correo, 'app' => $app];
    [$estado, $iniciada] = $prefijo === null
        ? llamar('POST', '/api/verificacion-celular/iniciar', $iniciar)
        : registrar("{$prefijo}-iniciar", 'iniciarVerificacionDeCelular', 'La app pide el código de un solo uso para el correo; el servidor lo envía por correo y responde el `verificacion_id` (ADR 0089).', 'POST', '/api/verificacion-celular/iniciar', $iniciar, null, 202);
    if ($estado !== 202) {
        throw new RuntimeException("No se pudo iniciar la verificación de {$correo}: {$estado} ".json_encode($iniciada, JSON_UNESCAPED_UNICODE));
    }

    $confirmar = ['verificacion_id' => $iniciada['verificacion_id'], 'codigo' => CODIGO_DE_DESARROLLO];
    [$estado, $confirmada] = $prefijo === null
        ? llamar('POST', '/api/verificacion-celular/confirmar', $confirmar)
        : registrar("{$prefijo}-confirmar", 'confirmarVerificacionDeCelular', 'La app confirma el código: recibe el `token_de_verificacion` de un solo uso para registrarse o entrar.', 'POST', '/api/verificacion-celular/confirmar', $confirmar, null, 200);
    if ($estado !== 200) {
        throw new RuntimeException("No se pudo confirmar la verificación de {$correo}: {$estado} ".json_encode($confirmada, JSON_UNESCAPED_UNICODE));
    }

    return $confirmada['token_de_verificacion'];
}

/** Id de la cuenta del panel que aprueba las cuentas de las apps: el administrador que siembra `DatabaseSeeder`. */
function administrador(): int
{
    $id = DB::table('sec_usuarios')->where('tipo_cuenta', 'panel')->whereNull('deleted_at')->orderBy('id')->value('id');
    if ($id === null) {
        throw new RuntimeException('No hay una cuenta del panel para aprobar las cuentas de las apps: ¿corrió DatabaseSeeder?');
    }

    return (int) $id;
}

/**
 * @param  array<int, array<string, mixed>>  $lista
 * @param  callable(array<string, mixed>): bool  $criterio
 * @return array<string, mixed>|null
 */
function buscar(array $lista, callable $criterio): ?array
{
    foreach ($lista as $elemento) {
        if ($criterio($elemento)) {
            return $elemento;
        }
    }

    return null;
}

$desde = Carbon::now()->addDays(20)->toDateString();
$hasta = Carbon::now()->addDays(26)->toDateString();

try {
    // ------------------------------------------------------------------ acceso
    registrar('seguridad-sin-token', 'verSesionCampo', 'Una ruta protegida sin token responde 401.', 'GET', '/api/auth/sesion', null, null, 401);

    // Autorregistro de las dos apps con el correo verificado (ADR 0089 y 0046, punto 31): mayoría de edad y versiones
    // legales vigentes. Las cuentas nacen `pendiente` y las aprueba el administrador con el caso de uso del panel.
    [, $legal] = registrar('legal-vigentes', 'verVersionesLegales', 'Versiones vigentes de los términos y la privacidad, con sus páginas, la edad mínima y el contacto; sin token, de solo lectura.', 'GET', '/api/legal/vigentes', null, null, 200);
    $aceptacion = [
        'mayor_de_edad' => true,
        'acepta_terminos_version' => $legal['terminos']['version'] ?? '',
        'acepta_privacidad_version' => $legal['privacidad']['version'] ?? '',
        'uuid_dispositivo' => UUID_DISPOSITIVO,
    ];

    // ----------------------------------------------------------------- cliente
    $tokenDeVerificacionCliente = verificarCorreo(CORREO_CLIENTE, 'cliente');
    $registroCliente = [
        'token_de_verificacion' => $tokenDeVerificacionCliente,
        'telefono' => '+591 69912345', 'nombre' => 'Rosario', 'apellido' => 'Antelo Paz', 'empresa' => 'Agropecuaria San Rafael',
        'documento_identidad' => ['tipo' => 'ci', 'numero' => '4821937'],
        'nombre_dispositivo' => 'Celular del cliente',
        ...$aceptacion,
    ];
    registrar('clientes-registro-version-vieja', 'registrarClientePorCelular', 'La app mostró una versión vieja de los términos: no se crea nada, no se gasta el token y responde `version_legal_desactualizada` con las vigentes.', 'POST', '/api/clientes/registro-por-celular', [...$registroCliente, 'acepta_terminos_version' => '2025-1'], null, 422);
    registrar('clientes-registro-sin-mayoria', 'registrarClientePorCelular', 'Validación: falta el celular y la declaración de mayoría de edad no es `true`.', 'POST', '/api/clientes/registro-por-celular', [...array_diff_key($registroCliente, ['telefono' => true]), 'mayor_de_edad' => false], null, 422);
    [$estadoCliente, $emision] = registrar('clientes-registro-por-celular', 'registrarClientePorCelular', 'Autorregistro del cliente con el correo verificado: la cuenta nace `pendiente`, guarda la constancia legal y abre la sesión del dispositivo (el token se muestra una sola vez).', 'POST', '/api/clientes/registro-por-celular', $registroCliente, null, 201);
    if ($estadoCliente !== 201) {
        throw new RuntimeException("No se pudo registrar al cliente: {$estadoCliente}");
    }
    $tokenCliente = $emision['token'];
    $admin = administrador();
    app(CambiarEstadoDeCliente::class)->aprobar((int) $emision['cliente']['id'], $admin, 'Identidad comprobada en persona para los ejemplos del contrato.');

    registrar('seguridad-sesion-cliente', 'verSesionCampo', 'Quién es el dispositivo y con qué rol opera.', 'GET', '/api/auth/sesion', null, $tokenCliente, 200);
    registrar('cuenta-mis-datos-cliente', 'verMisDatos', 'Los datos propios del cliente: persona, documento, teléfono, correo y el estado de su ficha.', 'GET', '/api/cuenta/mis-datos', null, $tokenCliente, 200);
    registrar('cuenta-mis-datos-editar-correo-unico-verificado', 'editarMisDatos', 'El correo es el único contacto verificado de la cuenta (ADR 0089): no se cambia por este medio y responde 422 `ultimo_contacto_verificado`.', 'PATCH', '/api/cuenta/mis-datos', ['correo_respaldo' => 'rosario.antelo@example.com'], $tokenCliente, 422);
    registrar('cuenta-mis-datos-editar-no-editable', 'editarMisDatos', 'Un dato que no se edita por este medio (aquí el teléfono) responde 422 con su motivo.', 'PATCH', '/api/cuenta/mis-datos', ['telefono' => '+59170000000'], $tokenCliente, 422);
    registrar('clientes-mi', 'verMiCliente', 'Perfil del cliente de la cuenta.', 'GET', '/api/clientes/mi', null, $tokenCliente, 200);
    [, $contactos] = registrar('contactos-lista', 'listarMisContactos', 'Contactos de referencia vigentes del cliente, el principal primero.', 'GET', '/api/clientes/mi/contactos', null, $tokenCliente, 200);
    registrar('contactos-pagina', 'listarMisContactos', 'Primera página de los contactos por cursor (`limite`); `siguiente_cursor` trae la siguiente y es nulo al final.', 'GET', '/api/clientes/mi/contactos?limite=1', null, $tokenCliente, 200);
    $contactoElegidoId = $contactos['contactos'][1]['id'] ?? ($contactos['contactos'][0]['id'] ?? null);
    [, $contactoNuevo] = registrar('contactos-agregar', 'agregarContacto', 'Agrega una persona de referencia; el primer contacto de un cliente queda como principal.', 'POST', '/api/clientes/mi/contactos', [
        'nombre' => 'Elena Chávez Soliz', 'telefono' => '+591 70011223', 'cargo' => 'Administradora',
    ], $tokenCliente, 201);
    registrar('contactos-agregar-invalido', 'agregarContacto', 'Validación: faltan el nombre y el teléfono.', 'POST', '/api/clientes/mi/contactos', [
        'cargo' => 'Administradora',
    ], $tokenCliente, 422);
    $contactoNuevoId = $contactoNuevo['contacto']['id'] ?? null;
    if ($contactoNuevoId !== null) {
        registrar('contactos-actualizar', 'actualizarContacto', 'Corrige un contacto propio; marcarlo principal releva al anterior.', 'PUT', "/api/clientes/mi/contactos/{$contactoNuevoId}", [
            'nombre' => 'Elena Chávez Soliz', 'telefono' => '+591 70011224', 'cargo' => 'Administradora general', 'es_principal' => false,
        ], $tokenCliente, 200);
        registrar('contactos-baja', 'darDeBajaContacto', 'Baja lógica de un contacto propio; las solicitudes ya creadas conservan a la persona elegida.', 'DELETE', "/api/clientes/mi/contactos/{$contactoNuevoId}", null, $tokenCliente, 204);
    }
    registrar('contactos-ajeno', 'actualizarContacto', 'Un id que no es del cliente responde 404, nunca 403 (invariante 5).', 'PUT', '/api/clientes/mi/contactos/999999', [
        'nombre' => 'Otra persona', 'telefono' => '+591 70011225',
    ], $tokenCliente, 404);
    registrar('catalogos-ubicaciones', 'listarUbicaciones', 'Catálogo oficial de departamentos y provincias de Bolivia con su código del INE; sin token, de solo lectura.', 'GET', '/api/catalogos/ubicaciones', null, null, 200);
    registrar('medios-limites', 'verLimitesDeMedios', 'Cuántos archivos multimedia admite cada entidad (config/medios.php): la app avisa antes de subir; el servidor responde 422 al pasarse.', 'GET', '/api/medios/limites', null, $tokenCliente, 200);
    registrar('catalogos-productos', 'listarCatalogoDeProductos', 'Productos por tipo de insumo (HU-79), tope de aplicaciones y limpieza del terreno (HU-73); sin token, de solo lectura.', 'GET', '/api/catalogos/productos', null, null, 200);
    registrar('catalogos-urgencia', 'verCatalogoDeUrgencia', 'Tope de la fecha límite, umbral de sugerencia y motivos de la urgencia; sin token, de solo lectura.', 'GET', '/api/catalogos/urgencia', null, null, 200);

    registrar('clientes-mi-calificaciones', 'resumenDeCalificacionesDelCliente', 'Cómo califican los proveedores al cliente: promedio, conteo, reparto por estrellas y sus reseñas con el nombre visible del autor, sin sus datos de contacto (ADR 0051).', 'GET', '/api/clientes/mi/calificaciones', null, $tokenCliente, 200);
    registrar('terrenos-lista', 'listarTerrenos', 'Terrenos del cliente.', 'GET', '/api/terrenos', null, $tokenCliente, 200);
    registrar('terrenos-pagina', 'listarTerrenos', 'Primera página de los terrenos por cursor (`limite`); `siguiente_cursor` trae la siguiente y es nulo al final.', 'GET', '/api/terrenos?limite=1', null, $tokenCliente, 200);

    // La propiedad marcada con un punto, con su limpieza y la distancia desde la hacienda; idempotente por uuid_cliente.
    $cuerpoPropiedad = [
        'uuid_cliente' => '7c1d2e3f-4a5b-4c6d-8e7f-9a0b1c2d3e01',
        'nombre' => 'Propiedad La Cañada',
        'hectareas' => '45.0000',
        'cultivo' => 'Maíz',
        'geometria' => ['type' => 'Point', 'coordinates' => [-63.1821, -17.3312]],
        'limpieza' => 'algunos_obstaculos',
        'departamento_codigo' => '07',
        'provincia_codigo' => '0702',
    ];
    registrar('terrenos-crear-punto', 'crearTerreno', 'Alta de una propiedad marcada con un punto GeoJSON, con su limpieza y la distancia desde la hacienda, y uuid_cliente generado en el dispositivo.', 'POST', '/api/terrenos', $cuerpoPropiedad, $tokenCliente, 201);
    registrar('terrenos-crear-reintento', 'crearTerreno', 'Reintento con el mismo uuid_cliente: devuelve el mismo terreno y no crea otro (idempotencia).', 'POST', '/api/terrenos', $cuerpoPropiedad, $tokenCliente, 200);
    registrar('terrenos-limpieza-invalida', 'crearTerreno', 'Validación: la limpieza es del catálogo y un punto necesita longitud y latitud en rango.', 'POST', '/api/terrenos', [
        'nombre' => 'Lote Oeste', 'hectareas' => '20', 'limpieza' => 'pocos_obstaculos', 'geometria' => ['type' => 'Point', 'coordinates' => [-63.18, 95]],
    ], $tokenCliente, 422);

    [, $terreno] = registrar('terrenos-crear', 'crearTerreno', 'Alta de un terreno; las hectáreas viajan como decimal exacto en string.', 'POST', '/api/terrenos', [
        'nombre' => 'Lote Los Álamos',
        'hectareas' => '120.5000',
        'cultivo' => 'Soya',
        'referencias_acceso' => 'Camino vecinal, portón azul a 2 km de la ruta.',
        'acceso_dificil' => false,
        'departamento_codigo' => '07',
        'provincia_codigo' => '0702',
        'municipio' => 'Warnes',
    ], $tokenCliente, 201);

    registrar('terrenos-provincia-ajena', 'crearTerreno', 'Validación: la provincia debe ser del departamento elegido (Cercado, 0301, es de Cochabamba).', 'POST', '/api/terrenos', [
        'nombre' => 'Lote Sur', 'hectareas' => '40', 'departamento_codigo' => '07', 'provincia_codigo' => '0301',
    ], $tokenCliente, 422);
    $terrenoId = $terreno['terreno']['id'] ?? null;

    registrar('terrenos-sin-nombre', 'crearTerreno', 'Validación: faltan datos obligatorios.', 'POST', '/api/terrenos', [
        'hectareas' => '0',
    ], $tokenCliente, 422);

    if ($terrenoId !== null) {
        registrar('terrenos-ver', 'verTerreno', 'Detalle de un terreno propio.', 'GET', "/api/terrenos/{$terrenoId}", null, $tokenCliente, 200);
        registrar('terrenos-actualizar', 'actualizarTerreno', 'Corrige los datos de un terreno propio.', 'PUT', "/api/terrenos/{$terrenoId}", [
            'nombre' => 'Lote Los Álamos', 'hectareas' => '118.2500', 'cultivo' => 'Soya',
        ], $tokenCliente, 200);

        registrarFoto('terrenos-foto-subir', 'subirFotoDeTerreno', 'El cliente sube una foto del estado de su terreno (multipart, menos de 300 KB); el operador la ve antes de ofertar.', 'POST', "/api/terrenos/{$terrenoId}/fotos", ['descripcion' => 'Borde norte con maleza alta'], $tokenCliente, 201);
        registrar('terrenos-ver-con-fotos', 'verTerreno', 'El terreno trae sus fotos con URL firmada de corta vida.', 'GET', "/api/terrenos/{$terrenoId}", null, $tokenCliente, 200);
    }

    registrar('solicitudes-lista', 'listarSolicitudes', 'Solicitudes del cliente, la más reciente primero.', 'GET', '/api/solicitudes', null, $tokenCliente, 200);

    $uuidSolicitud = '5b0f6a52-0c1e-4b6c-9d57-7f9d3a1c2e01';
    $cuerpoSolicitud = [
        'uuid_cliente' => $uuidSolicitud,
        'terreno_id' => $terrenoId,
        'contacto_id' => $contactoElegidoId,
        'tipo_aplicacion' => 'herbicida',
        'hectareas_solicitadas' => '100.0000',
        'producto_indicado' => 'Glifosato 480 SL, 2 L/ha',
        'aporta_producto' => 'cliente',
        'ventana_desde' => $desde,
        'ventana_hasta' => $hasta,
        'urgente' => false,
        'tipo_insumo' => 'liquido',
        'productos' => ['herbicida', 'coadyuvante'],
        'numero_aplicaciones' => 2,
        'limpieza' => 'limpio',
        'precio_ha_propuesto' => '125.0000',
        'observaciones' => 'Entrar por el portón sur.',
    ];

    [, $solicitud] = registrar('solicitudes-crear', 'crearSolicitud', 'Crea una solicitud en borrador con su uuid_cliente generado en el dispositivo y el precio por hectárea que propone el cliente.', 'POST', '/api/solicitudes', $cuerpoSolicitud, $tokenCliente, 201);
    $solicitudId = $solicitud['solicitud']['id'] ?? null;

    registrar('solicitudes-crear-reintento', 'crearSolicitud', 'Reintento con el mismo uuid_cliente: no duplica la solicitud (idempotencia).', 'POST', '/api/solicitudes', $cuerpoSolicitud, $tokenCliente);

    registrar('solicitudes-crear-invalida', 'crearSolicitud', 'Validación: ventana de fechas invertida y hectáreas en cero.', 'POST', '/api/solicitudes', [
        'uuid_cliente' => '5b0f6a52-0c1e-4b6c-9d57-7f9d3a1c2e99',
        'terreno_id' => $terrenoId,
        'tipo_aplicacion' => 'herbicida',
        'hectareas_solicitadas' => '0',
        'producto_indicado' => 'Glifosato',
        'aporta_producto' => 'cliente',
        'ventana_desde' => $hasta,
        'ventana_hasta' => $desde,
    ], $tokenCliente, 422);

    registrar('solicitudes-producto-fuera-de-catalogo', 'crearSolicitud', 'Validación: cada producto debe ser del catálogo de su tipo de insumo (la semilla de pasto es sólida).', 'POST', '/api/solicitudes', [
        ...$cuerpoSolicitud, 'uuid_cliente' => '5b0f6a52-0c1e-4b6c-9d57-7f9d3a1c2e98', 'tipo_insumo' => 'liquido', 'productos' => ['semilla_pasto'],
    ], $tokenCliente, 422);
    registrar('solicitudes-urgente-sin-fecha-limite', 'crearSolicitud', 'Validación: una solicitud urgente necesita fecha límite (la urgencia la declara el cliente).', 'POST', '/api/solicitudes', [
        ...$cuerpoSolicitud, 'uuid_cliente' => '5b0f6a52-0c1e-4b6c-9d57-7f9d3a1c2e97', 'urgente' => true, 'motivo_urgencia' => 'plaga',
    ], $tokenCliente, 422);

    if ($solicitudId !== null) {
        registrar('solicitudes-estimacion', 'estimarSolicitud', 'Monto estimado con el precio propuesto, antes de abrirla.', 'GET', "/api/solicitudes/{$solicitudId}/estimacion", null, $tokenCliente, 200);
        registrar('solicitudes-publicar', 'publicarSolicitud', 'La deja abierta a ofertas: los operadores la ven en el mapa y reciben el aviso.', 'POST', "/api/solicitudes/{$solicitudId}/publicar", null, $tokenCliente, 200);
        registrar('solicitudes-precio', 'cambiarPrecioSolicitud', 'El cliente cambia el precio propuesto mientras la solicitud sigue abierta; las ofertas vigentes no cambian.', 'POST', "/api/solicitudes/{$solicitudId}/precio", ['precio_ha_propuesto' => '128.0000'], $tokenCliente, 200);
        registrar('solicitudes-ver', 'verSolicitud', 'Detalle con su historial de estados.', 'GET', "/api/solicitudes/{$solicitudId}", null, $tokenCliente, 200);
    }

    // Un terreno sin departamento y provincia se registra, pero no se publica (ADR 0045).
    [, $sinUbicacion] = llamar('POST', '/api/terrenos', ['nombre' => 'Lote sin ubicación', 'hectareas' => '30'], $tokenCliente);
    if (isset($sinUbicacion['terreno']['id'])) {
        [, $borradorSinUbicacion] = llamar('POST', '/api/solicitudes', [...$cuerpoSolicitud, 'uuid_cliente' => '5b0f6a52-0c1e-4b6c-9d57-7f9d3a1c2e77', 'terreno_id' => $sinUbicacion['terreno']['id'], 'hectareas_solicitadas' => '30.0000'], $tokenCliente);
        if (isset($borradorSinUbicacion['solicitud']['id'])) {
            registrar('solicitudes-publicar-sin-ubicacion', 'publicarSolicitud', 'Validación: el terreno no tiene departamento ni provincia, así que la solicitud no se abre al mercado.', 'POST', "/api/solicitudes/{$borradorSinUbicacion['solicitud']['id']}/publicar", null, $tokenCliente, 422);
        }
    }

    registrar('solicitudes-ajena', 'verSolicitud', 'Un id que no es del cliente responde 404, nunca 403 (invariante 5).', 'GET', '/api/solicitudes/999999', null, $tokenCliente, 404);

    // El cliente tiene servicios finalizados y calificados en la demo.
    [, $lista] = llamar('GET', '/api/solicitudes?per_page=50', null, $tokenCliente);
    $filas = $lista['solicitudes'] ?? [];
    $calificada = buscar($filas, fn ($fila) => ($fila['estado'] ?? '') === 'calificada');

    if ($calificada !== null) {
        registrar('calificaciones-servicio', 'verCalificacionesDelServicio', 'Calificaciones de un servicio calificado.', 'GET', "/api/solicitudes/{$calificada['id']}/calificaciones", null, $tokenCliente, 200);
    }

    registrar('reclamos-lista', 'listarReclamos', 'Reclamos del cliente.', 'GET', '/api/reclamos', null, $tokenCliente, 200);
    registrar('notificaciones-lista', 'listarNotificaciones', 'Bandeja de notificaciones.', 'GET', '/api/notificaciones', null, $tokenCliente, 200);
    registrar('notificaciones-pagina', 'listarNotificaciones', 'Primera página de la bandeja por cursor (`limite`), de la más nueva a la más vieja; `siguiente_cursor` trae la siguiente y es nulo al final.', 'GET', '/api/notificaciones?limite=1', null, $tokenCliente, 200);
    registrar('notificaciones-marcar-todas', 'marcarNotificacionesLeidas', 'Marca como leídos todos los avisos sin leer de la cuenta; devuelve cuántos marcó y cuántos quedan sin leer.', 'POST', '/api/notificaciones/leidas', null, $tokenCliente, 200);

    // ------------------------------------------------------------------ operador
    // Una persona que opera sus propios drones (independiente, ADR 0101): una sola cuenta de la app del operador.
    $tokenDeVerificacionProveedor = verificarCorreo(CORREO_PROVEEDOR, 'proveedor');
    [$estadoProveedor, $registroProveedor] = registrar('proveedores-registro-por-celular', 'registrarProveedorPorCelular', 'Autorregistro del operador con el correo verificado: la cuenta nace `pendiente` hasta que un administrador la apruebe, abre la sesión del dispositivo y responde el `siguiente_paso`.', 'POST', '/api/proveedores/registro-por-celular', [
        'token_de_verificacion' => $tokenDeVerificacionProveedor,
        'telefono' => '+591 69954321', 'nombre' => 'Rodrigo', 'apellido' => 'Suárez Vaca',
        'documento_identidad' => ['tipo' => 'ci', 'numero' => '5937214'],
        'nombre_dispositivo' => 'Celular del proveedor',
        ...$aceptacion,
    ], null, 201);
    if ($estadoProveedor !== 201) {
        throw new RuntimeException("No se pudo registrar al operador: {$estadoProveedor}");
    }
    $tokenProveedor = $registroProveedor['token'];
    $operadorId = (int) DB::table('prv_operadores')->where('usuario_id', $registroProveedor['usuario']['id'])->value('id');

    // El independiente registra su dron y sube una foto antes de que la oficina lo apruebe: aprobar al
    // operador cascadea en el acto la foto y el dron (ADR 0101, FlotaServiceProvider), así el equipo
    // automático de Flota queda apto para ofertar sin pasos de panel en el recorrido (equipo_no_apto).
    $usuarioProveedorId = (int) $registroProveedor['usuario']['id'];
    $dronDelProveedor = app(RegistrarDron::class)->ejecutar($usuarioProveedorId, [
        'marca' => 'DJI', 'modelo' => 'Agras T30', 'capacidad_tanque_l' => '30.00',
    ]);
    app(GestionarFotosDeDron::class)->subir($usuarioProveedorId, $dronDelProveedor->id, imagenDePrueba());

    app(ResolverAprobacion::class)->ejecutar(TipoSujetoProveedor::Operador, $operadorId, AccionAprobacion::Aprobar, $admin, motivoDeLaOficina: 'Identidad comprobada en persona para los ejemplos del contrato.');

    // La misma cuenta entra desde otro aparato: correo verificado otra vez y `sesion/por-celular`, sin contraseña.
    $tokenDeEntrada = verificarCorreo(CORREO_PROVEEDOR, 'proveedor');
    $entrada = ['token_de_verificacion' => $tokenDeEntrada, 'app' => 'proveedor', 'uuid_dispositivo' => '7a2e1b3f-2a45-4d0a-8b9c-3c8d2e6f1a43', 'nombre_dispositivo' => 'Control remoto del dron'];
    [, $eleccion] = registrar('sesion-por-celular-elegir-rol', 'entrarPorCelular', 'La cuenta tiene más de un rol vivo: responde 409 `rol_dispositivo_requerido` con los roles y no gasta el token.', 'POST', '/api/sesion/por-celular', $entrada, null, 409);
    $rolOperador = (int) (buscar($eleccion['roles'] ?? [], fn ($rol) => ($rol['name'] ?? '') === 'operador')['id'] ?? 0);
    [$estadoEntrada, $emisionOperador] = registrar('sesion-por-celular', 'entrarPorCelular', 'La cuenta ya existe: con el correo verificado y el rol elegido abre la sesión de otro dispositivo, sin usuario ni contraseña (ADR 0089).', 'POST', '/api/sesion/por-celular', [...$entrada, 'role_id' => $rolOperador], null, 200);
    if ($estadoEntrada !== 200) {
        throw new RuntimeException("No se pudo abrir la sesión del operador: {$estadoEntrada}");
    }
    $tokenOperador = $emisionOperador['token'];

    registrar('seguridad-sesion-operador', 'verSesionCampo', 'Sesión vigente del operador.', 'GET', '/api/auth/sesion', null, $tokenOperador, 200);
    registrar('cuenta-mis-datos-operador', 'verMisDatos', 'Los datos propios del operador: persona, documento, teléfono, correo y su registro de proveedor.', 'GET', '/api/cuenta/mis-datos', null, $tokenOperador, 200);
    registrar('seguridad-dispositivos', 'listarDispositivosPropios', 'Dispositivos con token vivo de la cuenta.', 'GET', '/api/dispositivos', null, $tokenOperador, 200);
    registrar('proveedores-mi-operador', 'verMiProveedor', 'El operador ve el proveedor de su cuenta (la misma persona, si opera sus propios drones).', 'GET', '/api/proveedores/mi', null, $tokenOperador, 200);
    registrar('proveedores-drones-operador', 'listarDrones', 'El operador ve los drones de su equipo.', 'GET', '/api/proveedores/drones', null, $tokenOperador, 200);
    registrar('dispositivos-push-registrar', 'registrarDispositivoPush', 'La app registra el token de push de su aparato al iniciar sesión.', 'POST', '/api/dispositivos', ['token' => 'fcm:ejemplo-token-de-push', 'plataforma' => 'android'], $tokenOperador, 201);
    registrar('dispositivos-push-repetido', 'registrarDispositivoPush', 'Repetir el token no duplica: responde 200.', 'POST', '/api/dispositivos', ['token' => 'fcm:ejemplo-token-de-push', 'plataforma' => 'android'], $tokenOperador, 200);
    registrar('dispositivos-push-plataforma-invalida', 'registrarDispositivoPush', 'Validación: plataforma desconocida.', 'POST', '/api/dispositivos', ['token' => 'fcm:otro', 'plataforma' => 'web'], $tokenOperador, 422);
    registrar('dispositivos-push-retirar', 'retirarDispositivoPush', 'Al cerrar sesión la app retira el token de push.', 'DELETE', '/api/dispositivos/'.rawurlencode('fcm:ejemplo-token-de-push'), null, $tokenOperador, 204);
    registrar('dispositivos-push-retirar-ajeno', 'retirarDispositivoPush', 'Un token que no existe o es de otra cuenta responde 404.', 'DELETE', '/api/dispositivos/'.rawurlencode('fcm:ejemplo-token-de-push'), null, $tokenOperador, 404);
    registrarFoto('perfil-foto-subir', 'subirFotoDePerfil', 'La cuenta sube su foto de perfil (multipart, menos de 300 KB).', 'PUT', '/api/perfil/foto', [], $tokenOperador, 200, 140);
    registrar('perfil-foto-quitar', 'quitarFotoDePerfil', 'Quita la foto de perfil.', 'DELETE', '/api/perfil/foto', null, $tokenOperador, 204);

    // --------------------------------------------------------------- proveedor
    [, $mi] = registrar('proveedores-mi', 'verMiProveedor', 'El proveedor de la cuenta y su estado de aprobación.', 'GET', '/api/proveedores/mi', null, $tokenProveedor, 200);
    registrar('proveedores-documentos', 'listarDocumentosProveedor', 'Documentos del proveedor: se consultan por sujeto.', 'GET', '/api/proveedores/documentos?sujeto_tipo=proveedor&sujeto_id='.($mi['proveedor']['id'] ?? 0), null, $tokenProveedor, 200);
    [, $drones] = registrar('flota-drones', 'listarDrones', 'Drones del proveedor, con su modelo.', 'GET', '/api/proveedores/drones', null, $tokenProveedor, 200);
    registrar('flota-equipos', 'listarEquipos', 'Equipos del proveedor.', 'GET', '/api/proveedores/equipos', null, $tokenProveedor, 200);
    [, $operadoresDelProveedor] = registrar('proveedores-operadores', 'listarOperadores', 'Operadores del proveedor.', 'GET', '/api/proveedores/operadores', null, $tokenProveedor, 200);
    // Disponibilidad (ADR 0045, punto 8): el encargado marca a un operador, la propia cuenta se marca, y se vuelve a `disponible`.
    $operadorDelProveedorId = (int) ($operadoresDelProveedor['data'][0]['id'] ?? 0);
    registrar('proveedores-operador-disponibilidad', 'cambiarDisponibilidadDeOperador', 'El encargado marca a un operador de su proveedor como ocupado: a ese operador no se le avisa de nuevas solicitudes.', 'PUT', "/api/proveedores/operadores/{$operadorDelProveedorId}/disponibilidad", ['disponibilidad' => 'ocupado'], $tokenProveedor, 200);
    registrar('proveedores-operador-disponibilidad-volver', 'cambiarDisponibilidadDeOperador', 'El encargado vuelve a marcar al operador como disponible; no llegan avisos atrasados.', 'PUT', "/api/proveedores/operadores/{$operadorDelProveedorId}/disponibilidad", ['disponibilidad' => 'disponible'], $tokenProveedor, 200);
    registrar('proveedores-mi-disponibilidad', 'cambiarMiDisponibilidad', 'El titular se marca «en trabajo»: ni él ni sus operadores reciben avisos de nuevas solicitudes, pero ve el mapa y puede ofertar.', 'PUT', '/api/proveedores/mi/disponibilidad', ['disponibilidad' => 'en_trabajo'], $tokenProveedor, 200);
    registrar('proveedores-mi-disponibilidad-invalida', 'cambiarMiDisponibilidad', 'Un valor que no es disponible, ocupado ni en_trabajo se rechaza con 422.', 'PUT', '/api/proveedores/mi/disponibilidad', ['disponibilidad' => 'vacaciones'], $tokenProveedor, 422);
    registrar('proveedores-mi-disponibilidad-volver', 'cambiarMiDisponibilidad', 'El titular vuelve a «disponible».', 'PUT', '/api/proveedores/mi/disponibilidad', ['disponibilidad' => 'disponible'], $tokenProveedor, 200);
    registrar('ofertas-reputacion', 'verReputacion', 'Calificación, tasa de cancelación y alertas propias; sin sanciones automáticas.', 'GET', '/api/reputacion', null, $tokenProveedor, 200);
    registrar('calificaciones-recibidas', 'listarCalificacionesRecibidas', 'Calificaciones que recibe el proveedor.', 'GET', '/api/calificaciones/recibidas', null, $tokenProveedor, 200);
    registrar('notificaciones-proveedor', 'listarNotificaciones', 'Bandeja del proveedor: nuevas solicitudes, ofertas y mensajes.', 'GET', '/api/notificaciones', null, $tokenProveedor, 200);
    registrar('notificaciones-preferencias', 'verPreferenciasDeAviso', 'Qué avisos recibe el proveedor: nuevas solicitudes con sus filtros (hectáreas mínimas, departamentos donde trabaja y tipos de aplicación que no acepta) y los filtros que el servidor conoce.', 'GET', '/api/notificaciones/preferencias', null, $tokenProveedor, 200);
    // Santa Cruz ('07'): el mismo departamento del terreno de la solicitud que el proveedor negocia más abajo en este
    // recorrido. Un departamento donde no trabaja le saca del mercado esa solicitud (ADR 0099, B), salvo que ya ofertó.
    registrar('notificaciones-preferencias-guardar', 'guardarPreferenciasDeAviso', 'Activa o apaga los avisos de nuevas solicitudes y los filtra: hectáreas mínimas, departamentos donde trabaja y tipos de aplicación excluidos.', 'PUT', '/api/notificaciones/preferencias', [
        'nuevas_solicitudes' => ['activo' => true, 'hectareas_minimas' => '50.0000', 'departamentos_trabajo' => ['07'], 'tipos_aplicacion_excluidos' => ['desecante']],
    ], $tokenProveedor, 200);

    // Tema e idioma de la app, guardados en el servidor (ADR 0099 §C).
    registrar('preferencias-app', 'verPreferenciasDeApp', 'El tema y el idioma de la app de la cuenta, guardados en el servidor.', 'GET', '/api/preferencias/app', null, $tokenProveedor, 200);
    registrar('preferencias-app-guardar', 'guardarPreferenciasDeApp', 'Guarda el tema de la app; el idioma no enviado se conserva.', 'PUT', '/api/preferencias/app', ['tema' => 'oscuro'], $tokenProveedor, 200);

    // Mapa de solicitudes abiertas: sin datos privados del cliente.
    [, $mapa] = registrar('mercado-mapa', 'listarSolicitudesAbiertas', 'Solicitudes abiertas para el mapa del operador, con sus filtros; sin nombre ni teléfono del cliente.', 'GET', '/api/solicitudes-abiertas?hectareas_min=50', null, $tokenProveedor, 200);
    $abierta = $solicitudId !== null ? ['id' => $solicitudId] : buscar($mapa['solicitudes'] ?? [], fn ($fila) => ($fila['mi_negociacion'] ?? null) === null);

    if ($abierta !== null) {
        registrar('mercado-detalle', 'verSolicitudAbierta', 'Detalle previo a ofertar: lotes (polígonos), estado del terreno y datos del servicio, sin datos del cliente.', 'GET', "/api/solicitudes-abiertas/{$abierta['id']}", null, $tokenProveedor, 200);

        [, $creada] = registrar('ofertas-ofertar', 'ofertarSolicitud', 'El proveedor contraoferta su precio por hectárea; idempotente por uuid_cliente.', 'POST', "/api/solicitudes/{$abierta['id']}/ofertas", [
            'uuid_cliente' => '9c1d7e40-5a2b-4f3c-8e61-0d4b7a2c9e11', 'tipo' => 'contraoferta', 'precio_ha' => '118.0000', 'nota' => 'Podemos ir la semana próxima.',
        ], $tokenProveedor, 201);
        registrar('ofertas-ofertar-reintento', 'ofertarSolicitud', 'Reintento con el mismo uuid_cliente: devuelve la misma oferta con 200.', 'POST', "/api/solicitudes/{$abierta['id']}/ofertas", [
            'uuid_cliente' => '9c1d7e40-5a2b-4f3c-8e61-0d4b7a2c9e11', 'tipo' => 'contraoferta', 'precio_ha' => '118.0000', 'nota' => 'Podemos ir la semana próxima.',
        ], $tokenProveedor, 200);
        $ofertaId = $creada['oferta']['id'] ?? null;

        registrar('ofertas-lista', 'listarOfertas', 'Las negociaciones del proveedor: cada oferta con su estado y su ronda.', 'GET', '/api/ofertas', null, $tokenProveedor, 200);
        registrar('ofertas-pagina', 'listarOfertas', 'Primera página de las ofertas del proveedor por cursor (`limite`); `siguiente_cursor` trae la siguiente y es nulo al final.', 'GET', '/api/ofertas?limite=1', null, $tokenProveedor, 200);

        if ($ofertaId !== null) {
            registrar('ofertas-ver', 'verOferta', 'Una oferta con su historial de rondas.', 'GET', "/api/ofertas/{$ofertaId}", null, $tokenProveedor, 200);
            registrar('ofertas-comparar', 'compararOfertas', 'El cliente compara las ofertas de una solicitud: precio, calificación, dron y distancia de cada proveedor.', 'GET', "/api/solicitudes/{$abierta['id']}/ofertas", null, $tokenCliente, 200);
            registrar('ofertas-comparar-pagina', 'compararOfertas', 'El comparador del cliente por cursor (`limite`), sobre el orden elegido; `siguiente_cursor` trae la siguiente y es nulo al final.', 'GET', "/api/solicitudes/{$abierta['id']}/ofertas?limite=1", null, $tokenCliente, 200);
            [, $respuesta] = registrar('ofertas-contraofertar', 'contraofertarOferta', 'El cliente responde con su precio: la oferta anterior queda reemplazada y la nueva es la vigente.', 'POST', "/api/ofertas/{$ofertaId}/contraofertar", [
                'precio_ha' => '121.0000', 'nota' => '¿Puedes acercarte a este precio?', 'uuid_cliente' => '9c1d7e40-5a2b-4f3c-8e61-0d4b7a2c9e12',
            ], $tokenCliente, 201);
            $vigenteId = $respuesta['oferta']['id'] ?? null;

            if ($vigenteId !== null) {
                registrar('ofertas-aceptar', 'aceptarOferta', 'El proveedor acepta la contraoferta del cliente: la solicitud queda adjudicada y las demás ofertas se cierran.', 'POST', "/api/ofertas/{$vigenteId}/aceptar", null, $tokenProveedor, 200);
                registrar('ofertas-aceptar-otra-vez', 'aceptarOferta', 'Aceptar dos veces es idempotente: devuelve la misma oferta ya aceptada.', 'POST', "/api/ofertas/{$vigenteId}/aceptar", null, $tokenProveedor, 200);
            }

            $solicitudNegociada = $abierta['id'];

            registrar('solicitudes-adjudicada', 'verSolicitud', 'Tras adjudicar, la solicitud trae el precio acordado y los datos del proveedor.', 'GET', "/api/solicitudes/{$solicitudNegociada}", null, $tokenCliente, 200);

            // Chat entre el cliente y el proveedor adjudicado.
            registrar('mensajes-enviar', 'enviarMensaje', 'El cliente escribe al proveedor adjudicado; idempotente por uuid_cliente.', 'POST', "/api/solicitudes/{$solicitudNegociada}/mensajes", [
                'uuid_cliente' => '9c1d7e40-5a2b-4f3c-8e61-0d4b7a2c9e21', 'texto' => 'Hola, ¿qué día pueden venir?',
            ], $tokenCliente, 201);
            registrar('mensajes-responder', 'enviarMensaje', 'El proveedor responde.', 'POST', "/api/solicitudes/{$solicitudNegociada}/mensajes", [
                'uuid_cliente' => '9c1d7e40-5a2b-4f3c-8e61-0d4b7a2c9e22', 'texto' => 'El jueves temprano, si el viento lo permite.',
            ], $tokenProveedor, 201);
            registrarFoto('mensajes-foto-enviar', 'enviarFotoDeMensaje', 'El proveedor envía una foto por el chat (multipart, menos de 300 KB, pie opcional); idempotente por uuid_cliente.', 'POST', "/api/solicitudes/{$solicitudNegociada}/mensajes/fotos", ['uuid_cliente' => '9c1d7e40-5a2b-4f3c-8e61-0d4b7a2c9e23', 'texto' => 'Así queda el punto de carga.'], $tokenProveedor, 201, 120);
            [, $conversacion] = registrar('mensajes-lista', 'listarMensajes', 'Mensajes en orden con cursor: el cliente consulta cada pocos segundos con `despues`.', 'GET', "/api/solicitudes/{$solicitudNegociada}/mensajes", null, $tokenCliente, 200);
            registrar('mensajes-antes', 'listarMensajes', 'Mensajes más viejos con `antes` (`0` = los últimos): mismo orden y forma, más `cursor_antes` para la página anterior (nulo si ya no hay).', 'GET', "/api/solicitudes/{$solicitudNegociada}/mensajes?antes=0&limite=1", null, $tokenCliente, 200);

            // Fotos del avance (ADR 0104): las sube el operador y las ven las dos partes.
            registrarFoto('avances-subir', 'subirAvanceDelTrabajo', 'El operador sube una foto del avance con un comentario opcional; idempotente por uuid_cliente.', 'POST', "/api/solicitudes/{$solicitudNegociada}/avances", ['uuid_cliente' => '9c1d7e40-5a2b-4f3c-8e61-0d4b7a2c9e25', 'comentario' => 'Terminamos el lote norte.'], $tokenProveedor, 201, 120);
            registrar('avances-lista', 'listarAvancesDelTrabajo', 'Las fotos del avance como las ve el cliente, con URL firmadas de corta vida.', 'GET', "/api/solicitudes/{$solicitudNegociada}/avances", null, $tokenCliente, 200);

            // El operador da por terminada esta solicitud: libera al equipo para las adjudicaciones siguientes.
            llamar('POST', "/api/solicitudes/{$solicitudNegociada}/finalizar", null, $tokenProveedor);
            registrar('mensajes-enviar-cerrado', 'enviarMensaje', 'Terminado el trabajo, el chat queda de solo lectura: escribir responde 409 `chat_cerrado`.', 'POST', "/api/solicitudes/{$solicitudNegociada}/mensajes", [
                'uuid_cliente' => '9c1d7e40-5a2b-4f3c-8e61-0d4b7a2c9e24', 'texto' => 'Gracias por el trabajo.',
            ], $tokenCliente, 409);
        }
    }

    // Cierre (ADR 0102) y rescisión (ADR 0052): el operador finaliza un trabajo adjudicado y una de las partes rescinde otro.
    if ($terrenoId !== null) {
        $adjudicarNueva = function (string $uuidSolicitud, string $uuidOferta, string $uuidContra) use ($cuerpoSolicitud, $tokenCliente, $tokenProveedor): ?int {
            [, $nueva] = llamar('POST', '/api/solicitudes', [...$cuerpoSolicitud, 'uuid_cliente' => $uuidSolicitud, 'hectareas_solicitadas' => '60.0000'], $tokenCliente);
            $id = $nueva['solicitud']['id'] ?? null;
            if ($id === null) {
                return null;
            }
            llamar('POST', "/api/solicitudes/{$id}/publicar", null, $tokenCliente);
            [, $oferta] = llamar('POST', "/api/solicitudes/{$id}/ofertas", ['uuid_cliente' => $uuidOferta, 'tipo' => 'contraoferta', 'precio_ha' => '118.0000'], $tokenProveedor);
            $ofertaId = $oferta['oferta']['id'] ?? null;
            if ($ofertaId === null) {
                return null;
            }
            [, $contra] = llamar('POST', "/api/ofertas/{$ofertaId}/contraofertar", ['precio_ha' => '121.0000', 'uuid_cliente' => $uuidContra], $tokenCliente);
            $vigenteId = $contra['oferta']['id'] ?? null;
            if ($vigenteId === null) {
                return null;
            }
            [$estado] = llamar('POST', "/api/ofertas/{$vigenteId}/aceptar", null, $tokenProveedor);

            return $estado === 200 ? (int) $id : null;
        };

        $paraFinalizar = $adjudicarNueva('5b0f6a52-0c1e-4b6c-9d57-7f9d3a1c2e11', '9c1d7e40-5a2b-4f3c-8e61-0d4b7a2c9e51', '9c1d7e40-5a2b-4f3c-8e61-0d4b7a2c9e52');
        if ($paraFinalizar !== null) {
            registrar('solicitudes-finalizar-ajena', 'finalizarSolicitud', 'Una solicitud que no existe o de la que la cuenta no es parte responde 404, sin distinguir el motivo.', 'POST', '/api/solicitudes/999999/finalizar', null, $tokenProveedor, 404);
            registrar('solicitudes-finalizar', 'finalizarSolicitud', 'El operador marca «Trabajo terminado» en un trabajo adjudicado: monto final = hectáreas solicitadas por precio acordado, y se abre el plazo de calificación.', 'POST', "/api/solicitudes/{$paraFinalizar}/finalizar", null, $tokenProveedor, 200);
            registrar('solicitudes-finalizar-estado', 'finalizarSolicitud', 'Finalizar una solicitud que ya no está adjudicada ni en ejecución responde 409 con su código.', 'POST', "/api/solicitudes/{$paraFinalizar}/finalizar", null, $tokenProveedor, 409);
            registrar('solicitudes-finalizada', 'verSolicitud', 'Finalizada por el operador, como la ve el cliente: precio final = hectáreas solicitadas por precio acordado; el pago se acuerda fuera de la app.', 'GET', "/api/solicitudes/{$paraFinalizar}", null, $tokenCliente, 200);
        }

        $paraRescindir = $adjudicarNueva('5b0f6a52-0c1e-4b6c-9d57-7f9d3a1c2e12', '9c1d7e40-5a2b-4f3c-8e61-0d4b7a2c9e53', '9c1d7e40-5a2b-4f3c-8e61-0d4b7a2c9e54');
        if ($paraRescindir !== null) {
            registrar('solicitudes-cancelar-adjudicada', 'cancelarSolicitud', 'Adjudicada, el cliente ya no cancela: responde 409 con `usar_rescindir` y se usa «Rescindir trabajo».', 'POST', "/api/solicitudes/{$paraRescindir}/cancelar", ['motivo' => 'Quiero cancelar sin penalización.'], $tokenCliente, 409);
            registrar('solicitudes-cancelar-proveedor-adjudicada', 'cancelarComoProveedor', 'Adjudicada, el proveedor ya no devuelve la solicitud: responde 409 con `usar_rescindir`.', 'POST', "/api/solicitudes/{$paraRescindir}/cancelar-proveedor", ['motivo' => 'El dron quedó en mantenimiento.'], $tokenProveedor, 409);
            registrar('solicitudes-rescindir-motivo-corto', 'rescindirSolicitud', 'Validación: el motivo debe tener entre 10 y 500 caracteres.', 'POST', "/api/solicitudes/{$paraRescindir}/rescindir", ['motivo' => 'No puedo'], $tokenProveedor, 422);
            registrar('solicitudes-rescindir', 'rescindirSolicitud', 'El proveedor adjudicado rescinde: la solicitud queda cancelada con los campos de rescisión y él recibe la penalización (1 estrella en su promedio).', 'POST', "/api/solicitudes/{$paraRescindir}/rescindir", ['motivo' => 'El dron quedó en reparación y no llegamos a la fecha acordada.'], $tokenProveedor, 200);
            registrar('solicitudes-rescindir-estado', 'rescindirSolicitud', 'Rescindir otra vez, ya cancelada, responde 409 y no suma otra penalización.', 'POST', "/api/solicitudes/{$paraRescindir}/rescindir", ['motivo' => 'El dron quedó en reparación y no llegamos a la fecha acordada.'], $tokenCliente, 409);
            registrar('ofertas-reputacion-rescision', 'verReputacion', 'La reputación del proveedor tras rescindir: `rescisiones` en 1 y la calificación ya incluye la penalización.', 'GET', '/api/reputacion', null, $tokenProveedor, 200);
            registrar('calificaciones-servicio-rescindido', 'verCalificacionesDelServicio', 'Un servicio rescindido se califica durante el mismo plazo, contado desde la rescisión.', 'GET', "/api/solicitudes/{$paraRescindir}/calificaciones", null, $tokenCliente, 200);
            registrar('proveedores-mi-servicios', 'listarMisServicios', 'El proveedor ve sus servicios: los activos primero (con el contacto del cliente, porque ya están adjudicados), luego los finalizados y los rescindidos.', 'GET', '/api/proveedores/mi/servicios', null, $tokenProveedor, 200);
            registrar('proveedores-mi-servicio', 'verMiServicio', 'El proveedor lee un servicio suyo por el id de la solicitud (acá, el rescindido): el mismo objeto de la lista, con el contacto del cliente.', 'GET', "/api/proveedores/mi/servicios/{$paraRescindir}", null, $tokenProveedor, 200);
            registrar('proveedores-mi-servicio-inexistente', 'verMiServicio', 'Una solicitud que no es un servicio del proveedor (no existe o es de otro) responde 404, sin distinguir el motivo.', 'GET', '/api/proveedores/mi/servicios/999999', null, $tokenProveedor, 404);
        }
    }

    // Una segunda solicitud para mostrar la cancelación del cliente.
    if ($terrenoId !== null) {
        [, $otra] = llamar('POST', '/api/solicitudes', [...$cuerpoSolicitud, 'uuid_cliente' => '5b0f6a52-0c1e-4b6c-9d57-7f9d3a1c2e02', 'hectareas_solicitadas' => '40.0000'], $tokenCliente);
        $otraId = $otra['solicitud']['id'] ?? null;
        if ($otraId !== null) {
            llamar('POST', "/api/solicitudes/{$otraId}/publicar", null, $tokenCliente);
            registrar('solicitudes-cancelar', 'cancelarSolicitud', 'El cliente cancela una solicitud abierta con motivo; sin penalidad.', 'POST', "/api/solicitudes/{$otraId}/cancelar", ['motivo' => 'Se adelantó la lluvia y se pospone la aplicación.'], $tokenCliente, 200);
        }
    }

    // El proveedor no alcanza lo del cliente.
    registrar('terrenos-rol-equivocado', 'listarTerrenos', 'Un rol de proveedor no alcanza los terrenos del cliente.', 'GET', '/api/terrenos', null, $tokenProveedor, 403);

    // ---------------------------------------------------------------- cierre
    llamar('DELETE', '/api/auth/token', null, $tokenOperador);
    registrar('seguridad-cerrar-sesion', 'cerrarSesionCampo', 'Cierra la sesión: el token deja de valer.', 'DELETE', '/api/auth/token', null, $tokenCliente, 204);
    registrar('seguridad-token-revocado', 'verSesionCampo', 'Con el token ya revocado, la sesión responde 401.', 'GET', '/api/auth/sesion', null, $tokenCliente, 401);
} catch (Throwable $excepcion) {
    $fallos[] = get_class($excepcion).': '.$excepcion->getMessage().' @ '.$excepcion->getFile().':'.$excepcion->getLine();
}

echo "Fixtures guardados: {$guardados}\n";
foreach ($fallos as $fallo) {
    echo "AVISO: {$fallo}\n";
}

exit($fallos === [] ? 0 : 1);
