<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';

/**
 * CVBPHP v1.4 — Everyday MSVC x64 Compiler & Linker Job Class Mod
 * Wraps: avis_msvc.dll (avis_msvc.def)
 */
final class AvisMsvc
{
    private const DLL = 'avis_msvc.dll';

    public const NODE_OBJ = 1;
    public const NODE_RC  = 2;
    public const NODE_LIB = 3;
    public const NODE_DLL = 4;
    public const NODE_EXE = 5;

    public static function isInstalled(): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisMsvc_IsToolchainInstalled') !== 0;
    }

    public static function createJob(string $jobName, string $workDir, string $outDir): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisMsvc_CreateJob', $jobName, $workDir, $outDir);
    }

    public static function addIncludeDir(int $job, string $dir): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisMsvc_AddIncludeDir', $job, $dir) !== 0;
    }

    public static function addLibDir(int $job, string $dir): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisMsvc_AddLibDir', $job, $dir) !== 0;
    }

    public static function addDefine(int $job, string $define): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisMsvc_AddDefine', $job, $define) !== 0;
    }

    public static function addNode(int $job, string $nodeId, int $kind, string $outputFile): int
    {
        return (int) AvisCore::call(self::DLL, 'AvisMsvc_AddNode', $job, $nodeId, $kind, $outputFile);
    }

    public static function nodeAddInput(int $job, int $nodeId, string $sourceFile): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisMsvc_NodeAddInput', $job, $nodeId, $sourceFile) !== 0;
    }

    public static function nodeAddFlag(int $job, int $nodeId, string $flag): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisMsvc_NodeAddFlag', $job, $nodeId, $flag) !== 0;
    }

    public static function nodeAddSysLib(int $job, int $nodeId, string $libName): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisMsvc_NodeAddSysLib', $job, $nodeId, $libName) !== 0;
    }

    public static function nodeSetDefFile(int $job, int $nodeId, string $defPath): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisMsvc_NodeSetDefFile', $job, $nodeId, $defPath) !== 0;
    }

    public static function nodeSetImportLib(int $job, int $nodeId, string $libPath): bool
    {
        return (int) AvisCore::call(self::DLL, 'AvisMsvc_NodeSetImportLib', $job, $nodeId, $libPath) !== 0;
    }

    public static function buildJob(int $job): array
    {
        $plan = (int) AvisCore::call(self::DLL, 'AvisMsvc_PreprocessJob', $job);
        if ($plan === 0) {
            return ['ok' => false, 'steps' => []];
        }

        try {
            $ok    = (int) AvisCore::call(self::DLL, 'AvisMsvc_ExecutePlan', $plan) !== 0;
            $count = (int) AvisCore::call(self::DLL, 'AvisMsvc_PlanGetStepCount', $plan);
            $steps = [];

            for ($i = 0; $i < $count; $i++) {
                $steps[] = [
                    'exitCode' => (int) AvisCore::call(self::DLL, 'AvisMsvc_PlanGetStepExitCode', $plan, $i),
                    'log'      => self::readPlanStepStr('AvisMsvc_PlanGetStepLog', $plan, $i, 32768),
                ];
            }
            return ['ok' => $ok, 'steps' => $steps];
        } finally {
            AvisCore::call(self::DLL, 'AvisMsvc_FreePlan', $plan);
        }
    }

    public static function freeJob(int $job): void
    {
        if ($job !== 0) {
            AvisCore::call(self::DLL, 'AvisMsvc_FreeJob', $job);
        }
    }

    private static function readPlanStepStr(string $fn, int $plan, int $step, int $maxBytes): string
    {
        $buf = AvisCore::alloc($maxBytes);
        if ($buf === 0) {
            return '';
        }
        try {
            $ok = (int) AvisCore::call(self::DLL, $fn, $plan, $step, $buf, $maxBytes);
            return $ok !== 0 ? AvisCore::readUtf8($buf, $maxBytes) : '';
        } finally {
            AvisCore::free($buf);
        }
    }
}
