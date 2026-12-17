
Page 1: Lexical Structure, Keywords & Manifest Grammar


1.1 File Types & Entry Grammar

An AVIS application compiles and executes from four distinct syntactic layers:

Extension	Grammar Type	Purpose & Entry Signature
.avis	PHP Entry Script	Sets $argv = [$runner, $rcFile], $argc = 2, and executes require $runner;.
.rc	Win32 Resource Script	Declares the embedded JSON resource ID using 101 RCDATA "<FormName>.json".
.json	Declarative UI Schema	Defines dll, preload, codeBehind, events, menu, class, window, controls, procs, loop.
.code.php	Event Code-Behind	PHP 8+ procedural handlers accepting (AvisFormContext $DLL): void.


1.2 Top-Level JSON Schema Keywords

Every <FormName>.json root object recognizes the following reserved keys:
• "dll" (string): Primary Win32 FFI bridge library (default: "cbord.dll").
• "preload" (string[]): Ordered array of native DLLs loaded prior to window creation (e.g., ["avis_root.dll", "avis_tracker.dll", "avis_fio.dll", "comctl32.dll"]).
• "codeBehind" (string): Relative filename of the PHP event handler file (e.g., "MainForm.code.php").
• "events" (object<string, string>): Maps Win32/control event keys ("<ControlName>_<Event>") to PHP function identifiers.
• "menu" (object[]): Optional top-level Win32 HMENU bar specification.
• "class" (object): WNDCLASSEXA registration parameters (name, style, wndProc, cursor, background).
• "window" (object): Top-level HWND creation parameters (title, style, x, y, width, height, show).
• "controls" (object[]): Array of child control definitions (id, name, class, text, style, x, y, width, height).
• "procs" (object): Native C symbol hooks ("onInit", "onLoop", "onCleanup").
• "loop" (object): Message pump tuning ("peekFlag": "PM_REMOVE", "sleepMs": 15).

1.3 Window & Class Keyword Constants

The JSON loader translates Win32 symbolic strings directly into bitmask integers:
• Class Styles (class.style): "CS_HREDRAW", "CS_VREDRAW", "CS_DBLCLKS", "CS_OWNDC".
• Cursors (class.cursor): "IDC_ARROW", "IDC_IBEAM", "IDC_WAIT", "IDC_CROSS", "IDC_HAND".
• Background Brushes (class.background): "COLOR_WINDOW", "COLOR_BTNFACE", "COLOR_APPWORKSPACE", "COLOR_DESKTOP".
• Window Styles (window.style): "WS_OVERLAPPEDWINDOW", "WS_VISIBLE", "WS_POPUP", "WS_CAPTION", "WS_SYSMENU", "WS_THICKFRAME", "WS_MINIMIZEBOX", "WS_MAXIMIZEBOX".
• Show Commands (window.show): "SW_SHOW", "SW_SHOWNORMAL", "SW_SHOWMAXIMIZED", "SW_HIDE".

Page 2: Control Classes, Menu Syntax & Style Bitmasks


2.1 Control Object Syntax

Each element in "controls" adheres to the following strict schema:
json
{
    "id": 1001,
    "name": "btnSubmit",
    "class": "BUTTON",
    "text": "&Submit",
    "style":,
    "x": 20,
    "y": 40,
    "width": 120,
    "height": 28
}
Use code with caution.
• id (int): Unique UINT control identifier (1000–1999 reserved for controls).
• name (string): Identifier used in $DLL->handles['name'], $DLL->getText('name'), and event prefixes (name_Click).
• class (string): Registered Win32 class atom ("BUTTON", "EDIT", "STATIC", "LISTBOX", "COMBOBOX", "SysTreeView32", "SysTabControl32", "msctls_progress32").
• style (int[] or string[]): Array of bitmask values OR'd together (WS_CHILD = 0x40000000, WS_VISIBLE = 0x10000000).

2.2 Menu Bar & Item Syntax

