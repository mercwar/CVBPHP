#ifndef AVIS_CHM_EXPORTS
#define AVIS_CHM_EXPORTS
#endif

#include "avis_chm.h"
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

typedef struct {
    char name[128];
    char kind[32];
    char fileName[128];
    char fullPath[MAX_PATH];
    char signature[512];
    char typeref[128];
    int  line;
} TAG_ITEM;

static int RunProcessHidden(const char* cmdLine, const char* workDir)
{
    STARTUPINFOA si;
    PROCESS_INFORMATION pi;
    char cmdBuf[2048];
    DWORD exitCode = 1;

    ZeroMemory(&si, sizeof(si));
    si.cb = sizeof(si);
    si.dwFlags = STARTF_USESHOWWINDOW;
    si.wShowWindow = SW_HIDE;
    ZeroMemory(&pi, sizeof(pi));

    strncpy_s(cmdBuf, sizeof(cmdBuf), cmdLine, _TRUNCATE);

    if (!CreateProcessA(NULL, cmdBuf, NULL, NULL, FALSE, CREATE_NO_WINDOW, NULL, workDir, &si, &pi)) {
        return -1;
    }

    WaitForSingleObject(pi.hProcess, INFINITE);
    GetExitCodeProcess(pi.hProcess, &exitCode);
    CloseHandle(pi.hProcess);
    CloseHandle(pi.hThread);
    return (int)exitCode;
}

static void ResolveCtagsPath(const char* userPath, char* outPath, size_t outSize)
{
    char modDir[MAX_PATH] = {0};
    HMODULE hSelf = NULL;

    if (userPath && *userPath && GetFileAttributesA(userPath) != INVALID_FILE_ATTRIBUTES) {
        strncpy_s(outPath, outSize, userPath, _TRUNCATE);
        return;
    }

    GetModuleHandleExA(
        GET_MODULE_HANDLE_EX_FLAG_FROM_ADDRESS | GET_MODULE_HANDLE_EX_FLAG_UNCHANGED_REFCOUNT,
        (LPCSTR)&ResolveCtagsPath,
        &hSelf
    );
    if (hSelf && GetModuleFileNameA(hSelf, modDir, MAX_PATH) > 0) {
        char* slash = strrchr(modDir, '\\');
        if (slash) *slash = '\0';
        snprintf(outPath, outSize, "%s\\ctags.exe", modDir);
        if (GetFileAttributesA(outPath) != INVALID_FILE_ATTRIBUTES) return;
    }

    strncpy_s(outPath, outSize, "ctags.exe", _TRUNCATE);
}

static void ResolveHhcPath(const char* userPath, char* outPath, size_t outSize)
{
    const char* candidates[] = {
        "C:\\Program Files (x86)\\HTML Help Workshop\\hhc.exe",
        "C:\\Program Files\\HTML Help Workshop\\hhc.exe",
        "hhc.exe"
    };
    int i;

    if (userPath && *userPath && GetFileAttributesA(userPath) != INVALID_FILE_ATTRIBUTES) {
        strncpy_s(outPath, outSize, userPath, _TRUNCATE);
        return;
    }

    for (i = 0; i < 3; i++) {
        if (GetFileAttributesA(candidates[i]) != INVALID_FILE_ATTRIBUTES) {
            strncpy_s(outPath, outSize, candidates[i], _TRUNCATE);
            return;
        }
    }
    strncpy_s(outPath, outSize, "hhc.exe", _TRUNCATE);
}

static int ExtractJsonString(const char* line, const char* key, char* outVal, size_t outSize)
{
    char pattern[128];
    const char* p;
    size_t i = 0;

    outVal[0] = '\0';
    snprintf(pattern, sizeof(pattern), "\"%s\":", key);
    p = strstr(line, pattern);
    if (!p) return 0;

    p += strlen(pattern);
    while (*p == ' ' || *p == '\t') p++;
    if (*p != '"') return 0;
    p++;

    while (*p && *p != '"' && i + 1 < outSize) {
        if (*p == '\\' && *(p + 1)) {
            p++;
            if (*p == 'n') outVal[i++] = ' ';
            else if (*p == 't') outVal[i++] = ' ';
            else outVal[i++] = *p;
        } else {
            outVal[i++] = *p;
        }
        p++;
    }
    outVal[i] = '\0';
    return 1;
}

