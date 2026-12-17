<?php
declare(strict_types=1);
class AvisRoot {
    public static function getRootDir(AvisFormContext $DLL, int $maxChars = 1024): string {
        return (string)$DLL->exec("AvisRoot_GetRootDirW($maxChars)");
    }
    public static function getWorkDir(AvisFormContext $DLL, int $maxChars = 1024): string {
        return (string)$DLL->exec("AvisRoot_GetWorkDirW($maxChars)");
    }
    public static function setWorkDir(AvisFormContext $DLL, string $dirPath): bool {
        $escaped = addslashes($dirPath);
        return (int)$DLL->exec("AvisRoot_SetWorkDirW(\"$escaped\")") !== 0;
    }
    public static function makePath(AvisFormContext $DLL, string $basePath, string $subPath, int $maxChars = 1024): string {
        $escapedBase = addslashes($basePath);
        $escapedSub = addslashes($subPath);
        return (string)$DLL->exec("AvisRoot_MakePathW(\"$escapedBase\", \"$escapedSub\", $maxChars)");
    }
    public static function ensureDir(AvisFormContext $DLL, string $dirPath): bool {
        $escaped = addslashes($dirPath);
        return (int)$DLL->exec("AvisRoot_EnsureDirW(\"$escaped\")") !== 0;
    }
    public static function dirExists(AvisFormContext $DLL, string $dirPath): bool {
        $escaped = addslashes($dirPath);
        return (int)$DLL->exec("AvisRoot_DirExistsW(\"$escaped\")") !== 0;
    }
    public static function listFolder(AvisFormContext $DLL, string $dirPath, string $pattern = '*', int $maxChars = 16384): string {
        $escapedDir = addslashes($dirPath);
        $escapedPattern = addslashes($pattern);
        return (string)$DLL->exec("AvisRoot_ListFolderW(\"$escapedDir\", \"$escapedPattern\", $maxChars)");
    }
    public static function utf8ToWide(AvisFormContext $DLL, string $utf8Text, int $maxChars = 1024): mixed {
        $escaped = addslashes($utf8Text);
        return $DLL->exec("AvisRoot_Utf8ToWide(\"$escaped\", $maxChars)");
    }
    public static function wideToUtf8(AvisFormContext $DLL, mixed $widePtr, int $maxBytes = 4096): string {
        return (string)$DLL->exec("AvisRoot_WideToUtf8($widePtr, $maxBytes)");
    }
}
