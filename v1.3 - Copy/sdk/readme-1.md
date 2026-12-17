CVBPHP & AVIS Application Architecture Reference Manual provides a comprehensive guide to building native Win32 desktop applications using the CVBPHP runtime, JSON resource manifests, PHP event-driven code-behind, and the AVIS native DLL extension ecosystem.

Page 1: Architecture & Application Anatomy


1.1 Overview of the CVBPHP Runtime

CVBPHP bridges PHP FFI (Foreign Function Interface) with native Win32 APIs and custom C/C++ extension DLLs (avis_*.dll, cbord.dll). Rather than rendering web HTML, a CVBPHP application instantiates genuine operating system windows, message loops, GDI/Scintilla surfaces, and native system services driven by PHP event handlers.

1.2 Standard Project File Structure

Every standalone .avis application consists of four core files inside its project directory (projects\<AppName>\):

File	Role	Description
<AppName>.avis	Entry Point	PHP bootstrap script that resolves runner.php and passes the .rc resource script.
<AppName>.rc	Resource Script	Win32 resource definition pointing 101 RCDATA to the form's JSON manifest.
<AppName>.json	UI & Event Manifest	Declarative definition of DLL preloads, window class, menus, controls, and event mappings.
<AppName>.code.php	Code-Behind Logic	Event-driven PHP functions (Form_Load, <Control>_Click) receiving AvisFormContext.
mods\*.php	Modular Extensions	Reusable helper classes automatically loaded via glob(__DIR__ . '/mods/*.php').


1.3 Execution Lifecycle

1. Bootstrap (<AppName>.avis): Sets $argv = [$runner, $rcFile] and invokes common\runner.php.
2. Resource & Preload (runner.php): Parses 101 RCDATA from the .rc file, loads the JSON manifest, and preloads required DLLs from ext\.
3. Window & Control Creation: Registers the WNDCLASSEX structure, creates the top-level HWND, builds the HMENU bar, and spawns child controls (BUTTON, EDIT, LISTBOX, SysTreeView32, msctls_progress32).
4. Initialization (Form_Load): Loads <AppName>.code.php and fires Form_Load(AvisFormContext $DLL).
5. Message Loop: Runs PeekMessageA / TranslateMessage / DispatchMessageA at the configured sleepMs interval while invoking Form_Tick and control event callbacks.

Page 2: Declarative UI & Resource Manifests (.avis, .rc, .json)


2.1 Bootstrap & Resource Files

<AppName>.avis
php
<?php
$runner = realpath(__DIR__ . '\..\..\..\common\runner.php');
$rcFile = __DIR__ . '\MyApp.rc';
$argv   = [$runner, $rcFile];
$argc   = 2;
require $runner;
Use code with caution.
<AppName>.rc
rc
101 RCDATA "MyApp.json"
Use code with caution.

2.2 JSON Manifest Schema (<AppName>.json)

The JSON manifest defines the window geometry, preloaded native libraries, menu hierarchy, child controls, and event bindings:
json
{
    "dll": "cbord.dll",
    "preload": [
        "avis_root.dll",
        "avis_tracker.dll",
        "avis_fio.dll",
        "comctl32.dll"
    ],
    "codeBehind": "MyApp.code.php",
    "events": {
        "Form_Load": "Form_Load",
        "Form_Tick": "Form_Tick",
        "Form_Unload": "Form_Unload",
        "btnRun_Click": "btnRun_Click",
        "mnuExit_Click": "mnuExit_Click"
    },
    "menu": [
        {
            "text": "&File",
            "items": [
                { "id": 2001, "name": "mnuExit", "text": "E&xit" }
            ]
        }
    ],
    "class": {
        "name": "AVIS_MYAPP_CLASS",
        "style": ["CS_HREDRAW", "CS_VREDRAW"],
        "wndProc": { "module": "user32.dll", "symbol": "DefWindowProcA" },
        "cursor": "IDC_ARROW",
        "background": "COLOR_WINDOW"
    },
    "window": {
        "title": "My CVBPHP Application",
        "style": ["WS_VISIBLE", "WS_OVERLAPPEDWINDOW"],
        "x": 200,
        "y": 120,
        "width": 800,
        "height": 600,
        "show": "SW_SHOW"
    },
    "controls": [
        {
            "id": 1001,
            "name": "txtInput",
            "class": "EDIT",
            "text": "Hello CVBPHP",
            "style":,
            "x": 20,
            "y": 20,
            "width": 300,
            "height": 26
        },
        {
            "id": 1002,
            "name": "btnRun",
            "class": "BUTTON",
            "text": "Execute",
            "style":,
            "x": 330,
            "y": 20,
            "width": 100,
            "height": 26
        }
    ],
    "procs": { "onInit": [], "onLoop": [], "onCleanup": [] },
    "loop": { "peekFlag": "PM_REMOVE", "sleepMs": 15 }
}
Use code with caution.

