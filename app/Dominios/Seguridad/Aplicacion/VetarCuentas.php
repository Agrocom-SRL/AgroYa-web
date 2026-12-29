<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Contratos\RegistroNoDisponible;
use App\Dominios\Seguridad\Contratos\VetosDeCuentas;
use App\Dominios\Seguridad\Dominio\NumeroDeTelefono;
use App\Dominios\Seguridad\Dominio\TipoDocumento;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecPersona;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecVeto;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

final class VetarCuentas implements VetosDeCuentas
{
    private const ANIOS = 5;

    private const INTENTOS = 3;

    /** Extensiones departamentales del carnet: no distinguen personas. El complemento (1A) sí. */
    private const EXTENSIONES = 'SCZ|SC|LPZ|LP|CBBA|CBB|CB|ORU|OR|PTS|PSI|PT|TJA|TJ|CHQ|CH|BEN|BE|PND|PAN|PD';

    public function __construct(private readonly RevocarTokensDeCuenta $revocar) {}

    public function vetar(int $usuarioId, string $motivo, int $actorUsuarioId): void
    {
        DB::transaction(function () use ($usuarioId, $motivo, $actorUsuarioId): void {
            $usuario = SecUser::query()->lockForUpdate()->findOrFail($usuarioId);

            if ($this->abierto($usuarioId) !== null) {
                return;
            }

            $veto = SecVeto::query()->create([
                'usuario_id' => $usuarioId, 'motivo' => $motivo, 'vetada_por' => $actorUsuarioId,
                'vetada_en' => now(), 'vence_en' => now()->addYears(self::ANIOS), 'estaba_activa' => (bool) $usuario->state,
            ]);
            $persona = $usuario->persona_id === null ? null : SecPersona::query()->find($usuario->persona_id);
            $tipo = $persona?->documento_tipo;

            foreach ($this->huellas($usuario->telefono, $usuario->email, $tipo?->value, $persona?->documento_numero, $this->claves()[0]) as $clase => $huella) {
                DB::table('sec_veto_identificadores')->insert(['veto_id' => $veto->id, 'clase' => $clase, 'version' => (string) config('vetos.version'), 'huella' => $huella]);
            }

            DB::table('sec_usuarios')->where('id', $usuarioId)->update(['state' => false, 'updated_at' => now()]);
            $this->revocar->ejecutar($usuario);
            DB::table('ntf_dispositivos')->where('usuario_id', $usuarioId)->delete();
        });
    }

    public function quitar(int $usuarioId, string $motivo, int $actorUsuarioId): void
    {
        DB::transaction(function () use ($usuarioId, $motivo, $actorUsuarioId): void {
            $veto = $this->abierto($usuarioId);

            if ($veto === null) {
                return;
            }

            $veto->fill(['retirado_en' => now(), 'retirado_por' => $actorUsuarioId, 'motivo_retiro' => $motivo])->save();
            DB::table('sec_veto_identificadores')->where('veto_id', $veto->id)->delete();
            // A una cuenta ya eliminada solo se le liberan las huellas: su ficha no vuelve.
            if (! DB::table('sec_eliminaciones')->where('usuario_id', $usuarioId)->where('estado', 'ejecutada')->exists()) {
                DB::table('sec_usuarios')->where('id', $usuarioId)->update(['state' => $veto->estaba_activa, 'updated_at' => now()]);
            }
        });
    }

    public function renovar(int $usuarioId, string $motivo, int $actorUsuarioId): void
    {
        $this->abierto($usuarioId)?->fill([
            'motivo' => $motivo, 'vetada_por' => $actorUsuarioId, 'vence_en' => now()->addYears(self::ANIOS),
        ])->save();
    }

    public function vigente(int $usuarioId): ?array
    {
        $veto = $this->abierto($usuarioId);

        return $veto === null ? null : ['motivo' => (string) $veto->motivo, 'vetada_en' => $veto->vetada_en, 'vence_en' => $veto->vence_en];
    }

    public function estaVetado(?string $telefono, ?string $correo, ?string $documentoTipo, ?string $documentoNumero): bool
    {
        $huellas = [];
        foreach ($this->claves() as $clave) {
            array_push($huellas, ...array_values($this->huellas($telefono, $correo, $documentoTipo, $documentoNumero, $clave)));
        }

        return $huellas !== [] && DB::table('sec_veto_identificadores')
            ->join('sec_vetos', 'sec_vetos.id', '=', 'sec_veto_identificadores.veto_id')
            ->whereNull('sec_vetos.retirado_en')
            ->where('sec_vetos.vence_en', '>', now())
            ->whereIn('sec_veto_identificadores.huella', $huellas)
            ->exists();
    }

    /**
     * El único control por el que pasa todo celular, correo o documento que se vaya a escribir. A quien no es de la oficina,
     * agotados sus propios rechazos, se le responde igual sin mirar nada: así no sirve para averiguar quién está vetado. Se
     * cuenta por quien intenta (su cuenta o su correo verificado con código), nunca por IP: nadie paga los intentos de otro.
     */
    public function exigirLibre(?string $telefono, ?string $correo, ?string $documentoTipo, ?string $documentoNumero): void
    {
        if (! request()->is('api/*') && auth('interno')->check()) {
            if ($this->estaVetado($telefono, $correo, $documentoTipo, $documentoNumero)) {
                throw RegistroNoDisponible::paraLaOficina();
            }

            return;
        }

        // Con sesión cuenta la cuenta; en el registro, el correo verificado sin alias. El celular no se verifica (ADR 0089).
        $sesion = data_get(request()->user(), 'id');
        $verificado = $this->correoParaLaHuella((string) $correo);
        $clave = match (true) {
            $sesion !== null => 'veto|cuenta|'.$sesion,
            $verificado !== '' => 'veto|correo|'.hash('sha256', $verificado),
            default => null,
        };

        if (($clave !== null && RateLimiter::tooManyAttempts($clave, self::INTENTOS)) || $this->estaVetado($telefono, $correo, $documentoTipo, $documentoNumero)) {
            throw new RegistroNoDisponible($clave === null ? [] : [$clave]);
        }
    }

