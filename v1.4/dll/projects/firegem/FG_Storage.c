#include "FG_Storage.h"

static uint64_t FG_GetDriveFreeMB(const char* drive_root) {
    ULARGE_INTEGER free_avail;
    ULARGE_INTEGER total_bytes;
    ULARGE_INTEGER total_free;

    if (!drive_root || drive_root[0] == '\0') {
        return 0;
    }

    if (!GetDiskFreeSpaceExA(drive_root, &free_avail, &total_bytes, &total_free)) {
        return 0;
    }

    return (uint64_t)(free_avail.QuadPart / (1024ULL * 1024ULL));
}

int32_t FG_Storage_Probe(const char* primary_drive, const char* secondary_drive, FG_SysProfile* out_profile) {
    MEMORYSTATUSEX mem;
    SYSTEM_INFO sys;

    if (!out_profile) {
        return 0;
    }

    SecureZeroMemory(out_profile, sizeof(FG_SysProfile));

    mem.dwLength = sizeof(MEMORYSTATUSEX);
    if (GlobalMemoryStatusEx(&mem)) {
        out_profile->total_ram_mb      = (uint64_t)(mem.ullTotalPhys / (1024ULL * 1024ULL));
        out_profile->avail_ram_mb      = (uint64_t)(mem.ullAvailPhys / (1024ULL * 1024ULL));
        out_profile->total_pagefile_mb = (uint64_t)(mem.ullTotalPageFile / (1024ULL * 1024ULL));
        out_profile->avail_pagefile_mb = (uint64_t)(mem.ullAvailPageFile / (1024ULL * 1024ULL));
    }

    GetSystemInfo(&sys);
    out_profile->logical_cores     = (int32_t)sys.dwNumberOfProcessors;
    out_profile->primary_free_mb   = FG_GetDriveFreeMB(primary_drive);
    out_profile->secondary_free_mb = FG_GetDriveFreeMB(secondary_drive);

    return 1;
}

uint64_t FG_Storage_GetFileSizeMB(const char* file_path) {
    WIN32_FILE_ATTRIBUTE_DATA fad;
    LARGE_INTEGER size;

    if (!file_path || !GetFileAttributesExA(file_path, GetFileExInfoStandard, &fad)) {
        return 0;
    }

    size.HighPart = (LONG)fad.nFileSizeHigh;
    size.LowPart  = fad.nFileSizeLow;
    return (uint64_t)(size.QuadPart / (1024ULL * 1024ULL));
}

void FG_Storage_HintSequentialRead(const char* file_path) {
    HANDLE hFile;
    if (!file_path) {
        return;
    }

    hFile = CreateFileA(
        file_path,
        GENERIC_READ,
        FILE_SHARE_READ,
        NULL,
        OPEN_EXISTING,
        FILE_ATTRIBUTE_NORMAL | FILE_FLAG_SEQUENTIAL_SCAN,
        NULL
    );

    if (hFile != INVALID_HANDLE_VALUE) {
        CloseHandle(hFile);
    }
}
