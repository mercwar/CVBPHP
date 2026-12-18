<?php

class MsvcEngineIde {
    private static string $projectDir = '';
    private static string $srcDir = '';
    private static string $buildDir = '';
    private static string $activeFile = '';
    private static array $sourceFiles = array();

    public static function boot(AvisFormContext $DLL, string $projDir): void {
        self::$projectDir = rtrim($projDir, '\\/');
        $sep              = DIRECTORY_SEPARATOR;
        self::$srcDir     = self::$projectDir . $sep . 'src';
        self::$buildDir   = self::$projectDir . $sep . 'build';

        if (!is_dir(self::$srcDir)) {
            @mkdir(self::$srcDir, 0777, true);
        }
        if (!is_dir(self::$buildDir)) {
            @mkdir(self::$buildDir, 0777, true);
        }

        $starter = self::$srcDir . $sep . 'main.cpp';
        if (empty(glob(self::$srcDir . $sep . '*.{c,cpp,rc,h}', GLOB_BRACE))) {
            $dq     = chr(34);
            $sample = "#include <windows.h>\r\n\r\n"
                    . "int WINAPI WinMain(HINSTANCE hInst, HINSTANCE hPrev, LPSTR lpCmd, int nShow) {\r\n"
                    . "    MessageBoxA(NULL, {$dq}Built natively with CVBPHP MSVC Engine IDE!{$dq}, {$dq}CVBPHP C++ App{$dq}, MB_OK | MB_ICONINFORMATION);\r\n"
                    . "    return 0;\r\n"
                    . "}\r\n";
            file_put_contents($starter, $sample);
        }

        self::populateCombos($DLL);
        self::autoFindVcvars($DLL);
        self::refreshFileList($DLL);
        self::setProgress($DLL, 100);
        self::logOutput($DLL, "CVBPHP MSVC Engine IDE Ready.\r\nWorkspace: " . self::$srcDir);
    }

    private static function populateCombos(AvisFormContext $DLL): void {
        $hTarget = $DLL->ctrls->get('combobox_1097');
        if ($hTarget > 0) {
            $DLL->exec("SendMessageA($hTarget, 0x014B, 0, 0)");
            foreach (array('Windows EXE (.exe)', 'Console EXE (.exe)', 'Shared DLL (.dll)') as $label) {
                self::comboAddString($DLL, $hTarget, $label);
            }
            $DLL->exec("SendMessageA($hTarget, 0x014E, 0, 0)");
        }

        $hConfig = $DLL->ctrls->get('combobox_1099');
        if ($hConfig > 0) {
            $DLL->exec("SendMessageA($hConfig, 0x014B, 0, 0)");
            foreach (array('Release (/O2)', 'Debug (/Od /Zi)') as $label) {
                self::comboAddString($DLL, $hConfig, $label);
            }
            $DLL->exec("SendMessageA($hConfig, 0x014E, 0, 0)");
        }
    }

    private static function comboAddString(AvisFormContext $DLL, int $hCombo, string $text): void {
        $len = strlen($text) + 1;
        $buf = $DLL->win->ffi->new("char[$len]");
        FFI::memcpy($buf, $text . "\0", $len);
        $ptr = (int)$DLL->win->ffi->cast('intptr_t', FFI::addr($buf))->cdata;
        $DLL->exec("SendMessageA($hCombo, 0x0143, 0, $ptr)");
    }

    private static function listboxAddString(AvisFormContext $DLL, int $hList, string $text): void {
        $len = strlen($text) + 1;
        $buf = $DLL->win->ffi->new("char[$len]");
        FFI::memcpy($buf, $text . "\0", $len);
        $ptr = (int)$DLL->win->ffi->cast('intptr_t', FFI::addr($buf))->cdata;
        $DLL->exec("SendMessageA($hList, 0x0180, 0, $ptr)");
    }

