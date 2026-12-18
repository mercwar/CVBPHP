#ifndef AVIS_XML_EXPORTS
#define AVIS_XML_EXPORTS
#endif

#include "avis_xml.h"
#include "mxml.h"
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

static const char* AvisXml_WhitespaceCb(void* cbdata, mxml_node_t* node, mxml_ws_t where)
{
    int pretty = cbdata ? *(int*)cbdata : 0;
    const char* name;
    mxml_node_t* parent;
    int depth = 0;

    if (!pretty) {
        return NULL;
    }

    name = mxmlGetElement(node);
    if (!name) {
        return NULL;
    }

    if (name[0] == '?') {
        return (where == MXML_WS_AFTER_OPEN) ? "\n" : NULL;
    }

    for (parent = mxmlGetParent(node); parent != NULL; parent = mxmlGetParent(parent)) {
        if (mxmlGetElement(parent)) {
            depth++;
        }
    }

    if (where == MXML_WS_BEFORE_OPEN) {
        static char indentBuf[256];
        int spaces = depth * 2;
        if (spaces > 254) spaces = 254;
        memset(indentBuf, ' ', (size_t)spaces);
        indentBuf[spaces] = '\0';
        return indentBuf;
    }

    if (where == MXML_WS_AFTER_OPEN) {
        mxml_node_t* child = mxmlGetFirstChild(node);
        if (child && mxmlGetType(child) == MXML_TYPE_ELEMENT) {
            return "\n";
        }
        return NULL;
    }

    if (where == MXML_WS_BEFORE_CLOSE) {
        mxml_node_t* child = mxmlGetFirstChild(node);
        if (child && mxmlGetType(child) == MXML_TYPE_ELEMENT) {
            static char closeIndentBuf[256];
            int spaces = depth * 2;
            if (spaces > 254) spaces = 254;
            memset(closeIndentBuf, ' ', (size_t)spaces);
            closeIndentBuf[spaces] = '\0';
            return closeIndentBuf;
        }
        return NULL;
    }

    if (where == MXML_WS_AFTER_CLOSE) {
        return "\n";
    }

    return NULL;
}

static mxml_options_t* AvisXml_CreateOptions(int pretty)
{
    mxml_options_t* opts = mxmlOptionsNew();
    if (!opts) return NULL;
    mxmlOptionsSetTypeValue(opts, MXML_TYPE_OPAQUE);
    if (pretty) {
        static int s_prettyFlag = 1;
        mxmlOptionsSetWhitespaceCallback(opts, AvisXml_WhitespaceCb, &s_prettyFlag);
    }
    return opts;
}

AVIS_XML_API AVIS_XML_DOC AvisXml_NewDoc(const char* xmlVersion)
{
    return (AVIS_XML_DOC)mxmlNewXML(xmlVersion ? xmlVersion : "1.0");
}

AVIS_XML_API AVIS_XML_DOC AvisXml_ParseString(const char* xmlText)
{
    mxml_options_t* opts;
    mxml_node_t* tree;

    if (!xmlText || !*xmlText) return NULL;

    opts = AvisXml_CreateOptions(0);
    tree = mxmlLoadString(NULL, opts, xmlText);
    mxmlOptionsDelete(opts);
    return (AVIS_XML_DOC)tree;
}

AVIS_XML_API AVIS_XML_DOC AvisXml_LoadFile(const char* filePath)
{
    mxml_options_t* opts;
    mxml_node_t* tree;

    if (!filePath || !*filePath) return NULL;

    opts = AvisXml_CreateOptions(0);
    tree = mxmlLoadFilename(NULL, opts, filePath);
    mxmlOptionsDelete(opts);
    return (AVIS_XML_DOC)tree;
}

AVIS_XML_API void AvisXml_Free(AVIS_XML_DOC doc)
{
    if (doc) {
        mxmlDelete((mxml_node_t*)doc);
    }
}

AVIS_XML_API char* AvisXml_Print(AVIS_XML_DOC doc, int pretty)
{
    mxml_options_t* opts;
    char* out;

    if (!doc) return NULL;

    opts = AvisXml_CreateOptions(pretty);
    out = mxmlSaveAllocString((mxml_node_t*)doc, opts);
    mxmlOptionsDelete(opts);
    return out;
}

AVIS_XML_API int AvisXml_SaveFile(AVIS_XML_DOC doc, const char* filePath, int pretty)
{
    mxml_options_t* opts;
    bool ok;

    if (!doc || !filePath || !*filePath) return 0;

    opts = AvisXml_CreateOptions(pretty);
    ok = mxmlSaveFilename((mxml_node_t*)doc, opts, filePath);
    mxmlOptionsDelete(opts);
    return ok ? 1 : 0;
}

AVIS_XML_API void AvisXml_FreeString(char* str)
{
    if (str) {
        free(str);
    }
}

