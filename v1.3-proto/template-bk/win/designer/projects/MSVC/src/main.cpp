#include <windows.h>

int WINAPI WinMain(HINSTANCE hInst, HINSTANCE hPrev, LPSTR lpCmd, int nShow) {
    MessageBoxA(NULL, "Built natively with CVBPHP MSVC Engine IDE!", "CVBPHP C++ App", MB_OK | MB_ICONINFORMATION);
    return 0;
}