static int ExtractJsonInt(const char* line, const char* key)
{
    char pattern[128];
    const char* p;

    snprintf(pattern, sizeof(pattern), "\"%s\":", key);
    p = strstr(line, pattern);
    if (!p) return 0;
    p += strlen(pattern);
    while (*p == ' ' || *p == '\t') p++;
    return atoi(p);
}

static void HtmlEscape(const char* src, char* dst, size_t dstSize)
{
    size_t j = 0;
    const char* p = src ? src : "";
    while (*p && j + 8 < dstSize) {
        if (*p == '&') {
            memcpy(dst + j, "&amp;", 5);
            j += 5;
        } else if (*p == '<') {
            memcpy(dst + j, "&lt;", 4);
            j += 4;
        } else if (*p == '>') {
            memcpy(dst + j, "&gt;", 4);
            j += 4;
        } else if (*p == '"') {
            memcpy(dst + j, "&quot;", 6);
            j += 6;
        } else {
            dst[j++] = *p;
        }
        p++;
    }
    dst[j] = '\0';
}

static void ExtractHeaderLine(const char* filePath, int lineNum, char* outLine, size_t outSize)
{
    FILE* fp = NULL;
    char buf[1024];
    int cur = 0;

    outLine[0] = '\0';
    if (lineNum <= 0 || fopen_s(&fp, filePath, "r") != 0 || !fp) return;

    while (fgets(buf, sizeof(buf), fp)) {
        cur++;
        if (cur == lineNum) {
            size_t len = strlen(buf);
            while (len > 0 && (buf[len - 1] == '\r' || buf[len - 1] == '\n' || buf[len - 1] == ' ' || buf[len - 1] == '\t')) {
                buf[--len] = '\0';
            }
            const char* start = buf;
            while (*start == ' ' || *start == '\t') start++;
            strncpy_s(outLine, outSize, start, _TRUNCATE);
            break;
        }
    }
    fclose(fp);
}

static int CompareTags(const void* a, const void* b)
{
    const TAG_ITEM* ta = (const TAG_ITEM*)a;
    const TAG_ITEM* tb = (const TAG_ITEM*)b;
    int cmp = _stricmp(ta->fileName, tb->fileName);
    if (cmp != 0) return cmp;
    return (ta->line - tb->line);
}

AVIS_CHM_API int AvisChm_ScrapeHeaders(
    const char* ctagsExePath,
    const char* headerDir,
    const char* outTagsJsonPath)
{
    char ctagsBin[MAX_PATH];
    char cmdLine[2048];
    int rc;

    if (!headerDir || !*headerDir || !outTagsJsonPath || !*outTagsJsonPath) {
        return 0;
    }

    ResolveCtagsPath(ctagsExePath, ctagsBin, sizeof(ctagsBin));

    snprintf(
        cmdLine,
        sizeof(cmdLine),
        "\"%s\" --output-format=json --fields=+nKSt --c-kinds=+pxstdefgm --extras=+q -f \"%s\" \"%s\\avis_*.h\"",
        ctagsBin,
        outTagsJsonPath,
        headerDir
    );

    rc = RunProcessHidden(cmdLine, headerDir);
    return (rc == 0 && GetFileAttributesA(outTagsJsonPath) != INVALID_FILE_ATTRIBUTES) ? 1 : 0;
}

