<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';
require_once __DIR__ . '/AvisWin32.php';
require_once __DIR__ . '/AvisFio.php';
require_once __DIR__ . '/AvisRoot.php';
require_once __DIR__ . '/AvisImage.php';

/**
 * CVBPHP v1.4 — Win32 Window Favicon, First-Run Firegem Asset Generator & Loader
 * Location: programs\mods\AvisIcon.php
 */
final class AvisIcon
{
    private const WM_SETICON      = 0x0080;
    private const ICON_SMALL      = 0;
    private const ICON_BIG        = 1;
    private const IMAGE_ICON      = 1;
    private const LR_LOADFROMFILE = 0x00000010;
    private const GCLP_HICON      = -14;
    private const GCLP_HICONSM    = -34;

    public static function setAppUserModelId(string $appId = 'Mercwar.CVBPHP.IDE.v14'): void
    {
        $wideId = '';
        $len = strlen($appId);
        for ($i = 0; $i < $len; $i++) {
            $wideId .= $appId[$i] . "\x00";
        }
        $wideId .= "\x00\x00";

        if (method_exists(AvisWin32::class, 'SetCurrentProcessExplicitAppUserModelID')) {
            AvisWin32::SetCurrentProcessExplicitAppUserModelID($wideId);
        }
    }

    /**
     * Checks programs\assets\ on startup:
     * 1. If cvbpng.png is missing, copies the newest source image from programs\images\ (leaving originals untouched).
     * 2. If cvbphp.ico is missing or older than cvbpng.png, builds cvbphp.ico from cvbpng.png.
     * 3. If no image exists in programs\images\ yet, generates the Firegem microchip cvbphp.ico + cvbpng.png for the first time.
     */
    public static function syncFromAssets(string $rootDir): string
    {
        $cleanRoot = rtrim($rootDir, '\\/');
        $imagesDir = $cleanRoot . '\\programs\\images';
        $assetsDir = $cleanRoot . '\\programs\\assets';
        $stagedPng = $assetsDir . '\\cvbpng.png';
        $targetIco = $assetsDir . '\\cvbphp.ico';
        $legacyV   = $assetsDir . '\\cvbphp_valid.ico';

        AvisRoot::ensureDir($imagesDir);
        AvisRoot::ensureDir($assetsDir);

        // Remove legacy "V" fallback icon if present
        if (AvisFio::exists($legacyV)) {
            @unlink($legacyV);
        }

        // 1. Copy newest source image from programs\images\ -> programs\assets\cvbpng.png if not staged yet
        if (!AvisFio::exists($stagedPng) && is_dir($imagesDir)) {
            $newestFile = '';
            $newestTime = 0;
            $scan = @scandir($imagesDir);
            if (is_array($scan)) {
                foreach ($scan as $entry) {
                    if ($entry === '.' || $entry === '..') {
                        continue;
                    }
                    $fullPath = $imagesDir . '\\' . $entry;
                    $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
                    if (is_file($fullPath) && in_array($ext, array('png', 'jpg', 'jpeg', 'bmp', 'gif', 'webp'), true)) {
                        $mtime = (int) @filemtime($fullPath);
                        if ($mtime >= $newestTime) {
                            $newestTime = $mtime;
                            $newestFile = $fullPath;
                        }
                    }
                }
            }

            if ($newestFile !== '') {
                AvisImage::stageAssetFromImages($newestFile, $stagedPng, $targetIco, false);
            }
        }

        // 2. If cvbpng.png exists and cvbphp.ico is missing or older, build cvbphp.ico from cvbpng.png
        if (AvisFio::exists($stagedPng)) {
            $pngTime = (int) @filemtime($stagedPng);
            $icoTime = AvisFio::exists($targetIco) ? (int) @filemtime($targetIco) : 0;

            if ($icoTime === 0 || $pngTime > $icoTime) {
                AvisImage::toIco($stagedPng, $targetIco, AvisImage::DEFAULT_ICO_SIZES, false);
            }
        }

        // 3. First-time generation: if cvbphp.ico still does not exist in programs\assets\, generate the Firegem chip icon
        if (!AvisFio::exists($targetIco)) {
            self::generateFiregemChipAssets($targetIco, $stagedPng);
        }

        return $targetIco;
    }

