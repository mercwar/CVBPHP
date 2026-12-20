<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbCodeEditorWindow.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbFormDesignerWindow.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbWindowBrowser.php';

class CvbMenuFileNav
{
    public const WM_MDINEXT      = 0x0224;
    public const WM_MDIDESTROY   = 0x0221;
    public const WM_MDIGETACTIVE = 0x0229;

    public static function promptOpenAnyFile(object $ideForm, bool $asDesigner = false): void
    {
        $filter = $asDesigner
            ? "Form & Resource INI (*.ini;*.cvbf)\0*.ini;*.cvbf\0All Files (*.*)\0*.*\0\0"
            : "All Supported (*.php;*.ini;*.avis;*.json;*.cvbf)\0*.php;*.ini;*.avis;*.json;*.cvbf\0All Files (*.*)\0*.*\0\0";

        $title  = $asDesigner ? 'Open Form Designer / Resource' : 'Open File in Individual Code Window';
        $init   = dirname(__DIR__);
        $picked = self::runCommonFileDialog($ideForm, false, $filter, $init, $title);

        if ($picked === '' || !is_file($picked)) {
            return;
        }

        if ($asDesigner && str_ends_with(strtolower($picked), '.ini')) {
            CvbFormDesignerWindow::openDesignerForIni($ideForm, $picked);
        } else {
            CvbCodeEditorWindow::openFileWindow($ideForm, $picked, 1);
        }
        CvbWindowBrowser::refreshIcons($ideForm->bridge);
    }

