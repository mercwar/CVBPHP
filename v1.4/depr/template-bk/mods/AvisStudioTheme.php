<?php
class AvisStudioTheme {
    private static int $uiFont = 0;
    private static int $logFont = 0;
    public static function applyCleanFonts(AvisFormContext $DLL): void {
        $ffi = $DLL->win->ffi;
        if (self::$uiFont === 0) {
            $f1 = $ffi->new('char[9]');
            FFI::memcpy($f1, "Segoe UI\0", 9);
            $p1 = (int)$ffi->cast('intptr_t', FFI::addr($f1))->cdata;
            self::$uiFont = $DLL->exec("CreateFontA(-14, 0, 0, 0, 400, 0, 0, 0, 1, 0, 0, 5, 0, $p1)");
        }
        if (self::$logFont === 0) {
            $f2 = $ffi->new('char[9]');
            FFI::memcpy($f2, "Consolas\0", 9);
            $p2 = (int)$ffi->cast('intptr_t', FFI::addr($f2))->cdata;
            self::$logFont = $DLL->exec("CreateFontA(-14, 0, 0, 0, 400, 0, 0, 0, 1, 0, 0, 5, 0, $p2)");
        }
        $jsonPath = dirname(__DIR__) . '\MSVC.json';
        $spec = json_decode(@file_get_contents($jsonPath) ?: '{}', true);
        $controls = $spec['controls'] ?? [];
        foreach ($controls as $ctrl) {
            $name = (string)($ctrl['name'] ?? '');
            $cls = strtoupper((string)($ctrl['class'] ?? ''));
            $hCtrl = ($name !== '') ? $DLL->ctrls->get($name) : 0;
            if ($hCtrl <= 0) {
                continue;
            }
            $font = ($cls === 'EDIT') ? self::$logFont : self::$uiFont;
            if ($font !== 0) {
                $DLL->exec("SendMessageA($hCtrl, 48, $font, 1)");
            }
        }
    }
    public static function cleanup(AvisFormContext $DLL): void {
        if (self::$uiFont !== 0) {
            $DLL->exec('DeleteObject(' . self::$uiFont . ')');
            self::$uiFont = 0;
        }
        if (self::$logFont !== 0) {
            $DLL->exec('DeleteObject(' . self::$logFont . ')');
            self::$logFont = 0;
        }
    }
}
