Your complete CVBPHP SDK DLL & dll.project Folder Reference Manual organizes every shipped runtime binary, extension module, and C/C++ DLL project template across five concise pages.

Page 1: SDK Directory Architecture & dll.project Anatomy


1.1 SDK Folder Layout (v1.3\)

The CVBPHP SDK separates the PHP runtime, Win32 FFI bridge, precompiled extension DLLs, and native C/C++ DLL source projects into distinct directories:

SDK Folder	Contents	Role in Runtime
bin\ / Root	php.exe, php8ts.dll, cbord.dll	Core PHP 8 runtime and native Win32 FFI execution engine (CbordExec).
ext\	avis_*.dll, SciLexer.dll	Precompiled C/C++ Win32 extension DLLs preloaded via .json manifests.
dll.project\	C/C++ source folders (avis_*\)	Native Visual Studio / MSVC source code, .def exports, and build scripts for each SDK DLL.
template\win\common\	runner.php, window_runner.php, events_runner.php	Core framework runners that parse .rc/.json and dispatch Win32 messages.
template\win\designer\	designer.avis, projects\	Visual Form Designer Studio and user application workspaces.


1.2 Standard dll.project\<module>\ Structure

Each sub-project inside dll.project\ builds a standalone 64-bit Windows DLL (x64) using standard Win32 headers (<windows.h>, <commctrl.h>) with zero third-party runtime dependencies:
• <module>.c / <module>.cpp: Core native C/C++ implementation using UTF-16LE (wchar_t / AVIS_WCHAR) wide-character APIs.
• <module>.h: Public C header defining AVIS_EXPORT (__declspec(dllexport)), AVIS_HANDLE, and AVIS_WCHAR.
• <module>.def: Module-definition file guaranteeing undecorated C symbol names for PHP FFI::cdef.
• build.bat / .vcxproj: MSVC cl.exe /LD build script outputting directly into ext\<module>.dll.

Page 2: Core Bridge, System & File I/O DLLs


2.1 cbord.dll (Core Win32 FFI Execution Bridge)

• dll.project\cbord\ -> cbord.dll
• Role: The foundational C-to-PHP bridge that dynamically resolves and invokes arbitrary Win32 API symbols (user32.dll, kernel32.dll, gdi32.dll, shell32.dll, comdlg32.dll) at runtime via $ffi->CbordExec("FuncName(arg1, arg2, ...)").
• Key Capabilities: String marshaling, integer/pointer coercion, SendMessageA dispatch, and GDI/window creation without writing per-API FFI::cdef headers.

2.2 avis_root.dll (Path Resolution & UTF-8/UTF-16 Conversion)

• dll.project\avis_root\ -> ext\avis_root.dll
• Role: Anchors the SDK root directory, manages working directories, and performs fast native MultiByteToWideChar / WideCharToMultiByte conversions.
• Exported Symbols (9):
	• AvisRoot_GetRootDirW, AvisRoot_GetWorkDirW, AvisRoot_SetWorkDirW
	• AvisRoot_MakePathW, AvisRoot_EnsureDirW, AvisRoot_DirExistsW, AvisRoot_ListFolderW
	• AvisRoot_Utf8ToWide, AvisRoot_WideToUtf8

2.3 avis_fio.dll (Tracked Wide-Character File I/O)

• dll.project\avis_fio\ -> ext\avis_fio.dll
• Role: Bypasses PHP's ANSI path limitations on Windows by wrapping CreateFileW, ReadFile, and WriteFile with automatic handle tracking and heap buffer management.
• Exported Symbols (14):
	• Stream API: AvisFio_OpenReadW, AvisFio_OpenWriteW, AvisFio_GetSize, AvisFio_ReadBytes, AvisFio_WriteBytes, AvisFio_Close, AvisFio_GetTrackedRecord
	• Atomic Helpers: AvisFio_ReadAllUtf8W, AvisFio_FreeBuffer, AvisFio_ReadAllWideW, AvisFio_WriteAllUtf8W, AvisFio_WriteAllWideW, AvisFio_FileExistsW, AvisFio_DeleteFileW

2.4 avis_reg.dll (Windows Registry & Shell Integration)

