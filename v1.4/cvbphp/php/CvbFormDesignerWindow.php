<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbWindowTracker.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbCodeEditorWindow.php';

class CvbFormDesignerWindow
{
    public static ?object $activeDesigner = null;
    public static string $selectedToolboxControl = 'CommandButton';

    public static function openDesignerForIni(object $ideForm, string $iniOrProcPath): int
    {
        if (!is_file($iniOrProcPath)) {
            return 0;
        }

        $iniPath = $iniOrProcPath;
        if (str_ends_with(strtolower($iniOrProcPath), '.proc.ini')) {
            $base    = substr($iniOrProcPath, 0, -9);
            $iniPath = $base . '.ini';
        }
        if (!is_file($iniPath)) {
            return 0;
        }

        $bridge     = $ideForm->bridge;
        $hwndClient = (int) ($ideForm->hwndMdiClient ?? 0);
        if ($hwndClient === 0) {
            return 0;
        }

        $winKey   = 'designer::' . strtolower(str_replace('/', '\\', $iniPath));
        $existing = CvbWindowTracker::findByKey($bridge, $winKey);
        if ($existing !== null) {
            $hwndChild = (int) $existing['hwnd'];
            CvbWindowTracker::activateWindow($bridge, $hwndClient, $hwndChild);
            return $hwndChild;
        }

        $sections = CvbWin32Bridge::parseMenuIniFile($iniPath);
        $formName = (string) ($sections['Attributes']['CVB_Name'] ?? pathinfo($iniPath, PATHINFO_FILENAME));
        $formSec  = is_array($sections[$formName] ?? null) ? $sections[$formName] : array();

        $cW     = max(260, (int) ($formSec['ClientWidth'] ?? 440));
        $cH     = max(180, (int) ($formSec['ClientHeight'] ?? 220));
        $hInst  = $bridge->callWin32('kernel32.dll', 'GetModuleHandleA', array(0));
        $procId = 14000 + count(CvbWindowTracker::$windows);

        $hwndChild = $bridge->callWin32('user32.dll', 'CreateWindowExA', array(
            CvbWin32Bridge::WS_EX_MDICHILD,
            'STATIC',
            "{$formName} (Form Designer) - " . basename($iniPath),
            CvbWin32Bridge::WS_CHILD | CvbWin32Bridge::WS_OVERLAPPEDWINDOW | CvbWin32Bridge::WS_CLIPCHILDREN | CvbWin32Bridge::SS_NOTIFY,
            50,
            35,
            $cW + 16,
            $cH + 38,
            $hwndClient,
            $procId,
            $hInst,
            0,
        ));

        if ($hwndChild === 0) {
            return 0;
        }

        $designerObj = new class($ideForm->DLL, $formName, $bridge, $hwndChild, $iniPath, $winKey, $sections) {
            public object $DLL;
            public string $name;
            public CvbWin32Bridge $bridge;
            public int $hwnd;
            public string $iniPath;
            public string $winKey;
            public array $sections;
            public array $properties = array();
            public array $controls = array();
            public array $childHwnds = array();
            public array $propertyLineMap = array();

            public function __construct(
                object $DLL,
                string $name,
                CvbWin32Bridge $bridge,
                int $hwnd,
                string $iniPath,
                string $winKey,
                array $sections
            ) {
                $this->DLL      = $DLL;
                $this->name     = $name;
                $this->bridge   = $bridge;
                $this->hwnd     = $hwnd;
                $this->iniPath  = $iniPath;
                $this->winKey   = $winKey;
                $this->sections = $sections;
            }

            public function saveCookie(): void
            {
                CvbWindowTracker::unregister($this->bridge, $this->winKey);
                if (CvbFormDesignerWindow::$activeDesigner === $this) {
                    CvbFormDesignerWindow::$activeDesigner = null;
                }
            }
        };

        self::hydrateDesignerControls($designerObj);
        self::$activeDesigner                     = $designerObj;
        $ideForm->runtimeChildWindows[$hwndChild] = $designerObj;

        $bridge->callWin32('user32.dll', 'ShowWindow', array($hwndChild, 1));
        $bridge->callWin32('user32.dll', 'UpdateWindow', array($hwndChild));

        CvbWindowTracker::register($bridge, $winKey, "{$formName} [Designer]", 'designer', $iniPath, $hwndChild, 0, 'designer');
        CvbWindowTracker::activateWindow($bridge, $hwndClient, $hwndChild);

        if (isset($ideForm->tabSidebar) && $ideForm->tabSidebar instanceof CvbTabDockSidebar) {
            $ideForm->tabSidebar->refreshPropertiesForForm($designerObj);
        }

        return $hwndChild;
    }

    public static function placeToolOnActiveDesigner(object $ideForm, string $toolType = '', int $x = 24, int $y = 24): bool
    {
        $designer = self::$activeDesigner;
        if ($designer === null || $designer->hwnd === 0) {
            return false;
        }

        if ($toolType !== '') {
            self::$selectedToolboxControl = $toolType;
        }
        $type = self::$selectedToolboxControl;
        if ($type === '' || $type === 'Pointer') {
            return false;
        }

        $prefixMap = array(
            'Label'         => 'lbl',
            'TextBox'       => 'txt',
            'CommandButton' => 'cmd',
            'CheckBox'      => 'chk',
            'OptionButton'  => 'opt',
            'ListBox'       => 'lst',
            'ComboBox'      => 'cbo',
            'Frame'         => 'fra',
            'Timer'         => 'tmr',
        );
        $prefix = $prefixMap[$type] ?? 'ctl';
        $idx    = count($designer->controls) + 1;
        $cName  = $prefix . $type . $idx;

        $offsetY = $y + (($idx - 1) * 38);
        $w       = ($type === 'TextBox' || $type === 'Label') ? 180 : 130;
        $h       = ($type === 'ListBox' || $type === 'Frame') ? 72 : 30;

        $designer->sections[$cName] = array(
            'Type'    => 'CVB.' . $type,
            'Caption' => $cName,
            'Text'    => $cName,
            'Left'    => (string) $x,
            'Top'     => (string) $offsetY,
            'Width'   => (string) $w,
            'Height'  => (string) $h,
        );

        self::writeIniViaAvisFio($designer->bridge, $designer->iniPath, $designer->sections);
        self::hydrateDesignerControls($designer);

        $designer->bridge->callWin32('user32.dll', 'InvalidateRect', array($designer->hwnd, 0, 1));
        $designer->bridge->callWin32('user32.dll', 'UpdateWindow', array($designer->hwnd));

        if (isset($ideForm->tabSidebar) && $ideForm->tabSidebar instanceof CvbTabDockSidebar) {
            $ideForm->tabSidebar->refreshPropertiesForForm($designer);
        }

        return true;
    }

