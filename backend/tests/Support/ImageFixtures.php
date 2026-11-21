<?php

namespace Tests\Support;

/** Builds tiny structurally valid images in code (no binary fixture files, no GD). */
final class ImageFixtures
{
    public const GPS_SENTINEL = 'GPS-SENTINEL-51.5074N-0.1278W';

    /** Exif APP1 payload that embeds a GPS sentinel string. */
    public static function exifPayload(): string
    {
        return "Exif\0\0MM\0\x2A\0\0\0\x08\0\x01\x88\x25\0\x04\0\0\0\x01\0\0\0\x1A\0\0\0\0".self::GPS_SENTINEL;
    }

    /**
     * @param  list<string>  $extraSegments  complete segments (marker + length + data) placed after APP0
     */
    public static function jpeg(array $extraSegments = []): string
    {
        $app0 = "\xFF\xE0".pack('n', 16)."JFIF\0\x01\x01\0\0\x01\0\x01\0\0";
        $dqt = "\xFF\xDB".pack('n', 67)."\0".str_repeat("\x01", 64);
        $sof = "\xFF\xC0".pack('n', 11)."\x08\0\x01\0\x01\x01\x01\x11\0";
        $sos = "\xFF\xDA".pack('n', 8)."\x01\x01\0\0\x3F\0";

        return "\xFF\xD8".$app0.implode('', $extraSegments).$dqt.$sof.$sos."\x2B\x7F\x55\xFF\xD9";
    }

    public static function jpegSegment(int $marker, string $payload): string
    {
        return "\xFF".chr($marker).pack('n', strlen($payload) + 2).$payload;
    }

    /** @param  list<array{0: string, 1: string}>  $extraChunks  [type, data] placed before IDAT */
    public static function png(array $extraChunks = [], int $width = 1, int $height = 1): string
    {
        $out = "\x89PNG\r\n\x1A\n".self::pngChunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0));
        foreach ($extraChunks as [$type, $data]) {
            $out .= self::pngChunk($type, $data);
        }

        return $out.self::pngChunk('IDAT', gzcompress("\0\xFF\x80\x40")).self::pngChunk('IEND', '');
    }

    public static function pngChunk(string $type, string $data): string
    {
        return pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
    }

    /** @param  list<array{0: string, 1: string}>  $extraChunks  [fourcc, data] */
    public static function webp(array $extraChunks = [], bool $flagMetadata = true): string
    {
        $flags = $flagMetadata && $extraChunks !== [] ? 0x0C : 0x00;
        $chunks = self::riffChunk('VP8X', chr($flags)."\0\0\0\0\0\0\0\0\0");
        foreach ($extraChunks as [$fourcc, $data]) {
            $chunks .= self::riffChunk($fourcc, $data);
        }
        $chunks .= self::riffChunk('VP8L', base64_decode('LwAAABAHEBERiIj+Bw=='));

        return 'RIFF'.pack('V', 4 + strlen($chunks)).'WEBP'.$chunks;
    }

    public static function riffChunk(string $fourcc, string $data): string
    {
        return $fourcc.pack('V', strlen($data)).$data.(strlen($data) % 2 === 1 ? "\0" : '');
    }
}
