#ifndef AVIS_WINCTRL_EXPORTS
#define AVIS_WINCTRL_EXPORTS
#endif
#define UNICODE
#define _UNICODE
#define WIN32_LEAN_AND_MEAN

#include <windows.h>
#include <commctrl.h>
#include "avis_winctrl.h"

HFONT    WinCtrl_GetUiFont(void);
wchar_t* WinCtrl_ToWide(const char* utf8);
void     WinCtrl_Free(void* p);
int      WinCtrl_ToUtf8(const wchar_t* wStr, char* outBuf, int maxBytes);

static void ResolveControlClassW(const wchar_t* wType, const wchar_t** outClass, DWORD* outStyle, DWORD* outExStyle) {
    *outClass   = L"STATIC";
    *outStyle   = WS_CHILD | WS_VISIBLE;
    *outExStyle = 0;
    if (!wType || !wType[0]) return;

    if (lstrcmpiW(wType, L"BUTTON") == 0) {
        *outClass = L"BUTTON";
        *outStyle = WS_CHILD | WS_VISIBLE | WS_TABSTOP | BS_PUSHBUTTON;
    } else if (lstrcmpiW(wType, L"DEFBUTTON") == 0) {
        *outClass = L"BUTTON";
        *outStyle = WS_CHILD | WS_VISIBLE | WS_TABSTOP | BS_DEFPUSHBUTTON;
    } else if (lstrcmpiW(wType, L"CHECKBOX") == 0) {
        *outClass = L"BUTTON";
        *outStyle = WS_CHILD | WS_VISIBLE | WS_TABSTOP | BS_AUTOCHECKBOX;
    } else if (lstrcmpiW(wType, L"RADIO") == 0) {
        *outClass = L"BUTTON";
        *outStyle = WS_CHILD | WS_VISIBLE | WS_TABSTOP | BS_AUTORADIOBUTTON;
    } else if (lstrcmpiW(wType, L"GROUPBOX") == 0) {
        *outClass = L"BUTTON";
        *outStyle = WS_CHILD | WS_VISIBLE | BS_GROUPBOX;
    } else if (lstrcmpiW(wType, L"LABEL") == 0 || lstrcmpiW(wType, L"STATIC") == 0) {
        *outClass = L"STATIC";
        *outStyle = WS_CHILD | WS_VISIBLE | SS_LEFT;
    } else if (lstrcmpiW(wType, L"EDIT") == 0 || lstrcmpiW(wType, L"TEXTBOX") == 0) {
        *outClass   = L"EDIT";
        *outStyle   = WS_CHILD | WS_VISIBLE | WS_TABSTOP | ES_AUTOHSCROLL;
        *outExStyle = WS_EX_CLIENTEDGE;
    } else if (lstrcmpiW(wType, L"PASSWORD") == 0) {
        *outClass   = L"EDIT";
        *outStyle   = WS_CHILD | WS_VISIBLE | WS_TABSTOP | ES_AUTOHSCROLL | ES_PASSWORD;
        *outExStyle = WS_EX_CLIENTEDGE;
    } else if (lstrcmpiW(wType, L"MULTIEDIT") == 0 || lstrcmpiW(wType, L"MEMO") == 0) {
        *outClass   = L"EDIT";
        *outStyle   = WS_CHILD | WS_VISIBLE | WS_TABSTOP | WS_VSCROLL | WS_HSCROLL | ES_MULTILINE | ES_AUTOVSCROLL | ES_AUTOHSCROLL | ES_WANTRETURN;
        *outExStyle = WS_EX_CLIENTEDGE;
    } else if (lstrcmpiW(wType, L"LISTBOX") == 0) {
        *outClass   = L"LISTBOX";
        *outStyle   = WS_CHILD | WS_VISIBLE | WS_TABSTOP | WS_VSCROLL | LBS_NOTIFY | LBS_NOINTEGRALHEIGHT;
        *outExStyle = WS_EX_CLIENTEDGE;
    } else if (lstrcmpiW(wType, L"COMBOBOX") == 0) {
        *outClass = L"COMBOBOX";
        *outStyle = WS_CHILD | WS_VISIBLE | WS_TABSTOP | WS_VSCROLL | CBS_DROPDOWNLIST | CBS_HASSTRINGS;
    } else if (lstrcmpiW(wType, L"COMBOEDIT") == 0) {
        *outClass = L"COMBOBOX";
        *outStyle = WS_CHILD | WS_VISIBLE | WS_TABSTOP | WS_VSCROLL | CBS_DROPDOWN | CBS_AUTOHSCROLL | CBS_HASSTRINGS;
    } else if (lstrcmpiW(wType, L"PROGRESS") == 0 || lstrcmpiW(wType, L"PROGRESSBAR") == 0) {
        *outClass = PROGRESS_CLASSW;
        *outStyle = WS_CHILD | WS_VISIBLE | PBS_SMOOTH;
    } else if (lstrcmpiW(wType, L"TRACKBAR") == 0 || lstrcmpiW(wType, L"SLIDER") == 0) {
        *outClass = TRACKBAR_CLASSW;
        *outStyle = WS_CHILD | WS_VISIBLE | WS_TABSTOP | TBS_AUTOTICKS;
    } else if (lstrcmpiW(wType, L"UPDOWN") == 0 || lstrcmpiW(wType, L"SPINNER") == 0) {
        *outClass = UPDOWN_CLASSW;
        *outStyle = WS_CHILD | WS_VISIBLE | UDS_ARROWKEYS | UDS_SETBUDDYINT | UDS_ALIGNRIGHT;
    } else if (lstrcmpiW(wType, L"DATETIME") == 0) {
        *outClass = DATETIMEPICK_CLASSW;
        *outStyle = WS_CHILD | WS_VISIBLE | WS_TABSTOP | DTS_SHORTDATEFORMAT;
    } else if (lstrcmpiW(wType, L"MONTHCAL") == 0) {
        *outClass = MONTHCAL_CLASSW;
        *outStyle = WS_CHILD | WS_VISIBLE | WS_TABSTOP;
    } else if (lstrcmpiW(wType, L"LISTVIEW") == 0 || lstrcmpiW(wType, L"GRID") == 0) {
        *outClass   = WC_LISTVIEWW;
        *outStyle   = WS_CHILD | WS_VISIBLE | WS_TABSTOP | LVS_REPORT | LVS_SHOWSELALWAYS | LVS_SINGLESEL;
        *outExStyle = WS_EX_CLIENTEDGE;
    } else if (lstrcmpiW(wType, L"STATUSBAR") == 0) {
        *outClass = STATUSCLASSNAMEW;
        *outStyle = WS_CHILD | WS_VISIBLE | SBARS_SIZEGRIP;
    } else if (lstrcmpiW(wType, L"TOOLBAR") == 0) {
        *outClass = TOOLBARCLASSNAMEW;
        *outStyle = WS_CHILD | WS_VISIBLE | TBSTYLE_FLAT | TBSTYLE_TOOLTIPS;
    } else if (lstrcmpiW(wType, L"REBAR") == 0) {
        *outClass = REBARCLASSNAMEW;
        *outStyle = WS_CHILD | WS_VISIBLE | WS_CLIPSIBLINGS | WS_CLIPCHILDREN | RBS_VARHEIGHT | RBS_BANDBORDERS;
    } else if (lstrcmpiW(wType, L"HOTKEY") == 0) {
        *outClass = HOTKEY_CLASSW;
        *outStyle = WS_CHILD | WS_VISIBLE | WS_TABSTOP;
    } else if (lstrcmpiW(wType, L"IPADDRESS") == 0) {
        *outClass = WC_IPADDRESSW;
        *outStyle = WS_CHILD | WS_VISIBLE | WS_TABSTOP;
    } else if (lstrcmpiW(wType, L"SYSLINK") == 0 || lstrcmpiW(wType, L"LINK") == 0) {
        *outClass = WC_LINK;
        *outStyle = WS_CHILD | WS_VISIBLE | WS_TABSTOP;
    } else if (lstrcmpiW(wType, L"SCROLLBAR") == 0) {
        *outClass = L"SCROLLBAR";
        *outStyle = WS_CHILD | WS_VISIBLE | SBS_HORZ;
    } else {
        *outClass = wType;
    }
}

