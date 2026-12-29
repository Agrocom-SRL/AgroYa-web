<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Contratos\VetosDeCuentas;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecPersona;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecVeto;
use App\Dominios\Seguridad\Dominio\NumeroDeTelefono;
use App\Dominios\Seguridad\Dominio\TipoDocumento;
use Illuminate\Support\Facades\DB;

final class VetarCuentas implements VetosDeCuentas
{
    private const ANIOS = 5;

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
                'vetada_en' => now(), 'vence_en' => now()->addYears(self::ANIOS),
            ]);
            $persona = $usuario->persona_id === null ? null : SecPersona::query()->find($usuario->persona_id);
            $tipo = $persona?->documento_tipo;

            foreach ($this->huellas($usuario->telefono, $usuario->email, $tipo?->value, $persona?->documento_numero) as $clase => $huella) {
                DB::table('sec_veto_identificadores')->insert(['veto_id' => $veto->id, 'clase' => $clase, 'huella' => $huella]);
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
            DB::table('sec_usuarios')->where('id', $usuarioId)->where('username', 'not like', 'eliminada-%')->update(['state' => true, 'updated_at' => now()]);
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
        $huellas = array_values($this->huellas($telefono, $correo, $documentoTipo, $documentoNumero));

        return $huellas !== [] && DB::table('sec_veto_identificadores')
            ->join('sec_vetos', 'sec_vetos.id', '=', 'sec_veto_identificadores.veto_id')
            ->whereNull('sec_vetos.retirado_en')
            ->where('sec_vetos.vence_en', '>', now())
            ->whereIn('sec_veto_identificadores.huella', $huellas)
            ->exists();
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
     * Celulares y documentos tienen pocos valores posibles: un hash simple se revierte, por eso HMAC con la clave.
     *
     * @return array<string, string> por clase de identificador.
     */
    private function huellas(?string $telefono, ?string $correo, ?string $documentoTipo, ?string $documentoNumero): array
    {
        $numero = TipoDocumento::normalizarNumero((string) $documentoNumero);
        $valores = array_filter([
            'telefono' => $telefono === null ? '' : (NumeroDeTelefono::normalizar($telefono) ?? ''),
            'correo' => mb_strtolower(trim((string) $correo)),
            'documento' => $numero === '' ? '' : $documentoTipo.':'.$numero,
        ]);
        $huellas = [];

        foreach ($valores as $clase => $valor) {
            $huellas[$clase] = hash_hmac('sha256', $clase.'|'.$valor, (string) config('app.key'));
        }

        return $huellas;
    }
}
