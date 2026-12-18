#ifndef AVIS_CHM_INTERNAL_H
#define AVIS_CHM_INTERNAL_H

#include "avis_chm.h"
#include <stddef.h>

typedef struct {
    char name[128];
    char kind[32];
    char fileName[128];
    char fullPath[MAX_PATH];
    char signature[512];
    char typeref[128];
    int  line;
} TAG_ITEM;

int  AvisChm_RunProcessHidden(const char* cmdLine, const char* workDir);
void AvisChm_ResolveCtagsPath(const char* userPath, char* outPath, size_t outSize);
void AvisChm_ResolveHhcPath(const char* userPath, char* outPath, size_t outSize);
int  AvisChm_BuildMsdnHtmlFiles(const char* title, const char* headerDir, const char* tagsJsonPath, const char* outHtmlDir);

#endif /* AVIS_CHM_INTERNAL_H */