AVIS_WINCTRL_API void* AVIS_CALL AvisWinCtrl_CreateControlW(void* hParent, const wchar_t* wType, int ctrlId, const wchar_t* wText, int x, int y, int w, int h, uint32_t extraStyle) {
    AvisWinCtrl_Init();
    HWND parent = (HWND)hParent;
    if (!parent || !IsWindow(parent)) return NULL;

    const wchar_t* clsName = NULL;
    DWORD style = 0, exStyle = 0;
    ResolveControlClassW(wType, &clsName, &style, &exStyle);
    style |= (DWORD)extraStyle;

    HWND hCtrl = CreateWindowExW(
        exStyle,
        clsName,
        wText ? wText : L"",
        style,
        x, y, w, h,
        parent,
        (HMENU)(INT_PTR)ctrlId,
        GetModuleHandleW(NULL),
        NULL
    );
    if (!hCtrl) return NULL;

    HFONT hf = WinCtrl_GetUiFont();
    if (hf) SendMessageW(hCtrl, WM_SETFONT, (WPARAM)hf, TRUE);

    if (wType && (lstrcmpiW(wType, L"LISTVIEW") == 0 || lstrcmpiW(wType, L"GRID") == 0)) {
        ListView_SetExtendedListViewStyle(hCtrl, LVS_EX_FULLROWSELECT | LVS_EX_GRIDLINES | LVS_EX_DOUBLEBUFFER);
    } else if (wType && lstrcmpiW(wType, L"TOOLBAR") == 0) {
        SendMessageW(hCtrl, TB_BUTTONSTRUCTSIZE, (WPARAM)sizeof(TBBUTTON), 0);
    }

    return (void*)hCtrl;
}

