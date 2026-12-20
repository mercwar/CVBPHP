<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbWindowTracker.php';

class CvbCodeEditorWindow
{
    public const SCI_SETTEXT          = 2181;
    public const SCI_GOTOLINE         = 2024;
    public const SCI_SETMARGINTYPEN   = 2240;
    public const SCI_SETMARGINWIDTHN  = 2242;
    public const SCI_STYLESETBACK     = 2052;
    public const SCI_STYLESETFORE     = 2051;
    public const SCI_STYLESETFONT     = 2056;
    public const SCI_STYLESETSIZE     = 2055;
    public const SCI_STYLECLEARALL    = 2050;
    public const SCI_SETCARETFORE     = 2069;
    public const STYLE_DEFAULT        = 32;
    public const SC_MARGIN_NUMBER     = 1;

    public const EM_SETSEL            = 0x00B1;
    public const EM_SCROLLCARET       = 0x00B7;
    public const EM_LINEINDEX         = 0x00BB;

    private static bool $sciBooted = false;

    /**
     * Opens $filePath in its own individual MDI Child window (never creates tabs),
     * focuses it via CvbWindowTracker, and scrolls to $line (1-based) if > 0.
     */
    public static function openFileWindow(object $ideForm, string $filePath, int $line = 0): int
    {
        if (!is_file($filePath)) {
            return 0;
        }

        $bridge     = $ideForm->bridge;
        $hwndClient = (int) ($ideForm->hwndMdiClient ?? 0);
        if ($hwndClient === 0) {
            return 0;
        }

        $ext      = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $iconType = in_array($ext, array('ini', 'json', 'cvbf', 'frx', 'dat'), true) ? 'resource' : 'code';
        $winKey   = 'file::' . strtolower(str_replace('/', '\\', $filePath));

        // Reuse existing MDI child window if already open
        $existing = CvbWindowTracker::findByKey($bridge, $winKey);
        if ($existing !== null) {
            $hwndChild  = (int) $existing['hwnd'];
            $hwndEditor = (int) $existing['hwndEditor'];
            CvbWindowTracker::activateWindow($bridge, $hwndClient, $hwndChild);
            if ($line > 0) {
                self::gotoLine($bridge, $hwndEditor, $line);
            }
            $ideForm->activeEditorFile = $filePath;
            return $hwndChild;
        }

        self::ensureScintillaLoaded($bridge);

        $hInst   = $bridge->callWin32('kernel32.dll', 'GetModuleHandleA', array(0));
        $offset  = (count(CvbWindowTracker::getLiveWindows($bridge)) % 8) * 26;
        $title   = basename($filePath) . ' [' . strtoupper($ext) . '] - ' . dirname($filePath);
        $procId  = 12000 + count(CvbWindowTracker::$windows);

        $hwndChild = $bridge->callWin32('user32.dll', 'CreateWindowExA', array(
            CvbWin32Bridge::WS_EX_MDICHILD,
            'STATIC',
            $title,
            CvbWin32Bridge::WS_CHILD | CvbWin32Bridge::WS_OVERLAPPEDWINDOW | CvbWin32Bridge::WS_CLIPCHILDREN | CvbWin32Bridge::SS_NOTIFY,
            30 + $offset,
            24 + $offset,
            720,
            460,
            $hwndClient,
            $procId,
            $hInst,
            0,
        ));

        if ($hwndChild === 0) {
            return 0;
        }

        $rectPtr   = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(16));
        [$cw, $ch] = $bridge->eventLoop->dragSizer->readClientSize($hwndChild, $rectPtr);
        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($rectPtr));

        // Try Scintilla first, then RichEdit, then Win32 EDIT
        $hwndEditor = $bridge->callWin32('user32.dll', 'CreateWindowExA', array(
            0,
            'Scintilla',
            '',
            CvbWin32Bridge::WS_CHILD | CvbWin32Bridge::WS_VISIBLE | CvbWin32Bridge::WS_VSCROLL | CvbWin32Bridge::WS_HSCROLL,
            0,
            0,
            max(200, $cw),
            max(140, $ch),
            $hwndChild,
            $procId + 1,
            $hInst,
            0,
        ));

        $isScintilla = ($hwndEditor !== 0);
        if (!$isScintilla) {
            $bridge->callWin32('kernel32.dll', 'LoadLibraryA', array('Msftedit.dll'));
            $editStyle  = CvbWin32Bridge::WS_CHILD
                | CvbWin32Bridge::WS_VISIBLE
                | CvbWin32Bridge::WS_VSCROLL
                | CvbWin32Bridge::WS_HSCROLL
                | CvbWin32Bridge::ES_MULTILINE
                | CvbWin32Bridge::ES_AUTOVSCROLL
                | CvbWin32Bridge::ES_AUTOHSCROLL
                | CvbWin32Bridge::ES_WANTRETURN;

            $hwndEditor = $bridge->callWin32('user32.dll', 'CreateWindowExA', array(
                0,
                'RICHEDIT50W',
                '',
                $editStyle,
                0,
                0,
                max(200, $cw),
                max(140, $ch),
                $hwndChild,
                $procId + 1,
                $hInst,
                0,
            ));

            if ($hwndEditor === 0) {
                $hwndEditor = $bridge->callWin32('user32.dll', 'CreateWindowExA', array(
                    0,
                    'EDIT',
                    '',
                    $editStyle,
                    0,
                    0,
                    max(200, $cw),
                    max(140, $ch),
                    $hwndChild,
                    $procId + 1,
                    $hInst,
                    0,
                ));
            }
        }

        $rawContent = (string) @file_get_contents($filePath);
        if ($isScintilla) {
            self::configureDarkScintilla($bridge, $hwndEditor, $rawContent);
        } else {
            $winText = str_replace(array("\r\n", "\n"), "\r\n", $rawContent);
            $bridge->callWin32('user32.dll', 'SetWindowTextA', array($hwndEditor, $winText));
        }

        $bridge->callWin32('user32.dll', 'ShowWindow', array($hwndChild, 1));
        $bridge->callWin32('user32.dll', 'UpdateWindow', array($hwndChild));

        $winObj = new class($ideForm->DLL, basename($filePath), $bridge, $hwndChild, $hwndEditor, $filePath, $winKey, $isScintilla) {
            public object $DLL;
            public string $name;
            public CvbWin32Bridge $bridge;
            public int $hwnd;
            public int $hwndEditor;
            public string $filePath;
            public string $winKey;
            public bool $isScintilla;
            public array $properties = array('BackColor' => 1973790);

            public function __construct(
                object $DLL,
                string $name,
                CvbWin32Bridge $bridge,
                int $hwnd,
                int $hwndEditor,
                string $filePath,
                string $winKey,
                bool $isScintilla
            ) {
                $this->DLL         = $DLL;
                $this->name        = $name;
                $this->bridge      = $bridge;
                $this->hwnd        = $hwnd;
                $this->hwndEditor  = $hwndEditor;
                $this->filePath    = $filePath;
                $this->winKey      = $winKey;
                $this->isScintilla = $isScintilla;
            }

            public function saveCookie(): void
            {
                CvbWindowTracker::unregister($this->winKey);
            }
        };

        $ideForm->runtimeChildWindows[$hwndChild] = $winObj;
        $ideForm->activeEditorFile                = $filePath;

        CvbWindowTracker::register($winKey, basename($filePath), $iconType, $filePath, $hwndChild, $hwndEditor, $iconType);
        CvbWindowTracker::activateWindow($bridge, $hwndClient, $hwndChild);

        if ($line > 0) {
            self::gotoLine($bridge, $hwndEditor, $line);
        }

        return $hwndChild;
    }

    public static function gotoLine(CvbWin32Bridge $bridge, int $hwndEditor, int $lineOneBased): void
    {
        if ($hwndEditor === 0 || $lineOneBased <= 0) {
            return;
        }
        $zeroLine = max(0, $lineOneBased - 1);

        // Try Scintilla SCI_GOTOLINE (2024)
        $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndEditor, self::SCI_GOTOLINE, $zeroLine, 0));

        // Also send RichEdit / EDIT EM_LINEINDEX + EM_SETSEL + EM_SCROLLCARET
        $charIdx = $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndEditor, self::EM_LINEINDEX, $zeroLine, 0));
        if ($charIdx >= 0) {
            $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndEditor, self::EM_SETSEL, $charIdx, $charIdx));
            $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndEditor, self::EM_SCROLLCARET, 0, 0));
        }

        $bridge->callWin32('user32.dll', 'SetFocus', array($hwndEditor));
    }

    public static function syncEditorToChildSize(CvbWin32Bridge $bridge, int $hwndChild, int $hwndEditor, int $rectPtr): void
    {
        if ($hwndChild === 0 || $hwndEditor === 0) {
            return;
        }
        [$cw, $ch] = $bridge->eventLoop->dragSizer->readClientSize($hwndChild, $rectPtr);
        $bridge->callWin32('user32.dll', 'MoveWindow', array($hwndEditor, 0, 0, max(120, $cw), max(80, $ch), 1));
    }

    private static function configureDarkScintilla(CvbWin32Bridge $bridge, int $hwndSci, string $utf8Content): void
    {
        $fontPtr = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Utf8Alloc', array('Consolas'));
        $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndSci, self::SCI_STYLESETFONT, self::STYLE_DEFAULT, $fontPtr));
        $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndSci, self::SCI_STYLESETSIZE, self::STYLE_DEFAULT, 10));
        $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndSci, self::SCI_STYLESETBACK, self::STYLE_DEFAULT, 0x1E1E1E));
        $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndSci, self::SCI_STYLESETFORE, self::STYLE_DEFAULT, 0xDCDCDC));
        $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndSci, self::SCI_STYLECLEARALL, 0, 0));
        $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndSci, self::SCI_SETCARETFORE, 0xFFFFFF, 0));
