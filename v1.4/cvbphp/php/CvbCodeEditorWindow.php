<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbWindowTracker.php';

class CvbCodeEditorWindow
{
    public const SCI_GOTOLINE   = 2024;
    public const EM_SETSEL      = 0x00B1;
    public const EM_SCROLLCARET = 0x00B7;
    public const EM_LINEINDEX   = 0x00BB;

    private static bool $richBooted = false;

    /**
     * Opens $filePath in its own individual MDI Child window using avis_rich.dll
     * and tracks it in avis_tracker.dll (never creates file tabs).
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

        self::ensureAvisRichReady($bridge);

        $hInst  = $bridge->callWin32('kernel32.dll', 'GetModuleHandleA', array(0));
        $offset = (count(CvbWindowTracker::getLiveWindows($bridge)) % 8) * 26;
        $title  = basename($filePath) . ' [' . strtoupper($ext) . '] - ' . dirname($filePath);
        $procId = 12000 + count(CvbWindowTracker::$windows);

        $hwndChild = $bridge->callWin32('user32.dll', 'CreateWindowExA', array(
            CvbWin32Bridge::WS_EX_MDICHILD,
            'STATIC',
            $title,
            CvbWin32Bridge::WS_CHILD | CvbWin32Bridge::WS_OVERLAPPEDWINDOW | CvbWin32Bridge::WS_CLIPCHILDREN | CvbWin32Bridge::SS_NOTIFY,
            30 + $offset,
            24 + $offset,
            740,
            480,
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

        $lexerName = match ($ext) {
            'php', 'avis'              => 'phpscript',
            'ini', 'dat', 'cfg'        => 'props',
            'json', 'cvbf'             => 'json',
            'c', 'h', 'cpp', 'hpp'     => 'cpp',
            'html', 'htm', 'xml'       => 'hypertext',
            default                    => 'null',
        };

        // AVIS_RICH_API void* AvisRich_CreateA(void* parentHwnd, int controlId, int x, int y, int width, int height, const char* utf8LexerName)
        $hwndEditor = (int) $bridge->callRedist('avis_rich.dll', 'AvisRich_CreateA', array(
            $hwndChild,
            $procId + 1,
            0,
            0,
            max(200, $cw),
            max(140, $ch),
            $lexerName,
        ));

        $rawContent = (string) @file_get_contents($filePath);

        if ($hwndEditor !== 0) {
            // AVIS_RICH_API int AvisRich_ApplyDarkTheme(void* hSci, int fontSizePt, int showLineNumbers)
            $bridge->callRedist('avis_rich.dll', 'AvisRich_ApplyDarkTheme', array($hwndEditor, 10, 1));
            $bridge->callRedist('avis_rich.dll', 'AvisRich_SetLexerA', array($hwndEditor, $lexerName));
            $bridge->callRedist('avis_rich.dll', 'AvisRich_SetTextA', array($hwndEditor, $rawContent));
        }

        $bridge->callWin32('user32.dll', 'ShowWindow', array($hwndChild, 1));
        $bridge->callWin32('user32.dll', 'UpdateWindow', array($hwndChild));

        $winObj = new class($ideForm->DLL, basename($filePath), $bridge, $hwndChild, $hwndEditor, $filePath, $winKey) {
            public object $DLL;
            public string $name;
            public CvbWin32Bridge $bridge;
            public int $hwnd;
            public int $hwndEditor;
            public string $filePath;
            public string $winKey;
            public array $properties = array('BackColor' => 1973790);

            public function __construct(
                object $DLL,
                string $name,
                CvbWin32Bridge $bridge,
                int $hwnd,
                int $hwndEditor,
                string $filePath,
                string $winKey
            ) {
                $this->DLL        = $DLL;
                $this->name       = $name;
                $this->bridge     = $bridge;
                $this->hwnd       = $hwnd;
                $this->hwndEditor = $hwndEditor;
                $this->filePath   = $filePath;
                $this->winKey     = $winKey;
            }

            public function saveCookie(): void
            {
                if ($this->hwndEditor !== 0) {
                    $this->bridge->callRedist('avis_rich.dll', 'AvisRich_Destroy', array($this->hwndEditor));
                    $this->hwndEditor = 0;
                }
                CvbWindowTracker::unregister($this->bridge, $this->winKey);
            }
        };

        $ideForm->runtimeChildWindows[$hwndChild] = $winObj;
        $ideForm->activeEditorFile                = $filePath;

        CvbWindowTracker::register($bridge, $winKey, basename($filePath), $iconType, $filePath, $hwndChild, $hwndEditor, $iconType);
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
        $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndEditor, self::SCI_GOTOLINE, $zeroLine, 0));
        $bridge->callWin32('user32.dll', 'SetFocus', array($hwndEditor));
    }

    public static function syncEditorToChildSize(CvbWin32Bridge $bridge, int $hwndChild, int $hwndEditor, int $rectPtr): void
    {
        if ($hwndChild === 0 || $hwndEditor === 0) {
            return;
        }
        [$cw, $ch] = $bridge->eventLoop->dragSizer->readClientSize($hwndChild, $rectPtr);
        // AVIS_RICH_API int AvisRich_Resize(void* hSci, int x, int y, int width, int height)
        $bridge->callRedist('avis_rich.dll', 'AvisRich_Resize', array($hwndEditor, 0, 0, max(120, $cw), max(80, $ch)));
    }

    private static function ensureAvisRichReady(CvbWin32Bridge $bridge): void
    {
        if (self::$richBooted) {
            return;
        }
        self::$richBooted = true;
        $redistDllDir     = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'ext' . DIRECTORY_SEPARATOR . 'redist' . DIRECTORY_SEPARATOR . 'dll';
        // AVIS_RICH_API int AvisRich_InitDirA(const char* utf8EngineDir)
        $bridge->callRedist('avis_rich.dll', 'AvisRich_InitDirA', array($redistDllDir));
    }
}