AVIS_WINCTRL_API void* AVIS_CALL AvisWinCtrl_CreateControlA(void* hParent, const char* utf8Type, int ctrlId, const char* utf8Text, int x, int y, int w, int h, uint32_t extraStyle) {
    wchar_t* wType = WinCtrl_ToWide(utf8Type);
    wchar_t* wText = WinCtrl_ToWide(utf8Text ? utf8Text : "");
    void* res = AvisWinCtrl_CreateControlW(hParent, wType, ctrlId, wText, x, y, w, h, extraStyle);
    WinCtrl_Free(wText);
    WinCtrl_Free(wType);
    return res;
}

AVIS_WINCTRL_API int AVIS_CALL AvisWinCtrl_Destroy(void* hWnd) {
    if (!hWnd || !IsWindow((HWND)hWnd)) return 0;
    return DestroyWindow((HWND)hWnd) ? 1 : 0;
}

AVIS_WINCTRL_API int AVIS_CALL AvisWinCtrl_SetBounds(void* hWnd, int x, int y, int w, int h) {
    if (!hWnd || !IsWindow((HWND)hWnd)) return 0;
    return MoveWindow((HWND)hWnd, x, y, w, h, TRUE) ? 1 : 0;
}

AVIS_WINCTRL_API int AVIS_CALL AvisWinCtrl_Show(void* hWnd, int showCmd) {
    if (!hWnd || !IsWindow((HWND)hWnd)) return 0;
    return ShowWindow((HWND)hWnd, showCmd) ? 1 : 0;
}

AVIS_WINCTRL_API int AVIS_CALL AvisWinCtrl_Enable(void* hWnd, int enable) {
    if (!hWnd || !IsWindow((HWND)hWnd)) return 0;
    return EnableWindow((HWND)hWnd, enable ? TRUE : FALSE) ? 1 : 0;
}

AVIS_WINCTRL_API int AVIS_CALL AvisWinCtrl_SetFocus(void* hWnd) {
    if (!hWnd || !IsWindow((HWND)hWnd)) return 0;
    return (SetFocus((HWND)hWnd) != NULL) ? 1 : 0;
}

AVIS_WINCTRL_API int AVIS_CALL AvisWinCtrl_SetTextW(void* hWnd, const wchar_t* wText) {
    if (!hWnd || !IsWindow((HWND)hWnd)) return 0;
    return SetWindowTextW((HWND)hWnd, wText ? wText : L"") ? 1 : 0;
}

AVIS_WINCTRL_API int AVIS_CALL AvisWinCtrl_SetTextA(void* hWnd, const char* utf8Text) {
    wchar_t* wText = WinCtrl_ToWide(utf8Text ? utf8Text : "");
    int ok = AvisWinCtrl_SetTextW(hWnd, wText);
    WinCtrl_Free(wText);
    return ok;
}

