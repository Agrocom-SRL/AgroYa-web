<?php

namespace App\Console\Commands;

use App\Dominios\Seguridad\Aplicacion\CrearAdministradorPlataforma;
use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Dominio\Excepciones\AdministradorYaExiste;
use App\Dominios\Seguridad\Dominio\Excepciones\CatalogoDeRolesIncompleto;
use App\Dominios\Seguridad\Dominio\Excepciones\UsuarioDuplicado;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * `php artisan agroya:crear-admin`: alta de la PRIMERA cuenta de panel con el
 * rol `administrador` en una instalación donde `DatabaseSeeder` no siembra
 * `Database\Seeders\AdminPlataformaSeeder` (ese seeder es solo
 * `local`/`staging`, nunca producción — ver su docblock). Reutiliza
 * {@see CrearAdministradorPlataforma}: la regla de negocio (un solo
 * administrador salvo `--otro`, el catálogo de roles, los duplicados) vive
 * una sola vez ahí, no en este comando.
 *
 * La contraseña NUNCA se acepta por opción ni argumento — quedaría en el
 * historial de la shell, en los logs del proceso y en el listado de
 * procesos del sistema operativo mientras corre. Siempre se pide de forma
 * interactiva y oculta (`secret()`), dos veces para confirmar. La bitácora
 * de la plataforma ya excluye la columna `password` del antes/después
 * (`BitacoraObserver::COLUMNAS_SENSIBLES`); este comando tampoco la imprime
 * ni la registra en ningún otro lado.
 *
 * Si ya existe una cuenta de administrador activa, el comando se niega
 * (código de salida distinto de cero) salvo `--otro` explícito: no es una
 * puerta trasera para crear administradores sin pasar por el panel.
 */
class CrearAdminCommand extends Command
{
    protected $signature = 'agroya:crear-admin
        {--usuario= : Usuario (username) de la cuenta, único en el panel}
        {--nombre= : Nombre completo de la persona}
        {--correo= : Correo de respaldo de la cuenta (opcional)}
        {--telefono= : Teléfono de la cuenta (opcional)}
        {--otro : Permite crear otro administrador aunque ya exista uno activo}';

    protected $description = 'Crea la cuenta de panel con el rol administrador (arranque de una instalación nueva en producción)';

    public function handle(CrearAdministradorPlataforma $crearAdministrador): int
    {
        $permitirOtro = (bool) $this->option('otro');

        if (! $permitirOtro && $crearAdministrador->hayAdministradorActivo()) {
            $this->error(AdministradorYaExiste::activo()->getMessage());

            return self::FAILURE;
        }

        if (! $this->input->isInteractive()) {
            $this->error(__('ui.consola.crear_admin.requiere_interactivo'));

            return self::FAILURE;
        }

        $datos = $this->pedirDatos();

        if ($datos === null) {
            return self::FAILURE;
        }

        $password = $this->pedirContrasena();

        if ($password === null) {
            return self::FAILURE;
        }

        try {
            $usuario = $crearAdministrador->ejecutar(
                username: $datos['username'],
                name: $datos['name'],
                password: $password,
                email: $datos['email'],
                telefono: $datos['telefono'],
                permitirOtro: $permitirOtro,
            );
        } catch (AdministradorYaExiste|CatalogoDeRolesIncompleto|UsuarioDuplicado $excepcion) {
            $this->error($excepcion->getMessage());

            return self::FAILURE;
        }

        $this->info(__('ui.consola.crear_admin.creado', ['usuario' => $usuario->username, 'id' => $usuario->id]));

        return self::SUCCESS;
    }

    /**
     * Usuario, nombre, correo y teléfono: de las opciones si vinieron, o
     * preguntados en el momento. Valida con las mismas reglas que el alta
     * desde el panel (`CrearUsuarioRequest`) — esto es la segunda línea de
     * defensa; `CrearAdministradorPlataforma` revalida los duplicados contra
     * la base al guardar.
     *
     * @return array{username: string, name: string, email: ?string, telefono: ?string}|null `null` si algún dato no es válido.
     */
    private function pedirDatos(): ?array
    {
        $username = trim((string) ($this->option('usuario') ?? ''));
        if ($username === '') {
            $username = trim((string) $this->ask(__('ui.consola.crear_admin.pregunta_usuario')));
        }

        $name = trim((string) ($this->option('nombre') ?? ''));
        if ($name === '') {
            $name = trim((string) $this->ask(__('ui.consola.crear_admin.pregunta_nombre')));
        }

        $email = $this->cadenaONull($this->option('correo'));
        $telefono = $this->cadenaONull($this->option('telefono'));

        $validador = Validator::make(
            ['username' => $username, 'name' => $name, 'email' => $email, 'telefono' => $telefono],
            [
                'username' => ['required', 'string', 'max:60'],
                'name' => ['required', 'string', 'max:150'],
                'email' => ['nullable', 'string', 'email', 'max:150', ReglasDeContacto::correoUnico(TipoCuenta::Panel)],
                'telefono' => ['nullable', 'string', 'max:20', ReglasDeContacto::reglaTelefono()],
            ],
        );

        if ($validador->fails()) {
            foreach ($validador->errors()->messages() as $campo => $errores) {
                $this->error(__('ui.consola.crear_admin.dato_invalido', ['campo' => $campo, 'error' => $errores[0]]));
            }

            return null;
        }

        return ['username' => $username, 'name' => $name, 'email' => $email, 'telefono' => $telefono];
    }

    /**
     * La contraseña, pedida dos veces y ocultas (`secret()`), nunca por
     * opción. Política del panel (`min:8`, igual que `CrearUsuarioRequest`,
     * `ActualizarUsuarioRequest` y `RestablecerContrasenaController`).
     *
     * @return string|null `null` si no pasa la política o las dos no coinciden.
     */
    private function pedirContrasena(): ?string
    {
        $password = (string) $this->secret(__('ui.consola.crear_admin.pregunta_password'));

        $validador = Validator::make(['password' => $password], ['password' => ['required', 'string', 'min:8']]);

        if ($validador->fails()) {
            $this->error(__('ui.consola.crear_admin.dato_invalido', [
                'campo' => 'password',
                'error' => (string) $validador->errors()->first('password'),
            ]));

            return null;
        }

        $confirmacion = (string) $this->secret(__('ui.consola.crear_admin.pregunta_password_confirmar'));

        if (! hash_equals($password, $confirmacion)) {
            $this->error(__('ui.consola.crear_admin.password_no_coincide'));

            return null;
        }

        return $password;
    }

    private function cadenaONull(mixed $valor): ?string
    {
        $valor = trim((string) ($valor ?? ''));

        return $valor === '' ? null : $valor;
    }
}