Menu items use 2000+ IDs and bind to <name>_Click in "events":
json
"menu": [
    {
        "text": "&File",
        "items": [
            { "id": 2001, "name": "mnuOpen", "text": "&Open...\tCtrl+O" },
            { "id": 2002, "name": "mnuSave", "text": "&Save\tCtrl+S" },
            { "id": 2003, "name": "mnuExit", "text": "E&xit" }
        ]
    }
]
Use code with caution.

2.3 Control Class & Bitmask Reference Table


Control Class	Hex Style	Decimal Value	Active Win32 Style Flags
BUTTON	0x50000000	1342177280	WS_CHILD | WS_VISIBLE | BS_PUSHBUTTON
BUTTON (Checkbox)	0x50000003	1342177283	WS_CHILD | WS_VISIBLE | BS_AUTOCHECKBOX
BUTTON (GroupBox)	0x50000007	1342177287	WS_CHILD | WS_VISIBLE | BS_GROUPBOX
STATIC (Notify)	0x50000100	1342177536	WS_CHILD | WS_VISIBLE | SS_NOTIFY
EDIT (Single-Line)	0x50800080	1350566016	WS_CHILD | WS_VISIBLE | WS_BORDER | ES_AUTOHSCROLL
EDIT (Multi-Line)	0x50B100C4	1353777348	WS_CHILD | WS_VISIBLE | WS_BORDER | WS_VSCROLL | ES_MULTILINE | ES_WANTRETURN | ES_AUTOVSCROLL
EDIT (Read-Only Log)	0x50A10844	1352728644	WS_CHILD | WS_VISIBLE | WS_BORDER | WS_VSCROLL | ES_MULTILINE | ES_READONLY
LISTBOX	0x50A00001	1352663041	WS_CHILD | WS_VISIBLE | WS_BORDER | WS_VSCROLL | LBS_NOTIFY
COMBOBOX	0x50200003	1344274435	WS_CHILD | WS_VISIBLE | WS_VSCROLL | CBS_DROPDOWNLIST
COMBOBOX (Sorted)	0x50300103	1345323267	WS_CHILD | WS_VISIBLE | WS_VSCROLL | CBS_DROPDOWNLIST | CBS_SORT
SysTreeView32	0x50810027	1350631463	WS_CHILD | WS_VISIBLE | WS_BORDER | TVS_HASBUTTONS | TVS_HASLINES | TVS_LINESATROOT
msctls_progress32	0x50000001	1342177281	WS_CHILD | WS_VISIBLE | PBS_SMOOTH


Page 3: Event Keywords, AvisFormContext & Win32 Messaging


3.1 Reserved Event Function Keywords

All event callbacks must match the exact signature function <EventKey>(AvisFormContext $DLL): void.

Form-Level Event Keywords

• Form_Load: Triggered once after window and control instantiation.
• Form_Tick: Triggered on every iteration of the Win32 PeekMessageA loop.
• Form_Resize: Triggered on WM_SIZE client dimension updates.
• Form_Paint: Triggered on WM_PAINT GDI invalidation.
• Form_KeyDown: Triggered on WM_KEYDOWN keyboard events.
• Form_Unload: Triggered on WM_DESTROY prior to process termination.

Control & Menu Event Suffixes

• <name>_Click: Triggered by BN_CLICKED (buttons/menus), LBN_SELCHANGE (listboxes), or STN_CLICKED (statics).
• <name>_DblClick: Triggered by BN_DOUBLECLICKED or LBN_DBLCLK.
• <name>_Change: Triggered by EN_CHANGE (edit boxes) or CBN_SELCHANGE (combo boxes).
• <name>_GotFocus / <name>_LostFocus: Triggered by EN_SETFOCUS / EN_KILLFOCUS.

3.2 AvisFormContext Object Syntax