AVIS_WINCTRL_API int AVIS_CALL AvisWinCtrl_GetTextW(void* hWnd, wchar_t* outBuf, int maxChars) {
    if (!outBuf || maxChars <= 0) return 0;
    outBuf[0] = L'\0';
    if (!hWnd || !IsWindow((HWND)hWnd)) return 0;
    return GetWindowTextW((HWND)hWnd, outBuf, maxChars);
}

AVIS_WINCTRL_API int AVIS_CALL AvisWinCtrl_GetTextA(void* hWnd, char* outUtf8Buf, int maxBytes) {
    if (!outUtf8Buf || maxBytes <= 0) return 0;
    outUtf8Buf[0] = '\0';
    if (!hWnd || !IsWindow((HWND)hWnd)) return 0;

    int wLen = GetWindowTextLengthW((HWND)hWnd);
    if (wLen <= 0) return 0;

    wchar_t* wTmp = (wchar_t*)HeapAlloc(GetProcessHeap(), HEAP_ZERO_MEMORY, (size_t)(wLen + 2) * sizeof(wchar_t));
    if (!wTmp) return 0;
    GetWindowTextW((HWND)hWnd, wTmp, wLen + 1);
    int len = WinCtrl_ToUtf8(wTmp, outUtf8Buf, maxBytes);
    WinCtrl_Free(wTmp);
    return len;
}

static int IsComboCtrl(HWND hwnd) {
    wchar_t cls[64] = {0};
    GetClassNameW(hwnd, cls, 64);
    return (lstrcmpiW(cls, L"ComboBox") == 0);
}

AVIS_WINCTRL_API int AVIS_CALL AvisWinCtrl_AddItemW(void* hCtrl, const wchar_t* wItem) {
    if (!hCtrl || !IsWindow((HWND)hCtrl) || !wItem) return -1;
    HWND hwnd = (HWND)hCtrl;
    UINT msg = IsComboCtrl(hwnd) ? CB_ADDSTRING : LB_ADDSTRING;
    return (int)SendMessageW(hwnd, msg, 0, (LPARAM)wItem);
}

