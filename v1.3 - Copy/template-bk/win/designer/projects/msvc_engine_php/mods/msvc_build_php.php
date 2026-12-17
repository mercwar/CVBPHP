<?php
class MsvcBuildOps {
    public static function msvc(): FFI {
        return MsvcBridge::dll('avis_msvc.dll', "
        int AvisMsvc_IsReady(void);
        int AvisMsvc_FindVcVarsW(uint16_t* outPathBuf, int maxChars);
        int AvisMsvc_InitX64(void);
        int AvisMsvc_GetSummaryW(uint16_t* outSummaryBuf, int maxChars);
        int AvisMsvc_ExecToolW(const uint16_t* wWorkDir, const uint16_t* wCmdLine, uint16_t* outLogBuf, int maxChars);
        ");
    }
    public static function ex(): FFI {
        return MsvcBridge::dll('avis_msvcex.dll', "
        uint32_t AvisMsvcEx_LaunchTargetW(const uint16_t* wExePath, const uint16_t* wArgs, const uint16_t* wWorkDir, int debugMode);
        int AvisMsvcEx_StopTarget(void);
        int AvisMsvcEx_IsRunning(void);
        int AvisMsvcEx_ReadDebugLogW(uint16_t* outLogBuf, int maxChars);
        void AvisMsvcEx_ClearDebugLog(void);
        ");
    }
    public static function init(string $workDir): array {
        $r = MsvcBridge::root();
        $w = MsvcBridge::wStr($r, $workDir);
        $r->AvisRoot_EnsureDirW($w);
        $r->AvisRoot_SetWorkDirW($w);
        $m = self::msvc();
        $vcB = $m->new('uint16_t[520]');
        $m->AvisMsvc_FindVcVarsW($vcB, 520);
        $ok = $m->AvisMsvc_InitX64();
        $sumB = $m->new('uint16_t[2048]');
        $m->AvisMsvc_GetSummaryW($sumB, 2048);
        return array(
        'vcvars' => trim(MsvcBridge::fromW($vcB, 520)),
        'ready' => ($ok !== 0 || $m->AvisMsvc_IsReady() !== 0),
        'summary' => trim(MsvcBridge::fromW($sumB, 2048)),
        );
    }
    public static function execTool(string $dir, string $cmd): array {
        $m = self::msvc();
        if ($m->AvisMsvc_IsReady() === 0) $m->AvisMsvc_InitX64();
        $logB = $m->new('uint16_t[32768]');
        $rc = $m->AvisMsvc_ExecToolW(MsvcBridge::wStr($m, $dir), MsvcBridge::wStr($m, $cmd), $logB, 32768);
        $out = trim(MsvcBridge::fromW($logB, 32768));
        return array('code' => $rc, 'log' => ($out !== '' ? $out : '(No warnings or errors)'));
    }
    public static function runTarget(string $exe, string $dir): int {
        $ex = self::ex();
        $ex->AvisMsvcEx_ClearDebugLog();
        return (int)$ex->AvisMsvcEx_LaunchTargetW(
        MsvcBridge::wStr($ex, $exe),
        MsvcBridge::wStr($ex, ''),
        MsvcBridge::wStr($ex, $dir),
        1
        );
    }
    public static function readDebug(): string {
        $ex = self::ex();
        $buf = $ex->new('uint16_t[4096]');
        return ($ex->AvisMsvcEx_ReadDebugLogW($buf, 4096) > 0) ? trim(MsvcBridge::fromW($buf, 4096)) : '';
    }
    public static function stopTarget(): void {
        $ex = self::ex();
        if ($ex->AvisMsvcEx_IsRunning() !== 0) $ex->AvisMsvcEx_StopTarget();
    }
}
