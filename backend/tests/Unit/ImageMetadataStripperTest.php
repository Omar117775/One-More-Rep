<?php

namespace Tests\Unit;

use App\Support\Media\ImageMetadataStripper;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Tests\Support\ImageFixtures;

class ImageMetadataStripperTest extends TestCase
{
    public function test_jpeg_drops_exif_xmp_iptc_and_comments_but_keeps_image_data(): void
    {
        $clean = ImageFixtures::jpeg();
        $dirty = ImageFixtures::jpeg([
            ImageFixtures::jpegSegment(0xE1, ImageFixtures::exifPayload()),
            ImageFixtures::jpegSegment(0xE1, "http://ns.adobe.com/xap/1.0/\0<x:xmpmeta>secret</x:xmpmeta>"),
            ImageFixtures::jpegSegment(0xED, "Photoshop 3.0\0IPTC-SECRET"),
            ImageFixtures::jpegSegment(0xFE, 'camera comment'),
        ]);
        $this->assertStringContainsString(ImageFixtures::GPS_SENTINEL, $dirty);

        [$out, $ext] = ImageMetadataStripper::strip($dirty);

        $this->assertSame('jpg', $ext);
        $this->assertSame($clean, $out);
        foreach ([ImageFixtures::GPS_SENTINEL, 'xmpmeta', 'IPTC-SECRET', 'camera comment'] as $needle) {
            $this->assertStringNotContainsString($needle, $out);
        }
        $this->assertNotFalse(getimagesizefromstring($out));
    }

    public function test_jpeg_keeps_icc_profile_segment(): void
    {
        $icc = ImageFixtures::jpegSegment(0xE2, "ICC_PROFILE\0\x01\x01profile-bytes");

        [$out] = ImageMetadataStripper::strip(ImageFixtures::jpeg([$icc]));

        $this->assertStringContainsString('profile-bytes', $out);
    }

    public function test_png_drops_metadata_chunks_and_keeps_valid_crcs_and_pixels(): void
    {
        $clean = ImageFixtures::png();
        $dirty = ImageFixtures::png([
            ['eXIf', ImageFixtures::exifPayload()],
            ['tEXt', "Comment\0hello"],
            ['zTXt', "Title\0\0".gzcompress('zipped')],
            ['iTXt', "XML:com.adobe.xmp\0\0\0\0\0<x/>"],
            ['tIME', "\x07\xE9\x01\x01\0\0\0"],
            ['prVt', 'private-keep'],
        ]);

        [$out, $ext] = ImageMetadataStripper::strip($dirty);

        $this->assertSame('png', $ext);
        foreach (['eXIf', 'tEXt', 'zTXt', 'iTXt', 'tIME', ImageFixtures::GPS_SENTINEL] as $needle) {
            $this->assertStringNotContainsString($needle, $out);
        }
        $this->assertStringContainsString('prVt', $out);
        // Only the private chunk differs from the clean image; every chunk CRC is still valid.
        $this->assertSame(strlen($clean) + strlen(ImageFixtures::pngChunk('prVt', 'private-keep')), strlen($out));
        $this->assertSame(1, $this->idatCount($out));
        $this->assertSame($this->idat($clean), $this->idat($out));
        [$again] = ImageMetadataStripper::strip($out); // re-parse proves CRCs are valid
        $this->assertSame($out, $again);
        $this->assertSame([1, 1], array_slice(getimagesizefromstring($out), 0, 2));
    }

    public function test_webp_drops_exif_and_xmp_fixes_size_and_clears_flags(): void
    {
        $clean = ImageFixtures::webp();
        $dirty = ImageFixtures::webp([
            ['EXIF', ImageFixtures::exifPayload()],
            ['XMP ', '<x:xmpmeta>secret</x:xmpmeta>!'],
        ]);
        $this->assertSame(0x0C, ord($dirty[20]) & 0x0C);

        [$out, $ext] = ImageMetadataStripper::strip($dirty);

        $this->assertSame('webp', $ext);
        $this->assertSame($clean, $out);
        $this->assertSame(0, ord($out[20]) & 0x0C);
        $this->assertSame(strlen($out) - 8, unpack('V', substr($out, 4, 4))[1]);
        $this->assertStringNotContainsString(ImageFixtures::GPS_SENTINEL, $out);
        $this->assertStringContainsString('VP8L', $out);
    }

