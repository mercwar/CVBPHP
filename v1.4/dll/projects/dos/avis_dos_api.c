#define WIN32_LEAN_AND_MEAN
#include <windows.h>

void DosMod_SetMode(int mode);
void DosMod_ClearCustom(void);
int  DosMod_AddCommand(const char* name, const char* cat, int isExt, const char* syntax, const char* switches, const char* desc, const char* example);
int  DosMod_LoadFile(const char* filePathUtf8, int appendMode);
int  DosHelp_LookupJson(const char* cmd, char* out, int max);
int  DosHelp_ListCsv(char* out, int max);
int  DosHelp_BuildCmd(const char* cmd, const char* args, char* out, int max);
int  DosLint_Validate(const char* script, char* outDiag, int maxDiag);
int  DosEsc_QuoteArg(const char* raw, char* out, int max);
int  DosEsc_CaretShell(const char* raw, char* out, int max);
int  DosFmt_PackOneLine(const char* script, char* out, int max);
int  DosFmt_Normalize(const char* script, char* out, int max);

// --- Custom Command Pack / Mod Exports ---

__declspec(dllexport) void __stdcall AvisDos_SetModMode(int mode) {
    DosMod_SetMode(mode);
}

__declspec(dllexport) void __stdcall AvisDos_ClearCustomCommands(void) {
    DosMod_ClearCustom();
}

__declspec(dllexport) int __stdcall AvisDos_LoadCommandFile(const char* filePathUtf8, int appendMode) {
    return DosMod_LoadFile(filePathUtf8, appendMode);
}

__declspec(dllexport) int __stdcall AvisDos_AddCommand(
    const char* name,
    const char* category,
    int         isExtension,
    const char* syntax,
    const char* switches,
    const char* description,
    const char* example
) {
    return DosMod_AddCommand(name, category, isExtension, syntax, switches, description, example);
}

// --- Command Lookup, Help & Builder Exports ---

__declspec(dllexport) int __stdcall AvisDos_LookupCommand(const char* cmdNameUtf8, char* outJsonBuf, int maxBytes) {
    return DosHelp_LookupJson(cmdNameUtf8, outJsonBuf, maxBytes);
}

__declspec(dllexport) int __stdcall AvisDos_ListCommands(char* outListBuf, int maxBytes) {
    return DosHelp_ListCsv(outListBuf, maxBytes);
}

__declspec(dllexport) int __stdcall AvisDos_BuildCommand(const char* cmdNameUtf8, const char* argsUtf8, char* outCmdBuf, int maxBytes) {
    return DosHelp_BuildCmd(cmdNameUtf8, argsUtf8, outCmdBuf, maxBytes);
}

// --- Batch Linter, Escaper & Formatter Exports ---

__declspec(dllexport) int __stdcall AvisDos_Validate(const char* scriptUtf8, char* outDiagBuf, int maxDiagBytes) {
    return DosLint_Validate(scriptUtf8, outDiagBuf, maxDiagBytes);
}

__declspec(dllexport) int __stdcall AvisDos_EscapeArg(const char* rawArgUtf8, char* outEscapedBuf, int maxBytes) {
    return DosEsc_QuoteArg(rawArgUtf8, outEscapedBuf, maxBytes);
}

__declspec(dllexport) int __stdcall AvisDos_EscapeShell(const char* rawTextUtf8, char* outEscapedBuf, int maxBytes) {
    return DosEsc_CaretShell(rawTextUtf8, outEscapedBuf, maxBytes);
}

__declspec(dllexport) int __stdcall AvisDos_PackOneLine(const char* scriptUtf8, char* outCmdLineBuf, int maxBytes) {
    return DosFmt_PackOneLine(scriptUtf8, outCmdLineBuf, maxBytes);
}

__declspec(dllexport) int __stdcall AvisDos_NormalizeBatch(const char* scriptUtf8, char* outCleanBuf, int maxBytes) {
    return DosFmt_Normalize(scriptUtf8, outCleanBuf, maxBytes);
}

BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved) {
    (void)lpvReserved;
    if (fdwReason == DLL_PROCESS_ATTACH) DisableThreadLibraryCalls(hinstDLL);
    return TRUE;
}
