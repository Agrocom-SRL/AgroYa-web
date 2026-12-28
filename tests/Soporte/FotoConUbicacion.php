<?php

namespace Tests\Soporte;

use Illuminate\Http\UploadedFile;

/** Una foto como la de un teléfono con la ubicación encendida, armada a mano para no versionar una real. */
final class FotoConUbicacion
{
    /** Un JPG de 60 x 40 con la cámara girada (orientación 6), GPS en el EXIF y otra vez la ubicación en el XMP. */
    public static function jpg(): string
    {
        $lienzo = imagecreatetruecolor(60, 40);
        imagefilledrectangle($lienzo, 0, 0, 29, 39, (int) imagecolorallocate($lienzo, 220, 20, 20));
        imagefilledrectangle($lienzo, 30, 0, 59, 39, (int) imagecolorallocate($lienzo, 20, 20, 220));
        ob_start();
        imagejpeg($lienzo, null, 90);
        $jpg = (string) ob_get_clean();
        $xmp = "http://ns.adobe.com/xap/1.0/\0<x:xmpmeta xmlns:x=\"adobe:ns:meta/\"><exif:GPSLatitude>17,47.2S</exif:GPSLatitude></x:xmpmeta>";

        return substr($jpg, 0, 2).self::segmento("Exif\0\0".self::tiff()).self::segmento($xmp).substr($jpg, 2);
    }

    /** El bloque EXIF: cabecera (8), directorio principal con la orientación y el puntero al GPS (30), directorio GPS (54) y sus racionales. */
    public static function tiff(bool $conGps = true): string
    {
        $entrada = fn (int $etiqueta, int $tipo, int $cuenta, string $valor): string => pack('vvV', $etiqueta, $tipo, $cuenta).str_pad($valor, 4, "\0");
        $grados = pack('V6', 17, 1, 47, 1, 1234, 100);

        return 'II'.pack('vV', 42, 8)
            .pack('v', 2).$entrada(0x0112, 3, 1, pack('v', 6)).$entrada($conGps ? 0x8825 : 0x8769, 4, 1, pack('V', 38)).pack('V', 0)
            .pack('v', 4).$entrada(1, 2, 2, 'S').$entrada(2, 5, 3, pack('V', 92)).$entrada(3, 2, 2, 'W').$entrada(4, 5, 3, pack('V', 116)).pack('V', 0)
            .$grados.$grados;
    }

    public static function subida(string $nombre = 'foto.jpg'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nombre, self::jpg());
    }

    private static function segmento(string $datos): string
    {
        return "\xFF\xE1".pack('n', strlen($datos) + 2).$datos;
    }
}