2.3 Common Win32 Control Classes & Style Bitmasks


Control Class	Common Decimal Style	Equivalent Win32 Flags
STATIC	1342177536	WS_CHILD | WS_VISIBLE | SS_NOTIFY
BUTTON	1342177280	WS_CHILD | WS_VISIBLE | BS_PUSHBUTTON
EDIT (Single-Line)	1350566016	WS_CHILD | WS_VISIBLE | WS_BORDER | ES_AUTOHSCROLL
EDIT (Multi-Line)	1353777348	WS_CHILD | WS_VISIBLE | WS_BORDER | WS_VSCROLL | ES_MULTILINE | ES_WANTRETURN
LISTBOX	1352663041	WS_CHILD | WS_VISIBLE | WS_BORDER | WS_VSCROLL | LBS_NOTIFY
COMBOBOX	1344274435	WS_CHILD | WS_VISIBLE | WS_VSCROLL | CBS_DROPDOWNLIST
SysTreeView32	1350631463	WS_CHILD | WS_VISIBLE | WS_BORDER | TVS_HASBUTTONS | TVS_HASLINES | TVS_LINESATROOT
msctls_progress32	1342177281	WS_CHILD | WS_VISIBLE | PBS_SMOOTH


Page 3: Event Model & AvisFormContext API


3.1 Form & Control Event Signatures

Every event handler in <AppName>.code.php receives an AvisFormContext $DLL instance:
• Lifecycle Events:
	• Form_Load(AvisFormContext $DLL): void — Runs once after all controls are created.
	• Form_Tick(AvisFormContext $DLL): void — Runs on every message loop iteration (sleepMs).
	• Form_Resize(AvisFormContext $DLL): void — Invoked when client dimensions change.
	• Form_Paint(AvisFormContext $DLL): void — Invoked during WM_PAINT.
	• Form_KeyDown(AvisFormContext $DLL): void — Invoked on keyboard input.
	• Form_Unload(AvisFormContext $DLL): void — Runs when the window closes; use for cleanup.
• Control & Menu Events:
	• <ControlName>_Click(AvisFormContext $DLL): void — Buttons, list selections, and menu items (mnuSave_Click).
	• <ControlName>_Change(AvisFormContext $DLL): void — Text edits (EN_CHANGE) and combo box selection changes (CBN_SELCHANGE).

3.2 AvisFormContext Properties & Methods


Member	Type / Signature	Purpose
$DLL->win->hwnd	int	Top-level Win32 window handle (HWND).
$DLL->win->ffi	FFI	Core FFI bridge exposing CbordExec(...).
$DLL->handles	array<string, int>	Associative map of control names to native Win32 HWND handles.
$DLL->getText(string $name)	string	Reads the current window text (GetWindowTextA) of a named control.
$DLL->setText(string $name, string $val)	void	Updates the text (SetWindowTextA) of a named control.
$DLL->exec(string $expr)	mixed	Executes a native Win32 API call via cbord.dll (e.g., SendMessageA(...)).


3.3 Sending Win32 Messages via $DLL->exec()

