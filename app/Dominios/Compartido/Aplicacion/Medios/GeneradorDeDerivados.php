<?php

namespace App\Dominios\Compartido\Aplicacion\Medios;

use App\Dominios\Compartido\Dominio\VarianteDeMedio;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Imagick;
use Throwable;

/**
 * Genera la miniatura y el tamaño medio de una imagen guardada, junto al original (que no se toca).
 *
 * Usa la extensión GD que ya trae PHP (sin dependencia nueva). Escribe WebP si GD lo soporta y JPEG si no. Respeta
 * la orientación EXIF de las fotos de celular, y no agranda: una imagen más chica que el lado pedido se recomprime
 * a su tamaño. SVG no se transforma. Una imagen que no se puede leer o que pasa del límite de megapíxeles se
 * omite sin error (queda el original, que siempre sirve).
 *
 * HEIC, HEIF, AVIF, GIF y la primera página de un PDF (ADR 0070) los resuelve Imagick, igual que una foto de más
 * megapíxeles que el límite de GD: el derivado siempre es WebP o JPEG sin metadatos (se limpia el EXIF, incluida la
 * ubicación) y el original se conserva intacto, solo para quien tiene permiso. Sin Imagick (o sin el formato en
 * su ImageMagick) esos archivos se guardan igual, no se genera derivado, se deja un aviso en el log y la
 * respuesta del archivo marca `tiene_vista_previa: false`: nunca un 500.
 */
final class GeneradorDeDerivados
{
    /** Calidad JPEG o WebP de una foto reescrita sin metadatos: sin pérdida visible. */
    private const int CALIDAD_SIN_METADATOS = 92;

    /** Formatos que lee GD (los de siempre). */
    private const array FORMATOS_GD = ['jpg', 'jpeg', 'png', 'webp'];

    /** Formatos que solo lee Imagick. */
    private const array FORMATOS_IMAGICK = ['heic', 'heif', 'avif', 'gif', 'pdf'];

    public function __construct(private readonly AlmacenDeMedios $almacen) {}

    /** Si PHP tiene Imagick cargado. */
    public static function imagickDisponible(): bool
    {
        return extension_loaded('imagick') && class_exists(Imagick::class);
    }

    /** Si este servidor puede generar derivados de un archivo con esa extensión. */
    public static function puedeTransformar(string $extension): bool
    {
        $extension = strtolower($extension);

        return in_array($extension, self::FORMATOS_GD, true) || (in_array($extension, self::FORMATOS_IMAGICK, true) && self::imagickLee($extension));
    }

