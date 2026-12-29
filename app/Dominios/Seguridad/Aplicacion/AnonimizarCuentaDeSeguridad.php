<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Compartido\Aplicacion\Bitacora\RedactarBitacora;
use App\Dominios\Notificaciones\Contratos\RedaccionDeAvisos;
use App\Dominios\Seguridad\Dominio\EstadoDeEliminacion;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Anonimiza lo que Seguridad guarda de una cuenta eliminada (ADR 0047, punto 6): nombre, usuario, correo, teléfono y
 * contraseña pasan a valores sin dato personal (el teléfono y el correo quedan libres), se borra la foto y se borran, de
 * verdad, los tokens, las preferencias, los códigos y la aceptación de los documentos legales. La fila de la cuenta se conserva porque servicios, ofertas y
 * calificaciones la referencian: la otra parte ve «Cuenta eliminada». Va por consulta directa, no por el modelo, para que la
 * bitácora no registre valores personales nuevos. Es idempotente.
 *
 * La persona (`sec_personas`: documento, nombres y apellidos) se anonimiza en el mismo momento si no
 * le queda otra cuenta viva (la persona puede tener una de cliente y una de proveedor, ADR 0046): no hay registro antifraude
 * ni imágenes que la necesiten, porque la selfie y el documento se borran con la cuenta (enmienda del 2026-12-09 al ADR 0047).
 * Al final se redactan los valores personales que la bitácora copió de la cuenta, de su persona, de sus constancias y de
 * lo que la cuenta escribió; quién, cuándo, entidad y acción se conservan.
 */
final class AnonimizarCuentaDeSeguridad
{
    public function __construct(private readonly RedaccionDeAvisos $avisos, private readonly GestionarFotoDePerfil $fotos, private readonly RedactarBitacora $bitacora) {}

    public function ejecutar(int $usuarioId): void
    {
        $usuario = SecUser::query()->find($usuarioId);

        if ($usuario === null) {
            return;
        }

        if ($usuario->foto_perfil_ref !== null) {
            $this->fotos->quitar($usuarioId);
        }

        DB::table('sec_tokens_dispositivo')->where('usuario_id', $usuarioId)->delete();
        DB::table('sec_usuario_preferencias')->where('usuario_id', $usuarioId)->delete();
        // Las verificaciones del registro no tienen cuenta todavía: se reconocen por el contacto, en la app de esta cuenta.
        DB::table('sec_verificaciones_telefono')
            ->where(static function ($consulta) use ($usuario, $usuarioId): void {
                $consulta->where('usuario_id', $usuarioId)
                    ->orWhere(static fn ($c) => $c->where('app', $usuario->tipo_cuenta->value)->where(static fn ($contacto) => $contacto
                        ->when($usuario->email !== null, static fn ($q) => $q->orWhere('correo', $usuario->email))
                        ->when($usuario->telefono !== null, static fn ($q) => $q->orWhere('telefono', $usuario->telefono))
                        ->orWhereRaw('1 = 0')));
            })
            ->update(['correo' => null, 'telefono' => null]);

        $cambios = DB::table('sec_solicitudes_cambio_datos')->where('usuario_id', $usuarioId)->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        DB::table('sec_solicitudes_cambio_datos')->whereIn('id', $cambios)->update([
            'datos_anteriores' => '[]', 'datos_propuestos' => '[]', 'motivo' => __('seguridad.eliminacion.motivo_borrado'), 'motivo_rechazo' => null,
        ]);
        $this->avisos->delRecurso('solicitud_cambio_datos', $cambios);
        $this->bitacora->registros('sec_solicitudes_cambio_datos', $cambios, ['datos_anteriores', 'datos_propuestos', 'motivo', 'motivo_rechazo']);

        // El motivo lo escribe la oficina y puede nombrar a la persona; el veto y sus huellas quedan.
        $vetos = DB::table('sec_vetos')->where('usuario_id', $usuarioId)->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        DB::table('sec_vetos')->whereIn('id', $vetos)->update(['motivo' => __('seguridad.eliminacion.motivo_borrado'), 'motivo_retiro' => null]);
        $this->bitacora->registros('sec_vetos', $vetos, ['motivo', 'motivo_retiro']);

        DB::table('sec_codigos_verificacion')->where('usuario_id', $usuarioId)->delete();

        // La aceptación de los documentos legales vive lo que vive la cuenta (ADR 0108). Se lee antes de borrarla solo para
        // redactar en la bitácora las que se anotaron allí hasta el 2026-12-22.
        $aceptaciones = DB::table('sec_aceptaciones')->where('usuario_id', $usuarioId)->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        DB::table('sec_aceptaciones')->where('usuario_id', $usuarioId)->delete();

        DB::table('sec_usuarios')->where('id', $usuarioId)->update([
            'name' => __('seguridad.eliminacion.nombre_anonimo'),
            'username' => 'eliminada-'.$usuarioId,
            'email' => null,
            'telefono' => null,
            'telefono_verificado_en' => null,
            'telefono_verificado_por' => null,
            'email_verificado_en' => null,
            'mayoria_declarada_en' => null,
            // Una contraseña que nadie conoce: inutiliza el acceso aunque el estado se reactivara por error.
            'password' => bcrypt(Str::random(64)),
            'remember_token' => null,
            'state' => false,
            'updated_at' => now(),
            // Cuándo usó la app (ADR 0111); la columna puede no estar en un esquema anterior.
            ...(array_key_exists('ultima_actividad_en', $usuario->getAttributes()) ? ['ultima_actividad_en' => null] : []),
        ]);

        $personaId = $usuario->persona_id;

        if ($personaId !== null && $this->otraCuentaViva($personaId, $usuarioId)) {
            // La persona sigue con su otra cuenta. La eliminada se desliga: no cuenta como existente y puede volver a registrarse.
            DB::table('sec_usuarios')->where('id', $usuarioId)->update(['persona_id' => null, 'persona_datos_difieren' => false]);
        } elseif ($personaId !== null) {
            DB::table('sec_personas')->where('id', $personaId)->update([
                // El número queda único y sin dato: el mismo documento puede volver a registrarse como persona nueva.
                'documento_numero' => 'eliminada-'.$personaId,
                'nombres' => __('seguridad.eliminacion.nombre_anonimo'),
                'apellidos' => '',
                'updated_at' => now(),
            ]);
            $this->bitacora->registros('sec_personas', [$personaId]);
        }

        $this->bitacora->registros('sec_usuarios', [$usuarioId]);
        $this->bitacora->registros('sec_aceptaciones', $aceptaciones);
        $this->bitacora->delActor($usuarioId);
    }

    /** Otra cuenta de la misma persona que no se eliminó: mientras exista, la persona es un dato de una cuenta viva. */
    private function otraCuentaViva(int $personaId, int $usuarioId): bool
    {
        return DB::table('sec_usuarios')
            ->where('persona_id', $personaId)
            ->where('id', '!=', $usuarioId)
            ->whereNull('deleted_at')
            ->whereNotExists(static function ($consulta): void {
                $consulta->select(DB::raw(1))
                    ->from('sec_eliminaciones')
                    ->whereColumn('sec_eliminaciones.usuario_id', 'sec_usuarios.id')
                    ->where('sec_eliminaciones.estado', EstadoDeEliminacion::Ejecutada->value);
            })
            ->exists();
    }
}
