<?php

namespace App\Services;

use Illuminate\Http\Request;

class MathCaptchaService
{
    private const WIDTH = 176;
    private const HEIGHT = 46;

    /**
     * Bitmap font 5x7 untuk angka, +, =, dan ? agar tidak bergantung pada ext-gd.
     */
    private const GLYPHS = [
        '0' => [0b01110, 0b10001, 0b10011, 0b10101, 0b11001, 0b10001, 0b01110],
        '1' => [0b00100, 0b01100, 0b00100, 0b00100, 0b00100, 0b00100, 0b01110],
        '2' => [0b01110, 0b10001, 0b00001, 0b00110, 0b01000, 0b10000, 0b11111],
        '3' => [0b11110, 0b00001, 0b00001, 0b01110, 0b00001, 0b00001, 0b11110],
        '4' => [0b00010, 0b00110, 0b01010, 0b10010, 0b11111, 0b00010, 0b00010],
        '5' => [0b11111, 0b10000, 0b11110, 0b00001, 0b00001, 0b10001, 0b01110],
        '6' => [0b01110, 0b10000, 0b11110, 0b10001, 0b10001, 0b10001, 0b01110],
        '7' => [0b11111, 0b00001, 0b00010, 0b00100, 0b01000, 0b01000, 0b01000],
        '8' => [0b01110, 0b10001, 0b10001, 0b01110, 0b10001, 0b10001, 0b01110],
        '9' => [0b01110, 0b10001, 0b10001, 0b01111, 0b00001, 0b00001, 0b01110],
        '+' => [0b00000, 0b00100, 0b00100, 0b11111, 0b00100, 0b00100, 0b00000],
        '=' => [0b00000, 0b00000, 0b11111, 0b00000, 0b11111, 0b00000, 0b00000],
        '?' => [0b01110, 0b10001, 0b00001, 0b00110, 0b00100, 0b00000, 0b00100],
        ' ' => [0b00000, 0b00000, 0b00000, 0b00000, 0b00000, 0b00000, 0b00000],
    ];

    /**
     * Buat pasangan penjumlahan acak (1..10 + 1..10) dan simpan di session server.
     *
     * @return array{a: int, b: int, expression: string, answer: int}
     */
    public function generateQuestion(Request $request): array
    {
        $a = random_int(1, 10);
        $b = random_int(1, 10);
        $expression = "{$a} + {$b} = ?";

        $request->session()->put('login_captcha_a', $a);
        $request->session()->put('login_captcha_b', $b);
        $request->session()->put('login_captcha_answer', $a + $b);

        return [
            'a'          => $a,
            'b'          => $b,
            'expression' => $expression,
            'answer'     => $a + $b,
        ];
    }

    /**
     * Ambil soal aktif di session (atau generate baru jika belum ada / diminta refresh).
     */
    public function getOrRefreshExpression(Request $request, bool $forceRefresh = false): string
    {
        if (
            $forceRefresh ||
            !$request->session()->has('login_captcha_a') ||
            !$request->session()->has('login_captcha_b') ||
            !$request->session()->has('login_captcha_answer')
        ) {
            return $this->generateQuestion($request)['expression'];
        }

        $a = (int) $request->session()->get('login_captcha_a');
        $b = (int) $request->session()->get('login_captcha_b');

        return "{$a} + {$b} = ?";
    }

    /**
     * Validasi jawaban pengguna terhadap session CAPTCHA.
     */
    public function verify(Request $request, int $userAnswer): bool
    {
        if (!$request->session()->has('login_captcha_answer')) {
            return false;
        }

        return $userAnswer === (int) $request->session()->get('login_captcha_answer');
    }

    /**
     * Hapus data CAPTCHA dari session setelah autentikasi sukses.
     */
    public function clear(Request $request): void
    {
        $request->session()->forget([
            'login_captcha_a',
            'login_captcha_b',
            'login_captcha_answer',
        ]);
    }