• dll.project\avis_reg\ -> ext\avis_reg.dll
• Role: Persists application state (HKCU / HKLM), registers custom file extensions (.avis), and manages URI protocols or startup entries.
• Exported Symbols:
	• AvisReg_WriteStrW, AvisReg_WriteDwordW, AvisReg_ReadStrW, AvisReg_DeleteKeyW
	• AvisReg_RegisterFileAssocW, AvisReg_RegisterUriProtocolW, AvisReg_RegisterStartupAppW

Page 3: UI, Rich Editor & Resource Parser DLLs


3.1 avis_tracker.dll (Global Handle & Tab State Tracker)

• dll.project\avis_tracker\ -> ext\avis_tracker.dll
• Role: Maintains cross-module namespace tables (MW_WINS, MW_GDI, MW_KERN, MW_MODS, MW_REG, MW_IDS) and tracks multi-tab editor states (AVIS_TAB_RECORD).
• Exported Symbols (23):
	• Engine Lifecycle: InitTrackerEngine, ShutdownTrackerEngine, AvisTrack_IsRootLinked
	• Handle Tables: _FG_LetEx, _FG_GetEx, _FG_SetEx, _FG_DelEx, _FG_Let, _FG_Get, _FG_Set
	• Tab Management: AvisTrack_RegisterTab, AvisTrack_FindOpenFileW, AvisTrack_GetTabByIndex, AvisTrack_GetTabEditorHwnd, AvisTrack_SetTabDirty, AvisTrack_CloseTab, AvisTrack_GetTabCount

3.2 avis_tree.dll (Native SysTreeView32 Wrapper)

• dll.project\avis_tree\ -> ext\avis_tree.dll
• Role: Encapsulates Win32 TVINSERTSTRUCTW and TVITEMW messaging, storing arbitrary UTF-16 tag strings (wTagPath) directly inside each tree node's lParam.
• Exported Symbols (10):
	• AvisTree_CreateW, AvisTree_Clear, AvisTree_AddNodeW, AvisTree_Expand
	• AvisTree_GetSelectedItem, AvisTree_IsItemFolder, AvisTree_GetItemTextW, AvisTree_GetItemTagW
	• AvisTree_LoadSpecW, AvisTree_PopulateDirW

3.3 avis_rich.dll (Scintilla Code Editor Wrapper)

• dll.project\avis_rich\ -> ext\avis_rich.dll
• Role: Wraps SciLexer.dll / Scintilla.dll to provide syntax-highlighted code editing (cpp, php, null), line numbers, and dark-mode styling via clean wide-character calls.
• Exported Symbols (10):
	• AvisRich_IsReady, AvisRich_CreateW, AvisRich_SetLexerW, AvisRich_ApplyDarkTheme
	• AvisRich_SetTextW, AvisRich_AppendTextW, AvisRich_GetTextW, AvisRich_Clear, AvisRich_SetReadOnly, AvisRich_Resize

3.4 avis_box.dll & avis_json.dll (Dialogs & Fast JSON)

• dll.project\avis_box\ -> ext\avis_box.dll: Native modal message boxes, input prompts, and common file/folder picker dialogs.
• dll.project\avis_json\ -> ext\avis_json.dll: High-speed native C JSON parser/serializer used by runner.php to decode .json form manifests.

Page 4: Toolchain, Console & Database DLLs


4.1 avis_msvc.dll (Native Visual C++ Toolchain Wrapper)

• dll.project\avis_msvc\ -> ext\avis_msvc.dll
• Role: Locates installed Visual Studio instances (vswhere / registry), initializes x64 INCLUDE/LIB/PATH environment variables in-process (AvisMsvc_InitX64), and executes cl.exe, lib.exe, link.exe, or rc.exe with captured UTF-16 compiler diagnostics.
• Exported Symbols:
	• AvisMsvc_IsReady, AvisMsvc_FindVsInstallW, AvisMsvc_FindVcVarsW, AvisMsvc_InitX64
	• AvisMsvc_GetVarW, AvisMsvc_GetToolPathW, AvisMsvc_GetSummaryW, AvisMsvc_ExecToolW

4.2 avis_msvcex.dll (Target Process Launcher & Debug Monitor)

• dll.project\avis_msvcex\ -> ext\avis_msvcex.dll
• Role: Launches compiled .exe binaries (CreateProcessW), optionally attaches as a Win32 debug loop (DEBUG_PROCESS), and captures OutputDebugStringA/W logs in real time.
• Exported Symbols (8):
	• AvisMsvcEx_IsReady, AvisMsvcEx_LaunchTargetW, AvisMsvcEx_AttachPid, AvisMsvcEx_StopTarget
	• AvisMsvcEx_IsRunning, AvisMsvcEx_GetLastExitCode, AvisMsvcEx_ReadDebugLogW, AvisMsvcEx_ClearDebugLog

