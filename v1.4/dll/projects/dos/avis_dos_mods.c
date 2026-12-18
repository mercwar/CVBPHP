#define WIN32_LEAN_AND_MEAN
#include <windows.h>

typedef struct {
    const char* name;
    const char* category;
    int         isExt;
    const char* syntax;
    const char* switches;
    const char* desc;
    const char* example;
} CmdHelpRow;

typedef struct {
    char name[48];
    char category[32];
    int  isExt;
    char syntax[256];
    char switches[192];
    char desc[256];
    char example[256];
} CustomCmdRow;

int         DosBuiltins_Count(void);
const char* DosBuiltins_NameAt(int idx);
int         DosBuiltins_Find(const char* key, CmdHelpRow* outRow);

#define MAX_CUSTOM_CMDS 512

static CustomCmdRow g_customRows[MAX_CUSTOM_CMDS];
static int          g_customCount = 0;
static int          g_modMode     = 0;

static void NormalizeKey(const char* in, char* out, int maxOut) {
    if (!in || !out || maxOut <= 0) return;
    while (*in == ' ' || *in == '\t' || *in == '@') in++;
    int i = 0;
    while (in[i] && in[i] != ' ' && in[i] != '\t' && in[i] != '/' && i + 1 < maxOut) {
        char c = in[i];
        if (c >= 'a' && c <= 'z') c = (char)(c - 32);
        out[i++] = c;
    }
    out[i] = '\0';
}

static int FindResolvedCmd(const char* name, CmdHelpRow* outRow, int* outIsCustom) {
    char key[48] = {0};
    NormalizeKey(name, key, sizeof(key));
    if (!key[0]) return 0;

    if (g_modMode == 0 || g_modMode == 2) {
        for (int i = g_customCount - 1; i >= 0; i--) {
            if (lstrcmpiA(g_customRows[i].name, key) == 0) {
                outRow->name     = g_customRows[i].name;
                outRow->category = g_customRows[i].category;
                outRow->isExt    = g_customRows[i].isExt;
                outRow->syntax   = g_customRows[i].syntax;
                outRow->switches = g_customRows[i].switches;
                outRow->desc     = g_customRows[i].desc;
                outRow->example  = g_customRows[i].example;
                if (outIsCustom) *outIsCustom = 1;
                return 1;
            }
        }
    }

    if (g_modMode == 0 || g_modMode == 1) {
        if (DosBuiltins_Find(key, outRow)) {
            if (outIsCustom) *outIsCustom = 0;
            return 1;
        }
    }
    return 0;
}

static void PutRaw(char* dst, int max, int* p, const char* s) {
    for (; *s && *p + 1 < max; s++) dst[(*p)++] = *s;
}

static void PutJsonStr(char* dst, int max, int* p, const char* s) {
    for (; *s; s++) {
        if (*s == '"' || *s == '\\') {
            if (*p + 2 >= max) return;
            dst[(*p)++] = '\\';
            dst[(*p)++] = *s;
        } else {
            if (*p + 1 >= max) return;
            dst[(*p)++] = *s;
        }
    }
}

void DosMod_SetMode(int mode) {
    g_modMode = (mode >= 0 && mode <= 2) ? mode : 0;
}

void DosMod_ClearCustom(void) {
    SecureZeroMemory(g_customRows, sizeof(g_customRows));
    g_customCount = 0;
}

int DosMod_AddCommand(const char* name, const char* cat, int isExt, const char* syntax, const char* switches, const char* desc, const char* example) {
    char key[48] = {0};
    NormalizeKey(name, key, sizeof(key));
    if (!key[0]) return 0;

    int slot = -1;
    for (int i = 0; i < g_customCount; i++) {
        if (lstrcmpiA(g_customRows[i].name, key) == 0) {
            slot = i;
            break;
        }
    }
    if (slot < 0) {
        if (g_customCount >= MAX_CUSTOM_CMDS) return 0;
        slot = g_customCount++;
    }

    lstrcpynA(g_customRows[slot].name, key, sizeof(g_customRows[slot].name));
    lstrcpynA(g_customRows[slot].category, (cat && cat[0]) ? cat : "CustomMod", sizeof(g_customRows[slot].category));
    g_customRows[slot].isExt = isExt ? 1 : 0;
    lstrcpynA(g_customRows[slot].syntax, syntax ? syntax : key, sizeof(g_customRows[slot].syntax));
    lstrcpynA(g_customRows[slot].switches, switches ? switches : "", sizeof(g_customRows[slot].switches));
    lstrcpynA(g_customRows[slot].desc, desc ? desc : "", sizeof(g_customRows[slot].desc));
    lstrcpynA(g_customRows[slot].example, example ? example : key, sizeof(g_customRows[slot].example));
    return 1;
}

static void CopyTrimField(const char* start, const char* end, char* out, int maxOut) {
    while (start < end && (*start == ' ' || *start == '\t')) start++;
    while (end > start && (*(end - 1) == ' ' || *(end - 1) == '\t')) end--;
    int len = (int)(end - start);
    if (len >= maxOut) len = maxOut - 1;
    if (len > 0) CopyMemory(out, start, (size_t)len);
    out[len > 0 ? len : 0] = '\0';
}