    /** Si Imagick está y su ImageMagick trae el decodificador de ese formato. */
    private static function imagickLee(string $extension): bool
    {
        if (! self::imagickDisponible()) {
            return false;
        }

        try {
            return Imagick::queryFormats(strtoupper($extension)) !== [];
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Si una foto guardada con esa ruta tiene algo que pintar en una app o en el navegador: JPG, PNG, WebP y GIF se
     * abren solos; HEIC, HEIF y AVIF solo si este servidor genera su derivado (Imagick con libheif). Si no, el
     * original se guarda igual y la respuesta trae `url_miniatura` y `url_media` en `null`.
     */
    public static function conVistaPrevia(?string $ruta): bool
    {
        $extension = strtolower(pathinfo((string) $ruta, PATHINFO_EXTENSION));

        return in_array($extension, [...self::FORMATOS_GD, 'gif'], true) || self::puedeTransformar($extension);
    }

    /** @return list<string> */
    public static function extensionesTransformables(): array
    {
        return [...self::FORMATOS_GD, ...self::FORMATOS_IMAGICK];
    }

    /**
     * @return list<string> las rutas de los derivados escritos (vacía si no hay nada que hacer).
     */
    public function generar(string $ruta, ?string $disco = null, bool $forzar = false): array
    {
        $ruta = AlmacenDeMedios::normalizar($ruta);

        if ($ruta === null || AlmacenDeMedios::esRutaDeDerivado($ruta) || ! $this->esTransformable($ruta) || ! $this->almacen->existe($ruta, $disco)) {
            return [];
        }

        $origen = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));

        $pendientes = array_values(array_filter(
            VarianteDeMedio::derivadas(),
            fn (VarianteDeMedio $variante): bool => $forzar || $this->almacen->derivado($ruta, $variante, $disco) === null,
        ));

        if ($pendientes === []) {
            return [];
        }

        try {
            $contenido = (string) $this->almacen->disco($disco)->get($ruta);
            $imagen = in_array($origen, self::FORMATOS_IMAGICK, true) ? null : $this->abrir($contenido, $ruta);
        } catch (Throwable $falla) {
            report($falla);

            return [];
        }

        if ($imagen === null) {
            // GD no pudo (pasa del límite de megapíxeles o no lo decodifica): Imagick lo intenta si está.
            return $this->conImagick($ruta, $contenido, $origen, $pendientes, $disco);
        }

        $extension = function_exists('imagewebp') ? 'webp' : 'jpg';
        $escritos = [];

        foreach ($pendientes as $variante) {
            $config = (array) config('medios.derivados.'.$variante->value, []);
            $destino = AlmacenDeMedios::rutaDeDerivado($ruta, $variante, $extension);

            $reducida = $this->reducir($imagen, max(1, (int) ($config['lado'] ?? 320)));
            $bytes = $this->codificar($reducida, $extension, max(1, min(100, (int) ($config['calidad'] ?? 75))));

            if ($bytes !== '' && $this->almacen->disco($disco)->put($destino, $bytes)) {
                $escritos[] = $destino;
            }
        }

        return $escritos;
    }

    /**
     * La foto subida, reescrita a su tamaño desde sus píxeles: sin EXIF, GPS, XMP ni comentarios, y con la orientación
     * ya aplicada. JPG, PNG y WebP conservan su formato; el resto (HEIC, HEIF, AVIF, GIF) sale en JPG con su primer
     * cuadro. `null` si este servidor no la puede leer: quien llama la rechaza, nunca guarda la original.
     *
     * Devuelve un archivo temporal que borra quien llama.
     */
    public function sinMetadatos(UploadedFile $archivo): ?UploadedFile
    {
        $limpia = $this->contenidoSinMetadatos((string) $archivo->get(), $archivo->extension());

        if ($limpia === null) {
            return null;
        }

        [$bytes, $destino] = $limpia;

        $temporal = (string) tempnam(sys_get_temp_dir(), 'agroya-foto-');

        if (file_put_contents($temporal, $bytes) !== strlen($bytes)) {
            @unlink($temporal);

            return null;
        }

        return new UploadedFile($temporal, 'foto.'.$destino, test: true);
    }

    /**
     * Lo mismo sobre el contenido de una foto ya leída. Solo imágenes: un PDF, un SVG o cualquier otro formato que
     * ImageMagick supiera abrir devuelve `null`.
     *
     * @return array{0: string, 1: string}|null los bytes y su extensión
     */
    public function contenidoSinMetadatos(string $contenido, string $extension): ?array
    {
        $origen = strtolower($extension);

        if ($origen === 'pdf' || ! in_array($origen, self::extensionesTransformables(), true)) {
            return null;
        }

        $destino = match ($origen) {
            'png', 'webp' => $origen,
            default => 'jpg',
        };
        $bytes = $this->reescribirConImagick($contenido, $origen, $destino) ?? $this->reescribirConGd($contenido, $origen, $destino);

        return $bytes === null || $bytes === '' ? null : [$bytes, $destino];
    }

