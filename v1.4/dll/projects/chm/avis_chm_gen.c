#ifndef AVIS_CHM_EXPORTS
#define AVIS_CHM_EXPORTS
#endif

#include "avis_chm_internal.h"
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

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
            if (*p == 'n' || *p == 't' || *p == 'r') outVal[i++] = ' ';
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
            const char* start = buf;
            while (len > 0 && (buf[len - 1] == '\r' || buf[len - 1] == '\n' || buf[len - 1] == ' ' || buf[len - 1] == '\t')) {
                buf[--len] = '\0';
            }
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

static void WriteMsdnCss(const char* outHtmlDir)
{
    char cssPath[MAX_PATH];
    FILE* fp = NULL;

    snprintf(cssPath, sizeof(cssPath), "%s\\msdn.css", outHtmlDir);
    if (fopen_s(&fp, cssPath, "w") != 0 || !fp) return;

    fputs("body { font-family: 'Segoe UI', Tahoma, Arial, sans-serif; font-size: 13px; color: #1b1b1b; background: #ffffff; margin: 0; padding: 0; }\n", fp);
    fputs(".banner { background: #004578; color: #ffffff; padding: 12px 20px; border-bottom: 3px solid #0078d4; }\n", fp);
    fputs(".banner h1 { margin: 0; font-size: 18px; font-weight: 600; }\n", fp);
    fputs(".banner .sub { font-size: 11px; color: #cce4f7; margin-top: 2px; }\n", fp);
    fputs(".content { padding: 18px 24px; max-width: 1050px; }\n", fp);
    fputs("h2 { font-size: 15px; color: #004578; border-bottom: 1px solid #d0d7de; padding-bottom: 4px; margin-top: 22px; }\n", fp);
    fputs(".syntax { background: #f4f6f8; border-left: 4px solid #0078d4; padding: 10px 14px; font-family: Consolas, 'Courier New', monospace; font-size: 12.5px; color: #111; overflow-x: auto; margin: 10px 0; }\n", fp);
    fputs("table.msdn { width: 100%; border-collapse: collapse; margin-top: 10px; }\n", fp);
    fputs("table.msdn th { background: #eef3f8; color: #004578; text-align: left; padding: 7px 10px; border: 1px solid #cfd8e3; font-weight: 600; }\n", fp);
    fputs("table.msdn td { padding: 7px 10px; border: 1px solid #dce3ec; vertical-align: top; }\n", fp);
    fputs("code { font-family: Consolas, 'Courier New', monospace; font-size: 12px; color: #0b3c6d; }\n", fp);
    fputs(".badge { display: inline-block; padding: 1px 6px; font-size: 11px; border-radius: 3px; background: #e1effa; color: #004578; font-weight: 600; }\n", fp);
    fputs(".footer { margin-top: 30px; padding-top: 10px; border-top: 1px solid #e1e4e8; font-size: 11px; color: #666; }\n", fp);
    fclose(fp);
}

static void WriteHtmlHeader(FILE* fp, const char* pageTitle, const char* bannerTitle, const char* subTitle)
{
    fprintf(fp, "<!DOCTYPE html>\n<html>\n<head>\n<meta charset='utf-8'>\n<title>%s</title>\n", pageTitle);
    fputs("<link rel='stylesheet' href='msdn.css'>\n</head>\n<body>\n", fp);
    fprintf(fp, "<div class='banner'><h1>%s</h1><div class='sub'>%s</div></div>\n", bannerTitle, subTitle);
    fputs("<div class='content'>\n", fp);
}

static void WriteHtmlFooter(FILE* fp)
{
    fputs("<div class='footer'>Generated by AVIS_CHM + Universal Ctags</div>\n</div>\n</body>\n</html>\n", fp);
}

static void WriteSitemapItem(FILE* fp, const char* name, const char* localUrl)
{
    fprintf(fp, "<LI><OBJECT type='text/sitemap'><param name='Name' value='%s'><param name='Local' value='%s'></OBJECT>\n", name, localUrl);
}