    /**
     * Render ekspresi penjumlahan menjadi binary gambar PNG murni dengan noise & garis pengganggu.
     */
    public function renderPng(string $expression): string
    {
        $width = self::WIDTH;
        $height = self::HEIGHT;
        $pixels = [];

        // 1. Latar belakang gradien lembut + tekstur halus
        for ($y = 0; $y < $height; $y++) {
            $wave = (int) round(sin($y * 0.25) * 3);
            for ($x = 0; $x < $width; $x++) {
                $r = 240 + ($x % 7 === 0 ? 3 : 0) + $wave;
                $g = 250 + ($y % 5 === 0 ? 2 : 0);
                $b = 244 + (($x + $y) % 6 === 0 ? 3 : 0);
                $pixels[$y][$x] = [
                    max(0, min(255, $r)),
                    max(0, min(255, $g)),
                    max(0, min(255, $b)),
                ];
            }
        }

        // 2. Garis pengganggu acak di latar belakang
        $linePalette = [
            [187, 247, 208],
            [167, 243, 208],
            [203, 213, 225],
            [134, 239, 172],
        ];
        for ($i = 0; $i < 5; $i++) {
            $x1 = random_int(0, 30);
            $y1 = random_int(2, $height - 3);
            $x2 = random_int($width - 30, $width - 1);
            $y2 = random_int(2, $height - 3);
            $color = $linePalette[$i % count($linePalette)];
            $this->drawLine($pixels, $width, $height, $x1, $y1, $x2, $y2, $color);
        }

        // 3. Bintik noise acak lembut
        for ($n = 0; $n < 95; $n++) {
            $nx = random_int(0, $width - 1);
            $ny = random_int(0, $height - 1);
            $pixels[$ny][$nx] = random_int(0, 1) === 1 ? [148, 163, 184] : [110, 231, 183];
        }

        // 4. Gambar karakter soal penjumlahan dengan skala 3x, jitter Y & kemiringan acak
        $chars = str_split($expression);
        $scale = 3;
        $totalWidth = 0;
        foreach ($chars as $idx => $ch) {
            $totalWidth += ($ch === ' ') ? 6 : (5 * $scale);
            if ($idx < count($chars) - 1) {
                $totalWidth += ($ch === ' ' || ($chars[$idx + 1] ?? '') === ' ') ? 1 : 3;
            }
        }

        $cursorX = (int) max(8, floor(($width - $totalWidth) / 2));
        $baseY = (int) floor(($height - 7 * $scale) / 2);
        $inkPalette = [
            [14, 89, 53],   // Hijau Kementan
            [17, 83, 51],   // Hijau tua
            [30, 41, 59],   // Slate gelap
            [21, 128, 61],  // Emerald
        ];

        foreach ($chars as $idx => $ch) {
            $glyph = self::GLYPHS[$ch] ?? self::GLYPHS[' '];
            if ($ch === ' ') {
                $cursorX += 7;
                continue;
            }

            $jitterY = random_int(-3, 3);
            $slant = random_int(-15, 15) / 100.0;
            $ink = $inkPalette[random_int(0, count($inkPalette) - 1)];

            for ($row = 0; $row < 7; $row++) {
                $bits = $glyph[$row];
                $slantOffset = (int) round((3 - $row) * $slant * $scale);
                for ($col = 0; $col < 5; $col++) {
                    if (($bits & (1 << (4 - $col))) !== 0) {
                        for ($sy = 0; $sy < $scale; $sy++) {
                            for ($sx = 0; $sx < $scale; $sx++) {
                                $px = $cursorX + ($col * $scale) + $sx + $slantOffset;
                                $py = $baseY + $jitterY + ($row * $scale) + $sy;
                                if ($px >= 0 && $px < $width && $py >= 0 && $py < $height) {
                                    $pixels[$py][$px] = $ink;
                                }
                            }
                        }
                    }
                }
            }

            $nextChar = $chars[$idx + 1] ?? '';
            $cursorX += (5 * $scale) + ($nextChar === ' ' ? 1 : 3);
        }

        // 5. Tambahkan 2 garis tipis melintang halus di atas huruf agar OCR sederhana terkecoh
        for ($i = 0; $i < 2; $i++) {
            $this->drawLine(
                $pixels,
                $width,
                $height,
                random_int(4, 28),
                random_int(6, $height - 7),
                random_int($width - 28, $width - 5),
                random_int(6, $height - 7),
                [148, 163, 184]
            );
        }

        return $this->encodeRgbPng($pixels, $width, $height);
    }

    private function drawLine(array &$pixels, int $width, int $height, int $x1, int $y1, int $x2, int $y2, array $rgb): void
    {
        $steps = max(abs($x2 - $x1), abs($y2 - $y1), 1);
        for ($i = 0; $i <= $steps; $i++) {
            $x = (int) round($x1 + (($x2 - $x1) * $i / $steps));
            $y = (int) round($y1 + (($y2 - $y1) * $i / $steps));
            if ($x >= 0 && $x < $width && $y >= 0 && $y < $height) {
                $pixels[$y][$x] = $rgb;
            }
        }
    }

    /**
     * Encode matriks RGB menjadi format biner PNG standar (filter 0 + zlib DEFLATE).
     */
    private function encodeRgbPng(array $pixels, int $width, int $height): string
    {
        $rawScanlines = '';
        for ($y = 0; $y < $height; $y++) {
            $rawScanlines .= "\x00"; // Filter None
            for ($x = 0; $x < $width; $x++) {
                [$r, $g, $b] = $pixels[$y][$x];
                $rawScanlines .= chr($r) . chr($g) . chr($b);
            }
        }

        $ihdr = pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0); // 8-bit Truecolor RGB
        $idat = gzcompress($rawScanlines, 6);

        return "\x89PNG\r\n\x1a\n"
            . $this->pngChunk('IHDR', $ihdr)
            . $this->pngChunk('IDAT', $idat)
            . $this->pngChunk('IEND', '');
    }

    private function pngChunk(string $type, string $data): string
    {
        $crc = crc32($type . $data);
        return pack('N', strlen($data)) . $type . $data . pack('N', $crc);
    }
}