AVIS_XML_API AVIS_XML_NODE AvisXml_GetRoot(AVIS_XML_DOC doc)
{
    mxml_node_t* node = (mxml_node_t*)doc;
    if (!node) return NULL;

    if (mxmlGetType(node) == MXML_TYPE_ELEMENT) {
        const char* name = mxmlGetElement(node);
        if (name && name[0] == '?') {
            mxml_node_t* child = mxmlGetFirstChild(node);
            while (child) {
                if (mxmlGetType(child) == MXML_TYPE_ELEMENT) {
                    return (AVIS_XML_NODE)child;
                }
                child = mxmlGetNextSibling(child);
            }
        }
    }
    return (AVIS_XML_NODE)node;
}

AVIS_XML_API AVIS_XML_NODE AvisXml_FindPath(AVIS_XML_NODE root, const char* path)
{
    if (!root || !path || !*path) return NULL;
    return (AVIS_XML_NODE)mxmlFindPath((mxml_node_t*)root, path);
}

AVIS_XML_API AVIS_XML_NODE AvisXml_FindElement(AVIS_XML_NODE node, AVIS_XML_NODE top, const char* element, const char* attr, const char* value)
{
    if (!node || !top) return NULL;
    return (AVIS_XML_NODE)mxmlFindElement((mxml_node_t*)node, (mxml_node_t*)top, element, attr, value, MXML_DESCEND_ALL);
}

AVIS_XML_API AVIS_XML_NODE AvisXml_FirstChild(AVIS_XML_NODE node)
{
    mxml_node_t* child;
    if (!node) return NULL;

    for (child = mxmlGetFirstChild((mxml_node_t*)node); child != NULL; child = mxmlGetNextSibling(child)) {
        if (mxmlGetType(child) == MXML_TYPE_ELEMENT) {
            return (AVIS_XML_NODE)child;
        }
    }
    return NULL;
}

AVIS_XML_API AVIS_XML_NODE AvisXml_NextSibling(AVIS_XML_NODE node)
{
    mxml_node_t* sib;
    if (!node) return NULL;

    for (sib = mxmlGetNextSibling((mxml_node_t*)node); sib != NULL; sib = mxmlGetNextSibling(sib)) {
        if (mxmlGetType(sib) == MXML_TYPE_ELEMENT) {
            return (AVIS_XML_NODE)sib;
        }
    }
    return NULL;
}

AVIS_XML_API const char* AvisXml_GetName(AVIS_XML_NODE node)
{
    if (!node) return NULL;
    return mxmlGetElement((mxml_node_t*)node);
}

AVIS_XML_API const char* AvisXml_GetText(AVIS_XML_NODE node)
{
    mxml_node_t* child;
    const char* opaque;

    if (!node) return NULL;

    opaque = mxmlGetOpaque((mxml_node_t*)node);
    if (opaque) return opaque;

    for (child = mxmlGetFirstChild((mxml_node_t*)node); child != NULL; child = mxmlGetNextSibling(child)) {
        opaque = mxmlGetOpaque(child);
        if (opaque) return opaque;
    }
    return NULL;
}

AVIS_XML_API const char* AvisXml_GetAttr(AVIS_XML_NODE node, const char* attrName)
{
    if (!node || !attrName) return NULL;
    return mxmlElementGetAttr((mxml_node_t*)node, attrName);
}

AVIS_XML_API AVIS_XML_NODE AvisXml_NewElement(AVIS_XML_NODE parent, const char* name)
{
    if (!name || !*name) return NULL;
    return (AVIS_XML_NODE)mxmlNewElement((mxml_node_t*)parent, name);
}

AVIS_XML_API int AvisXml_SetText(AVIS_XML_NODE node, const char* text)
{
    mxml_node_t* child;
    mxml_node_t* next;

    if (!node) return 0;

    child = mxmlGetFirstChild((mxml_node_t*)node);
    while (child) {
        next = mxmlGetNextSibling(child);
        if (mxmlGetType(child) == MXML_TYPE_OPAQUE || mxmlGetType(child) == MXML_TYPE_TEXT) {
            mxmlDelete(child);
        }
        child = next;
    }

    if (text && *text) {
        return mxmlNewOpaque((mxml_node_t*)node, text) ? 1 : 0;
    }
    return 1;
}

AVIS_XML_API int AvisXml_SetAttr(AVIS_XML_NODE node, const char* attrName, const char* value)
{
    if (!node || !attrName) return 0;
    if (value) {
        mxmlElementSetAttr((mxml_node_t*)node, attrName, value);
    } else {
        mxmlElementClearAttr((mxml_node_t*)node, attrName);
    }
    return 1;
}

AVIS_XML_API void AvisXml_DeleteNode(AVIS_XML_NODE node)
{
    if (node) {
        mxmlDelete((mxml_node_t*)node);
    }
}

BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved)
{
    (void)hinstDLL;
    (void)fdwReason;
    (void)lpvReserved;
    return TRUE;
}