$bridge->callWin32('user32.dll', 'SendMessageA', array($hwndSci, self::SCI_SETMARGINTYPEN, 0, self::SC_MARGIN_NUMBER));
$bridge->callWin32('user32.dll', 'SendMessageA', array($hwndSci, self::SCI_SETMARGINWIDTHN, 0, 44));
$bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($fontPtr));
$textPtr = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Utf8Alloc', array($utf8Content));
$bridge->callWin32('user32.dll', 'SendMessageA', array($hwndSci, self::SCI_SETTEXT, 0, $textPtr));
$bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($textPtr));
}
private static function ensureScintillaLoaded(CvbWin32Bridge $bridge): void
{
if (self::$sciBooted) {
return;
}
self::$sciBooted = true;
$redistDllDir    = dirname(DIR, 2) . DIRECTORY_SEPARATOR . 'ext' . DIRECTORY_SEPARATOR . 'redist' . DIRECTORY_SEPARATOR . 'dll';
foreach (array('Scintilla.dll', 'SciLexer.dll', 'avis_scintilla.dll') as $dllName) {
$full = $redistDllDir . DIRECTORY_SEPARATOR . $dllName;
if (is_file($full)) {
$bridge->callWin32('kernel32.dll', 'LoadLibraryA', array($full));
}
}
}
}