static void WriteMsdnCss(const char* outHtmlDir)
{
    char cssPath[MAX_PATH];
    FILE* fp = NULL;

    snprintf(cssPath, sizeof(cssPath), "%s\\msdn.css", outHtmlDir);
    if (fopen_s(&fp, cssPath, "w") != 0 || !fp) return;

    fprintf(fp,
        "body { font-family: 'Segoe UI', Tahoma, Arial, sans-serif; font-size: 13px; color: #1b1b1b; background: #ffffff; margin: 0; padding: 0; }\n"
        ".banner { background: #004578; color: #ffffff; padding: 12px 20px; border-bottom: 3px solid #0078d4; }\n"
        ".banner h1 { margin: 0; font-size: 18px; font-weight: 600; }\n"
        ".banner .sub { font-size: 11px; color: #cce4f7; margin-top: 2px; }\n"
        ".content { padding: 18px 24px; max-width: 1050px; }\n"
        "h2 { font-size: 15px; color: #004578; border-bottom: 1px solid #d0d7de; padding-bottom: 4px; margin-top: 22px; }\n"
        ".syntax { background: #f4f6f8; border-left: 4px solid #0078d4; padding: 10px 14px; font-family: Consolas, 'Courier New', monospace; font-size: 12.5px; color: #111; overflow-x: auto; margin: 10px 0; }\n"
        "table.msdn { width: 100%%; border-collapse: collapse; margin-top: 10px; }\n"
        "table.msdn th { background: #eef3f8; color: #004578; text-align: left; padding: 7px 10px; border: 1px solid #cfd8e3; font-weight: 600; }\n"
        "table.msdn td { padding: 7px 10px; border: 1px solid #dce3ec; vertical-align: top; }\n"
        "code { font-family: Consolas, 'Courier New', monospace; font-size: 12px; color: #0b3c6d; }\n"
        ".badge { display: inline-block; padding: 1px 6px; font-size: 11px; border-radius: 3px; background: #e1effa; color: #004578; font-weight: 600; }\n"
        ".footer { margin-top: 30px; padding-top: 10px; border-top: 1px solid #e1e4e8; font-size: 11px; color: #666; }\n"
    );
    fclose(fp);
}