    private static function autoFindVcvars(AvisFormContext $DLL): void {
        $cur = trim($DLL->getText('edit_1094'));
        if ($cur !== '' && file_exists($cur)) {
            return;
        }

        $bs         = chr(92);
        $candidates = array(
            'C:' . $bs . 'Program Files' . $bs . 'Microsoft Visual Studio' . $bs . '2022' . $bs . 'Community' . $bs . 'VC' . $bs . 'Auxiliary' . $bs . 'Build' . $bs . 'vcvars64.bat',
            'C:' . $bs . 'Program Files' . $bs . 'Microsoft Visual Studio' . $bs . '2022' . $bs . 'Professional' . $bs . 'VC' . $bs . 'Auxiliary' . $bs . 'Build' . $bs . 'vcvars64.bat',
            'C:' . $bs . 'Program Files' . $bs . 'Microsoft Visual Studio' . $bs . '2022' . $bs . 'Enterprise' . $bs . 'VC' . $bs . 'Auxiliary' . $bs . 'Build' . $bs . 'vcvars64.bat',
            'C:' . $bs . 'Program Files (x86)' . $bs . 'Microsoft Visual Studio' . $bs . '2022' . $bs . 'BuildTools' . $bs . 'VC' . $bs . 'Auxiliary' . $bs . 'Build' . $bs . 'vcvars64.bat',
            'C:' . $bs . 'Program Files (x86)' . $bs . 'Microsoft Visual Studio' . $bs . '2019' . $bs . 'Community' . $bs . 'VC' . $bs . 'Auxiliary' . $bs . 'Build' . $bs . 'vcvars64.bat',
            'C:' . $bs . 'Program Files (x86)' . $bs . 'Microsoft Visual Studio' . $bs . '2019' . $bs . 'BuildTools' . $bs . 'VC' . $bs . 'Auxiliary' . $bs . 'Build' . $bs . 'vcvars64.bat',
        );
        foreach ($candidates as $path) {
            if (file_exists($path)) {
                $DLL->setText('edit_1094', $path);
                return;
            }
        }
    }

    public static function detectVcvars(AvisFormContext $DLL): void {
        self::autoFindVcvars($DLL);
        $path = trim($DLL->getText('edit_1094'));
        if ($path !== '' && file_exists($path)) {
            self::logOutput($DLL, "[OK] Found MSVC toolchain:\r\n  {$path}");
        } else {
            self::logOutput($DLL, "[WARN] vcvars64.bat not found automatically. Enter the full path to vcvars64.bat in the top field.");
        }
    }

    public static function onTargetTypeChanged(AvisFormContext $DLL): void {
        $hTarget = $DLL->ctrls->get('combobox_1097');
        $idx     = ($hTarget > 0) ? $DLL->exec("SendMessageA($hTarget, 0x0147, 0, 0)") : 0;
        $outName = trim($DLL->getText('edit_1101')) ?: 'app.exe';
        $base    = pathinfo($outName, PATHINFO_FILENAME) ?: 'app';

        if ($idx === 2) {
            $DLL->setText('edit_1101', $base . '.dll');
        } else {
            $DLL->setText('edit_1101', $base . '.exe');
        }
        self::updateClFlags($DLL);
    }

    public static function onConfigChanged(AvisFormContext $DLL): void {
        self::updateClFlags($DLL);
    }

    private static function updateClFlags(AvisFormContext $DLL): void {
        $hTarget = $DLL->ctrls->get('combobox_1097');
        $hConfig = $DLL->ctrls->get('combobox_1099');
        $tIdx    = ($hTarget > 0) ? $DLL->exec("SendMessageA($hTarget, 0x0147, 0, 0)") : 0;
        $cIdx    = ($hConfig > 0) ? $DLL->exec("SendMessageA($hConfig, 0x0147, 0, 0)") : 0;

        $opt  = ($cIdx === 1) ? '/Od /Zi /W3 /MDd' : '/O2 /W3 /MD';
        $link = '';
        if ($tIdx === 0) {
            $link = 'user32.lib gdi32.lib /link /SUBSYSTEM:WINDOWS';
        } elseif ($tIdx === 1) {
            $link = '/link /SUBSYSTEM:CONSOLE';
        } elseif ($tIdx === 2) {
            $opt .= ' /LD';
            $link = 'user32.lib gdi32.lib';
        }
        $DLL->setText('edit_1103', trim("{$opt} {$link}"));
    }