AVIS_WINCTRL_API int AVIS_CALL AvisWinCtrl_AddItemA(void* hCtrl, const char* utf8Item) {
    wchar_t* wItem = WinCtrl_ToWide(utf8Item);
	int idx = AvisWinCtrl_AddItemW(hCtrl, wItem);
WinCtrl_Free(wItem);
return idx;
}
AVIS_WINCTRL_API void AVIS_CALL AvisWinCtrl_ClearItems(void* hCtrl) {
if (!hCtrl || !IsWindow((HWND)hCtrl)) return;
HWND hwnd = (HWND)hCtrl;
SendMessageW(hwnd, IsComboCtrl(hwnd) ? CB_RESETCONTENT : LB_RESETCONTENT, 0, 0);
}
AVIS_WINCTRL_API int AVIS_CALL AvisWinCtrl_GetSelIndex(void* hCtrl) {
if (!hCtrl || !IsWindow((HWND)hCtrl)) return -1;
HWND hwnd = (HWND)hCtrl;
return (int)SendMessageW(hwnd, IsComboCtrl(hwnd) ? CB_GETCURSEL : LB_GETCURSEL, 0, 0);
}
AVIS_WINCTRL_API int AVIS_CALL AvisWinCtrl_SetSelIndex(void* hCtrl, int index) {
if (!hCtrl || !IsWindow((HWND)hCtrl)) return -1;
HWND hwnd = (HWND)hCtrl;
return (int)SendMessageW(hwnd, IsComboCtrl(hwnd) ? CB_SETCURSEL : LB_SETCURSEL, (WPARAM)index, 0);
}
AVIS_WINCTRL_API int AVIS_CALL AvisWinCtrl_GetChecked(void* hCtrl) {
if (!hCtrl || !IsWindow((HWND)hCtrl)) return 0;
return (SendMessageW((HWND)hCtrl, BM_GETCHECK, 0, 0) == BST_CHECKED) ? 1 : 0;
}
AVIS_WINCTRL_API void AVIS_CALL AvisWinCtrl_SetChecked(void* hCtrl, int checked) {
if (!hCtrl || !IsWindow((HWND)hCtrl)) return;
SendMessageW((HWND)hCtrl, BM_SETCHECK, checked ? BST_CHECKED : BST_UNCHECKED, 0);
}
AVIS_WINCTRL_API void AVIS_CALL AvisWinCtrl_SetProgress(void* hCtrl, int pos, int minVal, int maxVal) {
if (!hCtrl || !IsWindow((HWND)hCtrl)) return;
HWND hwnd = (HWND)hCtrl;
SendMessageW(hwnd, PBM_SETRANGE32, (WPARAM)minVal, (LPARAM)maxVal);
SendMessageW(hwnd, PBM_SETPOS, (WPARAM)pos, 0);
}
AVIS_WINCTRL_API int AVIS_CALL AvisWinCtrl_ListViewAddColW(void* hListView, int colIndex, const wchar_t* wTitle, int width) {
if (!hListView || !IsWindow((HWND)hListView)) return -1;
LVCOLUMNW lvc;
ZeroMemory(&lvc, sizeof(lvc));
lvc.mask    = LVCF_TEXT | LVCF_WIDTH | LVCF_SUBITEM;
lvc.cx      = (width > 0) ? width : 120;
lvc.pszText = (LPWSTR)(wTitle ? wTitle : L"Column");
lvc.iSubItem = colIndex;
return ListView_InsertColumn((HWND)hListView, colIndex, &lvc);
}
AVIS_WINCTRL_API int AVIS_CALL AvisWinCtrl_ListViewAddColA(void* hListView, int colIndex, const char* utf8Title, int width) {
wchar_t* wTitle = WinCtrl_ToWide(utf8Title);
int idx = AvisWinCtrl_ListViewAddColW(hListView, colIndex, wTitle, width);
WinCtrl_Free(wTitle);
return idx;
}
AVIS_WINCTRL_API int AVIS_CALL AvisWinCtrl_ListViewAddRowW(void* hListView, const wchar_t* wPipeCells) {
if (!hListView || !IsWindow((HWND)hListView) || !wPipeCells) return -1;
HWND hwnd = (HWND)hListView;
int rowIdx = ListView_GetItemCount(hwnd);
int col = 0;
const wchar_t* p = wPipeCells;
while (1) {
const wchar_t* end = p;
while (*end && *end != L'|') end++;
int len = (int)(end - p);
wchar_t cell[512] = {0};
if (len > 0) CopyMemory(cell, p, (size_t)((len < 511) ? len : 511) * sizeof(wchar_t));
if (col == 0) {
LVITEMW lvi;
ZeroMemory(&lvi, sizeof(lvi));
lvi.mask    = LVIF_TEXT;
lvi.iItem   = rowIdx;
lvi.pszText = cell;
rowIdx = ListView_InsertItem(hwnd, &lvi);
if (rowIdx < 0) return -1;
} else {
ListView_SetItemText(hwnd, rowIdx, col, cell);
}
if (*end == L'\0') break;
p = end + 1;
col++;
}
return rowIdx;
}
AVIS_WINCTRL_API int AVIS_CALL AvisWinCtrl_ListViewAddRowA(void* hListView, const char* utf8PipeCells) {
wchar_t* wCells = WinCtrl_ToWide(utf8PipeCells);
int idx = AvisWinCtrl_ListViewAddRowW(hListView, wCells);
WinCtrl_Free(wCells);
return idx;
}
AVIS_WINCTRL_API int AVIS_CALL AvisWinCtrl_StatusBarSetParts(void* hStatusBar, int count, const int* rightEdges) {
if (!hStatusBar || !IsWindow((HWND)hStatusBar) || count <= 0 || !rightEdges) return 0;
return (int)SendMessageW((HWND)hStatusBar, SB_SETPARTS, (WPARAM)count, (LPARAM)rightEdges);
}
AVIS_WINCTRL_API int AVIS_CALL AvisWinCtrl_StatusBarSetTextW(void* hStatusBar, int partIndex, const wchar_t* wText) {
if (!hStatusBar || !IsWindow((HWND)hStatusBar)) return 0;
return (int)SendMessageW((HWND)hStatusBar, SB_SETTEXTW, (WPARAM)partIndex, (LPARAM)(wText ? wText : L""));
}
AVIS_WINCTRL_API int AVIS_CALL AvisWinCtrl_StatusBarSetTextA(void* hStatusBar, int partIndex, const char* utf8Text) {
wchar_t* wText = WinCtrl_ToWide(utf8Text);
int ok = AvisWinCtrl_StatusBarSetTextW(hStatusBar, partIndex, wText);
WinCtrl_Free(wText);
return ok;
}