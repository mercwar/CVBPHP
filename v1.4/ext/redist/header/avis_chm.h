#ifndef AVIS_CHM_H
#define AVIS_CHM_H

#include <windows.h>

#ifdef AVIS_CHM_EXPORTS
#define AVIS_CHM_API __declspec(dllexport)
#else
#define AVIS_CHM_API __declspec(dllimport)
#endif

#ifdef __cplusplus
extern "C" {
#endif

/* Run Universal Ctags over headerDir (e.g. ext\redist\header) and write JSON tags file */
AVIS_CHM_API int AvisChm_ScrapeHeaders(
    const char* ctagsExePath,
    const char* headerDir,
    const char* outTagsJsonPath
);

/* Convert scraped JSON tags + headers into MSDN-style HTML pages + .hhp/.hhc/.hhk project */
AVIS_CHM_API int AvisChm_GenerateMsdnSite(
    const char* title,
    const char* headerDir,
    const char* tagsJsonPath,
    const char* outHtmlDir
);

/* Compile an .hhp HTML Help project into a .chm binary via Microsoft HTML Help Workshop (hhc.exe) */
AVIS_CHM_API int AvisChm_CompileProject(
    const char* hhcExePath,
    const char* hhpFilePath
);

/* One-shot pipeline: Scrape headers -> Generate MSDN HTML/HHP -> Compile .chm */
AVIS_CHM_API int AvisChm_BuildApiReference(
    const char* title,
    const char* headerDir,
    const char* outWorkDir,
    const char* outChmPath
);

/* Open a compiled .chm file (optionally jumping to a specific topic HTML path, e.g. "avis_xml.h.html") */
AVIS_CHM_API int AvisChm_OpenHelp(
    HWND hwndParent,
    const char* chmFilePath,
    const char* topicPath
);

#ifdef __cplusplus
}
#endif

#endif /* AVIS_CHM_H */