    public static function refreshFileList(AvisFormContext $DLL): void {
        $hList = $DLL->ctrls->get('listbox_1111');
        if ($hList <= 0) return;

        $DLL->exec("SendMessageA($hList, 0x0184, 0, 0)");
        self::$sourceFiles = array();

        $sep   = DIRECTORY_SEPARATOR;
        $files = scandir(self::$srcDir) ?: array();
        sort($files);
        foreach ($files as $f) {
            if ($f === '.' || $f === '..') continue;
            $full = self::$srcDir . $sep . $f;
            if (is_file($full)) {
                self::$sourceFiles[] = $full;
                self::listboxAddString($DLL, $hList, $f);
            }
        }

        if (!empty(self::$sourceFiles)) {
            $DLL->exec("SendMessageA($hList, 0x0186, 0, 0)");
            self::openSourceFile($DLL, self::$sourceFiles[0]);
        }
    }

    public static function onFileListSelect(AvisFormContext $DLL): void {
        $hList = $DLL->ctrls->get('listbox_1111');
        if ($hList <= 0) return;
        $sel = $DLL->exec("SendMessageA($hList, 0x0188, 0, 0)");
        if ($sel >= 0 && isset(self::$sourceFiles[$sel])) {
            self::openSourceFile($DLL, self::$sourceFiles[$sel]);
        }
    }

    private static function openSourceFile(AvisFormContext $DLL, string $path): void {
        if (!file_exists($path)) return;
        self::$activeFile = $path;
        $content          = (string)file_get_contents($path);
        $DLL->setText('edit_1113', $content);
        self::logOutput($DLL, 'Opened: ' . basename($path) . ' (' . strlen($content) . ' bytes)');
    }

    public static function createNewFile(AvisFormContext $DLL): void {
        $sep = DIRECTORY_SEPARATOR;
        $idx = 1;
        while (file_exists(self::$srcDir . $sep . "unit_{$idx}.cpp")) {
            $idx++;
        }
        $newPath = self::$srcDir . $sep . "unit_{$idx}.cpp";
        $stub    = "#include <windows.h>\r\n\r\n// Module: unit_{$idx}.cpp\r\n";
        file_put_contents($newPath, $stub);
        self::refreshFileList($DLL);
        self::openSourceFile($DLL, $newPath);
        self::logOutput($DLL, "Created new source file: unit_{$idx}.cpp");
    }

    public static function saveCurrent(AvisFormContext $DLL): void {
        if (self::$activeFile === '') {
            self::createNewFile($DLL);
        }
        $code = $DLL->getText('edit_1113');
        file_put_contents(self::$activeFile, $code);
        self::logOutput($DLL, '[SAVED] ' . basename(self::$activeFile) . ' (' . strlen($code) . ' bytes)');
    }