    /**
     * Procedurally generates a multi-size (16x16, 32x32, 48x48) uncompressed 32-bit BGRA
     * Firegem microchip .ico (and optional PNG) directly into programs\assets\ with no "V" glyph.
     */
    public static function generateFiregemChipAssets(string $icoPath, string $pngPath = ''): string
    {
        AvisRoot::ensureDir(dirname($icoPath));

        $sizes = array(16, 32, 48);
        $blobs = array();

        foreach ($sizes as $sz) {
            $xorData = self::renderFiregemChipBgra($sz);
            $rowBytes = (int) (ceil($sz / 32) * 4);
            $andData  = str_repeat("\x00", $rowBytes * $sz);

            $bih = pack(
                'VVVvvVVVVVV',
                40,
                $sz,
                $sz * 2,
                1,
                32,
                0,
                strlen($xorData) + strlen($andData),
                0,
                0,
                0,
                0
            );

            $blobs[] = $bih . $xorData . $andData;
        }

        $count  = count($sizes);
        $offset = 6 + ($count * 16);
        $header = pack('vvv', 0, 1, $count);
        $dir    = '';

        foreach ($sizes as $i => $sz) {
            $len = strlen($blobs[$i]);
            $dir .= pack('CCCCvvVV', $sz, $sz, 0, 0, 1, 32, $len, $offset);
            $offset += $len;
        }

        file_put_contents($icoPath, $header . $dir . implode('', $blobs));

        // Also export a 48x48 PNG copy into programs\assets\cvbpng.png if missing and GD is available
        if ($pngPath !== '' && !AvisFio::exists($pngPath) && function_exists('imagecreatetruecolor')) {
            $pngSize = 48;
            $bgra48  = self::renderFiregemChipBgra($pngSize);
            $img     = imagecreatetruecolor($pngSize, $pngSize);
            imagealphablending($img, false);
            imagesavealpha($img, true);

            $ptr = 0;
            for ($y = $pngSize - 1; $y >= 0; $y--) {
                for ($x = 0; $x < $pngSize; $x++) {
                    $b = ord($bgra48[$ptr++]);
                    $g = ord($bgra48[$ptr++]);
                    $r = ord($bgra48[$ptr++]);
                    $a = ord($bgra48[$ptr++]);
                    $a7 = 127 - (int) round($a * 127 / 255);
                    $col = imagecolorallocatealpha($img, $r, $g, $b, $a7);
                    imagesetpixel($img, $x, $y, $col);
                }
            }
            @imagepng($img, $pngPath, 6);
            imagedestroy($img);
        }

        return $icoPath;
    }