4.3 avis_console.dll & avis_dos.dll (Tracked Console & Batch Engine)

• dll.project\avis_console\ -> ext\avis_console.dll (9 symbols):
	• DC_InitHostInterface, DC_GetMainThreadId, DC_ProcessHostMessage, DC_DispatchSync, DC_Execute
	• AvisCon_ExecuteW, AvisCon_FindTrackedModuleSlotW, AvisCon_GetSlotHwnd, AvisCon_UnloadAllTrackedAssets
• dll.project\avis_dos\ -> ext\avis_dos.dll (9 symbols):
	• AvisDos_BindSession, AvisDos_InitBatchTable, AvisDos_SaveBatchW, AvisDos_DeleteBatchW
	• AvisDos_ListBatchesJsonUtf8, AvisDos_GetBatchBodyUtf8W, AvisDos_PipeExecUtf8, AvisDos_RunDbBatchW, AvisDos_ExecCmdW

4.4 avis_sql.dll (SQLite/ODBC & User Session Engine)

• dll.project\avis_sql\ -> ext\avis_sql.dll:
	• Database API: AvisSql_ConnectW, AvisSql_Disconnect, AvisSql_ExecW, AvisSql_QueryJsonUtf8W, AvisSql_ExportTemplateW
	• Session/Workspace API: AvisSess_LoginUserW, AvisSess_Logout, AvisSess_SwitchWorkspaceW, AvisSess_GetUserVarW, AvisSess_SetUserVarW, AvisSess_GetInfo, AvisSess_ExecW, AvisSess_QueryJsonUtf8W, AvisSess_ExportTemplateW

Page 5: Building & Extending dll.project\ Modules


5.1 Creating a New SDK DLL in dll.project\

To add a custom C/C++ extension (e.g., dll.project\avis_custom\ -> ext\avis_custom.dll):
1. Create Header (avis_custom.h):
c
#pragma once
#include <windows.h>
#include <stdint.h>

#ifdef __cplusplus
extern "C" {
#endif

__declspec(dllexport) int AvisCustom_IsReady(void);
__declspec(dllexport) int AvisCustom_ProcessW(const wchar_t* wInput, wchar_t* outBuf, int maxChars);

#ifdef __cplusplus
}
#endif
Use code with caution.
2. Create Implementation (avis_custom.c):
c
#include "avis_custom.h"

BOOL WINAPI DllMain(HINSTANCE hInst, DWORD reason, LPVOID reserved) {
    return TRUE;
}

int AvisCustom_IsReady(void) {
    return 1;
}

int AvisCustom_ProcessW(const wchar_t* wInput, wchar_t* outBuf, int maxChars) {
    if (!wInput || !outBuf || maxChars <= 0) return 0;
    lstrcpynW(outBuf, wInput, maxChars);
    return lstrlenW(outBuf);
}
Use code with caution.

5.2 Compiling into ext\ via MSVC (cl.exe)

From an x64 Native Tools Command Prompt inside dll.project\avis_custom\:
bat
cl.exe /nologo /O2 /W3 /MD /LD avis_custom.c user32.lib /Fe:..\..\ext\avis_custom.dll
del *.obj *.exp *.lib
Use code with caution.

5.3 Preloading & Binding in Any .avis Application

1. Add to <AppName>.json "preload":
json
"preload": ["avis_root.dll", "avis_custom.dll", "comctl32.dll"]
Use code with caution.
2. Bind in PHP via FFI::cdef:
php
$extDir = realpath(__DIR__ . '\..\..\..\ext');
$ffi = FFI::cdef("
    int AvisCustom_IsReady(void);
    int AvisCustom_ProcessW(const uint16_t* wInput, uint16_t* outBuf, int maxChars);
", $extDir . '\avis_custom.dll');
Use code with caution.
If you would like to:
• Export this SDK & dll.project Reference Manual to a .md or .docx file in your workspace
• Generate a complete dll.project\ starter template (.h, .c, .def, and build.bat) for a new native DLL module
Let me know how you'd like to continue.
