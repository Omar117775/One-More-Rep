<?php

namespace App\Support\Media;

use InvalidArgumentException;

/**
 * Pure-PHP metadata stripper (no GD/Imagick). Rewrites JPEG, PNG and WebP bytes without
 * EXIF/XMP/IPTC/comment/time metadata while leaving the image payload byte-identical.
 * Anything that does not parse strictly is rejected with InvalidArgumentException.
 */
class ImageMetadataStripper
{
    /** @return array{0: string, 1: string} stripped bytes and the canonical extension (jpg|png|webp) */
    public static function strip(string $bytes): array
    {
        if (str_starts_with($bytes, "\xFF\xD8")) {
            return [self::jpeg($bytes), 'jpg'];
        }
        if (str_starts_with($bytes, "\x89PNG\r\n\x1A\n")) {
            return [self::png($bytes), 'png'];
        }
        if (strlen($bytes) >= 12 && str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP') {
            return [self::webp($bytes), 'webp'];
        }

        throw new InvalidArgumentException('Unsupported image format.');
    }

    private static function jpeg(string $bytes): string
    {
        $length = strlen($bytes);
        $out = "\xFF\xD8";
        $pos = 2;
        // Segments dropped: APP1 (Exif/XMP), APP13 (IPTC), COM. APP0/APP2 (ICC)/APP14 and others are kept.
        $drop = [0xE1, 0xED, 0xFE];

        while ($pos < $length) {
            if ($bytes[$pos] !== "\xFF") {
                throw new InvalidArgumentException('Malformed JPEG.');
            }
            while ($pos < $length && $bytes[$pos] === "\xFF") {
                $pos++; // fill bytes
            }
            if ($pos >= $length) {
                break;
            }
            $marker = ord($bytes[$pos]);
            $pos++;

            if ($marker === 0xD9) { // EOI
                return $out."\xFF\xD9";
            }
            if ($marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD8)) { // standalone
                $out .= "\xFF".chr($marker);

                continue;
            }
            if ($marker === 0x00 || $pos + 2 > $length) {
                throw new InvalidArgumentException('Malformed JPEG.');
            }

            $segmentLength = unpack('n', substr($bytes, $pos, 2))[1];
            if ($segmentLength < 2 || $pos + $segmentLength > $length) {
                throw new InvalidArgumentException('Malformed JPEG.');
            }

            if ($marker === 0xDA) { // SOS: header, then entropy-coded data up to the next real marker
                $out .= "\xFF\xDA".substr($bytes, $pos, $segmentLength);
                $pos += $segmentLength;
                $scanStart = $pos;

                // Entropy-coded data holds FF00 (stuffed byte) and RSTn (FFD0-FFD7); any other marker ends the scan.
                // Everything after the primary image's EOI (appended EXIF/GPS, thumbnails, trailers) is dropped:
                // the main loop copies following segments (progressive scans) and returns at EOI.
                while (true) {
                    $ff = strpos($bytes, "\xFF", $pos);

                    if ($ff === false || $ff + 1 >= $length) {
                        throw new InvalidArgumentException('Malformed JPEG.');
                    }

                    $next = ord($bytes[$ff + 1]);

                    if ($next === 0x00 || ($next >= 0xD0 && $next <= 0xD7)) {
                        $pos = $ff + 2;

                        continue;
                    }

                    if ($next === 0xFF) { // fill byte
                        $pos = $ff + 1;

                        continue;
                    }

                    break;
                }

                $out .= substr($bytes, $scanStart, $ff - $scanStart);
                $pos = $ff;

                continue;
            }

            // MPF (multi-picture) APP2 segments point at further embedded images: dropped.
            $isMpf = $marker === 0xE2 && substr($bytes, $pos + 2, 4) === "MPF\0";

            if (! $isMpf && ! in_array($marker, $drop, true)) {
                $out .= "\xFF".chr($marker).substr($bytes, $pos, $segmentLength);
            }
            $pos += $segmentLength;
        }

        throw new InvalidArgumentException('Malformed JPEG.');
    }

    private static function png(string $bytes): string
    {
        $length = strlen($bytes);
        $out = substr($bytes, 0, 8);
        $pos = 8;
        $drop = ['eXIf', 'tEXt', 'zTXt', 'iTXt', 'tIME'];
        $first = true;
        $sawEnd = false;

        while ($pos < $length) {
            if ($sawEnd || $pos + 12 > $length) {
                throw new InvalidArgumentException('Malformed PNG.');
            }
            $size = unpack('N', substr($bytes, $pos, 4))[1];
            $type = substr($bytes, $pos + 4, 4);
            if ($pos + 12 + $size > $length) {
                throw new InvalidArgumentException('Malformed PNG.');
            }
            $chunk = substr($bytes, $pos, 12 + $size);
            $crc = unpack('N', substr($chunk, 8 + $size, 4))[1];
            if ($crc !== crc32(substr($chunk, 4, 4 + $size))) {
                throw new InvalidArgumentException('Malformed PNG.');
            }
            if ($first && $type !== 'IHDR') {
                throw new InvalidArgumentException('Malformed PNG.');
            }
            $first = false;
            $sawEnd = $type === 'IEND';

            if (! in_array($type, $drop, true)) {
                $out .= $chunk; // untouched, so its CRC stays valid
            }
            $pos += 12 + $size;
        }

        if (! $sawEnd) {
            throw new InvalidArgumentException('Malformed PNG.');
        }

        return $out;
    }

    private static function webp(string $bytes): string
    {
        $length = strlen($bytes);
        $declared = unpack('V', substr($bytes, 4, 4))[1];
        if ($declared + 8 !== $length) {
            throw new InvalidArgumentException('Malformed WebP.');
        }

        $body = '';
        $pos = 12;
        $first = true;
        while ($pos < $length) {
            if ($pos + 8 > $length) {
                throw new InvalidArgumentException('Malformed WebP.');
            }
            $fourcc = substr($bytes, $pos, 4);
            $size = unpack('V', substr($bytes, $pos + 4, 4))[1];
            $padded = $size + ($size % 2);
            if ($pos + 8 + $padded > $length) {
                throw new InvalidArgumentException('Malformed WebP.');
            }
            $data = substr($bytes, $pos + 8, $size);
            $pad = substr($bytes, $pos + 8 + $size, $padded - $size);

            if (! in_array($fourcc, ['EXIF', 'XMP '], true)) {
                if ($fourcc === 'VP8X') {
                    if ($size < 10) {
                        throw new InvalidArgumentException('Malformed WebP.');
                    }
                    $data[0] = chr(ord($data[0]) & ~0x0C); // clear EXIF (0x08) and XMP (0x04) flags
                }
                $body .= $fourcc.pack('V', $size).$data.$pad;
            }
            $first = false;
            $pos += 8 + $padded;
        }

        if ($first) {
            throw new InvalidArgumentException('Malformed WebP.');
        }

        return 'RIFF'.pack('V', 4 + strlen($body)).'WEBP'.$body;
    }
}
