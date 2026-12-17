<?php
class AvisStudioKernelBar {
    /**
    * Executes a command from the bottom Kernel/PHP input bar:
    * - Prefix "php:" -> Runs via AvisPhp::evalAndCapture()
    * - Prefix "batch:" -> Runs a saved SQL batch script via AvisDos::runDbBatch()
    * - Prefix "msvc:" -> Runs inside the initialized x64 VS toolchain via AvisMsvc::execTool()
    * - Anything else -> Pipes straight to cmd.exe via AvisDos::pipeExec()
    */
    public static function executeCommand(AvisFormContext $DLL): void {
        $raw = trim($DLL->getText('txtKernelCmd'));
        if ($raw === '') {
            AvisStudioConnector::setStatus($DLL, 'Enter a DOS, php:, msvc:, or batch: command.');
            return;
        }
        AvisStudioConnector::appendLog($DLL, "> {$raw
    }
    ");
    if (stripos($raw, 'php:') === 0) {
        $code = trim(substr($raw, 4));
        $out = AvisPhp::evalAndCapture($DLL, $code);
        AvisStudioConnector::appendLog($DLL, $out !== '' ? $out : '(PHP executed with no output)');
        AvisStudioConnector::setStatus($DLL, 'Executed inline PHP snippet.');
        return;
    }
    if (stripos($raw, 'batch:') === 0) {
        $rest = trim(substr($raw, 6));
        $parts = explode(' ', $rest, 2);
        $name = $parts[0] ?? '';
        $args = $parts[1] ?? '';
        $out = AvisDos::runDbBatch($DLL, $name, $args);
        AvisStudioConnector::appendLog($DLL, $out !== '' ? $out : "(Batch '{$name
    }
    ' finished)");
    AvisStudioConnector::setStatus($DLL, "Ran DB Batch: {$name
}

");
return;
}

if (stripos($raw, 'msvc:') === 0) {
    $cmd = trim(substr($raw, 5));
    $out = AvisMsvc::execTool($DLL, $cmd);
    AvisStudioConnector::appendLog($DLL, $out !== '' ? $out : '(MSVC tool finished)');
    AvisStudioConnector::setStatus($DLL, 'Executed MSVC x64 tool command.');
    return;
}

$out = AvisDos::pipeExec($DLL, $raw);
AvisStudioConnector::appendLog($DLL, $out !== '' ? $out : '(Command finished with no output)');
AvisStudioConnector::setStatus($DLL, 'Kernel command completed.');
}

/**
* Seeds a complete multi-file Native CVBPHP Extension DLL project (.h + .c + .def)
* directly inside AvisSession SQL storage so you can compile new ext\ DLLs from the IDE.
*/
public static function createSdkDllTemplate(AvisFormContext $DLL, string $modName = 'avis_custom'): void {
    $projName = 'Ext_' . $modName;
    $header = "#pragma once\r\n#include <windows.h>\r\n#include <stdint.h>\r\n\r\n#ifdef __cplusplus\r\nextern \"C\" {\r\n#endif\r\n\r\n__declspec(dllexport) int AvisCustom_IsReady(void);\r\n__declspec(dllexport) int AvisCustom_EchoW(const wchar_t* wIn, wchar_t* outBuf, int maxChars);\r\n\r\n#ifdef __cplusplus\r\n}\r\n#endif\r\n";
    $source = "#include \"{$modName
}

.h\"\r\n\r\nBOOL WINAPI DllMain(HINSTANCE hInst, DWORD reason, LPVOID reserved)\r\n{\r\n return TRUE;\r\n}\r\n\r\nint AvisCustom_IsReady(void)\r\n{\r\n return 1;\r\n}\r\n\r\nint AvisCustom_EchoW(const wchar_t* wIn, wchar_t* outBuf, int maxChars)\r\n{\r\n if (!wIn || !outBuf || maxChars <= 0) return 0;\r\n lstrcpynW(outBuf, wIn, maxChars);\r\n return lstrlenW(outBuf);\r\n}\r\n";
$defFile = "LIBRARY {$modName
}

\r\nEXPORTS\r\n AvisCustom_IsReady\r\n AvisCustom_EchoW\r\n";
AvisSession::saveProjectMeta($DLL, $projName, 'dll', '/nologo /O2 /W3 /MD', 'user32.lib kernel32.lib');
AvisSession::saveProjectUnit($DLL, $projName, "{$modName
}

.h", $header, 'cpp');
AvisSession::saveProjectUnit($DLL, $projName, "{$modName
}

.c", $source, 'cpp');
AvisSession::saveProjectUnit($DLL, $projName, "{$modName
}

.def", $defFile, 'cpp');
AvisStudioControls::reloadProjectCombo($DLL);
AvisStudioWorkspace::refreshTree($DLL);
AvisStudioWorkspace::openUnit($DLL, $projName, "{$modName
}

.c");
AvisStudioControls::loadActiveProjectSettings($DLL);
AvisStudioConnector::appendLog($DLL, "[TEMPLATE] Created 3-file SDK DLL project '{$projName
}

' ({$modName
}

.h / .c / .def)");
AvisStudioConnector::setStatus($DLL, "Loaded SDK DLL Template: {$projName
}

");
}

}
