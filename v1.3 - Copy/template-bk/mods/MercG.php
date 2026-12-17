<?php
class MercG {
    public const HKEY_CLASSES_ROOT = 0x80000000;
    public const HKEY_CURRENT_USER = 0x80000001;
    public const HKEY_LOCAL_MACHINE = 0x80000002;
    public const HKEY_USERS = 0x80000003;
    public const DEFAULT_COOKIE_KEY = 'Software\\MercG\\Cookies';
    private static array $trackedRegistry = [];
    private static int $regSlotCounter = 1;
    // -------------------------------------------------------------------------
    // Core Registry Read / Write / Delete
    // -------------------------------------------------------------------------
    public static function writeStr(
    AvisFormContext $DLL,
    string $subKey,
    string $valueName,
    string $value,
    int $hRootKey = self::HKEY_CURRENT_USER
    ): mixed {
        $escapedKey = addslashes($subKey);
        $escapedName = addslashes($valueName);
        $escapedVal = addslashes($value);
        self::trackKey($DLL, $hRootKey, $subKey, $valueName, $value);
        return $DLL->exec("AvisReg_WriteStrW($hRootKey, \"$escapedKey\", \"$escapedName\", \"$escapedVal\")");
    }
    public static function writeDword(
    AvisFormContext $DLL,
    string $subKey,
    string $valueName,
    int $dwordData,
    int $hRootKey = self::HKEY_CURRENT_USER
    ): bool {
        $escapedKey = addslashes($subKey);
        $escapedName = addslashes($valueName);
        self::trackKey($DLL, $hRootKey, $subKey, $valueName, $dwordData);
        return (int)$DLL->exec("AvisReg_WriteDwordW($hRootKey, \"$escapedKey\", \"$escapedName\", $dwordData)") !== 0;
    }
    public static function readStr(
    AvisFormContext $DLL,
    string $subKey,
    string $valueName,
    int $maxChars = 2048,
    int $hRootKey = self::HKEY_CURRENT_USER
    ): string {
        $escapedKey = addslashes($subKey);
        $escapedName = addslashes($valueName);
        return (string)$DLL->exec("AvisReg_ReadStrW($hRootKey, \"$escapedKey\", \"$escapedName\", $maxChars)");
    }
    public static function deleteKey(
    AvisFormContext $DLL,
    string $subKey,
    int $hRootKey = self::HKEY_CURRENT_USER
    ): bool {
        $escapedKey = addslashes($subKey);
        $lookup = $hRootKey . ':' . $subKey;
        if (isset(self::$trackedRegistry[$lookup])) {
            AvisTracker::delEx($DLL, AvisTracker::NS_REG, self::$trackedRegistry[$lookup]['slotId']);
            unset(self::$trackedRegistry[$lookup]);
        }
        return (int)$DLL->exec("AvisReg_DeleteKeyW($hRootKey, \"$escapedKey\")") !== 0;
    }
    // -------------------------------------------------------------------------
    // Ground & Cookie Persistence Helpers (Tracked in MW_REG)
    // -------------------------------------------------------------------------
    public static function setCookie(
    AvisFormContext $DLL,
    string $cookieName,
    string $cookieValue,
    string $scope = 'default'
    ): mixed {
        $subKey = self::DEFAULT_COOKIE_KEY . '\\' . $scope;
        return self::writeStr($DLL, $subKey, $cookieName, $cookieValue, self::HKEY_CURRENT_USER);
    }
    public static function getCookie(
    AvisFormContext $DLL,
    string $cookieName,
    string $scope = 'default',
    int $maxChars = 4096
    ): string {
        $subKey = self::DEFAULT_COOKIE_KEY . '\\' . $scope;
        return self::readStr($DLL, $subKey, $cookieName, $maxChars, self::HKEY_CURRENT_USER);
    }
    public static function clearCookieScope(AvisFormContext $DLL, string $scope = 'default'): bool {
        $subKey = self::DEFAULT_COOKIE_KEY . '\\' . $scope;
        return self::deleteKey($DLL, $subKey, self::HKEY_CURRENT_USER);
    }
    // -------------------------------------------------------------------------
    // Shell, Protocol, Startup & Environment Variables
    // -------------------------------------------------------------------------
    public static function registerFileAssoc(
    AvisFormContext $DLL,
    string $extension,
    string $progId,
    string $description,
    string $exePath,
    string $iconPath = ''
    ): bool {
        $eExt = addslashes($extension);
        $eProg = addslashes($progId);
        $eDesc = addslashes($description);
        $eExe = addslashes($exePath);
        $eIcon = addslashes($iconPath !== '' ? $iconPath : $exePath);
        return (int)$DLL->exec(
        "AvisReg_RegisterFileAssocW(\"$eExt\", \"$eProg\", \"$eDesc\", \"$eExe\", \"$eIcon\")"
        ) !== 0;
    }
    public static function registerUriProtocol(
    AvisFormContext $DLL,
    string $scheme,
    string $description,
    string $exePath
    ): bool {
        $eScheme = addslashes($scheme);
        $eDesc = addslashes($description);
        $eExe = addslashes($exePath);
        return (int)$DLL->exec(
        "AvisReg_RegisterUriProtocolW(\"$eScheme\", \"$eDesc\", \"$eExe\")"
        ) !== 0;
    }
    public static function registerStartupApp(
    AvisFormContext $DLL,
    string $appName,
    string $cmdLine,
    bool $enable = true
    ): bool {
        $eName = addslashes($appName);
        $eCmd = addslashes($cmdLine);
        $flag = $enable ? 1 : 0;
        return (int)$DLL->exec("AvisReg_RegisterStartupAppW(\"$eName\", \"$eCmd\", $flag)") !== 0;
    }
    public static function setEnv(
    AvisFormContext $DLL,
    string $varName,
    string $value,
    bool $persistUser = true
    ): bool {
        $eName = addslashes($varName);
        $eVal = addslashes($value);
        $flag = $persistUser ? 1 : 0;
        self::trackKey($DLL, self::HKEY_CURRENT_USER, 'Environment', $varName, $value);
        return (int)$DLL->exec("AvisReg_SetEnvW(\"$eName\", \"$eVal\", $flag)") !== 0;
    }
    public static function getEnv(AvisFormContext $DLL, string $varName, int $maxChars = 4096): string {
        $eName = addslashes($varName);
        return (string)$DLL->exec("AvisReg_GetEnvW(\"$eName\", $maxChars)");
    }
    // -------------------------------------------------------------------------
    // Internal Tracker Binding
    // -------------------------------------------------------------------------
    private static function trackKey(
    AvisFormContext $DLL,
    int $hRootKey,
    string $subKey,
    string $valueName,
    mixed $value
    ): void {
        $lookup = $hRootKey . ':' . $subKey;
        if (!isset(self::$trackedRegistry[$lookup])) {
            $slotId = self::$regSlotCounter++;
            $handle = AvisTracker::letEx($DLL, AvisTracker::NS_REG, $slotId, 64);
            self::$trackedRegistry[$lookup] = [
            'slotId' => $slotId,
            'handle' => $handle,
            'root' => $hRootKey,
            'subKey' => $subKey,
            'values' => [],
            ];
        }
        self::$trackedRegistry[$lookup]['values'][$valueName] = $value;
    }
    public static function getTrackedRegistry(): array {
        return self::$trackedRegistry;
    }
}
