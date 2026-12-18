<?php
class MsvcBridge {
    private static array $ffis = array();
    private static array $wPool = array();
    private static int $wIdx = 0;
    public static function dll(string $name, string $cdef): FFI {
        if (!isset(self::$ffis[$name])) {
            $extDir = realpath(__DIR__ . '\..\..\..\..\..\ext') ?: '';
            $path = ($extDir !== '' && file_exists($extDir . '\\' . $name)) ? ($extDir . '\\' . $name) : $name;
            self::$ffis[$name] = FFI::cdef($cdef, $path);
        }
        return self::$ffis[$name];
    }
    public static function root(): FFI {
        return self::dll('avis_root.dll', "
        int AvisRoot_SetWorkDirW(const uint16_t* wDir);
        int AvisRoot_MakePathW(const uint16_t* wBase, const uint16_t* wSub, uint16_t* outBuf, int maxChars);
        int AvisRoot_EnsureDirW(const uint16_t* wDirPath);
        int AvisRoot_Utf8ToWide(const char* utf8, uint16_t* outWide, int maxChars);
        int AvisRoot_WideToUtf8(const uint16_t* wide, char* outUtf8, int maxBytes);
        ");
    }
    public static function fio(): FFI {
        return self::dll('avis_fio.dll', "
        char* AvisFio_ReadAllUtf8W(const uint16_t* wFilePath, uint32_t* outBytes);
        void AvisFio_FreeBuffer(void* ptr);
        int AvisFio_WriteAllUtf8W(const uint16_t* wFilePath, const char* utf8Data, uint32_t byteLen);
        int AvisFio_FileExistsW(const uint16_t* wFilePath);
        int AvisFio_DeleteFileW(const uint16_t* wFilePath);
        ");
    }
    public static function wStr(FFI $target, string $utf8): FFI\CData {
        $r = self::root();
        $max = strlen($utf8) + 4;
        $buf = $r->new("uint16_t[$max]");
        $r->AvisRoot_Utf8ToWide($utf8, $buf, $max);
        self::$wPool[self::$wIdx] = $buf;
        self::$wIdx = (self::$wIdx + 1) & 31;
        return $target->cast('uint16_t*', FFI::addr($buf));
    }
    public static function fromW(FFI\CData $wBuf, int $maxChars): string {
        $r = self::root();
        $bMax = $maxChars * 4;
        $cBuf = $r->new("char[$bMax]");
        $r->AvisRoot_WideToUtf8($r->cast('const uint16_t*', FFI::addr($wBuf)), $cBuf, $bMax);
        return FFI::string($cBuf);
    }
    public static function path(string $base, string $sub): string {
        $r = self::root();
        $out = $r->new('uint16_t[520]');
        $r->AvisRoot_MakePathW(self::wStr($r, $base), self::wStr($r, $sub), $out, 520);
        return trim(self::fromW($out, 520));
    }
    public static function exists(string $p): bool {
        $f = self::fio();
        return ($f->AvisFio_FileExistsW(self::wStr($f, $p)) !== 0);
    }
    public static function read(string $p): string {
        $f = self::fio();
        $wp = self::wStr($f, $p);
        if ($f->AvisFio_FileExistsW($wp) === 0) return '';
        $len = $f->new('uint32_t[1]');
        $ptr = $f->AvisFio_ReadAllUtf8W($wp, $len);
        if ($ptr === null) return '';
        $s = ((int)$len[0] > 0) ? FFI::string($ptr, (int)$len[0]) : '';
        $f->AvisFio_FreeBuffer($ptr);
        return $s;
    }
    public static function write(string $p, string $data): bool {
        $f = self::fio();
        return ($f->AvisFio_WriteAllUtf8W(self::wStr($f, $p), $data, strlen($data)) !== 0);
    }
    public static function delete(string $p): bool {
        $f = self::fio();
        return ($f->AvisFio_DeleteFileW(self::wStr($f, $p)) !== 0);
    }
}
