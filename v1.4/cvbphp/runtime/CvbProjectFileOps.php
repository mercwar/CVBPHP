<?php
declare(strict_types=1);

class CvbProjectFileOps
{
    public static function getActiveProjectRelPath(): string
    {
        $datPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'ide_settings.dat';
        if (is_file($datPath)) {
            $lines = file($datPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (is_array($lines)) {
                foreach ($lines as $line) {
                    $trimmed = trim($line);
                    if (str_starts_with($trimmed, 'active_user_project=')) {
                        return trim(substr($trimmed, strlen('active_user_project=')));
                    }
                }
            }
        }
        return '';
    }

    public static function setActiveProjectRelPath(string $relPath): void
    {
        $datPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'ide_settings.dat';
        $lines   = is_file($datPath) ? file($datPath, FILE_IGNORE_NEW_LINES) : array();
        if (!is_array($lines)) {
            $lines = array();
        }
        $found = false;

        foreach ($lines as $i => $line) {
            if (str_starts_with(trim($line), 'active_user_project=')) {
                $lines[$i] = 'active_user_project=' . $relPath;
                $found     = true;
            }
        }
        if (!$found) {
            array_push($lines, 'active_user_project=' . $relPath);
        }
        file_put_contents($datPath, implode("\r\n", $lines) . "\r\n", LOCK_EX);
    }

    public static function promptOpenProjectDialog(object $ideForm): string
    {
        $bridge     = $ideForm->bridge;
        $cvbphpRoot = dirname(__DIR__);
        $initDir    = $cvbphpRoot . DIRECTORY_SEPARATOR . 'data';

        $ofnSize = 152;
        $ofnPtr  = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array($ofnSize));
        $bufSize = 520;
        $fileBuf = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array($bufSize));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', array($ofnPtr, $ofnSize));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', array($fileBuf, $bufSize));

        $filterStr  = "Project Files (*.ini)\0*.ini\0All Files (*.*)\0*.*\0\0";
        $filterPtr  = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Utf8Alloc', array($filterStr));
        $initDirPtr = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Utf8Alloc', array($initDir));
        $titlePtr   = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Utf8Alloc', array('Open CVBPHP Project (.proc.ini)'));

        $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', array($ofnPtr, 0, $ofnSize));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI64', array($ofnPtr, 8, (int) ($ideForm->hwndMdiFrame ?? $ideForm->hwnd)));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI64', array($ofnPtr, 24, $filterPtr));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI64', array($ofnPtr, 48, $fileBuf));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', array($ofnPtr, 56, $bufSize));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI64', array($ofnPtr, 72, $initDirPtr));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI64', array($ofnPtr, 80, $titlePtr));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', array($ofnPtr, 88, 0x00001808));

        $ok       = $bridge->callWin32('comdlg32.dll', 'GetOpenFileNameA', array($ofnPtr));
        $selected = '';

        if ($ok !== 0) {
            for ($i = 0; $i < $bufSize; $i += 4) {
                $word = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($fileBuf, $i));
                for ($b = 0; $b < 4 && ($i + $b) < $bufSize; $b++) {
                    $byte = ($word >> ($b * 8)) & 0xFF;
                    if ($byte === 0) {
                        break 2;
                    }
                    $selected .= chr($byte);
                }
            }
        }

        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($titlePtr));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($initDirPtr));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($filterPtr));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($fileBuf));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($ofnPtr));

        return ($selected !== '' && is_file($selected)) ? $selected : '';
    }

    /**
     * Scaffolds a clean, completely empty blank form project (zero demo controls).
     */
    public static function scaffoldNewProjectFiles(): string
    {
        $cvbphpRoot = dirname(__DIR__);
        $projId     = 'Project_' . date('His') . '_' . random_int(10, 99);
        $formName   = 'frm' . $projId;
        $projDir    = $cvbphpRoot . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . $projId;

        if (!is_dir($projDir)) {
            @mkdir($projDir, 0777, true);
        }

        $procIni = "[ProcLink]\r\nProtocol=CVBPHP-PROC-LINK-1.4\r\nFormName={$formName}\r\nFormType=CVB.Form\r\nBridgeDll=avis_dll.dll\r\nMenuDll=avis_menu.dll\r\nZeroFFI=1\r\nAutoCookie=1\r\n\r\n[LinkedFiles]\r\nMasterIni={$formName}.ini\r\nCookie={$formName}.cvbf\r\nCodePage={$formName}.code.php\r\n\r\n[WindowProc]\r\nProcId=9201\r\nSymbol=FormWndProc_{$formName}\r\nWinClass=STATIC\r\nPhpRouter={$formName}_OnEvent\r\n\r\n[ControlProcs]\r\n\r\n[LifecycleHooks]\r\nOnBoot={$formName}_Load\r\nOnPaint={$formName}_Paint\r\nOnShutdown={$formName}_Unload\r\n";

        $masterIni = "[Attributes]\r\nCVB_Name={$formName}\r\nCVB_Assembly=CVBPHP_{$projId}\r\nCVB_ZeroFFI=1\r\n\r\n[{$formName}]\r\nCaption=Form1 ({$projId})\r\nBackColor=1973790\r\nForeColor=16777215\r\nLeft=80\r\nTop=60\r\nClientWidth=460\r\nClientHeight=260\r\nMDIChild=1\r\nDarkMode=1\r\n";

        $cvbfJson = json_encode(array(
            'cookie_header'       => array('format' => 'CVBPHP-RUNTIME-CVBF-1.4', 'form_name' => $formName),
            'calculated_geometry' => array('left' => 80, 'top' => 60, 'client_width' => 460, 'client_height' => 260, 'outer_width' => 476, 'outer_height' => 300, 'window_state' => 0),
            'controls'            => array(),
        ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\r\n";

        $codePhp = "<?php\r\ndeclare(strict_types=1);\r\n\r\nfunction {$formName}_OnEvent(object \$DLL, object \$form, string \$eventName, array \$args = array()): mixed\r\n{\r\n    \$fn = '{$formName}_' . \$eventName;\r\n    return function_exists(\$fn) ? \$fn(\$DLL, \$form, ...\$args) : null;\r\n}\r\n\r\nfunction {$formName}_Load(object \$DLL, object \$form): void\r\n{\r\n}\r\n";

        $procPath = $projDir . DIRECTORY_SEPARATOR . $formName . '.proc.ini';
        file_put_contents($procPath, $procIni, LOCK_EX);
        file_put_contents($projDir . DIRECTORY_SEPARATOR . $formName . '.ini', $masterIni, LOCK_EX);
        file_put_contents($projDir . DIRECTORY_SEPARATOR . $formName . '.cvbf', $cvbfJson, LOCK_EX);
        file_put_contents($projDir . DIRECTORY_SEPARATOR . $formName . '.code.php', $codePhp, LOCK_EX);

        return $procPath;
    }
}