    /** Conserva el perfil de color, que no lleva datos de la persona. `null` si Imagick no está o no la puede leer. */
    private function reescribirConImagick(string $contenido, string $origen, string $destino): ?string
    {
        if (! self::imagickLee($origen)) {
            return null;
        }

        try {
            $imagen = $this->leerPrimera($contenido, $origen);

            if ($destino === 'jpg') {
                $imagen->setImageBackgroundColor('white');
                $imagen->setImageAlphaChannel(Imagick::ALPHACHANNEL_REMOVE);
            }

            $imagen->autoOrient();
            $color = $imagen->getImageProfiles('icc');
            $imagen->stripImage();

            if (isset($color['icc'])) {
                $imagen->profileImage('icc', $color['icc']);
            }

            // Con transparencia, PNG de 32 bits: ImageMagick la reduciría a un color clave, que GD (el de las miniaturas) pierde.
            $imagen->setImageFormat($destino === 'png' && $imagen->getImageAlphaChannel() ? 'png32' : $destino);

            if ($destino !== 'png') {
                // Una foto que la app ya comprimió no se infla: nunca por encima de la calidad con que llegó.
                $calidad = $imagen->getImageCompressionQuality();
                $imagen->setImageCompressionQuality($calidad > 0 ? min($calidad, self::CALIDAD_SIN_METADATOS) : self::CALIDAD_SIN_METADATOS);
            }

            $bytes = $imagen->getImageBlob();
            $imagen->clear();

            return $bytes;
        } catch (Throwable $falla) {
            Log::warning('medios.sin_metadatos_fallido', ['formato' => $origen, 'error' => $falla::class]);

            return null;
        }
    }

    private function reescribirConGd(string $contenido, string $origen, string $destino): ?string
    {
        if (! in_array($origen, [...self::FORMATOS_GD, 'gif'], true) || ($destino === 'webp' && ! function_exists('imagewebp'))) {
            return null;
        }

        $imagen = $this->abrir($contenido, 'foto.'.$origen);

        return $imagen === null ? null : $this->codificar($imagen, $destino, self::CALIDAD_SIN_METADATOS);
    }

    private function esTransformable(string $ruta): bool
    {
        return in_array(strtolower(pathinfo($ruta, PATHINFO_EXTENSION)), self::extensionesTransformables(), true);
    }

    /**
     * Derivados por Imagick (HEIC, HEIF, AVIF, GIF, PDF y fotos muy grandes). Solo la primera página o cuadro; sin
     * metadatos (EXIF, GPS, perfiles); orientación aplicada; fondo blanco donde hay transparencia.
     *
     * @param  list<VarianteDeMedio>  $pendientes
     * @return list<string>
     */
    private function conImagick(string $ruta, string $contenido, string $origen, array $pendientes, ?string $disco): array
    {
        if (! self::imagickLee($origen)) {
            Log::warning('medios.sin_imagick', ['formato' => $origen, 'motivo' => self::imagickDisponible() ? 'formato_no_soportado' : 'extension_ausente']);

            return [];
        }

        $extension = Imagick::queryFormats('WEBP') !== [] ? 'webp' : 'jpg';
        $escritos = [];

        try {
            $base = $this->leerPrimera($contenido, $origen);
            $base->setImageBackgroundColor('white');
            $base->setImageAlphaChannel(Imagick::ALPHACHANNEL_REMOVE);
            $base->transformImageColorspace(Imagick::COLORSPACE_SRGB);
            $base->autoOrient();

            foreach ($pendientes as $variante) {
                $config = (array) config('medios.derivados.'.$variante->value, []);
                $lado = max(1, (int) ($config['lado'] ?? 320));

                $copia = clone $base;
                $copia->stripImage();

                if (max($copia->getImageWidth(), $copia->getImageHeight()) > $lado) {
                    $copia->thumbnailImage($lado, $lado, true);
                }

                $copia->setImageFormat($extension);
                $copia->setImageCompressionQuality(max(1, min(100, (int) ($config['calidad'] ?? 75))));
                $bytes = $copia->getImagesBlob();
                $copia->clear();

                $destino = AlmacenDeMedios::rutaDeDerivado($ruta, $variante, $extension);

                if ($bytes !== '' && $this->almacen->disco($disco)->put($destino, $bytes)) {
                    $escritos[] = $destino;
                }
            }

            $base->clear();
        } catch (Throwable $falla) {
            // Archivo dañado, cifrado o fuera de la política de ImageMagick: queda el original, que siempre sirve.
            Log::warning('medios.derivado_fallido', ['formato' => $origen, 'error' => $falla::class]);
        }

        return $escritos;
    }