    public static function buildProject(AvisFormContext $DLL): void {
        self::saveCurrent($DLL);
        self::setProgress($DLL, 15);

        $vcvars = trim($DLL->getText('edit_1094'));
        if ($vcvars === '' || !file_exists($vcvars)) {
            self::logOutput($DLL, "[ERROR] vcvars64.bat not found:\r\n  {$vcvars}");
            self::setProgress($DLL, 0);
            return;
        }

        $dq      = chr(34);
        $sep     = DIRECTORY_SEPARATOR;
        $sources = array();
        foreach (scandir(self::$srcDir) ?: array() as $f) {
            if ($f === '.' || $f === '..') continue;
            $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
if ($ext === 'c' || $ext === 'cpp') {
$sources[] = $dq . self::$srcDir . $sep . $f . $dq;
}
}
if (empty($sources)) {
self::logOutput($DLL, '[ERROR] No .c or .cpp files found in ' . self::$srcDir);
self::setProgress($DLL, 0);
return;
}
$outName = trim($DLL->getText('edit_1101')) ?: 'app.exe';
$outPath = self::$buildDir . $sep . $outName;
$flags   = trim($DLL->getText('edit_1103')) ?: '/O2 /W3 /MD';
$srcList = implode(' ', $sources);
self::setProgress($DLL, 45);
self::logOutput($DLL, "Compiling {$outName}...\r\n");
$batFile = self::$buildDir . $sep . '_build_job.bat';
$batCmd  = "@echo off\r\n"
. "call {$dq}{$vcvars}{$dq} >nul 2>&1\r\n"
. "cd /d {$dq}" . self::$buildDir . "{$dq}\r\n"
. "cl.exe /nologo {$srcList} /Fe:{$dq}{$outPath}{$dq} {$flags} 2>&1\r\n";
file_put_contents($batFile, $batCmd);
$outLines = array();
$exitCode = 0;
exec('cmd.exe /c ' . $dq . $batFile . $dq, $outLines, $exitCode);
$report = implode("\r\n", $outLines);
if ($exitCode === 0 && file_exists($outPath)) {
self::setProgress($DLL, 100);
self::logOutput($DLL, "[BUILD SUCCEEDED] -> {$outPath}\r\n\r\n{$report}");
} else {
self::setProgress($DLL, 0);
self::logOutput($DLL, "[BUILD FAILED] (Exit Code: {$exitCode})\r\n\r\n{$report}");
}
}
public static function cleanArtifacts(AvisFormContext $DLL): void {
$sep   = DIRECTORY_SEPARATOR;
$count = 0;
foreach (scandir(self::$buildDir) ?: array() as $f) {
if ($f === '.' || $f === '..') continue;
$full = self::$buildDir . $sep . $f;
if (is_file($full) && @unlink($full)) {
$count++;
}
}
self::setProgress($DLL, 0);
self::logOutput($DLL, "[CLEAN] Removed {$count} build artifact(s) from " . self::$buildDir);
}
public static function runTarget(AvisFormContext $DLL): void {
$sep     = DIRECTORY_SEPARATOR;
$outName = trim($DLL->getText('edit_1101')) ?: 'app.exe';
$outPath = self::$buildDir . $sep . $outName;
if (!file_exists($outPath)) {
self::buildProject($DLL);
}
if (!file_exists($outPath)) {
self::logOutput($DLL, "[RUN ERROR] Executable not found: {$outPath}");
return;
}
$bs  = chr(92);
$dq  = chr(34);
$esc = str_replace(array($bs, $dq), array($bs . $bs, $bs . $dq), $outPath);
$DLL->exec("ShellExecuteA(0, {$dq}open{$dq}, {$dq}{$esc}{$dq}, {$dq}{$dq}, {$dq}{$dq}, 1)");
self::logOutput($DLL, "[LAUNCHED] {$outPath}");
}
public static function onKeyDown(AvisFormContext $DLL): void {
$vk   = (int)($DLL->vars['keyCode'] ?? 0);
$ctrl = (($DLL->exec('GetAsyncKeyState(17)') & 0x8000) !== 0);
if ($ctrl && $vk === 83) {
self::saveCurrent($DLL);
} elseif ($vk === 116) {
self::runTarget($DLL);
} elseif ($vk === 118) {
self::buildProject($DLL);
}
}
public static function shutdown(AvisFormContext $DLL): void {
}
private static function setProgress(AvisFormContext $DLL, int $pct): void {
$hProg = $DLL->ctrls->get('msctls_progress32_1109');
if ($hProg > 0) {
$DLL->exec("SendMessageA($hProg, 0x0402, $pct, 0)");
}
}
private static function logOutput(AvisFormContext $DLL, string $msg): void {
$DLL->setText('edit_1115', $msg);
}
}