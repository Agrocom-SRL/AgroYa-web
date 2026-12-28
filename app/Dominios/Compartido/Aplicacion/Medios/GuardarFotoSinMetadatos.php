<?php

namespace App\Dominios\Compartido\Aplicacion\Medios;

use Illuminate\Http\UploadedFile;

/**
 * Guarda una foto que ven otras personas (dron, terreno, chat, avance, soporte y perfil) sin EXIF, GPS ni otros
 * metadatos: la única ubicación que guarda el servidor es la de las propiedades (ADR 0107). Los documentos de identidad
 * no pasan por aquí: conservan su original (ADR 0070).
 */
final class GuardarFotoSinMetadatos
{
    public function __construct(
        private readonly GeneradorDeDerivados $imagenes,
        private readonly AlmacenDeMedios $almacen,
    ) {}

    /**
     * @param  string|null  $nombre  nombre sin extensión, como en {@see AlmacenDeMedios::guardar()}
     * @return FotoGuardada|null `null` si este servidor no puede leer la foto para limpiarla: no se guardó nada y quien
     *                           llama la rechaza.
     */
    public function ejecutar(UploadedFile $archivo, string $carpeta, ?string $nombre = null, bool $derivados = true): ?FotoGuardada
    {
        $limpia = $this->imagenes->sinMetadatos($archivo);

        if ($limpia === null) {
            return null;
        }

        try {
            return new FotoGuardada(
                $this->almacen->guardar($limpia, $carpeta, $nombre, derivados: $derivados),
                (string) hash_file('sha256', $limpia->getPathname()),
                (int) $limpia->getSize(),
                (string) $limpia->getMimeType(),
            );
        } finally {
            @unlink($limpia->getPathname());
        }
    }
}