    /**
     * Renders a bottom-up 32-bit BGRA pixel buffer of a gold-pinned dark silicon microchip
     * with a glowing faceted ruby-orange & molten-gold Firegem core.
     */
    private static function renderFiregemChipBgra(int $sz): string
    {
        $half     = ($sz - 1) / 2.0;
        $bodyEdge = $sz * 0.36;
        $pinOuter = $sz * 0.48;
        $trimEdge = $sz * 0.32;
        $gemRad   = $sz * 0.21;
        $xorData  = '';

        for ($y = $sz - 1; $y >= 0; $y--) {
            for ($x = 0; $x < $sz; $x++) {
                $dx   = abs($x - $half);
                $dy   = abs($y - $half);
                $maxD = max($dx, $dy);
                $manD = $dx + $dy;

                // Default transparent
                $b = 0;
                $g = 0;
                $r = 0;
                $a = 0;

                // 1. Gold microchip pins extending around all 4 edges
                $inPinBand = ($maxD > $bodyEdge && $maxD <= $pinOuter);
                if ($inPinBand) {
                    $along = ($dx > $dy) ? $dy : $dx;
                    $pitch = max(2, (int) round($sz / 8));
                    if ($along < $bodyEdge * 0.85 && (((int) round($along)) % $pitch) === 0) {
                        $r = 245;
                        $g = 185;
                        $b = 45;
                        $a = 255;
                    }
                }

                // 2. Dark obsidian silicon chip body with chamfered corners
                if ($maxD <= $bodyEdge && $manD <= ($bodyEdge * 1.82)) {
                    $r = 18;
                    $g = 20;
                    $b = 26;
                    $a = 255;

                    // Gold inner circuit frame & trace lines
                    if ($maxD >= $trimEdge && $maxD <= ($trimEdge + max(1.0, $sz * 0.03))) {
                        $r = 218;
                        $g = 160;
                        $b = 38;
                    } elseif (
                        ($dx < max(1.0, $sz * 0.03) || $dy < max(1.0, $sz * 0.03) || abs($dx - $dy) < max(1.0, $sz * 0.025)) &&
                        $manD > $gemRad
                    ) {
                        $r = 175;
                        $g = 125;
                        $b = 32;
                    }

                    // Warm orange-amber aura around the Firegem core
                    $dist = sqrt($dx * $dx + $dy * $dy);
                    if ($dist <= ($gemRad * 1.45)) {
                        $glow = max(0.0, 1.0 - ($dist / ($gemRad * 1.45)));
                        $r = min(255, (int) round($r + 190 * $glow));
                        $g = min(255, (int) round($g + 75 * $glow));
                        $b = min(255, (int) round($b + 12 * $glow));
                    }
                }

                // 3. Faceted glowing Firegem crystal in the center (octagonal/hex diamond)
                $gemMetric = max($dx * 0.92 + $dy * 0.45, $dy * 0.95);
                if ($gemMetric <= $gemRad) {
                    $norm = $gemMetric / max(0.001, $gemRad);
                    // Bright molten white-gold core -> fiery orange -> deep ruby facet edge
                    if ($norm < 0.35) {
                        $r = 255;
                        $g = 235;
                        $b = 140;
} elseif ($norm < 0.72) {
$r = 255;
$g = 125;
$b = 20;
} else {
$r = 215;
$g = 42;
$b = 12;
}
$a = 255;
}
$xorData .= chr($b) . chr($g) . chr($r) . chr($a);
}
}
return $xorData;
}
/**
* Loads $icoPath (or generates the Firegem chip .ico if missing/invalid) and returns a valid HICON.
*/
public static function loadValidHicon(string $icoPath, int $size = 32): int
{
$hIcon = 0;
if (AvisFio::exists($icoPath)) {
$hIcon = (int) AvisWin32::LoadImageA(0, $icoPath, self::IMAGE_ICON, $size, $size, self::LR_LOADFROMFILE);
}
if ($hIcon === 0) {
$stagedPng = dirname($icoPath) . '\cvbpng.png';
if (AvisFio::exists($stagedPng) && AvisImage::toIco($stagedPng, $icoPath, AvisImage::DEFAULT_ICO_SIZES, false)) {
$hIcon = (int) AvisWin32::LoadImageA(0, $icoPath, self::IMAGE_ICON, $size, $size, self::LR_LOADFROMFILE);
}
}
if ($hIcon === 0) {
self::generateFiregemChipAssets($icoPath, dirname($icoPath) . '\cvbpng.png');
$hIcon = (int) AvisWin32::LoadImageA(0, $icoPath, self::IMAGE_ICON, $size, $size, self::LR_LOADFROMFILE);
}
return $hIcon;
}
public static function ApplyAppIcon(int $hWnd, string $icoPath): bool
{
if ($hWnd === 0) {
return false;
}
$hSmall = self::loadValidHicon($icoPath, 16);
$hBig   = self::loadValidHicon($icoPath, 32);
if ($hSmall !== 0) {
AvisWin32::SendMessageA($hWnd, self::WM_SETICON, self::ICON_SMALL, $hSmall);
if (method_exists(AvisWin32::class, 'SetClassLongPtrA')) {
AvisWin32::SetClassLongPtrA($hWnd, self::GCLP_HICONSM, $hSmall);
}
}
if ($hBig !== 0) {
AvisWin32::SendMessageA($hWnd, self::WM_SETICON, self::ICON_BIG, $hBig);
if (method_exists(AvisWin32::class, 'SetClassLongPtrA')) {
AvisWin32::SetClassLongPtrA($hWnd, self::GCLP_HICON, $hBig);
}
}
return ($hSmall !== 0 || $hBig !== 0);
}
public static function applyToWindow(int $hWnd, string $icoPath): bool
{
return self::ApplyAppIcon($hWnd, $icoPath);
}
}