int AvisChm_BuildMsdnHtmlFiles(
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

    {
        char idxHtml[MAX_PATH], hhcPath[MAX_PATH], hhkPath[MAX_PATH], hhpPath[MAX_PATH];
        FILE *fIdx = NULL, *fHhc = NULL, *fHhk = NULL, *fHhp = NULL;
        char curFile[128] = {0};

        snprintf(idxHtml, sizeof(idxHtml), "%s\\index.html", outHtmlDir);
        snprintf(hhcPath, sizeof(hhcPath), "%s\\toc.hhc", outHtmlDir);
        snprintf(hhkPath, sizeof(hhkPath), "%s\\index.hhk", outHtmlDir);
        snprintf(hhpPath, sizeof(hhpPath), "%s\\reference.hhp", outHtmlDir);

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

        WriteHtmlHeader(fIdx, docTitle, docTitle, "Native x64 C SDK &amp; DLL Export Reference");
        fputs("<h2>Module Headers</h2>\n<table class='msdn'>\n<tr><th>Header Module</th><th>Exported Symbols</th></tr>\n", fIdx);

        fputs("<!DOCTYPE HTML PUBLIC '-//IETF//DTD HTML//EN'>\n<HTML><BODY>\n", fHhc);
        fputs("<OBJECT type='text/site properties'><param name='ImageType' value='Folder'></OBJECT>\n<UL>\n", fHhc);
        WriteSitemapItem(fHhc, docTitle, "index.html");
        fputs("<UL>\n", fHhc);

        fputs("<!DOCTYPE HTML PUBLIC '-//IETF//DTD HTML//EN'>\n<HTML><BODY>\n<UL>\n", fHhk);

        fprintf(fHhp,
            "[OPTIONS]\nCompatibility=1.1 or later\nCompiled file=avis_api_ref.chm\n"
            "Contents file=toc.hhc\nDefault topic=index.html\nDisplay compile progress=No\n"
            "Index file=index.hhk\nLanguage=0x409 English (United States)\nTitle=%s\n\n[FILES]\nindex.html\nmsdn.css\n",
            docTitle
        );

        for (i = 0; i < count; i++) {
            char modPage[160];
            char modHtmlPath[MAX_PATH];
            char modTitle[256];
            char escName[256], escProto[1024], rawLine[1024], targetLink[320];
            FILE* fMod = NULL;
            size_t j, symCount = 0;

            if (_stricmp(curFile, items[i].fileName) != 0) {
                strncpy_s(curFile, sizeof(curFile), items[i].fileName, _TRUNCATE);

                for (j = i; j < count && _stricmp(items[j].fileName, curFile) == 0; j++) {
                    symCount++;
                }

                snprintf(modPage, sizeof(modPage), "%s.html", curFile);
snprintf(modHtmlPath, sizeof(modHtmlPath), "%s\%s", outHtmlDir, modPage);
snprintf(modTitle, sizeof(modTitle), "%s - %s", curFile, docTitle);
fprintf(fIdx, "%s%zu\n", modPage, curFile, symCount);
fprintf(fHhp, "%s\n", modPage);
WriteSitemapItem(fHhc, curFile, modPage);
fputs("\n", fHhc);
if (fopen_s(&fMod, modHtmlPath, "w") == 0 && fMod) {
WriteHtmlHeader(fMod, modTitle, curFile, docTitle);
fputs("« Back to Module Index\n", fMod);
for (j = i; j < i + symCount; j++) {
ExtractHeaderLine(items[j].fullPath, items[j].line, rawLine, sizeof(rawLine));
if (!rawLine[0]) {
snprintf(rawLine, sizeof(rawLine), "%s %s", items[j].name, items[j].signature);
}
HtmlEscape(items[j].name, escName, sizeof(escName));
HtmlEscape(rawLine, escProto, sizeof(escProto));
fprintf(fMod, "%s %s\n", escName, escName, items[j].kind);
fprintf(fMod, "%s\n", escProto);
fprintf(fMod, "Header%s (Line %d)\n", curFile, items[j].line);
fprintf(fMod, "Symbol Kind%s\n", items[j].kind);
snprintf(targetLink, sizeof(targetLink), "%s#%s", modPage, escName);
WriteSitemapItem(fHhc, escName, targetLink);
WriteSitemapItem(fHhk, escName, targetLink);
}
WriteHtmlFooter(fMod);
fclose(fMod);
}
fputs("\n", fHhc);
}
}
fputs("\n", fIdx);
WriteHtmlFooter(fIdx);
fputs("\n\n\n\n", fHhc);
fputs("\n\n\n", fHhk);
fclose(fIdx);
fclose(fHhc);
fclose(fHhk);
fclose(fHhp);
}
free(items);
return 1;
}