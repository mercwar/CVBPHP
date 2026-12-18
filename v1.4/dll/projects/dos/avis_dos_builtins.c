#define WIN32_LEAN_AND_MEAN
#include <windows.h>

typedef struct {
    const char* name;
    const char* category;
    int         isExt;
    const char* syntax;
    const char* switches;
    const char* desc;
    const char* example;
} CmdHelpRow;

static const CmdHelpRow g_builtinRows[] = {
    { "ASSOC",    "FileSystem",  1, "ASSOC [.ext[=[fileType]]]", "", "Displays or modifies file extension associations.", "ASSOC .txt=txtfile" },
    { "BREAK",    "System",      0, "BREAK [ON | OFF]", "", "Sets or clears extended CTRL+C checking.", "BREAK ON" },
    { "CALL",     "BatchFlow",   1, "CALL [drive:][path]filename [params] | CALL :label [args]", "", "Calls a batch program or internal :label subroutine.", "CALL :BuildSub x64" },
    { "CD",       "FileSystem",  1, "CD [/D] [drive:][path] | CD [..]", "/D", "Displays or changes the current directory.", "CD /D \"C:\\Projects\"" },
    { "CHDIR",    "FileSystem",  1, "CHDIR [/D] [drive:][path] | CHDIR [..]", "/D", "Displays or changes the current directory.", "CHDIR /D D:\\Work" },
    { "CLS",      "Console",     0, "CLS", "", "Clears the console screen.", "CLS" },
    { "COLOR",    "Console",     1, "COLOR [attr]", "", "Sets console foreground and background hex colors.", "COLOR 0A" },
    { "COPY",     "FileSystem",  1, "COPY [/D] [/V] [/N] [/Y | /-Y] [/Z] [/L] [/A | /B] src dst", "/D /V /N /Y /-Y /Z /L /A /B", "Copies one or more files to another location.", "COPY /Y a.dll b.dll" },
    { "DATE",     "System",      1, "DATE [/T | date]", "/T", "Displays or sets the system date.", "DATE /T" },
    { "DEL",      "FileSystem",  1, "DEL [/P] [/F] [/S] [/Q] [/A[:attrs]] names", "/P /F /S /Q /A", "Deletes one or more files.", "DEL /F /Q \"obj\\*.obj\"" },
    { "DIR",      "FileSystem",  1, "DIR [path] [/A] [/B] [/C] [/D] [/L] [/N] [/O] [/P] [/Q] [/R] [/S] [/T] [/W] [/X] [/4]", "/A /B /C /D /L /N /O /P /Q /R /S /T /W /X /4", "Lists files and subdirectories.", "DIR /B /S \"*.dll\"" },
    { "DOSKEY",   "Console",     1, "DOSKEY [/REINSTALL] [/LISTSIZE=n] [/MACROS[:ALL|:exe]] [/HISTORY] [/INSERT|/OVERSTRIKE] [/EXENAME=exe] [/MACROFILE=file] [macro=[text]]", "/REINSTALL /LISTSIZE /MACROS /HISTORY /INSERT /OVERSTRIKE /EXENAME /MACROFILE", "Edits command lines, recalls Windows commands, and creates console macros.", "DOSKEY /MACROS:ALL" },
    { "ECHO",     "Console",     0, "ECHO [ON | OFF] | ECHO [message] | ECHO.", "", "Displays messages or toggles command echoing.", "ECHO [OK] Done" },
    { "ENDLOCAL", "Environment", 1, "ENDLOCAL", "", "Ends localization of environment changes.", "ENDLOCAL" },
    { "ERASE",    "FileSystem",  1, "ERASE [/P] [/F] [/S] [/Q] [/A[:attrs]] names", "/P /F /S /Q /A", "Deletes one or more files.", "ERASE /Q \"*.log\"" },
    { "EXIT",     "BatchFlow",   1, "EXIT [/B] [exitCode]", "/B", "Quits CMD.EXE or the current batch subroutine.", "EXIT /B 0" },
    { "FOR",      "BatchFlow",   1, "FOR %%v IN (set) DO cmd | FOR /D /R /L /F ...", "/D /R /L /F", "Runs a command for each item in a set, folder, range, or file.", "FOR /F \"tokens=*\" %%I IN ('dir /b') DO ECHO %%I" },
    { "FTYPE",    "FileSystem",  1, "FTYPE [fileType[=[openCmd]]]", "", "Displays or modifies file type open commands.", "FTYPE txtfile=notepad.exe \"%1\"" },
    { "GOTO",     "BatchFlow",   1, "GOTO label | GOTO :EOF", ":EOF", "Jumps to a labeled line or end of script.", "GOTO :EOF" },
    { "IF",       "BatchFlow",   1, "IF [/I] [NOT] ERRORLEVEL n | s1==s2 | EXIST f | DEFINED v | a OP b (cmd) ELSE (cmd)", "/I NOT EXIST DEFINED EQU NEQ LSS LEQ GTR GEQ", "Performs conditional branching in batch scripts.", "IF ERRORLEVEL 1 (EXIT /B 1)" },
    { "LH",       "System",      0, "LH [drive:][path]filename [parameters]", "", "Loads a program into upper memory.", "LH DOSKEY" },
    { "LOADHIGH", "System",      0, "LOADHIGH [drive:][path]filename [parameters]", "", "Loads a program into upper memory.", "LOADHIGH DOSKEY" },
    { "MD",       "FileSystem",  1, "MD [drive:]path", "", "Creates a directory and intermediate parent folders.", "MD \"bin\\x64\"" },
    { "MKDIR",    "FileSystem",  1, "MKDIR [drive:]path", "", "Creates a directory and intermediate parent folders.", "MKDIR \"ext\\redist\"" },
    { "MKLINK",   "FileSystem",  1, "MKLINK [[/D] | [/H] | [/J]] Link Target", "/D /H /J", "Creates a symbolic link, hard link, or directory junction.", "MKLINK /J \"ext\\cur\" \"ext\\v1.4\"" },
    { "MOVE",     "FileSystem",  1, "MOVE [/Y | /-Y] src dst", "/Y /-Y", "Moves and renames files and directories.", "MOVE /Y a.dll b.dll" },
    { "PATH",     "Environment", 0, "PATH [[drive:]path[;...][;%PATH%]] | PATH ;", "", "Displays or sets the executable search path.", "PATH C:\\Tools;%PATH%" },
    { "PAUSE",    "Console",     0, "PAUSE", "", "Suspends batch execution and prompts the user.", "PAUSE" },
    { "POPD",     "FileSystem",  1, "POPD", "", "Restores the directory saved by PUSHD.", "POPD" },
    { "PROMPT",   "Console",     1, "PROMPT [text]", "$P $G $T $D $N $+ $M", "Changes the Windows command prompt.", "PROMPT $P$G" },
    { "PUSHD",    "FileSystem",  1, "PUSHD [path | ..]", "", "Saves current directory and switches to path.", "PUSHD \"C:\\Mercwar-AI\"" },
    { "RD",       "FileSystem",  1, "RD [/S] [/Q] [drive:]path", "/S /Q", "Removes a directory.", "RD /S /Q \"obj\"" },
    { "REM",      "BatchFlow",   0, "REM [comment]", "", "Records comments in a batch script.", "REM Build script" },
    { "REN",      "FileSystem",  0, "REN [drive:][path]file1 file2", "", "Renames a file or files.", "REN old.dll new.dll" },
    { "RENAME",   "FileSystem",  0, "RENAME [drive:][path]file1 file2", "", "Renames a file or files.", "RENAME a.txt b.txt" },
    { "RMDIR",    "FileSystem",  1, "RMDIR [/S] [/Q] [drive:]path", "/S /Q", "Removes a directory.", "RMDIR /S /Q \"temp\"" },
    { "SET",      "Environment", 1, "SET [var=[str]] | SET /A expr | SET /P var=[prompt]", "/A /P", "Displays, sets, removes, or evaluates variables.", "SET /A N+=1" },
    { "SETLOCAL", "Environment", 1, "SETLOCAL [ENABLEEXTENSIONS|DISABLEEXTENSIONS] [ENABLEDELAYEDEXPANSION|DISABLEDELAYEDEXPANSION]", "ENABLEEXTENSIONS DISABLEEXTENSIONS ENABLEDELAYEDEXPANSION DISABLEDELAYEDEXPANSION", "Localizes environment changes in a batch file.", "SETLOCAL DisableDelayedExpansion" },
    { "SHIFT",    "BatchFlow",   1, "SHIFT [/n]", "/0 /1 /2 /3 /4 /5 /6 /7 /8", "Shifts replaceable batch parameters.", "SHIFT /1" },
    { "START",    "System",      1, "START [\"title\"] [/D path] [/I] [/MIN] [/MAX] [/B] [/WAIT] cmd [params]", "/D /I /MIN /MAX /LOW /NORMAL /HIGH /WAIT /B", "Starts a program in a separate or background window.", "START \"\" /B /WAIT php.exe app.php" },
    { "TIME",     "System",      1, "TIME [/T | time]", "/T", "Displays or sets the system time.", "TIME /T" },
    { "TITLE",    "Console",     1, "TITLE [string]", "", "Sets the CMD.EXE console window title.", "TITLE CVBPHP Build" },
    { "TRUENAME", "FileSystem",  0, "TRUENAME [drive:][path][file]", "", "Resolves canonical physical path.", "TRUENAME ." },
    { "TYPE",     "FileSystem",  0, "TYPE [drive:][path]filename", "", "Displays contents of a text file.", "TYPE build.log" },
    { "VER",      "System",      0, "VER", "", "Displays the Windows version.", "VER" },
    { "VERIFY",   "FileSystem",  0, "VERIFY [ON | OFF]", "", "Toggles disk write verification.", "VERIFY OFF" },
    { "VOL",      "FileSystem",  0, "VOL [drive:]", "", "Displays disk volume label and serial number.", "VOL C:" }
};

int DosBuiltins_Count(void) {
    return (int)(sizeof(g_builtinRows) / sizeof(g_builtinRows[0]));
}

const char* DosBuiltins_NameAt(int idx) {
    int count = DosBuiltins_Count();
    return (idx >= 0 && idx < count) ? g_builtinRows[idx].name : NULL;
}

int DosBuiltins_Find(const char* key, CmdHelpRow* outRow) {
    int count = DosBuiltins_Count();
    for (int i = 0; i < count; i++) {
        if (lstrcmpiA(g_builtinRows[i].name, key) == 0) {
            if (outRow) *outRow = g_builtinRows[i];
            return 1;
        }
    }
    return 0;
}
