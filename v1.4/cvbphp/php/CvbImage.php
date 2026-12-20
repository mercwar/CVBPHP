<?php
declare(strict_types=1);

class CvbImage
{
    public static function resolveProjectPng(string $cvbphpDir, string $preferredPath = ''): string
    {
        $v14Dir     = dirname($cvbphpDir);
        $candidates = array_filter([
            $preferredPath,
            $v14Dir . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'cvbpng.png',
            $v14Dir . DIRECTORY_SEPARATOR . 'programs' . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'cvbpng.png',
            $cvbphpDir . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'cvbpng.png',
            $cvbphpDir . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'cvbpng.png',
        ]);

        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return '';
    }

    /**
     * Stages $sourcePng into $targetPng, builds a true uncompressed 32-bit BGRA DIB .ico at $targetIco,
     * and loads it via user32.dll LoadImageA so Windows renders it in both the Tray and Title Bar.
     */
    public static function createHIconFromPng(
        CvbWin32Bridge $bridge,
        string $sourcePath,
        string $targetPng = '',
        string $targetIco = ''
    ): int {
        $resolved = self::resolveProjectPng(dirname(__DIR__), $sourcePath);
        if ($resolved === '') {
            return 0;
        }

        if ($targetPng !== '') {
            self::ensureDir(dirname($targetPng));
            if (strtolower($resolved) !== strtolower($targetPng)) {
                @copy($resolved, $targetPng);
            }
        }

        if ($targetIco === '') {
            $targetIco = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'cvbphp.ico';
        }
        self::ensureDir(dirname($targetIco));

        // 1. Try GDI+ -> GdipCreateHICONFromBitmap + CopyIcon so it survives GdiplusShutdown
        $hIcon = self::loadHIconViaGdiPlus($bridge, $resolved, 32, 32);
        if ($hIcon !== 0) {
            return $hIcon;
        }

        // 2. Build an uncompressed 32-bit BGRA DIB .ico (works on all Windows versions via LoadImageA)
        if (self::writeUncompressed32BitIco($resolved, $targetIco, 32) && is_file($targetIco)) {
            $hIcon = $bridge->callWin32('user32.dll', 'LoadImageA', [
                0,
                $targetIco,
                1, // IMAGE_ICON
                32,
                32,
                0x00000010, // LR_LOADFROMFILE
            ]);
            if ($hIcon !== 0) {
                return $hIcon;
            }
        }

        return 0;
    }

    public static function loadHIconViaGdiPlus(CvbWin32Bridge $bridge, string $imagePath, int $width = 32, int $height = 32): int
    {
        if (!is_file($imagePath)) {
            return 0;
        }

        $tokenPtr  = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', [8]);
        $inputPtr  = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', [24]);
        $outputPtr = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', [16]);
        $bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', [$tokenPtr, 8]);
        $bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', [$inputPtr, 24]);
        $bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', [$outputPtr, 16]);
        $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', [$inputPtr, 0, 1]);

        $status = $bridge->callWin32('gdiplus.dll', 'GdiplusStartup', [$tokenPtr, $inputPtr, $outputPtr]);
        if ($status !== 0) {
            $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', [$outputPtr]);
            $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', [$inputPtr]);
            $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', [$tokenPtr]);
            return 0;
        }

        $wideBytes = mb_convert_encoding($imagePath . "\0", 'UTF-16LE', 'UTF-8');
        $wideLen   = strlen($wideBytes);
        $wStrPtr   = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', [$wideLen + 4]);
        $bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', [$wStrPtr, $wideLen + 4]);

        for ($i = 0; $i < $wideLen; $i += 4) {
            $b0   = ord($wideBytes[$i]);
            $b1   = ($i + 1 < $wideLen) ? ord($wideBytes[$i + 1]) : 0;
            $b2   = ($i + 2 < $wideLen) ? ord($wideBytes[$i + 2]) : 0;
            $b3   = ($i + 3 < $wideLen) ? ord($wideBytes[$i + 3]) : 0;
            $word = $b0 | ($b1 << 8) | ($b2 << 16) | ($b3 << 24);
            $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', [$wStrPtr, $i, $word]);
        }

        $gpBitmapOutPtr = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', [8]);
        $gpThumbOutPtr  = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', [8]);
        $hIconOutPtr    = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', [8]);
        $bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', [$gpBitmapOutPtr, 8]);
        $bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', [$gpThumbOutPtr, 8]);
        $bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', [$hIconOutPtr, 8]);

        $hIcon    = 0;
        $bmpStat  = $bridge->callWin32('gdiplus.dll', 'GdipCreateBitmapFromFile', [$wStrPtr, $gpBitmapOutPtr]);
        $gpBitmap = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI64', [$gpBitmapOutPtr, 0]);

        if ($bmpStat === 0 && $gpBitmap !== 0) {
            $targetBmp = $gpBitmap;
            $thumbStat = $bridge->callWin32('gdiplus.dll', 'GdipGetImageThumbnail', [$gpBitmap, $width, $height, $gpThumbOutPtr, 0, 0]);
            $gpThumb   = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI64', [$gpThumbOutPtr, 0]);
            if ($thumbStat === 0 && $gpThumb !== 0) {
                $targetBmp = $gpThumb;
            }

            $icoStat = $bridge->callWin32('gdiplus.dll', 'GdipCreateHICONFromBitmap', [$targetBmp, $hIconOutPtr]);
            if ($icoStat === 0) {
                $rawIcon = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI64', [$hIconOutPtr, 0]);
                if ($rawIcon !== 0) {
                    $hIcon = $bridge->callWin32('user32.dll', 'CopyIcon', [$rawIcon]);
                    $bridge->callWin32('user32.dll', 'DestroyIcon', [$rawIcon]);
                }
            }

            if ($gpThumb !== 0) {
                $bridge->callWin32('gdiplus.dll', 'GdipDisposeImage', [$gpThumb]);
            }
            $bridge->callWin32('gdiplus.dll', 'GdipDisposeImage', [$gpBitmap]);
        }

        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', [$hIconOutPtr]);
        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', [$gpThumbOutPtr]);
        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', [$gpBitmapOutPtr]);
        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', [$wStrPtr]);
        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', [$outputPtr]);
        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', [$inputPtr]);
        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', [$tokenPtr]);

        return $hIcon;
    }