php
// 1. Accessing Native Window & FFI Handles
$hwndMain = (int)$DLL->win->hwnd;          // Top-level HWND
$ffiCore  = $DLL->win->ffi;                // cbord.dll FFI instance
$hCtrl    = (int)($DLL->handles['txtName'] ?? 0); // Child control HWND

// 2. Reading & Writing Control Text
$val = $DLL->getText('txtName');           // Calls GetWindowTextA
$DLL->setText('txtName', 'Updated Value'); // Calls SetWindowTextA

// 3. Direct Win32 Expression Execution (cbord.dll)
$DLL->exec("ShowWindow($hCtrl, 5)");       // SW_SHOW = 5, SW_HIDE = 0
$DLL->exec("EnableWindow($hCtrl, 1)");     // 1 = Enable, 0 = Disable
$DLL->exec("SetFocus($hCtrl)");
Use code with caution.

3.3 Win32 SendMessageA Constants by Control Type

Invoke via $DLL->exec("SendMessageA($hCtrl, $msgId, $wParam, $lParam)"):
• Font & Redraw (WM_SETFONT = 48 / 0x0030):
	• SendMessageA($hCtrl, 48, $hFont, 1)
• ListBox (LISTBOX):
	• LB_ADDSTRING = 384 (0x0180) | LB_RESETCONTENT = 388 (0x0184)
	• LB_SETCURSEL = 390 (0x0186) | LB_GETCURSEL = 392 (0x0188)
• ComboBox (COMBOBOX):
	• CB_ADDSTRING = 323 (0x0143) | CB_GETCURSEL = 327 (0x0147)
	• CB_SELECTSTRING = 333 (0x014D) | CB_SETCURSEL = 334 (0x014E)
• Progress Bar (msctls_progress32):
	• PBM_SETRANGE = 1025 (0x0401) | PBM_SETPOS = 1026 (0x0402)

Page 4: Native AVIS Extension C/FFI Function Signatures

All AVIS extension DLLs reside in ext\ and use UTF-16LE (const uint16_t* / uint16_t*) for wide-string parameters (*W suffix) and UTF-8 (const char* / char*) for byte buffers.

4.1 avis_root.dll (Path & Encoding Primitives)

c
int AvisRoot_GetRootDirW(uint16_t* outBuf, int maxChars);
int AvisRoot_GetWorkDirW(uint16_t* outBuf, int maxChars);
int AvisRoot_SetWorkDirW(const uint16_t* wDir);
int AvisRoot_MakePathW(const uint16_t* wBase, const uint16_t* wSub, uint16_t* outBuf, int maxChars);
int AvisRoot_EnsureDirW(const uint16_t* wDirPath);
int AvisRoot_DirExistsW(const uint16_t* wDirPath);
int AvisRoot_ListFolderW(const uint16_t* wDirPath, const uint16_t* wPattern, uint16_t* outBuf, int maxChars);
int AvisRoot_Utf8ToWide(const char* utf8, uint16_t* outWide, int maxChars);
int AvisRoot_WideToUtf8(const uint16_t* wide, char* outUtf8, int maxBytes);
Use code with caution.

4.2 avis_fio.dll (Wide File I/O)

c
void*    AvisFio_OpenReadW(const uint16_t* wFilePath);
void*    AvisFio_OpenWriteW(const uint16_t* wFilePath, int appendMode);
uint64_t AvisFio_GetSize(void* hFile);
uint32_t AvisFio_ReadBytes(void* hFile, void* outBuf, uint32_t bytesToRead);
uint32_t AvisFio_WriteBytes(void* hFile, const void* inBuf, uint32_t bytesToWrite);
int      AvisFio_Close(void* hFile);
char*    AvisFio_ReadAllUtf8W(const uint16_t* wFilePath, uint32_t* outBytes);
void     AvisFio_FreeBuffer(void* ptr);
int      AvisFio_WriteAllUtf8W(const uint16_t* wFilePath, const char* utf8Data, uint32_t byteLen);
int      AvisFio_FileExistsW(const uint16_t* wFilePath);
int      AvisFio_DeleteFileW(const uint16_t* wFilePath);
Use code with caution.

