<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisFio.php';
require_once __DIR__ . '/AvisRoot.php';

/**
 * CVBPHP v1.4 — Image Processing & Multi-Size Windows .ico Converter Class Mod
 * Uses PHP GD when available, with automatic Windows .NET System.Drawing fallback.
 * Location: programs\mods\AvisImage.php
 */
final class AvisImage
{
    public const DEFAULT_ICO_SIZES = array(16, 32, 48, 256);

    public static function isSupported(): bool
    {
        return function_exists('imagecreatetruecolor') && function_exists('imagecopyresampled');
    }

    public static function load(string $filePath)
    {
        if (!self::isSupported() || !AvisFio::exists($filePath)) {
            return null;
        }

        $rawBytes = @file_get_contents($filePath);
        if ($rawBytes === false || $rawBytes === '') {
            return null;
        }

        $pngSig = "\x89PNG\r\n\x1a\n";
        $pngPos = strpos($rawBytes, $pngSig);
        if ($pngPos !== false && $pngPos > 0) {
            $rawBytes = substr($rawBytes, $pngPos);
        }

        $image = @imagecreatefromstring($rawBytes);
        if (!$image) {
            return null;
        }

        imagealphablending($image, true);
        imagesavealpha($image, true);
        return $image;
    }

    public static function resize($sourceImage, int $targetWidth, int $targetHeight)
    {
        if (!$sourceImage || $targetWidth <= 0 || $targetHeight <= 0) {
            return null;
        }

        $srcWidth  = imagesx($sourceImage);
        $srcHeight = imagesy($sourceImage);

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);

        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $transparent);

        imagecopyresampled(
            $canvas,
            $sourceImage,
            0,
            0,
            0,
            0,
            $targetWidth,
            $targetHeight,
            $srcWidth,
            $srcHeight
        );

        return $canvas;
    }

    public static function makeBackgroundTransparent($image, int $tolerance = 24): bool
    {
        if (!$image) {
            return false;
        }

        $width   = imagesx($image);
        $height  = imagesy($image);
        $bgColor = imagecolorat($image, 0, 0);
        $bgR     = ($bgColor >> 16) & 0xFF;
        $bgG     = ($bgColor >> 8) & 0xFF;
        $bgB     = $bgColor & 0xFF;

        imagealphablending($image, false);
        imagesavealpha($image, true);
        $clearPixel = imagecolorallocatealpha($image, 0, 0, 0, 127);

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $px = imagecolorat($image, $x, $y);
                $r  = ($px >> 16) & 0xFF;
                $g  = ($px >> 8) & 0xFF;
                $b  = $px & 0xFF;

                if (
                    abs($r - $bgR) <= $tolerance &&
                    abs($g - $bgG) <= $tolerance &&
                    abs($b - $bgB) <= $tolerance
                ) {
                    imagesetpixel($image, $x, $y, $clearPixel);
                }
            }
        }

        return true;
    }

    public static function savePng($image, string $pngPath): bool
    {
        if (!$image) {
            return false;
        }

        AvisRoot::ensureDir(dirname($pngPath));
        imagesavealpha($image, true);
        return @imagepng($image, $pngPath, 6);
    }

    /**
     * Copies an image from programs\images\ to $destPngPath without touching the original,
     * and generates $destIcoPath (works even when PHP GD is disabled).
     */
    public static function stageAssetFromImages(
        string $sourcePath,
        string $destPngPath,
        string $destIcoPath = '',
        bool $stripSolidBackground = false
    ): bool {
        if (!AvisFio::exists($sourcePath)) {
            return false;
        }

        AvisRoot::ensureDir(dirname($destPngPath));

        if (self::isSupported()) {
            $image = self::load($sourcePath);
            if ($image) {
                if ($stripSolidBackground) {
                    self::makeBackgroundTransparent($image);
                }
                $pngSaved = self::savePng($image, $destPngPath);
                imagedestroy($image);
                if (!$pngSaved) {
                    return false;
                }
            } else {
                @copy($sourcePath, $destPngPath);
            }
        } else {
            // Direct copy when GD is not loaded in PHP
            if (!@copy($sourcePath, $destPngPath)) {
                return false;
            }
        }

        if ($destIcoPath !== '') {
            return self::toIco($destPngPath, $destIcoPath, self::DEFAULT_ICO_SIZES, $stripSolidBackground);
        }

        return true;
    }

    /**
     * Converts $sourcePath into a multi-size uncompressed 32-bit BGRA Windows .ico file.
     * Falls back to Windows .NET System.Drawing if PHP GD is not loaded.
     */
    public static function toIco(
        string $sourcePath,
        string $icoPath,
        array $sizes = self::DEFAULT_ICO_SIZES,
        bool $stripSolidBackground = false
    ): bool {
        if (!AvisFio::exists($sourcePath)) {
            return false;
        }

        AvisRoot::ensureDir(dirname($icoPath));

        if (!self::isSupported()) {
            return self::toIcoViaDotNet($sourcePath, $icoPath, $sizes);
        }

        $sourceImage = self::load($sourcePath);
        if (!$sourceImage) {
            return self::toIcoViaDotNet($sourcePath, $icoPath, $sizes);
        }

        if ($stripSolidBackground) {
            self::makeBackgroundTransparent($sourceImage);
        }

        $dibFrames  = array();
        $validSizes = array();

        foreach ($sizes as $size) {
            $sz = (int) $size;
            if ($sz <= 0 || $sz > 256) {
                continue;
            }

            $frame = self::resize($sourceImage, $sz, $sz);
            if (!$frame) {
                continue;
            }

            $xorData = '';
            for ($y = $sz - 1; $y >= 0; $y--) {
                for ($x = 0; $x < $sz; $x++) {
                    $rgba  = imagecolorat($frame, $x, $y);
                    $a7    = ($rgba >> 24) & 0x7F;
                    $r     = ($rgba >> 16) & 0xFF;
                    $g     = ($rgba >> 8) & 0xFF;
                    $b     = $rgba & 0xFF;
                    $alpha = (int) round((127 - $a7) * 255 / 127);

                    $xorData .= chr($b) . chr($g) . chr($r) . chr($alpha);
                }
            }
            imagedestroy($frame);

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

            $dibFrames[]  = $bih . $xorData . $andData;
            $validSizes[] = $sz;
        }

        imagedestroy($sourceImage);

        if (empty($dibFrames)) {
            return false;
        }

        $frameCount = count($validSizes);
        $dataOffset = 6 + ($frameCount * 16);
        $icoHeader  = pack('vvv', 0, 1, $frameCount);
        $icoDir     = '';

        foreach ($validSizes as $index => $sz) {
            $wByte  = ($sz >= 256) ? 0 : $sz;
            $hByte  = ($sz >= 256) ? 0 : $sz;
            $length = strlen($dibFrames[$index]);

            $icoDir .= pack('CCCCvvVV', $wByte, $hByte, 0, 0, 1, 32, $length, $dataOffset);
            $dataOffset += $length;
        }

        return file_put_contents($icoPath, $icoHeader . $icoDir . implode('', $dibFrames)) !== false;
    }

    /**
     * Builds a real multi-size uncompressed 32-bit BGRA .ico using Windows .NET System.Drawing
     * so LoadImageA always succeeds even when PHP GD is disabled.
     */
    private static function toIcoViaDotNet(string $sourcePath, string $icoPath, array $sizes): bool
    {
        $srcEsc = str_replace("'", "''", $sourcePath);
        $dstEsc = str_replace("'", "''", $icoPath);
        $szList = implode(',', array_map('intval', $sizes));

        $ps = "Add-Type -AssemblyName System.Drawing; "
            . "\$bytes=[System.IO.File]::ReadAllBytes('$srcEsc'); "
            . "\$ms=New-Object System.IO.MemoryStream(,\$bytes); "
            . "\$src=New-Object System.Drawing.Bitmap(\$ms); "
            . "\$sizes=@($szList); "
            . "\$blobs=New-Object System.Collections.Generic.List[byte[]]; "
            . "foreach(\$sz in \$sizes){ "
            . "  \$bmp=New-Object System.Drawing.Bitmap(\$sz,\$sz,[System.Drawing.Imaging.PixelFormat]::Format32bppArgb); "
            . "  \$g=[System.Drawing.Graphics]::FromImage(\$bmp); "
            . "  \$g.InterpolationMode=[System.Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic; "
            . "  \$g.DrawImage(\$src,0,0,\$sz,\$sz); \$g.Dispose(); "
            . "  \$xor=New-Object byte[] (\$sz*\$sz*4); \$idx=0; "
            . "  for(\$y=\$sz-1;\$y -ge 0;\$y--){ for(\$x=0;\$x -lt \$sz;\$x++){ "
            . "    \$c=\$bmp.GetPixel(\$x,\$y); "
            . "    \$xor[\$idx++]=\$c.B; \$xor[\$idx++]=\$c.G; \$xor[\$idx++]=\$c.R; \$xor[\$idx++]=\$c.A; "
            . "  }}; \$bmp.Dispose(); "
            . "  \$andLen=[int]([Math]::Ceiling(\$sz/32.0)*4*\$sz); "
            . "  \$and=New-Object byte[] \$andLen; "
            . "  \$hdr=New-Object byte[] 40; "
            . "  [BitConverter]::GetBytes([int]40).CopyTo(\$hdr,0); "
            . "  [BitConverter]::GetBytes([int]\$sz).CopyTo(\$hdr,4); "
            . "  [BitConverter]::GetBytes([int](\$sz*2)).CopyTo(\$hdr,8); "
. "  [BitConverter]::GetBytes([int16]1).CopyTo($hdr,12); "
. "  [BitConverter]::GetBytes([int16]32).CopyTo($hdr,14); "
. "  [BitConverter]::GetBytes(int).CopyTo($hdr,20); "
. "  $frame=New-Object byte[] (40+$xor.Length+$and.Length); "
. "  $hdr.CopyTo($frame,0); $xor.CopyTo($frame,40); $and.CopyTo($frame,40+$xor.Length); "
. "  $blobs.Add($frame); "
. "}; $src.Dispose(); $ms.Dispose(); "
. "$fs=[System.IO.File]::Open('$dstEsc',[System.IO.FileMode]::Create); "
. "$bw=New-Object System.IO.BinaryWriter($fs); "
. "$bw.Write([uint16]0); $bw.Write([uint16]1); $bw.Write([uint16]$sizes.Count); "
. "$off=6+($sizes.Count*16); "
. "for($i=0;$i -lt $sizes.Count;$i++){ "
. "  $sz=$sizes[$i]; $wb=if($sz -ge 256){0}else{[byte]$sz}; "
. "  $bw.Write([byte]$wb); $bw.Write([byte]$wb); $bw.Write([byte]0); $bw.Write([byte]0); "
. "  $bw.Write([uint16]1); $bw.Write([uint16]32); $bw.Write([uint32]$blobs[$i].Length); $bw.Write([uint32]$off); "
. "  $off+=$blobs[$i].Length; "
. "}; "
. "for($i=0;$i -lt $blobs.Count;$i++){ $bw.Write($blobs[$i]); }; "
. "$bw.Close(); $fs.Close();";
@exec('powershell -NoProfile -ExecutionPolicy Bypass -Command "' . $ps . '"');
return AvisFio::exists($icoPath) && filesize($icoPath) > 64;
}
}