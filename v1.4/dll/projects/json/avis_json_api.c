#ifndef AVIS_JSON_EXPORTS
#define AVIS_JSON_EXPORTS
#endif
#include "avis_json.h"

#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include "cJSON.h"

cJSON*  Json_Navigate(cJSON* root, const char* path, int createMissing);
int     JsonQuery_Validate(const char* jsonText, char* outErr, int maxErr);
int     JsonQuery_GetStr(const char* jsonText, const char* path, const char* defVal, char* outBuf, int maxBytes);
int64_t JsonQuery_GetInt(const char* jsonText, const char* path, int64_t defaultVal);
int     JsonQuery_GetBool(const char* jsonText, const char* path, int defaultVal);
int     JsonQuery_GetArrayCount(const char* jsonText, const char* arrayPath);
int     JsonQuery_ListKeys(const char* jsonText, const char* objPath, char* outBuf, int maxBytes);

static int SerializeAndFree(cJSON* root, int pretty, char* outBuf, int maxBytes) {
    if (!root) return 0;
    char* printed = pretty ? cJSON_Print(root) : cJSON_PrintUnformatted(root);
    cJSON_Delete(root);
    if (!printed) return 0;

    lstrcpynA(outBuf, printed, maxBytes);
    cJSON_free(printed);
    return lstrlenA(outBuf);
}

static int SetNodeAtPath(const char* jsonText, const char* path, cJSON* newNode, char* outBuf, int maxBytes) {
    if (!outBuf || maxBytes <= 0) {
        if (newNode) cJSON_Delete(newNode);
        return 0;
    }
    outBuf[0] = '\0';
    if (!path || !path[0] || !newNode) {
        if (newNode) cJSON_Delete(newNode);
        return 0;
    }

    cJSON* root = (jsonText && jsonText[0]) ? cJSON_Parse(jsonText) : cJSON_CreateObject();
    if (!root) root = cJSON_CreateObject();

    char parentPath[512] = {0};
    char leafKey[128] = {0};
    int len = lstrlenA(path);
    int lastDot = -1;
    for (int i = 0; i < len; i++) {
        if (path[i] == '.') lastDot = i;
    }

    cJSON* parent = root;
    if (lastDot >= 0) {
        int pLen = (lastDot < 511) ? lastDot : 511;
        CopyMemory(parentPath, path, (size_t)pLen);
        parentPath[pLen] = '\0';
        lstrcpynA(leafKey, path + lastDot + 1, sizeof(leafKey));
        parent = Json_Navigate(root, parentPath, 1);
    } else {
        lstrcpynA(leafKey, path, sizeof(leafKey));
    }

    if (!parent || !cJSON_IsObject(parent) || !leafKey[0]) {
        cJSON_Delete(newNode);
        cJSON_Delete(root);
        return 0;
    }

    if (cJSON_HasObjectItem(parent, leafKey)) {
        cJSON_ReplaceItemInObjectCaseSensitive(parent, leafKey, newNode);
    } else {
        cJSON_AddItemToObject(parent, leafKey, newNode);
    }

    return SerializeAndFree(root, 1, outBuf, maxBytes);
}

AVIS_JSON_API int AVIS_CALL AvisJson_Validate(const char* jsonText, char* outErrBuf, int maxErrBytes) {
    return JsonQuery_Validate(jsonText, outErrBuf, maxErrBytes);
}

AVIS_JSON_API int AVIS_CALL AvisJson_Format(const char* jsonText, int prettyPrint, char* outJsonBuf, int maxOutBytes) {
    if (!outJsonBuf || maxOutBytes <= 0) return 0;
    outJsonBuf[0] = '\0';
    if (!jsonText || !jsonText[0]) return 0;
    cJSON* root = cJSON_Parse(jsonText);
    if (!root) return 0;
    return SerializeAndFree(root, prettyPrint, outJsonBuf, maxOutBytes);
}

AVIS_JSON_API int AVIS_CALL AvisJson_GetStr(const char* jsonText, const char* path, const char* defVal, char* outBuf, int maxBytes) {
    return JsonQuery_GetStr(jsonText, path, defVal, outBuf, maxBytes);
}

AVIS_JSON_API int64_t AVIS_CALL AvisJson_GetInt(const char* jsonText, const char* path, int64_t defaultVal) {
    return JsonQuery_GetInt(jsonText, path, defaultVal);
}

AVIS_JSON_API int AVIS_CALL AvisJson_GetBool(const char* jsonText, const char* path, int defaultVal) {
    return JsonQuery_GetBool(jsonText, path, defaultVal);
}

AVIS_JSON_API int AVIS_CALL AvisJson_GetArrayCount(const char* jsonText, const char* arrayPath) {
    return JsonQuery_GetArrayCount(jsonText, arrayPath);
}