    public static function hydrateDesignerControls(object $designer): void
    {
        $bridge = $designer->bridge;
        foreach ($designer->childHwnds as $oldHwnd) {
            if ($oldHwnd !== 0 && $bridge->callWin32('user32.dll', 'IsWindow', array($oldHwnd)) !== 0) {
                $bridge->callWin32('user32.dll', 'DestroyWindow', array($oldHwnd));
            }
        }
        $designer->childHwnds      = array();
        $designer->controls        = array();
        $designer->propertyLineMap = self::scanIniLineNumbers($designer->iniPath);

        $formSec = is_array($designer->sections[$designer->name] ?? null) ? $designer->sections[$designer->name] : array();
        $designer->properties = $formSec;

        $hInst  = $bridge->callWin32('kernel32.dll', 'GetModuleHandleA', array(0));
        $ctrlId = 14500;

        foreach ($designer->sections as $secName => $props) {
            if ($secName === 'Attributes' || $secName === $designer->name || str_starts_with($secName, 'Menu')) {
                continue;
            }
            if (!is_array($props)) {
                continue;
            }

            $cvbType = (string) ($props['Type'] ?? '');
            $wClass  = 'STATIC';
            if (str_contains($cvbType, 'TextBox') || str_starts_with($secName, 'txt')) {
                $wClass = 'EDIT';
            } elseif (str_contains($cvbType, 'Button') || str_contains($cvbType, 'Check') || str_starts_with($secName, 'cmd')) {
                $wClass = 'BUTTON';
            } elseif (str_contains($cvbType, 'ListBox') || str_starts_with($secName, 'lst')) {
                $wClass = 'LISTBOX';
            } elseif (str_contains($cvbType, 'ComboBox') || str_starts_with($secName, 'cbo')) {
                $wClass = 'COMBOBOX';
            }

            $x   = (int) ($props['Left'] ?? 20);
            $y   = (int) ($props['Top'] ?? 20);
            $w   = max(24, (int) ($props['Width'] ?? 140));
            $h   = max(18, (int) ($props['Height'] ?? 28));
            $txt = (string) ($props['Caption'] ?? ($props['Text'] ?? $secName));

            $style = CvbWin32Bridge::WS_CHILD | CvbWin32Bridge::WS_VISIBLE | CvbWin32Bridge::WS_BORDER;
            if ($wClass === 'STATIC') {
                $style |= CvbWin32Bridge::SS_NOTIFY;
            }

            $hwndCtrl = $bridge->callWin32('user32.dll', 'CreateWindowExA', array(
                0,
                $wClass,
                $txt,
                $style,
                $x,
                $y,
                $w,
                $h,
                $designer->hwnd,
                $ctrlId++,
                $hInst,
                0,
            ));

            $designer->childHwnds[$secName] = $hwndCtrl;
            $designer->controls[$secName]   = array(
                'win_class' => $wClass,
                'proc_id'   => $ctrlId,
                'rect'      => array('x' => $x, 'y' => $y, 'w' => $w, 'h' => $h),
                'Text'      => $txt,
                'Caption'   => $txt,
                'ini_path'  => $designer->iniPath,
                'ini_line'  => (int) ($designer->propertyLineMap[$secName] ?? 1),
            );
        }
    }
public static function writeIniViaAvisFio(CvbWin32Bridge $bridge, string $iniPath, array $sections): void
{
$out = '';
foreach ($sections as $secName => $kv) {
$out .= "[{$secName}]\r\n";
foreach ($kv as $k => $v) {
$out .= "{$k}={$v}\r\n";
}
$out .= "\r\n";
}
$res = (int) $bridge->callRedist('avis_fio.dll', 'AvisFio_WriteAllUtf8A', array(
$iniPath,
$out,
strlen($out),
));
if ($res === 0) {
file_put_contents($iniPath, $out, LOCK_EX);
}
}
/**
* @return array<string, int>
*/
public static function scanIniLineNumbers(string $iniPath): array
{
$map = array();
if (!is_file($iniPath)) {
return $map;
}
$lines   = file($iniPath, FILE_IGNORE_NEW_LINES) ?: array();
$currSec = '';
foreach ($lines as $idx => $line) {
$lineNum = $idx + 1;
$trim    = trim($line);
if ($trim === '' || $trim[0] === ';') {
continue;
}
if ($trim[0] === '[' && str_ends_with($trim, ']')) {
$currSec       = trim(substr($trim, 1, -1));
$map[$currSec] = $lineNum;
continue;
}
if ($currSec !== '' && str_contains($trim, '=')) {
[$k] = explode('=', $trim, 2);
$map[$currSec . '.' . trim($k)] = $lineNum;
}
}
return $map;
}
}