int DosMod_LoadFile(const char* filePathUtf8, int appendMode) {
    if (!filePathUtf8 || !filePathUtf8[0]) return -1;
    if (!appendMode) DosMod_ClearCustom();

    wchar_t wPath[MAX_PATH] = {0};
    MultiByteToWideChar(CP_UTF8, 0, filePathUtf8, -1, wPath, MAX_PATH);

    HANDLE hFile = CreateFileW(wPath, GENERIC_READ, FILE_SHARE_READ, NULL, OPEN_EXISTING, FILE_ATTRIBUTE_NORMAL, NULL);
    if (hFile == INVALID_HANDLE_VALUE) return -1;

    DWORD fileSize = GetFileSize(hFile, NULL);
    if (fileSize == INVALID_FILE_SIZE || fileSize == 0 || fileSize > 2 * 1024 * 1024) {
        CloseHandle(hFile);
        return 0;
    }

    char* buf = (char*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)fileSize + 4);
    if (!buf) {
        CloseHandle(hFile);
        return -1;
    }

    DWORD bytesRead = 0;
    ReadFile(hFile, buf, fileSize, &bytesRead, NULL);
    CloseHandle(hFile);

    int loaded = 0;
    const char* p = buf;
    if (bytesRead >= 3 && (unsigned char)p[0] == 0xEF && (unsigned char)p[1] == 0xBB && (unsigned char)p[2] == 0xBF) {
        p += 3;
    }

    while (*p) {
        const char* st = p;
        while (*p && *p != '\r' && *p != '\n') p++;
        const char* end = p;

        const char* scan = st;
        while (scan < end && (*scan == ' ' || *scan == '\t')) scan++;
        if (scan < end && *scan != '#' && *scan != ';') {
            char fields[7][256];
            for (int f = 0; f < 7; f++) fields[f][0] = '\0';

            const char* cur = scan;
            for (int f = 0; f < 7 && cur <= end; f++) {
                const char* bar = cur;
                while (bar < end && *bar != '|') bar++;
                CopyTrimField(cur, bar, fields[f], sizeof(fields[f]));
                cur = (bar < end) ? (bar + 1) : (end + 1);
            }
            if (fields[0][0]) {
                int isExt = (fields[2][0] == '1' || fields[2][0] == 't' || fields[2][0] == 'T') ? 1 : 0;
                if (DosMod_AddCommand(fields[0], fields[1], isExt, fields[3], fields[4], fields[5], fields[6])) {
                    loaded++;
                }
            }
        }
        if (*p == '\r' && *(p + 1) == '\n') p += 2;
        else if (*p == '\r' || *p == '\n') p++;
    }

    HeapFree(GetProcessHeap(), 0, buf);
    return loaded;
}

int DosHelp_LookupJson(const char* cmd, char* out, int max) {
    if (!out || max <= 0) return 0;
    CmdHelpRow h = {0};
    int isCustom = 0;
    if (!FindResolvedCmd(cmd, &h, &isCustom)) {
        lstrcpynA(out, "{\"found\":false}", max);
        return 0;
    }
    int p = 0;
    PutRaw(out, max, &p, "{\"found\":true,\"name\":\"");
    PutJsonStr(out, max, &p, h.name);
    PutRaw(out, max, &p, "\",\"category\":\"");
    PutJsonStr(out, max, &p, h.category);
    PutRaw(out, max, &p, h.isExt ? "\",\"isExtension\":true" : "\",\"isExtension\":false");
    PutRaw(out, max, &p, isCustom ? ",\"isCustomMod\":true,\"syntax\":\"" : ",\"isCustomMod\":false,\"syntax\":\"");
    PutJsonStr(out, max, &p, h.syntax);
    PutRaw(out, max, &p, "\",\"switches\":\"");
    PutJsonStr(out, max, &p, h.switches);
    PutRaw(out, max, &p, "\",\"description\":\"");
    PutJsonStr(out, max, &p, h.desc);
    PutRaw(out, max, &p, "\",\"example\":\"");
    PutJsonStr(out, max, &p, h.example);
    PutRaw(out, max, &p, "\"}");
    out[p] = '\0';
    return 1;
}

int DosHelp_ListCsv(char* out, int max) {
    if (!out || max <= 0) return 0;
    int p = 0, total = 0;
    int builtinCount = DosBuiltins_Count();

    if (g_modMode == 0 || g_modMode == 1) {
        for (int i = 0; i < builtinCount; i++) {
            const char* bName = DosBuiltins_NameAt(i);
            if (bName) {
                if (total > 0) PutRaw(out, max, &p, ",");
                PutRaw(out, max, &p, bName);
                total++;
            }
        }
    }
    if (g_modMode == 0 || g_modMode == 2) {
        for (int i = 0; i < g_customCount; i++) {
            int dup = (g_modMode == 0 && DosBuiltins_Find(g_customRows[i].name, NULL)) ? 1 : 0;
            if (!dup) {
                if (total > 0) PutRaw(out, max, &p, ",");
                PutRaw(out, max, &p, g_customRows[i].name);
                total++;
            }
        }
    }
    out[p] = '\0';
    return total;
}

int DosHelp_BuildCmd(const char* cmd, const char* args, char* out, int max) {
    if (!out || max <= 0) return 0;
    out[0] = '\0';
    if (!cmd || !cmd[0]) return 0;
    int p = 0;
    CmdHelpRow h = {0};
    if (FindResolvedCmd(cmd, &h, NULL)) {
        PutRaw(out, max, &p, h.name);
    } else {
        while (*cmd == ' ' || *cmd == '\t') cmd++;
        PutRaw(out, max, &p, cmd);
    }

    if (args) {
        while (*args == ' ' || *args == '\t') args++;
        if (*args) {
            PutRaw(out, max, &p, " ");
            PutRaw(out, max, &p, args);
        }
    }
    out[p] = '\0';
    return p;
}