AVIS_CHM_API int AvisChm_GenerateMsdnSite(
    const char* title,
    const char* headerDir,
    const char* tagsJsonPath,
    const char* outHtmlDir)
{
    FILE* fp = NULL;
    char line[4096];
    TAG_ITEM* items = NULL;
    size_t count = 0, cap = 0;
    const char* docTitle = (title && *title) ? title : "AVIS / CVBPHP v1.4 Native API Reference";
    size_t i;

    if (!headerDir || !tagsJsonPath || !outHtmlDir) return 0;
    CreateDirectoryA(outHtmlDir, NULL);

    if (fopen_s(&fp, tagsJsonPath, "r") != 0 || !fp) return 0;

    while (fgets(line, sizeof(line), fp)) {
        TAG_ITEM item;
        char pathBuf[MAX_PATH];
        const char* base;

        if (!strstr(line, "\"_type\":\"tag\"")) continue;
        ZeroMemory(&item, sizeof(item));

        if (!ExtractJsonString(line, "name", item.name, sizeof(item.name))) continue;
        ExtractJsonString(line, "kind", item.kind, sizeof(item.kind));
        ExtractJsonString(line, "path", pathBuf, sizeof(pathBuf));
        ExtractJsonString(line, "signature", item.signature, sizeof(item.signature));
        ExtractJsonString(line, "typeref", item.typeref, sizeof(item.typeref));
        item.line = ExtractJsonInt(line, "line");

        base = strrchr(pathBuf, '\\');
        if (!base) base = strrchr(pathBuf, '/');
        base = base ? (base + 1) : pathBuf;
        strncpy_s(item.fileName, sizeof(item.fileName), base, _TRUNCATE);
        snprintf(item.fullPath, sizeof(item.fullPath), "%s\\%s", headerDir, item.fileName);

        if (count == cap) {
            size_t newCap = cap ? cap * 2 : 256;
            TAG_ITEM* resized = (TAG_ITEM*)realloc(items, newCap * sizeof(TAG_ITEM));
            if (!resized) break;
            items = resized;
            cap = newCap;
        }
        items[count++] = item;
    }
    fclose(fp);

    if (count > 1) {
        qsort(items, count, sizeof(TAG_ITEM), CompareTags);
    }

    WriteMsdnCss(outHtmlDir);

    /* Generate index.html, toc.hhc, index.hhk, and reference.hhp */
    {
        char idxHtml[MAX_PATH], hhcPath[MAX_PATH], hhkPath[MAX_PATH], hhpPath[MAX_PATH];
FILE *fIdx = NULL, *fHhc = NULL, *fHhk = NULL, *fHhp = NULL;
char curFile[128] = {0};
snprintf(idxHtml, sizeof(idxHtml), "%s\index.html", outHtmlDir);
snprintf(hhcPath, sizeof(hhcPath), "%s\toc.hhc", outHtmlDir);
snprintf(hhkPath, sizeof(hhkPath), "%s\index.hhk", outHtmlDir);
snprintf(hhpPath, sizeof(hhpPath), "%s\reference.hhp", outHtmlDir);
fopen_s(&fIdx, idxHtml, "w");
fopen_s(&fHhc, hhcPath, "w");
fopen_s(&fHhk, hhkPath, "w");
fopen_s(&fHhp, hhpPath, "w");
if (!fIdx || !fHhc || !fHhk || !fHhp) {
if (fIdx) fclose(fIdx);
if (fHhc) fclose(fHhc);
if (fHhk) fclose(fHhk);
if (fHhp) fclose(fHhp);
free(items);
return 0;
}
fprintf(fIdx,
"<meta charset="utf-8">%s"
"<link rel="stylesheet" href="msdn.css">"
"<div class="banner">%s<div class="sub">Native x64 C SDK & DLL Export Reference"
"<div class="content">Module Headers<table class="msdn">"
"Header ModuleExported Symbols\n",
docTitle, docTitle
);
fprintf(fHhc,
"\n\n"
"<OBJECT type="text/site properties"><param name="ImageType" value="Folder">\n"
"\n<OBJECT type="text/sitemap"><param name="Name" value="%s"><param name="Local" value="index.html">\n\n",
docTitle
);
fprintf(fHhk,
"\n\n\n"
);
fprintf(fHhp,
"[OPTIONS]\nCompatibility=1.1 or later\nCompiled file=avis_api_ref.chm\n"
"Contents file=toc.hhc\nDefault topic=index.html\nDisplay compile progress=No\n"
"Index file=index.hhk\nLanguage=0x409 English (United States)\nTitle=%s\n\n[FILES]\nindex.html\nmsdn.css\n",
docTitle
);
for (i = 0; i < count; i++) {
char modPage[160];
char modHtmlPath[MAX_PATH];
char escName[256], escProto[1024], rawLine[512];
FILE* fMod = NULL;
size_t j, symCount = 0;
if (_stricmp(curFile, items[i].fileName) != 0) {
strncpy_s(curFile, sizeof(curFile), items[i].fileName, _TRUNCATE);
for (j = i; j < count && _stricmp(items[j].fileName, curFile) == 0; j++) {
symCount++;
}
snprintf(modPage, sizeof(modPage), "%s.html", curFile);
snprintf(modHtmlPath, sizeof(modHtmlPath), "%s\%s", outHtmlDir, modPage);
fprintf(fIdx, "<a href="%s">%s%zu\n", modPage, curFile, symCount);
fprintf(fHhp, "%s\n", modPage);
fprintf(fHhc, "<OBJECT type="text/sitemap"><param name="Name" value="%s"><param name="Local" value="%s">\n\n", curFile, modPage);
if (fopen_s(&fMod, modHtmlPath, "w") == 0 && fMod) {
fprintf(fMod,
"<meta charset="utf-8">%s - %s"
"<link rel="stylesheet" href="msdn.css">"
"<div class="banner">%s<div class="sub">%s"
"<div class="content"><a href="index.html">« Back to Module Index\n",
curFile, docTitle, curFile, docTitle
);
for (j = i; j < i + symCount; j++) {
ExtractHeaderLine(items[j].fullPath, items[j].line, rawLine, sizeof(rawLine));
if (!rawLine[0]) {
snprintf(rawLine, sizeof(rawLine), "%s %s", items[j].name, items[j].signature);
}
HtmlEscape(items[j].name, escName, sizeof(escName));
HtmlEscape(rawLine, escProto, sizeof(escProto));
fprintf(fMod,
"<h2 id="%s">%s <span class="badge">%s"
"<div class="syntax">%s"
"<table class="msdn"><th style="width:140px">Header%s (Line %d)"
"Symbol Kind%s\n",
escName, escName, items[j].kind, escProto, curFile, items[j].line, items[j].kind
);
fprintf(fHhc, "<OBJECT type="text/sitemap"><param name="Name" value="%s"><param name="Local" value="%s#%s">\n",
escName, modPage, escName);
fprintf(fHhk, "<OBJECT type="text/sitemap"><param name="Name" value="%s"><param name="Local" value="%s#%s">\n",
escName, modPage, escName);
}
fprintf(fMod, "<div class="footer">Generated by AVIS_CHM + Universal Ctags\n");
fclose(fMod);
}
fprintf(fHhc, "\n");
}
}
fprintf(fIdx, "<div class="footer">Generated by AVIS_CHM + Universal Ctags\n");
fprintf(fHhc, "\n\n\n");
fprintf(fHhk, "\n\n");
fclose(fIdx);
fclose(fHhc);
fclose(fHhk);
fclose(fHhp);
}
free(items);
return 1;
}
AVIS_CHM_API int AvisChm_CompileProject(
const char* hhcExePath,
const char* hhpFilePath)
{
char hhcBin[MAX_PATH];
char cmdLine[2048];
int rc;
if (!hhpFilePath || !*hhpFilePath) return 0;
ResolveHhcPath(hhcExePath, hhcBin, sizeof(hhcBin));
snprintf(cmdLine, sizeof(cmdLine), ""%s" "%s"", hhcBin, hhpFilePath);
/* hhc.exe returns 1 on success and 0 on failure */
rc = RunProcessHidden(cmdLine, NULL);
return (rc == 1) ? 1 : 0;
}
AVIS_CHM_API int AvisChm_BuildApiReference(
const char* title,
const char* headerDir,
const char* outWorkDir,
const char* outChmPath)
{
char tagsPath[MAX_PATH];
char hhpPath[MAX_PATH];
char builtChm[MAX_PATH];
if (!headerDir || !outWorkDir || !outChmPath) return 0;
CreateDirectoryA(outWorkDir, NULL);
snprintf(tagsPath, sizeof(tagsPath), "%s\tags.json", outWorkDir);
snprintf(hhpPath, sizeof(hhpPath), "%s\reference.hhp", outWorkDir);
snprintf(builtChm, sizeof(builtChm), "%s\avis_api_ref.chm", outWorkDir);
if (!AvisChm_ScrapeHeaders(NULL, headerDir, tagsPath)) return 0;
if (!AvisChm_GenerateMsdnSite(title, headerDir, tagsPath, outWorkDir)) return 0;
if (!AvisChm_CompileProject(NULL, hhpPath)) return 0;
return CopyFileA(builtChm, outChmPath, FALSE) ? 1 : 0;
}
AVIS_CHM_API int AvisChm_OpenHelp(
HWND hwndParent,
const char* chmFilePath,
const char* topicPath)
{
typedef HWND (WINAPI *PFN_HtmlHelpA)(HWND, LPCSTR, UINT, DWORD_PTR);
HMODULE hHhctrl;
PFN_HtmlHelpA pHtmlHelpA;
char target[MAX_PATH * 2];
if (!chmFilePath || !*chmFilePath) return 0;
hHhctrl = LoadLibraryA("hhctrl.ocx");
if (!hHhctrl) return 0;
pHtmlHelpA = (PFN_HtmlHelpA)GetProcAddress(hHhctrl, "HtmlHelpA");
if (!pHtmlHelpA) {
FreeLibrary(hHhctrl);
return 0;
}
if (topicPath && *topicPath) {
snprintf(target, sizeof(target), "%s::/%s", chmFilePath, topicPath);
} else {
strncpy_s(target, sizeof(target), chmFilePath, _TRUNCATE);
}
/* HH_DISPLAY_TOPIC = 0x0000 */
return (pHtmlHelpA(hwndParent, target, 0x0000, 0) != NULL) ? 1 : 0;
}
BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved)
{
(void)hinstDLL;
(void)fdwReason;
(void)lpvReserved;
return TRUE;
}