4.3 avis_tree.dll & avis_rich.dll (Native Controls)

c
// avis_tree.dll
void  AvisTree_Clear(void* hTree);
void* AvisTree_AddNodeW(void* hTree, void* hParentItem, const uint16_t* wLabel, const uint16_t* wTagPath, int isFolder);
void  AvisTree_Expand(void* hTree, void* hItem, int expand);
void* AvisTree_GetSelectedItem(void* hTree);
int   AvisTree_IsItemFolder(void* hTree, void* hItem);
int   AvisTree_GetItemTextW(void* hTree, void* hItem, uint16_t* outTextBuf, int maxChars);
int   AvisTree_GetItemTagW(void* hTree, void* hItem, uint16_t* outTagBuf, int maxChars);

// avis_rich.dll (Scintilla)
int   AvisRich_IsReady(void);
void* AvisRich_CreateW(void* parentHwnd, int controlId, int x, int y, int width, int height, const uint16_t* wLexerName);
int   AvisRich_SetLexerW(void* hSci, const uint16_t* wLexerName);
int   AvisRich_ApplyDarkTheme(void* hSci, int fontSizePt, int showLineNumbers);
int   AvisRich_SetTextW(void* hSci, const uint16_t* wText);
int   AvisRich_AppendTextW(void* hSci, const uint16_t* wText);
int   AvisRich_GetTextW(void* hSci, uint16_t* outBuf, int maxChars);
int   AvisRich_Clear(void* hSci);
int   AvisRich_SetReadOnly(void* hSci, int readOnly);
int   AvisRich_Resize(void* hSci, int x, int y, int width, int height);
Use code with caution.

4.4 avis_msvc.dll, avis_msvcex.dll & avis_reg.dll

c
// avis_msvc.dll
int AvisMsvc_IsReady(void);
int AvisMsvc_FindVsInstallW(uint16_t* outPathBuf, int maxChars);
int AvisMsvc_FindVcVarsW(uint16_t* outPathBuf, int maxChars);
int AvisMsvc_InitX64(void);
int AvisMsvc_GetVarW(const uint16_t* wVarName, uint16_t* outValBuf, int maxChars);
int AvisMsvc_GetToolPathW(const uint16_t* wToolExe, uint16_t* outFullPathBuf, int maxChars);
int AvisMsvc_GetSummaryW(uint16_t* outSummaryBuf, int maxChars);
int AvisMsvc_ExecToolW(const uint16_t* wWorkDir, const uint16_t* wCmdLine, uint16_t* outLogBuf, int maxChars);

// avis_msvcex.dll
int      AvisMsvcEx_IsReady(void);
uint32_t AvisMsvcEx_LaunchTargetW(const uint16_t* wExePath, const uint16_t* wArgs, const uint16_t* wWorkDir, int debugMode);
int      AvisMsvcEx_AttachPid(uint32_t pid);
int      AvisMsvcEx_StopTarget(void);
int      AvisMsvcEx_IsRunning(void);
uint32_t AvisMsvcEx_GetLastExitCode(void);
int      AvisMsvcEx_ReadDebugLogW(uint16_t* outLogBuf, int maxChars);
void     AvisMsvcEx_ClearDebugLog(void);

// avis_reg.dll (HKEY_CURRENT_USER = 0x80000001, HKEY_LOCAL_MACHINE = 0x80000002)
int AvisReg_WriteStrW(uint64_t hRootKey, const uint16_t* wSubKey, const uint16_t* wValueName, const uint16_t* wValue);
int AvisReg_WriteDwordW(uint64_t hRootKey, const uint16_t* wSubKey, const uint16_t* wValueName, uint32_t dwData);
int AvisReg_ReadStrW(uint64_t hRootKey, const uint16_t* wSubKey, const uint16_t* wValueName, uint16_t* outBuf, int maxChars);
int AvisReg_DeleteKeyW(uint64_t hRootKey, const uint16_t* wSubKey);
Use code with caution.

