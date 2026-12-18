<?php
// C:\Mercwar-AI\CVBPHP\v1.3\IDE\core\BootParams.php

function avis_boot_params(string $avisFile, array $cliArgs = []): object
{
    $ideDir  = realpath(__DIR__ . '\..') ?: dirname(__DIR__);
    $realExt = realpath(__DIR__ . '\..\..\ext');
    $extDir  = $realExt !== false ? $realExt : ($ideDir . '\..\ext');
    $target  = is_file($avisFile) ? $avisFile : ($ideDir . '\\' . basename($avisFile));

    $params = new stdClass();
    $params->avisFile    = $target;
    $params->baseName    = pathinfo($target, PATHINFO_FILENAME);
    $params->ideDir      = $ideDir;
    $params->coreDir     = __DIR__;
    $params->dataDir     = $ideDir . '\data';
    $params->modsDir     = $ideDir . '\mods';
    $params->extDir      = $extDir;
    $params->cbordPath   = is_file($extDir . '\cbord.dll') ? ($extDir . '\cbord.dll') : 'cbord.dll';
    $params->cliArgs     = $cliArgs;
    $params->showBootBox = true;

    // Passable list of extension DLL filenames (resolved against $params->extDir)
    $params->dllFiles = [
        'avis_root.dll',
        'avis_tracker.dll',
        'avis_fio.dll',
        'avis_json.dll',
        'avis_ini.dll',
        'avis_csv.dll',
        'avis_xml.dll',
        'avis_sql.dll',
        'avis_reg.dll',
        'avis_dos.dll',
        'avis_console.dll',
        'windows_hdr.dll',
    ];

    // Passable list of native Windows system DLLs
    $params->winDlls = [
        'kernel32.dll',
        'user32.dll',
        'gdi32.dll',
        'comctl32.dll',
    ];

    $params->bindUser32 = true;
    $params->user32Cdef = '
        typedef void*     HWND;
        typedef void*     HINSTANCE;
        typedef void*     HICON;
        typedef void*     HCURSOR;
        typedef void*     HBRUSH;
        typedef void*     HMENU;
        typedef uintptr_t WPARAM;
        typedef intptr_t  LPARAM;
        typedef intptr_t  LRESULT;
        typedef uint32_t  UINT;
        typedef uint32_t  DWORD;
        typedef uint16_t  ATOM;
        typedef int       BOOL;

        typedef struct {
            UINT        cbSize;
            UINT        style;
            void*       lpfnWndProc;
            int         cbClsExtra;
            int         cbWndExtra;
            HINSTANCE   hInstance;
            HICON       hIcon;
            HCURSOR     hCursor;
            HBRUSH      hbrBackground;
            const char* lpszMenuName;
            const char* lpszClassName;
            HICON       hIconSm;
        } WNDCLASSEXA;

        typedef struct {
            HWND   hwnd;
            UINT   message;
            WPARAM wParam;
            LPARAM lParam;
            DWORD  time;
            long   pt_x;
            long   pt_y;
        } MSG;

        ATOM     RegisterClassExA(const WNDCLASSEXA* lpwcx);
        HWND     CreateWindowExA(DWORD dwExStyle, const char* lpClassName, const char* lpWindowName, DWORD dwStyle, int X, int Y, int nWidth, int nHeight, HWND hWndParent, HMENU hMenu, HINSTANCE hInstance, void* lpParam);
        BOOL     ShowWindow(HWND hWnd, int nCmdShow);
        BOOL     UpdateWindow(HWND hWnd);
        BOOL     IsWindow(HWND hWnd);
        BOOL     PeekMessageA(MSG* lpMsg, HWND hWnd, UINT wMsgFilterMin, UINT wMsgFilterMax, UINT wRemoveMsg);
        BOOL     TranslateMessage(const MSG* lpMsg);
        LRESULT  DispatchMessageA(const MSG* lpMsg);
        LRESULT  DefWindowProcA(HWND hWnd, UINT Msg, WPARAM wParam, LPARAM lParam);
        HCURSOR  LoadCursorA(HINSTANCE hInstance, uintptr_t lpCursorName);
        LRESULT  SendMessageA(HWND hWnd, UINT Msg, WPARAM wParam, LPARAM lParam);
        uint32_t GetWindowThreadProcessId(HWND hWnd, uint32_t* lpdwProcessId);
    ';

    $params->cdata = (object)[
        'alias' => 'ide_cdata',
        'port'  => 9150,
        'title' => 'AVIS CData Box',
        'x'     => 240,
        'y'     => 160,
        'w'     => 560,
        'h'     => 360,
    ];

    return $params;
}