    /** Una sola imagen: la primera página de un PDF (sin rasterizar las demás) o el primer cuadro de un GIF o una ráfaga. */
    private function leerPrimera(string $contenido, string $origen): Imagick
    {
        $lectura = new Imagick;

        if ($origen === 'pdf') {
            // Con la ruta `[0]` Ghostscript rasteriza solo la primera página; con un blob las rasterizaría todas.
            $lectura->setResolution(150, 150);
            $temporal = (string) tempnam(sys_get_temp_dir(), 'agroya-pdf-');

            try {
                file_put_contents($temporal, $contenido);
                $lectura->readImage('pdf:'.$temporal.'[0]');
            } finally {
                @unlink($temporal);
            }
        } else {
            $lectura->readImageBlob($contenido, 'archivo.'.$origen);
        }

        $lectura->setIteratorIndex(0);
        $primera = $lectura->getImage();
        $lectura->clear();

        return $primera;
    }

    private function abrir(string $contenido, string $ruta): ?GdImage
    {
        $medidas = @getimagesizefromstring($contenido);

        if ($medidas === false) {
            return null;
        }

        $maximo = (int) config('medios.derivados.megapixeles_maximos', 40) * 1_000_000;

        if ($maximo < $medidas[0] * $medidas[1]) {
            return null;
        }

        $imagen = @imagecreatefromstring($contenido);

        if ($imagen === false) {
            return null;
        }

        // Un PNG o GIF de paleta no se puede escribir como WebP: se pasa a color verdadero.
        if (! imageistruecolor($imagen)) {
            imagepalettetotruecolor($imagen);
        }

        return $medidas[2] === IMAGETYPE_JPEG ? $this->corregirOrientacion($imagen, $contenido) : $imagen;
    }

    private function corregirOrientacion(GdImage $imagen, string $contenido): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $imagen;
        }

        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($contenido));
        $orientacion = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        $angulo = match ($orientacion) {
            3 => 180,
            6 => 270,
            8 => 90,
            default => 0,
        };

        return $angulo === 0 ? $imagen : (imagerotate($imagen, $angulo, 0) ?: $imagen);
    }

    private function reducir(GdImage $imagen, int $lado): GdImage
    {
        $ancho = imagesx($imagen);
        $alto = imagesy($imagen);
        $mayor = max($ancho, $alto);

        if ($mayor <= $lado) {
            return $imagen;
        }

        $factor = $lado / $mayor;
        $anchoNuevo = max(1, (int) round($ancho * $factor));
        $altoNuevo = max(1, (int) round($alto * $factor));

        $reducida = imagecreatetruecolor($anchoNuevo, $altoNuevo);
        imagealphablending($reducida, false);
        imagesavealpha($reducida, true);
        imagecopyresampled($reducida, $imagen, 0, 0, 0, 0, $anchoNuevo, $altoNuevo, $ancho, $alto);

        return $reducida;
    }

    private function codificar(GdImage $imagen, string $extension, int $calidad): string
    {
        ob_start();

        if ($extension === 'png') {
            imagesavealpha($imagen, true);
            imagepng($imagen);
        } elseif ($extension === 'webp') {
            imagewebp($imagen, null, $calidad);
        } else {
            // JPEG no tiene transparencia: se compone sobre blanco.
            $fondo = imagecreatetruecolor(imagesx($imagen), imagesy($imagen));
            imagefill($fondo, 0, 0, (int) imagecolorallocate($fondo, 255, 255, 255));
            imagecopy($fondo, $imagen, 0, 0, 0, 0, imagesx($imagen), imagesy($imagen));
            imagejpeg($fondo, null, $calidad);
        }

        return (string) ob_get_clean();
    }
}