AVIS_JSON_API int AVIS_CALL AvisJson_ListKeys(const char* jsonText, const char* objPath, char* outBuf, int maxBytes) {
    return JsonQuery_ListKeys(jsonText, objPath, outBuf, maxBytes);
}

AVIS_JSON_API int AVIS_CALL AvisJson_SetStr(const char* jsonText, const char* path, const char* value, char* outJsonBuf, int maxOutBytes) {
    return SetNodeAtPath(jsonText, path, cJSON_CreateString(value ? value : ""), outJsonBuf, maxOutBytes);
}

AVIS_JSON_API int AVIS_CALL AvisJson_SetInt(const char* jsonText, const char* path, int64_t value, char* outJsonBuf, int maxOutBytes) {
    return SetNodeAtPath(jsonText, path, cJSON_CreateNumber((double)value), outJsonBuf, maxOutBytes);
}

AVIS_JSON_API int AVIS_CALL AvisJson_SetBool(const char* jsonText, const char* path, int boolVal, char* outJsonBuf, int maxOutBytes) {
    return SetNodeAtPath(jsonText, path, cJSON_CreateBool(boolVal ? 1 : 0), outJsonBuf, maxOutBytes);
}

AVIS_JSON_API int AVIS_CALL AvisJson_SetRawJson(const char* jsonText, const char* path, const char* rawJsonValue, char* outJsonBuf, int maxOutBytes) {
    cJSON* parsed = (rawJsonValue && rawJsonValue[0]) ? cJSON_Parse(rawJsonValue) : cJSON_CreateNull();
    if (!parsed) return 0;
    return SetNodeAtPath(jsonText, path, parsed, outJsonBuf, maxOutBytes);
}

AVIS_JSON_API int AVIS_CALL AvisJson_DeletePath(const char* jsonText, const char* path, char* outJsonBuf, int maxOutBytes) {
    if (!outJsonBuf || maxOutBytes <= 0) return 0;
    outJsonBuf[0] = '\0';
    if (!jsonText || !jsonText[0] || !path || !path[0]) return 0;

    cJSON* root = cJSON_Parse(jsonText);
    if (!root) return 0;

    char parentPath[512] = {0};
    char leafKey[128] = {0};
    int len = lstrlenA(path);
    int lastDot = -1;
    for (int i = 0; i < len; i++) {
        if (path[i] == '.') lastDot = i;
    }

    cJSON* parent = root;
    if (lastDot >= 0) {
        int pLen = (lastDot < 511) ? lastDot : 511;
        CopyMemory(parentPath, path, (size_t)pLen);
        parentPath[pLen] = '\0';
        lstrcpynA(leafKey, path + lastDot + 1, sizeof(leafKey));
        parent = Json_Navigate(root, parentPath, 0);
    } else {
        lstrcpynA(leafKey, path, sizeof(leafKey));
    }

    if (parent && cJSON_IsObject(parent) && leafKey[0]) {
        cJSON_DeleteItemFromObjectCaseSensitive(parent, leafKey);
    }

    return SerializeAndFree(root, 1, outJsonBuf, maxOutBytes);
}

AVIS_JSON_API int AVIS_CALL AvisJson_MergePatch(const char* targetJson, const char* patchJson, char* outJsonBuf, int maxOutBytes) {
    if (!outJsonBuf || maxOutBytes <= 0) return 0;
    outJsonBuf[0] = '\0';
    if (!targetJson || !patchJson) return 0;

    cJSON* target = cJSON_Parse(targetJson);
    cJSON* patch  = cJSON_Parse(patchJson);
    if (!target || !patch) {
        if (target) cJSON_Delete(target);
        if (patch) cJSON_Delete(patch);
        return 0;
    }

    cJSON* child = NULL;
    cJSON_ArrayForEach(child, patch) {
        if (child->string) {
            if (cJSON_IsNull(child)) {
                cJSON_DeleteItemFromObjectCaseSensitive(target, child->string);
            } else {
                cJSON* dup = cJSON_Duplicate(child, 1);
                if (cJSON_HasObjectItem(target, child->string)) {
                    cJSON_ReplaceItemInObjectCaseSensitive(target, child->string, dup);
                } else {
                    cJSON_AddItemToObject(target, child->string, dup);
                }
            }
        }
    }

    cJSON_Delete(patch);
    return SerializeAndFree(target, 1, outJsonBuf, maxOutBytes);
}

BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved) {
    (void)lpvReserved;
    if (fdwReason == DLL_PROCESS_ATTACH) DisableThreadLibraryCalls(hinstDLL);
    return TRUE;
}
