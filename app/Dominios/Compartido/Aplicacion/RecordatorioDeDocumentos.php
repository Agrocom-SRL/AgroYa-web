<?php

namespace App\Dominios\Compartido\Aplicacion;

use App\Dominios\Compartido\Contratos\Eventos\AvisoDeSujeto;
use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * El recordatorio de documentos de una cuenta que la oficina aprobó sin todos los suyos (ADR 0066). Regla común de cliente y operador:
 * cada módulo elige a quién le toca (aprobada por la oficina y con algo por subir) y pasa acá su ficha ya bloqueada. Acá se decide cuándo
 * toca el siguiente aviso (cada `cuentas.recordatorio_documentos.cada_dias` días, con tope `maximo`) y se emite, con una clave que lleva el
 * número del aviso: correr el comando dos veces el mismo día no repite nada.
 */
final class RecordatorioDeDocumentos
{
    public function haySiguiente(Model $ficha, CarbonInterface $ahora): bool
    {
        $enviados = (int) $ficha->getAttribute('recordatorios_documentos');

        if ($enviados >= $this->maximo()) {
            return false;
        }

        $ultimo = $ficha->getAttribute('recordatorio_documentos_en');

        return $ultimo === null || Carbon::parse($ultimo)->addDays($this->cadaDias())->lte($ahora);
    }

    /**
     * Emite el siguiente aviso y deja anotado cuántos van y cuándo fue el último.
     *
     * @param  list<string>  $sinSubir  valores de `TipoDocumento` que la persona todavía tiene que subir.
     */
    public function enviar(Model $ficha, string $sujetoTipo, int $usuarioId, array $sinSubir, CarbonInterface $ahora): void
    {
        $numero = (int) $ficha->getAttribute('recordatorios_documentos') + 1;

        $ficha->forceFill(['recordatorios_documentos' => $numero, 'recordatorio_documentos_en' => $ahora])->save();

        $nombres = array_map(static fn (string $tipo): string => mb_strtolower(Texto::de("proveedores.documentos.tipo.{$tipo}")), $sinSubir);

        event(new AvisoDeSujeto(
            'documentos_pendientes',
            "documentos_pendientes:{$sujetoTipo}-{$ficha->getKey()}:{$numero}",
            ['faltantes' => implode(', ', $nombres)],
            $sujetoTipo,
            (int) $ficha->getKey(),
            [$usuarioId],
        ));
    }

    private function cadaDias(): int
    {
        return max(1, (int) config('cuentas.recordatorio_documentos.cada_dias', 3));
    }

    private function maximo(): int
    {
        return max(0, (int) config('cuentas.recordatorio_documentos.maximo', 5));
    }
}