    /**
     * Writes a classic uncompressed 32-bit BGRA DIB .ico file (requires zero PNG-in-ICO support).
     */
    public static function writeUncompressed32BitIco(string $pngPath, string $icoPath, int $dim = 32): bool
    {
        if (!function_exists('imagecreatefrompng') || !function_exists('imagecreatetruecolor')) {
            return false;
        }

        $src = @imagecreatefrompng($pngPath);
        if ($src === false) {
            return false;
        }

        $dst = imagecreatetruecolor($dim, $dim);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $clear = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefilledrectangle($dst, 0, 0, $dim, $dim, $clear);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $dim, $dim, imagesx($src), imagesy($src));
        imagedestroy($src);

        // Build bottom-up 32-bit BGRA pixel buffer + 1-bit AND mask
        $xorBytes = '';
        $andBytes = '';
        $andRowStride = (int) (ceil($dim / 32) * 4);

        for ($y = $dim - 1; $y >= 0; $y--) {
            $andRow = array_fill(0, $andRowStride, 0);
            for ($x = 0; $x < $dim; $x++) {
                $rgba  = imagecolorat($dst, $x, $y);
                $a7    = ($rgba >> 24) & 0x7F;
                $alpha = (int) round((127 - $a7) * 255 / 127);
                $r     = ($rgba >> 16) & 0xFF;
                $g     = ($rgba >> 8) & 0xFF;
                $b     = $rgba & 0xFF;
                $xorBytes .= chr($b) . chr($g) . chr($r) . chr($alpha);

                if ($alpha === 0) {
                    $byteIdx          = intdiv($x, 8);
                    $bitMask          = 1 << (7 - ($x % 8));
                    $andRow[$byteIdx] |= $bitMask;
                }
            }
            foreach ($andRow as $byteVal) {
                $andBytes .= chr($byteVal);
            }
        }
        imagedestroy($dst);

        $bih = pack(
            'VVVvvVVVVVV',
            40,               // biSize
            $dim,             // biWidth
            $dim * 2,         // biHeight (XOR + AND)
            1,                // biPlanes
            32,               // biBitCount
            0,                // biCompression (BI_RGB)
            strlen($xorBytes) + strlen($andBytes),
            0,
            0,
            0,
            0
        );

        $dibData = $bih . $xorBytes . $andBytes;
        $header  = pack('vvv', 0, 1, 1);
        $entry   = pack('CCCCvvVV', $dim, $dim, 0, 0, 1, 32, strlen($dibData), 22);

        return @file_put_contents($icoPath, $header . $entry . $dibData, LOCK_EX) !== false;
    }

    private static function ensureDir(string $dir): void
    {
        if ($dir !== '' && !is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
    }
}
