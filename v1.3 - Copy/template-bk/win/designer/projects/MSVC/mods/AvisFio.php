<?php
class AvisFio {
    private static array $openFiles = [];
    /**
    * Resolves a path against the tracked root object if it is not already an absolute Windows path.
    */
    public static function resolvePath(AvisFormContext $DLL, string $filePath, int $rootSlot = 1): string {
        if (preg_match('/^[a-zA-Z]:[\\\\\\/]|^\\\\\\\\/', $filePath) === 1) {
            return $filePath;
        }
        $trackedRoot = AvisTracker::getTrackedRoot($rootSlot);
        $baseDir = ($trackedRoot !== null && !empty($trackedRoot['workDir']))
        ? $trackedRoot['workDir']
        : AvisRoot::getWorkDir($DLL);
        return AvisRoot::makePath($DLL, $baseDir, $filePath);
    }
    public static function openRead(AvisFormContext $DLL, string $filePath, int $rootSlot = 1): int {
        $resolved = self::resolvePath($DLL, $filePath, $rootSlot);
        $escaped = addslashes($resolved);
        $fileHandle = (int)$DLL->exec("AvisFio_OpenReadW(\"$escaped\")");
        if ($fileHandle !== 0) {
            $trackerHandle = AvisTracker::letHandle($DLL, $fileHandle, 64);
            self::$openFiles[$fileHandle] = [
            'fileHandle' => $fileHandle,
            'trackerHandle' => $trackerHandle,
            'path' => $resolved,
            'mode' => 'r',
            ];
        }
        return $fileHandle;
    }
    public static function openWrite(
    AvisFormContext $DLL,
    string $filePath,
    bool $appendMode = false,
    int $rootSlot = 1
    ): int {
        $resolved = self::resolvePath($DLL, $filePath, $rootSlot);
        $escaped = addslashes($resolved);
        $appendFlag = $appendMode ? 1 : 0;
        $fileHandle = (int)$DLL->exec("AvisFio_OpenWriteW(\"$escaped\", $appendFlag)");
        if ($fileHandle !== 0) {
            $trackerHandle = AvisTracker::letHandle($DLL, $fileHandle, 64);
            self::$openFiles[$fileHandle] = [
            'fileHandle' => $fileHandle,
            'trackerHandle' => $trackerHandle,
            'path' => $resolved,
            'mode' => $appendMode ? 'a' : 'w',
            ];
        }
        return $fileHandle;
    }
    public static function getSize(AvisFormContext $DLL, int $fileHandle): int {
        return (int)$DLL->exec("AvisFio_GetSize($fileHandle)");
    }
    public static function readBytes(AvisFormContext $DLL, int $fileHandle, mixed $outBufferPtr, int $bytesToRead): int {
        return (int)$DLL->exec("AvisFio_ReadBytes($fileHandle, $outBufferPtr, $bytesToRead)");
    }
    public static function writeBytes(AvisFormContext $DLL, int $fileHandle, mixed $inBufferPtr, int $bytesToWrite): int {
        return (int)$DLL->exec("AvisFio_WriteBytes($fileHandle, $inBufferPtr, $bytesToWrite)");
    }
    public static function close(AvisFormContext $DLL, int $fileHandle): bool {
        unset(self::$openFiles[$fileHandle]);
        return (int)$DLL->exec("AvisFio_Close($fileHandle)") !== 0;
    }
    public static function readAllUtf8(AvisFormContext $DLL, string $filePath, int $rootSlot = 1): string {
        $resolved = self::resolvePath($DLL, $filePath, $rootSlot);
        $escaped = addslashes($resolved);
        return (string)$DLL->exec("AvisFio_ReadAllUtf8W(\"$escaped\", 0)");
    }
    public static function freeBuffer(AvisFormContext $DLL, mixed $ptr): void {
        $DLL->exec("AvisFio_FreeBuffer($ptr)");
    }
    public static function readAllWide(
    AvisFormContext $DLL,
    string $filePath,
    int $maxChars = 65536,
    int $rootSlot = 1
    ): string {
        $resolved = self::resolvePath($DLL, $filePath, $rootSlot);
        $escaped = addslashes($resolved);
        return (string)$DLL->exec("AvisFio_ReadAllWideW(\"$escaped\", $maxChars)");
    }
    public static function writeAllUtf8(
    AvisFormContext $DLL,
    string $filePath,
    string $utf8Data,
    int $rootSlot = 1
    ): bool {
        $resolved = self::resolvePath($DLL, $filePath, $rootSlot);
        $escapedPath = addslashes($resolved);
        $escapedData = addslashes($utf8Data);
        $byteLen = strlen($utf8Data);
        return (int)$DLL->exec("AvisFio_WriteAllUtf8W(\"$escapedPath\", \"$escapedData\", $byteLen)") !== 0;
    }
    public static function writeAllWide(
    AvisFormContext $DLL,
    string $filePath,
    string $wideText,
    int $rootSlot = 1
    ): bool {
        $resolved = self::resolvePath($DLL, $filePath, $rootSlot);
        $escapedPath = addslashes($resolved);
        $escapedText = addslashes($wideText);
        return (int)$DLL->exec("AvisFio_WriteAllWideW(\"$escapedPath\", \"$escapedText\")") !== 0;
    }
    public static function fileExists(AvisFormContext $DLL, string $filePath, int $rootSlot = 1): bool {
        $resolved = self::resolvePath($DLL, $filePath, $rootSlot);
        $escaped = addslashes($resolved);
        return (int)$DLL->exec("AvisFio_FileExistsW(\"$escaped\")") !== 0;
    }
    public static function deleteFile(AvisFormContext $DLL, string $filePath, int $rootSlot = 1): bool {
        $resolved = self::resolvePath($DLL, $filePath, $rootSlot);
        $escaped = addslashes($resolved);
        return (int)$DLL->exec("AvisFio_DeleteFileW(\"$escaped\")") !== 0;
    }
    public static function getTrackedRecord(AvisFormContext $DLL, int $fileHandle, mixed $outRecordPtr): bool {
        return (int)$DLL->exec("AvisFio_GetTrackedRecord($fileHandle, $outRecordPtr)") !== 0;
    }
    public static function getOpenFiles(): array {
        return self::$openFiles;
    }
}