    public function test_jpeg_drops_everything_after_the_primary_eoi(): void
    {
        $clean = ImageFixtures::jpeg();
        $trailer = "\xFF\xD8".ImageFixtures::jpegSegment(0xE1, ImageFixtures::exifPayload())."\xFF\xD9 TRAILING-SECRET";

        [$out] = ImageMetadataStripper::strip($clean.$trailer);

        $this->assertSame($clean, $out);
        $this->assertStringNotContainsString(ImageFixtures::GPS_SENTINEL, $out);
        $this->assertStringNotContainsString('TRAILING-SECRET', $out);
    }

    public function test_jpeg_eoi_search_skips_stuffed_bytes_and_restart_markers(): void
    {
        // Entropy data containing FF00 (stuffing) and FFD0 (RST0) must not end the scan early.
        $clean = ImageFixtures::jpeg();
        $sos = strpos($clean, "\xFF\xDA");
        $headerLength = unpack('n', substr($clean, $sos + 2, 2))[1];
        $entropyStart = $sos + 2 + $headerLength;
        $entropy = "\x12\xFF\x00\x34\xFF\xD0\x56\xFF\x00\xFF\xD1\x78";
        $image = substr($clean, 0, $entropyStart).$entropy."\xFF\xD9";

        [$out] = ImageMetadataStripper::strip($image."\xFF\xD8".ImageFixtures::exifPayload()."\xFF\xD9");

        $this->assertSame($image, $out);
    }

    public function test_jpeg_drops_mpf_app2_but_keeps_icc(): void
    {
        $mpf = ImageFixtures::jpegSegment(0xE2, "MPF\0\x49\x49\x2A\x00 embedded-picture-index");
        $icc = ImageFixtures::jpegSegment(0xE2, "ICC_PROFILE\0\x01\x01profile-bytes");

        [$out] = ImageMetadataStripper::strip(ImageFixtures::jpeg([$mpf, $icc]));

        $this->assertStringNotContainsString('embedded-picture-index', $out);
        $this->assertStringContainsString('profile-bytes', $out);
        $this->assertSame(ImageFixtures::jpeg([$icc]), $out);
    }

    public function test_jpeg_without_eoi_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ImageMetadataStripper::strip(substr(ImageFixtures::jpeg(), 0, -2));
    }

    public function test_malformed_or_unsupported_input_is_rejected(): void
    {
        $png = ImageFixtures::png();
        $webp = ImageFixtures::webp();
        $cases = [
            'text' => 'not an image',
            'svg' => '<svg xmlns="http://www.w3.org/2000/svg"></svg>',
            'truncated jpeg' => substr(ImageFixtures::jpeg(), 0, 30),
            'jpeg without SOS' => "\xFF\xD8\xFF\xE0".pack('n', 4)."\0\0",
            'png bad crc' => substr($png, 0, 29).'X'.substr($png, 30),
            'png truncated' => substr($png, 0, -5),
            'png trailing junk' => $png.'junk',
            'webp bad size' => substr($webp, 0, 4).pack('V', 5).substr($webp, 8),
            'webp truncated' => substr($webp, 0, -3),
        ];

        foreach ($cases as $label => $bytes) {
            try {
                ImageMetadataStripper::strip($bytes);
                $this->fail("Expected rejection for: {$label}");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    private function idat(string $png): string
    {
        preg_match('/IDAT(.*?)IEND/s', $png, $m);

        return substr($m[1], 0, -4);
    }

    private function idatCount(string $png): int
    {
        return substr_count($png, 'IDAT');
    }
}