    public function otraCuenta(int $usuarioId): ?int
    {
        $cuenta = SecUser::query()->find($usuarioId);

        if ($cuenta?->persona_id === null) {
            return null;
        }

        $otra = SecUser::query()->where('persona_id', $cuenta->persona_id)->where('id', '!=', $usuarioId)
            ->whereIn('tipo_cuenta', ['cliente', 'proveedor'])->where('tipo_cuenta', '!=', $cuenta->tipo_cuenta->value)->value('id');

        return $otra === null || $this->abierto((int) $otra) !== null ? null : (int) $otra;
    }

    /** @return LengthAwarePaginator<int, \stdClass> */
    public function vigentes(int $porPagina = 20, ?string $tipoCuenta = null): LengthAwarePaginator
    {
        return DB::table('sec_vetos')->whereNull('retirado_en')->where('vence_en', '>', now())
            ->when($tipoCuenta, fn ($q) => $q->whereIn('usuario_id', DB::table('sec_usuarios')->where('tipo_cuenta', $tipoCuenta)->select('id')))
            ->orderByDesc('vetada_en')->orderByDesc('id')
            ->paginate($porPagina, ['usuario_id', 'motivo', 'vetada_por', 'vetada_en', 'vence_en'])->withQueryString();
    }

    public function vigentesPorTipoDeCuenta(): array
    {
        return DB::table('sec_vetos')->join('sec_usuarios', 'sec_usuarios.id', '=', 'sec_vetos.usuario_id')
            ->whereNull('retirado_en')->where('vence_en', '>', now())->groupBy('tipo_cuenta')
            ->selectRaw('tipo_cuenta, COUNT(*) as total')->pluck('total', 'tipo_cuenta')
            ->map(static fn ($total): int => (int) $total)->all();
    }

    public function purgar(): int
    {
        $vencidos = SecVeto::query()->whereNull('retirado_en')->where('vence_en', '<=', now())->get();

        foreach ($vencidos as $veto) {
            DB::transaction(function () use ($veto): void {
                DB::table('sec_veto_identificadores')->where('veto_id', $veto->id)->delete();
                $veto->fill(['retirado_en' => now(), 'motivo_retiro' => __('seguridad.vetos.vencido')])->save();
            });
        }

        return $vencidos->count();
    }

    private function abierto(int $usuarioId): ?SecVeto
    {
        return SecVeto::query()->where('usuario_id', $usuarioId)->whereNull('retirado_en')->where('vence_en', '>', now())->first();
    }

    /**
     * Claves derivadas (HKDF) con la versión: la primera escribe las huellas; las demás solo reconocen las anteriores.
     *
     * @return list<string>
     */
    private function claves(): array
    {
        $bases = array_values(array_unique(array_filter([
            (string) config('vetos.clave'), (string) config('app.key'), ...(array) config('app.previous_keys', []),
        ])));

        return array_map(fn (string $base): string => hash_hkdf('sha256', $base, 32, 'vetos:'.config('vetos.version')), $bases);
    }

    /**
     * Celulares y documentos tienen pocos valores posibles: un hash simple se revierte, por eso HMAC con clave.
     *
     * @return array<string, string> por clase de identificador.
     */
    private function huellas(?string $telefono, ?string $correo, ?string $documentoTipo, ?string $documentoNumero, string $clave): array
    {
        $numero = $this->numeroParaLaHuella((string) $documentoNumero);
        $valores = array_filter([
            'telefono' => $telefono === null ? '' : (NumeroDeTelefono::normalizar($telefono) ?? ''),
            'correo' => $this->correoParaLaHuella((string) $correo),
            'documento' => $numero === '' ? '' : $documentoTipo.':'.$numero,
        ]);
        $huellas = [];

        foreach ($valores as $clase => $valor) {
            $huellas[$clase] = hash_hmac('sha256', $clase.'|'.$valor, $clave);
        }

        return $huellas;
    }

    private function numeroParaLaHuella(string $numero): string
    {
        $partes = preg_split('/[^A-Z0-9]+/', mb_strtoupper(TipoDocumento::normalizarNumero($numero)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $partes = array_filter($partes, fn (string $parte, int $i): bool => $i === 0 || preg_match('/^('.self::EXTENSIONES.')$/', $parte) !== 1, ARRAY_FILTER_USE_BOTH);

        return ltrim((string) preg_replace('/^(\d+)('.self::EXTENSIONES.')$/', '$1', implode('', $partes)), '0');
    }

    private function correoParaLaHuella(string $correo): string
    {
        $correo = mb_strtolower(trim($correo));
        if (! str_contains($correo, '@')) {
            return $correo;
        }
        [$usuario, $dominio] = explode('@', $correo, 2);
        $usuario = explode('+', $usuario, 2)[0];
        if (in_array($dominio, ['gmail.com', 'googlemail.com'], true)) {
            [$usuario, $dominio] = [str_replace('.', '', $usuario), 'gmail.com'];
        }

        return $usuario.'@'.$dominio;
    }
}