    public static function saveActiveScintillaWindow(object $ideForm, bool $promptSaveAs = false): bool
    {
        $bridge     = $ideForm->bridge;
        $hwndClient = (int) ($ideForm->hwndMdiClient ?? 0);
        if ($hwndClient === 0) {
            return false;
        }

        $hwndActive = (int) $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndClient, self::WM_MDIGETACTIVE, 0, 0));
        $hwndFocus  = (int) $bridge->callWin32('user32.dll', 'GetFocus', array());
        $targetKey  = null;
        $targetMeta = null;

        foreach (CvbWindowTracker::$windows as $key => $meta) {
            $hWin = (int) ($meta['hwnd'] ?? 0);
            $hEd  = (int) ($meta['hwndEditor'] ?? 0);
            if ($hEd === 0) {
                continue;
            }
            if ($hWin === $hwndActive || $hEd === $hwndFocus || ($hwndFocus !== 0 && $bridge->callWin32('user32.dll', 'IsChild', array($hWin, $hwndFocus)) !== 0)) {
                $targetKey  = $key;
                $targetMeta = $meta;
                $hwndActive = $hWin;
                break;
            }
        }

        // Handle Save / Save As when a Form Designer is active instead of a code window
        if ($targetMeta === null) {
            if (class_exists('CvbFormDesignerWindow') && CvbFormDesignerWindow::$activeDesigner !== null) {
                $des     = CvbFormDesignerWindow::$activeDesigner;
                $iniSave = $des->iniPath;
                if ($promptSaveAs || $iniSave === '') {
                    $chosen = self::runCommonFileDialog(
                        $ideForm,
                        true,
                        array('Form INI (*.ini)' => '*.ini', 'All Files (*.*)' => '*.*'),
                        dirname($iniSave !== '' ? $iniSave : __DIR__),
                        'Save Form As',
                        $iniSave !== '' ? basename($iniSave) : 'frmMain.ini'
                    );
                    if ($chosen === '') {
                        return false;
                    }
                    $iniSave      = $chosen;
                    $des->iniPath = $iniSave;
                }
                CvbFormDesignerWindow::writeIniViaAvisFio($des->bridge, $iniSave, $des->sections);
                $bridge->pushControlTextToWin32($ideForm, 'lblActiveDoc', 'Saved Form: ' . $iniSave);
            }
            CvbProjectSession::saveFullSnapshot($ideForm);
            return true;
        }

        $hwndSci  = (int) $targetMeta['hwndEditor'];
        $savePath = (string) ($targetMeta['filePath'] ?? '');

        if ($promptSaveAs || $savePath === '') {
            $defaultName = ($savePath !== '') ? basename($savePath) : 'frmMain.code.php';
            $initDir     = ($savePath !== '') ? dirname($savePath) : (dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data');
            $chosen      = self::runCommonFileDialog(
                $ideForm,
                true,
                array(
                    'All Files (*.*)'     => '*.*',
                    'PHP Files (*.php)'   => '*.php',
                    'INI Files (*.ini)'   => '*.ini',
                    'AVIS Scripts (*.avis)' => '*.avis',
                ),
                $initDir,
                'Save File As',
                $defaultName
            );
            if ($chosen === '') {
                return false;
            }
            $savePath = $chosen;
            if ($targetKey !== null && isset(CvbWindowTracker::$windows[$targetKey])) {
                CvbWindowTracker::$windows[$targetKey]['filePath'] = $savePath;
            }
        }

        $maxBytes = 524288;
        $bufPtr   = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array($maxBytes));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', array($bufPtr, $maxBytes));

        $len = (int) $bridge->callRedist('avis_rich.dll', 'AvisRich_GetTextA', array($hwndSci, $bufPtr, $maxBytes));
        if ($len <= 0) {
            $len = (int) $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndSci, 0x000D, $maxBytes, $bufPtr));
        }

        $txt = '';
        if ($len > 0) {
            for ($i = 0; $i < $len; $i += 4) {
                $word = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($bufPtr, $i));
                for ($b = 0; $b < 4 && ($i + $b) < $len; $b++) {
                    $byte = ($word >> ($b * 8)) & 0xFF;
                    if ($byte === 0) {
                        break 2;
                    }
                    $txt .= chr($byte);
                }
            }
        }
        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($bufPtr));

        $bridge->callRedist('avis_fio.dll', 'AvisFio_WriteAllUtf8A', array($savePath, $txt, strlen($txt)));
        file_put_contents($savePath, $txt, LOCK_EX);

        $bridge->callWin32('user32.dll', 'SetWindowTextA', array($hwndActive, basename($savePath) . ' - ' . dirname($savePath)));
        $bridge->pushControlTextToWin32($ideForm, 'lblActiveDoc', 'Saved: ' . $savePath);

        if (isset($ideForm->tabSidebar) && $ideForm->tabSidebar instanceof CvbTabDockSidebar) {
            $hwndFrame = (int) ($ideForm->hwndMdiFrame ?? $ideForm->hwnd);
            $ideForm->tabSidebar->hydrateAllTrees($hwndFrame);
        }

        CvbProjectSession::saveFullSnapshot($ideForm);
        return true;
    }


    public static function closeActiveMdiChild(object $ideForm): void
    {
        $bridge     = $ideForm->bridge;
        $hwndClient = (int) ($ideForm->hwndMdiClient ?? 0);
        if ($hwndClient === 0) {
            return;
        }

        $hwndActive = $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndClient, self::WM_MDIGETACTIVE, 0, 0));
        if ($hwndActive !== 0 && isset($ideForm->runtimeChildWindows[$hwndActive])) {
            $winObj = $ideForm->runtimeChildWindows[$hwndActive];
            $winObj->saveCookie();
            unset($ideForm->runtimeChildWindows[$hwndActive]);
            $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndClient, self::WM_MDIDESTROY, $hwndActive, 0));
            CvbWindowBrowser::refreshIcons($bridge);
        }
    }

    public static function closeAllMdiChildren(object $ideForm): void
    {
        $bridge     = $ideForm->bridge;
        $hwndClient = (int) ($ideForm->hwndMdiClient ?? 0);
        if ($hwndClient === 0) {
            return;
        }

        foreach (array_keys($ideForm->runtimeChildWindows ?? array()) as $hChild) {
            $winObj = $ideForm->runtimeChildWindows[$hChild];
            $winObj->saveCookie();
            unset($ideForm->runtimeChildWindows[$hChild]);
            $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndClient, self::WM_MDIDESTROY, (int) $hChild, 0));
        }
        CvbWindowBrowser::refreshIcons($bridge);
    }

    public static function cycleMdiWindow(object $ideForm, bool $previous = false): void
    {
        $bridge     = $ideForm->bridge;
        $hwndClient = (int) ($ideForm->hwndMdiClient ?? 0);
        if ($hwndClient === 0) {
            return;
        }

        $hwndActive = $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndClient, self::WM_MDIGETACTIVE, 0, 0));
        $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndClient, self::WM_MDINEXT, $hwndActive, $previous ? 1 : 0));
    }

    public static function addProjectUnit(object $ideForm, string $kind): void
    {
        $rel     = CvbProjectFileOps::getActiveProjectRelPath();
        $projDir = dirname(dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $rel));
        if (!is_dir($projDir)) {
            $projDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'TestPad';
        }

        $stamp = date('His');
        if ($kind === 'form') {
            $fName   = 'frmUnit_' . $stamp;
            $iniPath = $projDir . DIRECTORY_SEPARATOR . $fName . '.ini';
            $phpPath = $projDir . DIRECTORY_SEPARATOR . $fName . '.code.php';

            $iniText = "[Attributes]\r\nCVB_Name={$fName}\r\nCVB_ZeroFFI=1\r\n\r\n[{$fName}]\r\nCaption={$fName}\r\nBackColor=1973790\r\nForeColor=16777215\r\nLeft=90\r\nTop=70\r\nClientWidth=420\r\nClientHeight=220\r\nMDIChild=1\r\n";
            $phpText = "<?php\r\ndeclare(strict_types=1);\r\n\r\nfunction {$fName}_OnEvent(object \$DLL, object \$form, string \$eventName, array \$args = array()): mixed\r\n{\r\n    \$fn = '{$fName}_' . \$eventName;\r\n    return function_exists(\$fn) ? \$fn(\$DLL, \$form, ...\$args) : null;\r\n}\r\n\r\nfunction {$fName}_Load(object \$DLL, object \$form): void\r\n{\r\n}\r\n";

            $ideForm->bridge->callRedist('avis_fio.dll', 'AvisFio_WriteAllUtf8A', array($iniPath, $iniText, strlen($iniText)));
            $ideForm->bridge->callRedist('avis_fio.dll', 'AvisFio_WriteAllUtf8A', array($phpPath, $phpText, strlen($phpText)));

            $hwndFrame = (int) ($ideForm->hwndMdiFrame ?? $ideForm->hwnd);
            $ideForm->tabSidebar->hydrateAllTrees($hwndFrame);
            CvbFormDesignerWindow::openDesignerForIni($ideForm, $iniPath);
            CvbCodeEditorWindow::openFileWindow($ideForm, $phpPath, 1);
        } elseif ($kind === 'class') {
            $cName   = 'clsModule_' . $stamp;
            $phpPath = $projDir . DIRECTORY_SEPARATOR . $cName . '.php';
            $phpText = "<?php\r\ndeclare(strict_types=1);\r\n\r\nclass {$cName}\r\n{\r\n    public function __construct()\r\n    {\r\n    }\r\n}\r\n";
            $ideForm->bridge->callRedist('avis_fio.dll', 'AvisFio_WriteAllUtf8A', array($phpPath, $phpText, strlen($phpText)));

            $hwndFrame = (int) ($ideForm->hwndMdiFrame ?? $ideForm->hwnd);
            $ideForm->tabSidebar->hydrateAllTrees($hwndFrame);
            CvbCodeEditorWindow::openFileWindow($ideForm, $phpPath, 5);
        } else {
            $mName   = 'modHelper_' . $stamp;
            $phpPath = $projDir . DIRECTORY_SEPARATOR . $mName . '.php';
$phpText = "<?php\r\ndeclare(strict_types=1);\r\n\r\nfunction {$mName}_Main(object $DLL, object $form): void\r\n{\r\n}\r\n";
$ideForm->bridge->callRedist('avis_fio.dll', 'AvisFio_WriteAllUtf8A', array($phpPath, $phpText, strlen($phpText)));
$hwndFrame = (int) ($ideForm->hwndMdiFrame ?? $ideForm->hwnd);
$ideForm->tabSidebar->hydrateAllTrees($hwndFrame);
CvbCodeEditorWindow::openFileWindow($ideForm, $phpPath, 5);
}
CvbWindowBrowser::refreshIcons($ideForm->bridge);
}
public static function runCommonFileDialog(
object $ideForm,
bool $isSave,
string $filterStr,
string $initDir,
string $titleStr
): string {
$bridge  = $ideForm->bridge;
$ofnSize = 152;
$ofnPtr  = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array($ofnSize));
$bufSize = 520;
$fileBuf = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array($bufSize));
$bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', array($ofnPtr, $ofnSize));
$bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', array($fileBuf, $bufSize));
$filterPtr  = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Utf8Alloc', array($filterStr));
$initDirPtr = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Utf8Alloc', array($initDir));
$titlePtr   = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Utf8Alloc', array($titleStr));
$flags      = $isSave ? 0x0000080A : 0x00001808;
$bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', array($ofnPtr, 0, $ofnSize));
$bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI64', array($ofnPtr, 8, (int) ($ideForm->hwndMdiFrame ?? $ideForm->hwnd)));
$bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI64', array($ofnPtr, 24, $filterPtr));
$bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI64', array($ofnPtr, 48, $fileBuf));
$bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', array($ofnPtr, 56, $bufSize));
$bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI64', array($ofnPtr, 72, $initDirPtr));
$bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI64', array($ofnPtr, 80, $titlePtr));
$bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', array($ofnPtr, 88, $flags));
$fn       = $isSave ? 'GetSaveFileNameA' : 'GetOpenFileNameA';
$ok       = $bridge->callWin32('comdlg32.dll', $fn, array($ofnPtr));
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
return $selected;
}
}