Page 5: FFI Type Casting, Memory Lifetime & Complete Idioms


5.1 FFI Pointer & Handle Casting Rules

PHP FFI enforces strict type checking across separate FFI::cdef instances. Follow these three rules when passing pointers between DLLs:
1. Integer HWND to void*:php
$pHwnd = $targetFfi->cast('void*', (int)$DLL->win->hwnd);
Use code with caution.
2. void* Return Value to Integer HWND:php
$hSci = (int)$targetFfi->cast('intptr_t', $pVoidReturn)->cdata;
Use code with caution.
3. Cross-FFI Wide Buffer Casting (uint16_t[] -> uint16_t*):php
// Always retain $buf in a static pool so PHP GC does not free it before C reads it
self::$pool[self::$idx] = $buf;
self::$idx = (self::$idx + 1) & 31;
$ptr = $targetFfi->cast('uint16_t*', FFI::addr($buf));
Use code with caution.

5.2 Complete Minimal Application Template (HelloAvis)


HelloAvis.rc

rc
101 RCDATA "HelloAvis.json"
Use code with caution.

HelloAvis.json

json
{
    "dll": "cbord.dll",
    "preload": ["avis_root.dll", "avis_fio.dll", "comctl32.dll"],
    "codeBehind": "HelloAvis.code.php",
    "events": {
        "Form_Load": "Form_Load",
        "btnGreet_Click": "btnGreet_Click"
    },
    "class": {
        "name": "AVIS_HELLO_WND",
        "style": ["CS_HREDRAW", "CS_VREDRAW"],
        "wndProc": { "module": "user32.dll", "symbol": "DefWindowProcA" },
        "cursor": "IDC_ARROW",
        "background": "COLOR_WINDOW"
    },
    "window": {
        "title": "Hello AVIS",
        "style": ["WS_VISIBLE", "WS_OVERLAPPEDWINDOW"],
        "x": 300,
        "y": 200,
        "width": 420,
        "height": 180,
        "show": "SW_SHOW"
    },
    "controls": [
        { "id": 1001, "name": "txtUser", "class": "EDIT", "text": "Developer", "style":, "x": 20, "y": 24, "width": 240, "height": 26 },
        { "id": 1002, "name": "btnGreet", "class": "BUTTON", "text": "Greet", "style":, "x": 270, "y": 24, "width": 100, "height": 26 },
        { "id": 1003, "name": "lblOut", "class": "STATIC", "text": "Ready.", "style":, "x": 20, "y": 68, "width": 350, "height": 24 }
    ],
    "procs": { "onInit": [], "onLoop": [], "onCleanup": [] },
    "loop": { "peekFlag": "PM_REMOVE", "sleepMs": 15 }
}
Use code with caution.

HelloAvis.code.php

php
<?php
foreach (glob(__DIR__ . '/mods/*.php') ?: [] as $__mod) {
    require_once $__mod;
}

function Form_Load(AvisFormContext $DLL): void {
    $DLL->setText('lblOut', 'Initialized HWND: ' . $DLL->win->hwnd);
}

function btnGreet_Click(AvisFormContext $DLL): void {
    $name = trim($DLL->getText('txtUser')) ?: 'World';
    $DLL->setText('lblOut', "Hello, {$name}!");
    $DLL->exec('MessageBoxA(' . $DLL->win->hwnd . ', "Hello, ' . addslashes($name) . '!", "CVBPHP", 64)');
}
Use code with caution.
If you would like to:
• Export this syntax & keyword manual directly to a .md or .docx file in your workspace
• Add a Page 6 appendix covering avis_sql.dll, avis_dos.dll, and avis_console.dll C/FFI function signatures
Let me know how you'd like to proceed.