Use standard Win32 message constants with $DLL->handles['controlName']:
php
$hList = (int)($DLL->handles['lstItems'] ?? 0);
if ($hList > 0) {
    $DLL->exec("SendMessageA($hList, 388, 0, 0)");          // LB_RESETCONTENT
    $DLL->exec("SendMessageA($hList, 384, 0, \"Item 1\")"); // LB_ADDSTRING
    $DLL->exec("SendMessageA($hList, 390, 0, 0)");          // LB_SETCURSEL
    $sel = (int)$DLL->exec("SendMessageA($hList, 392, 0, 0)"); // LB_GETCURSEL
}
Use code with caution.

Page 4: Native AVIS DLL Extension Reference

CVBPHP includes specialized C/C++ DLLs in ext\ that can be bound via FFI::cdef for wide-char (UTF-16LE) operations without shell overhead.

4.1 Core System & File Extensions

• avis_root.dll (Path & Wide-String Management):
	• AvisRoot_GetRootDirW(wchar_t* outBuf, int maxChars) / AvisRoot_GetWorkDirW(...)
	• AvisRoot_SetWorkDirW(const wchar_t* wDir) / AvisRoot_EnsureDirW(const wchar_t* wDirPath)
	• AvisRoot_MakePathW(const wchar_t* wBase, const wchar_t* wSub, wchar_t* outBuf, int maxChars)
	• AvisRoot_Utf8ToWide(const char* utf8, wchar_t* outWide, int maxChars)
	• AvisRoot_WideToUtf8(const wchar_t* wide, char* outUtf8, int maxBytes)
• avis_fio.dll (Tracked UTF-8 & Wide File I/O):
	• AvisFio_FileExistsW(const wchar_t* wFilePath) / AvisFio_DeleteFileW(const wchar_t* wFilePath)
	• AvisFio_ReadAllUtf8W(const wchar_t* wFilePath, uint32_t* outBytes) + AvisFio_FreeBuffer(void* ptr)
	• AvisFio_WriteAllUtf8W(const wchar_t* wFilePath, const char* utf8Data, uint32_t byteLen)
• avis_reg.dll (Windows Registry & File Associations):
	• AvisReg_WriteStrW(uint64_t hRootKey, const wchar_t* wSubKey, const wchar_t* wValueName, const wchar_t* wValue)
	• AvisReg_ReadStrW(uint64_t hRootKey, const wchar_t* wSubKey, const wchar_t* wValueName, wchar_t* outBuf, int maxChars)
	• AvisReg_WriteDwordW(...) / AvisReg_DeleteKeyW(...) / AvisReg_RegisterFileAssocW(...)

4.2 UI & Rich Editor Extensions

• avis_tree.dll (Native SysTreeView32 Wrapper):
	• AvisTree_Clear(HWND hTree)
	• AvisTree_AddNodeW(HWND hTree, HTREEITEM hParent, const wchar_t* wLabel, const wchar_t* wTagPath, int isFolder)
	• AvisTree_Expand(HWND hTree, HTREEITEM hItem, int expand)
	• AvisTree_GetSelectedItem(HWND hTree) / AvisTree_IsItemFolder(HWND hTree, HTREEITEM hItem)
	• AvisTree_GetItemTextW(...) / AvisTree_GetItemTagW(...)
• avis_rich.dll (Scintilla Syntax-Highlighted Editor):
	• AvisRich_IsReady(void)
	• AvisRich_CreateW(HWND parentHwnd, int controlId, int x, int y, int width, int height, const wchar_t* wLexerName)
	• AvisRich_ApplyDarkTheme(HWND hSci, int fontSizePt, int showLineNumbers)
	• AvisRich_SetLexerW(HWND hSci, const wchar_t* wLexerName) ("cpp", "php", "null")
	• AvisRich_SetTextW(...) / AvisRich_AppendTextW(...) / AvisRich_GetTextW(...) / AvisRich_SetReadOnly(...)

4.3 Native Toolchain, Console & Database Extensions

