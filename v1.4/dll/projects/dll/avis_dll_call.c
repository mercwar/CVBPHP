#include "avis_dll_internal.h"

typedef int64_t (AVIS_CALL *Fn0)(void);
typedef int64_t (AVIS_CALL *Fn1)(int64_t);
typedef int64_t (AVIS_CALL *Fn2)(int64_t, int64_t);
typedef int64_t (AVIS_CALL *Fn3)(int64_t, int64_t, int64_t);
typedef int64_t (AVIS_CALL *Fn4)(int64_t, int64_t, int64_t, int64_t);
typedef int64_t (AVIS_CALL *Fn5)(int64_t, int64_t, int64_t, int64_t, int64_t);
typedef int64_t (AVIS_CALL *Fn6)(int64_t, int64_t, int64_t, int64_t, int64_t, int64_t);
typedef int64_t (AVIS_CALL *Fn7)(int64_t, int64_t, int64_t, int64_t, int64_t, int64_t, int64_t);
typedef int64_t (AVIS_CALL *Fn8)(int64_t, int64_t, int64_t, int64_t, int64_t, int64_t, int64_t, int64_t);
typedef int64_t (AVIS_CALL *Fn9)(int64_t, int64_t, int64_t, int64_t, int64_t, int64_t, int64_t, int64_t, int64_t);
typedef int64_t (AVIS_CALL *Fn10)(int64_t, int64_t, int64_t, int64_t, int64_t, int64_t, int64_t, int64_t, int64_t, int64_t);
typedef int64_t (AVIS_CALL *Fn11)(int64_t, int64_t, int64_t, int64_t, int64_t, int64_t, int64_t, int64_t, int64_t, int64_t, int64_t);
typedef int64_t (AVIS_CALL *Fn12)(int64_t, int64_t, int64_t, int64_t, int64_t, int64_t, int64_t, int64_t, int64_t, int64_t, int64_t, int64_t);

AVIS_DLL_API int64_t AVIS_CALL AvisDll_CallProc(uint64_t fnAddr, int argc, const int64_t* argv) {
    if (!fnAddr) return 0;

    int64_t a[12] = {0};
    int count = (argc > 12) ? 12 : ((argc < 0) ? 0 : argc);
    if (argv) {
        for (int i = 0; i < count; i++) {
            a[i] = argv[i];
        }
    }

    uintptr_t fp = (uintptr_t)fnAddr;
    switch (count) {
        case 0:  return ((Fn0)fp)();
        case 1:  return ((Fn1)fp)(a[0]);
        case 2:  return ((Fn2)fp)(a[0], a[1]);
        case 3:  return ((Fn3)fp)(a[0], a[1], a[2]);
        case 4:  return ((Fn4)fp)(a[0], a[1], a[2], a[3]);
        case 5:  return ((Fn5)fp)(a[0], a[1], a[2], a[3], a[4]);
        case 6:  return ((Fn6)fp)(a[0], a[1], a[2], a[3], a[4], a[5]);
        case 7:  return ((Fn7)fp)(a[0], a[1], a[2], a[3], a[4], a[5], a[6]);
        case 8:  return ((Fn8)fp)(a[0], a[1], a[2], a[3], a[4], a[5], a[6], a[7]);
        case 9:  return ((Fn9)fp)(a[0], a[1], a[2], a[3], a[4], a[5], a[6], a[7], a[8]);
        case 10: return ((Fn10)fp)(a[0], a[1], a[2], a[3], a[4], a[5], a[6], a[7], a[8], a[9]);
        case 11: return ((Fn11)fp)(a[0], a[1], a[2], a[3], a[4], a[5], a[6], a[7], a[8], a[9], a[10]);
        default: return ((Fn12)fp)(a[0], a[1], a[2], a[3], a[4], a[5], a[6], a[7], a[8], a[9], a[10], a[11]);
    }
}

AVIS_DLL_API int64_t AVIS_CALL AvisDll_Call(const char* dllName, const char* procName, int argc, const int64_t* argv) {
    uint64_t fn = AvisDll_Resolve(dllName, procName);
    if (!fn) return 0;
    return AvisDll_CallProc(fn, argc, argv);
}
