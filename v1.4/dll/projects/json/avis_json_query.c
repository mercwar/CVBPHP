#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <stdint.h>
#include "cJSON.h"

cJSON* Json_Navigate(cJSON* root, const char* path, int createMissing) {
    if (!root) return NULL;
    if (!path || !path[0]) return root;

    cJSON* cur = root;
    const char* p = path;

    while (*p && cur) {
        while (*p == '.') p++;
        if (!*p) break;

        if (*p == '[') {
            p++;
            int idx = 0;
            while (*p >= '0' && *p <= '9') {
                idx = (idx * 10) + (*p - '0');
                p++;
            }
            if (*p == ']') p++;
            if (!cJSON_IsArray(cur)) return NULL;
            cur = cJSON_GetArrayItem(cur, idx);
        } else {
            char key[128] = {0};
            int k = 0;
            while (*p && *p != '.' && *p != '[' && k < 127) {
                key[k++] = *p++;
            }
            key[k] = '\0';
            if (!cJSON_IsObject(cur)) return NULL;

            cJSON* next = cJSON_GetObjectItemCaseSensitive(cur, key);
            if (!next && createMissing) {
                next = cJSON_CreateObject();
                cJSON_AddItemToObject(cur, key, next);
            }
            cur = next;
        }
    }
    return cur;
}

int JsonQuery_Validate(const char* jsonText, char* outErr, int maxErr) {
    if (outErr && maxErr > 0) outErr[0] = '\0';
    if (!jsonText || !jsonText[0]) {
        if (outErr && maxErr > 0) lstrcpynA(outErr, "ERROR: Empty JSON input", maxErr);
        return 0;
    }

    cJSON* root = cJSON_Parse(jsonText);
    if (!root) {
        const char* errPtr = cJSON_GetErrorPtr();
        if (outErr && maxErr > 0) {
            if (errPtr) lstrcpynA(outErr, errPtr, maxErr);
            else lstrcpynA(outErr, "ERROR: Invalid JSON syntax", maxErr);
        }
        return 0;
    }
    cJSON_Delete(root);
    if (outErr && maxErr > 0) lstrcpynA(outErr, "OK", maxErr);
    return 1;
}

int JsonQuery_GetStr(const char* jsonText, const char* path, const char* defVal, char* outBuf, int maxBytes) {
    if (!outBuf || maxBytes <= 0) return 0;
    outBuf[0] = '\0';

    cJSON* root = (jsonText && jsonText[0]) ? cJSON_Parse(jsonText) : NULL;
    if (!root) {
        if (defVal) lstrcpynA(outBuf, defVal, maxBytes);
        return lstrlenA(outBuf);
    }

    cJSON* item = Json_Navigate(root, path, 0);
    if (!item || cJSON_IsNull(item)) {
        cJSON_Delete(root);
        if (defVal) lstrcpynA(outBuf, defVal, maxBytes);
        return lstrlenA(outBuf);
    }

    if (cJSON_IsString(item) && item->valuestring) {
        lstrcpynA(outBuf, item->valuestring, maxBytes);
    } else {
        char* printed = cJSON_PrintUnformatted(item);
        if (printed) {
            lstrcpynA(outBuf, printed, maxBytes);
            cJSON_free(printed);
        }
    }

    cJSON_Delete(root);
    return lstrlenA(outBuf);
}

int64_t JsonQuery_GetInt(const char* jsonText, const char* path, int64_t defaultVal) {
    cJSON* root = (jsonText && jsonText[0]) ? cJSON_Parse(jsonText) : NULL;
    if (!root) return defaultVal;

    cJSON* item = Json_Navigate(root, path, 0);
    int64_t res = defaultVal;
    if (item && cJSON_IsNumber(item)) {
        res = (int64_t)item->valuedouble;
    }
    cJSON_Delete(root);
    return res;
}

int JsonQuery_GetBool(const char* jsonText, const char* path, int defaultVal) {
    cJSON* root = (jsonText && jsonText[0]) ? cJSON_Parse(jsonText) : NULL;
    if (!root) return defaultVal;

    cJSON* item = Json_Navigate(root, path, 0);
    int res = defaultVal;
    if (item && cJSON_IsBool(item)) {
        res = cJSON_IsTrue(item) ? 1 : 0;
    }
    cJSON_Delete(root);
    return res;
}

int JsonQuery_GetArrayCount(const char* jsonText, const char* arrayPath) {
    cJSON* root = (jsonText && jsonText[0]) ? cJSON_Parse(jsonText) : NULL;
    if (!root) return -1;

    cJSON* item = Json_Navigate(root, arrayPath, 0);
    int count = (item && cJSON_IsArray(item)) ? cJSON_GetArraySize(item) : -1;
    cJSON_Delete(root);
    return count;
}

int JsonQuery_ListKeys(const char* jsonText, const char* objPath, char* outBuf, int maxBytes) {
    if (!outBuf || maxBytes <= 0) return 0;
    outBuf[0] = '\0';

    cJSON* root = (jsonText && jsonText[0]) ? cJSON_Parse(jsonText) : NULL;
    if (!root) return 0;

    cJSON* item = Json_Navigate(root, objPath, 0);
    if (!item || !cJSON_IsObject(item)) {
        cJSON_Delete(root);
        return 0;
    }

    int w = 0, count = 0;
    cJSON* child = NULL;
    cJSON_ArrayForEach(child, item) {
        if (child->string) {
            if (count > 0 && w + 1 < maxBytes) outBuf[w++] = '\n';
            for (const char* s = child->string; *s && w + 1 < maxBytes; s++) {
                outBuf[w++] = *s;
            }
            count++;
        }
    }
    outBuf[w] = '\0';
    cJSON_Delete(root);
    return count;
}