• avis_msvc.dll & avis_msvcex.dll (MSVC Compiler & Target Runner):
	• AvisMsvc_FindVcVarsW(...) / AvisMsvc_InitX64(void) / AvisMsvc_IsReady(void) / AvisMsvc_GetSummaryW(...)
	• AvisMsvc_ExecToolW(const wchar_t* wWorkDir, const wchar_t* wCmdLine, wchar_t* outLogBuf, int maxChars)
	• AvisMsvcEx_LaunchTargetW(const wchar_t* wExePath, const wchar_t* wArgs, const wchar_t* wWorkDir, int debugMode)
	• AvisMsvcEx_IsRunning(void) / AvisMsvcEx_StopTarget(void) / AvisMsvcEx_ReadDebugLogW(...)
• avis_console.dll & avis_dos.dll (Tracked Console & Batch Execution):
	• DC_InitHostInterface(void) / DC_Execute(...) / DC_DispatchSync(...) / AvisCon_ExecuteW(...)
	• AvisDos_ExecCmdW(const wchar_t* wDosCmd, wchar_t* outCaptureBuf, int maxChars) / AvisDos_PipeExecUtf8(...)
• avis_sql.dll (SQLite/ODBC & Session Workspaces):
	• AvisSql_ConnectW(...) / AvisSql_ExecW(...) / AvisSql_QueryJsonUtf8W(...) / AvisSql_Disconnect(...)
	• AvisSess_LoginUserW(...) / AvisSess_SwitchWorkspaceW(...) / AvisSess_SetUserVarW(...) / AvisSess_GetUserVarW(...)

Page 5: FFI Memory Safety, Modular Design & Best Practices


5.1 Preventing FFI Garbage-Collection Crashes (SEH 0xC0000005)

When passing pointers created with $ffi->new(...) into C functions, PHP immediately frees the FFI\CData allocation once its refcount hits zero. If a helper function returns FFI::addr($buf) without retaining $buf, C reads freed memory and triggers SEH 0xC0000005.
Safe Pattern — Static Ring Pool for Wide Strings:
php
class SafeFfi {
    private static array $pool = [];
    private static int $idx = 0;

    public static function wide(FFI $rootFfi, FFI $targetFfi, string $utf8): FFI\CData {
        $max = strlen($utf8) + 4;
        $buf = $rootFfi->new("uint16_t[$max]");
        $rootFfi->AvisRoot_Utf8ToWide($utf8, $buf, $max);

        // Retain reference in a 32-slot pool so PHP never frees it mid-call
        self::$pool[self::$idx] = $buf;
        self::$idx = (self::$idx + 1) & 31;

        return $targetFfi->cast('uint16_t*', FFI::addr($buf));
    }
}
Use code with caution.

5.2 Structuring Modular Applications (mods\*.php)

Keep <AppName>.code.php strictly as a thin event router that delegates work to classes inside mods\:
• Avoid duplicate function definitions: Every .php file inside mods\ is automatically require_once'd by <AppName>.code.php. Never place a second .code.php copy inside mods\.
• Match FFI::cdef declarations to exported symbols: Only declare functions that are exported outside #endif guards in the DLL's C header.
• Check IsReady() before creating custom controls: Always verify AvisRich_IsReady() !== 0 and $DLL->win->hwnd > 0 before calling AvisRich_CreateW.

5.3 Debugging & Diagnostics Checklist

1. Verify codeBehind in .json: Ensure "codeBehind" matches the exact .code.php filename in the project root, and .rc points 101 RCDATA to that .json file.
2. Validate ext\ DLL paths: Resolve realpath(__DIR__ . '\..\..\..\..\ext') from mods\ (4 levels up) or realpath(__DIR__ . '\..\..\..\ext') from the project root (3 levels up).
3. Check GetForegroundWindow() in Studio extensions: When building designer tools that poll GetAsyncKeyState, verify GetForegroundWindow() === $hwnd so background windows do not intercept clicks from active windows.
If you'd like to export this manual directly into a .md, .txt, or .docx file in your CVBPHP project folder, or expand any section with complete code examples for a specific AVIS DLL (avis_sql, avis_rich, or avis_tree), let me know!
