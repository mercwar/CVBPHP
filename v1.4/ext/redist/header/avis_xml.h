#ifndef AVIS_XML_H
#define AVIS_XML_H

#include <windows.h>
#include <stddef.h>

#ifdef AVIS_XML_EXPORTS
#define AVIS_XML_API __declspec(dllexport)
#else
#define AVIS_XML_API __declspec(dllimport)
#endif

#ifdef __cplusplus
extern "C" {
#endif

typedef void* AVIS_XML_DOC;
typedef void* AVIS_XML_NODE;

/* Lifecycle & Parsing */
AVIS_XML_API AVIS_XML_DOC  AvisXml_NewDoc(const char* xmlVersion);
AVIS_XML_API AVIS_XML_DOC  AvisXml_ParseString(const char* xmlText);
AVIS_XML_API AVIS_XML_DOC  AvisXml_LoadFile(const char* filePath);
AVIS_XML_API void          AvisXml_Free(AVIS_XML_DOC doc);

/* Serialization */
AVIS_XML_API char*         AvisXml_Print(AVIS_XML_DOC doc, int pretty);
AVIS_XML_API int           AvisXml_SaveFile(AVIS_XML_DOC doc, const char* filePath, int pretty);
AVIS_XML_API void          AvisXml_FreeString(char* str);

/* Tree Navigation & Search */
AVIS_XML_API AVIS_XML_NODE AvisXml_GetRoot(AVIS_XML_DOC doc);
AVIS_XML_API AVIS_XML_NODE AvisXml_FindPath(AVIS_XML_NODE root, const char* path);
AVIS_XML_API AVIS_XML_NODE AvisXml_FindElement(AVIS_XML_NODE node, AVIS_XML_NODE top, const char* element, const char* attr, const char* value);
AVIS_XML_API AVIS_XML_NODE AvisXml_FirstChild(AVIS_XML_NODE node);
AVIS_XML_API AVIS_XML_NODE AvisXml_NextSibling(AVIS_XML_NODE node);

/* Read Values & Attributes */
AVIS_XML_API const char*   AvisXml_GetName(AVIS_XML_NODE node);
AVIS_XML_API const char*   AvisXml_GetText(AVIS_XML_NODE node);
AVIS_XML_API const char*   AvisXml_GetAttr(AVIS_XML_NODE node, const char* attrName);

/* Create & Modify Elements / Attributes */
AVIS_XML_API AVIS_XML_NODE AvisXml_NewElement(AVIS_XML_NODE parent, const char* name);
AVIS_XML_API int           AvisXml_SetText(AVIS_XML_NODE node, const char* text);
AVIS_XML_API int           AvisXml_SetAttr(AVIS_XML_NODE node, const char* attrName, const char* value);
AVIS_XML_API void          AvisXml_DeleteNode(AVIS_XML_NODE node);

#ifdef __cplusplus
}
#endif

#endif /* AVIS_XML_H */
