## 🌈 CVBPHP Programming Language 
#### ⚡*Powered by AVIS CBORD*

<a target="_self" title="CLICK HERE to ENTER the GATEWAY FREE!" href="https://mercwar.github.io/Constellation/index.html">
<img 
    src="https://raw.githubusercontent.com/mercwar/Robo-Knight-Gallery/refs/heads/main/Version%207/image_d2a07390.png" 
    alt="Mercwar Constellation" 
    style="width:100%; height:auto;"
/>
</a>

 
#### 🌠 *RAD IDE*
 
 ![avis](images/cvbphp_rad.png)
 
######

- Pure-DLL Windows x64 runtime (`avis.dll` & `cbord.dll`)
- Zero-dependency host (`avis.exe`)
- C header compiler (`avis_hc.exe`) for `.php` and `.avis` applications 
- Execut embedded PHP 8 (ZTS) scripts on double-click
- Call **3,458+ Win32 APIs**, allocating C structs, rendering **2D GDI** & **Direct3D 11 HLSL shaders**
- Binding UI events to external DLLs with zero heavy web server stacks.

![avis](images/cvbphp-1.png)


##### 💽 Quick Install

```bat
irm "https://raw.githubusercontent.com/mercwar/CVBPHP/main/bootstrap.ps1" | iex
```

### ✨ Key Features

* 🖱️ **Double-Click Execution:** Launch `.php` and `.avis` files directly from File Explorer with zero web server setup.
* 🌉 **3,458+ Win32 APIs & 13,843 Constants:** Statically bound at compile time inside `cbord.dll` with zero runtime `LoadLibrary` overhead.
* 🔀 **Dual Execution Modes:** Spawn detached async UI dialogs via `rundll32.exe` or call Win32 functions synchronously in-process via PHP `FFI`.
* 🎨 **GDI, D3D11 & OPcache:** Built-in support for 2D GDI, Direct3D 11 HLSL shaders, custom taskbar icons, and `.bin` bytecode compilation.

---

### 💻 Command-Line & Batch Usage (`cbord`)

* 📌 `cbord` registers as an interactive `doskey` macro via Command Prompt `AutoRun` rather than a `.cmd` shim.

#### ⌨️ Interactive Command Prompt (`C:\>`)
* 🚀 Open a fresh Command Prompt after importing `install.reg` and run `cbord` directly — **omit `,API`** because the macro already maps it:

```bat
cbord MessageBox(0, "I am CVBGOD, and I have given it to you!", "CBORD HEX", 0x00040040)

```

* ⚠️ **Troubleshooting:** If `'cbord' is not recognized`, verify `install.reg` uses `&` (not `$T`) in `AutoRun`, open a new `cmd.exe` window, and run `doskey /macros`.

---

#### ⚙️ Inside `.bat` Scripts

* 📜 Batch files do not expand interactive `doskey` macros — call `rundll32.exe` directly (`ext\` is on `PATH`):

```bat
@echo off
start "" rundll32.exe cbord.dll,API MessageBox(0, "I am CVBGOD, and I have given it to you!", "CBORD HEX", 0x00040040)
pause

```


![avis](images/cvbphp-2.png)

> *"I am CVBGOD, and I have given it to you!"*

### ✅ Included IDE Files (`v1.3\template`)

#### ⚓ The IDE ships with the following built-in templates, scripts, and example files:
###### *Once installed , double click these files to try CVBPHP LIVE!*

##### Windows Templates (`v1.3\template\win`)
######
* `v1.3\template\win\designer\designer.avis` — Visual designer layout/template
* `v1.3\template\win\designer\projects\MyFirstApp\MyFirstApp.avis` — Default starter project file
* `v1.3\template\win\builder\build_exports.avis` — Export definitions for the builder
* `v1.3\template\win\app\sdk.avis` — Core Windows application SDK template

##### Examples (`v1.3\template\example`)
######
* `v1.3\template\example\gdi.avis` — GDI graphics rendering example
* `v1.3\template\example\interface.avis` — UI interface layout example
* `v1.3\template\example\tic-tac-toe.avis` — Sample Tic-Tac-Toe application
* `v1.3\template\example\win32_hdr.avis` — Win32 header definitions example
* `v1.3\template\example\run_bin_example.bat` — Batch runner for compiled binary examples
* `v1.3\template\example\win32.bat` — Batch build/launch script for Win32 examples


#### *Now you can call Windows with a single line of CVBPHP / AVIS code !*


![avis](images/cvbphp-5.jpeg)

---

### 🚀 1. Quick Start & Installation

#### 🖥️ System Requirements

* 🪟 **OS:** Windows 10 or Windows 11 (64-bit / x64)
* 🛡️ **Permissions:** Administrator privileges (required once during setup for file associations, `PATH`, and registry entries)

#### 📦 Package Contents

* 📜 `install.bat` — Automated Windows installer
* 🎛️ `install.ini` — Runtime and installer configuration
* 🗝️ `install.reg` — Windows registry association template
* 🖼️ `favi-con.ico` — Application and file association icon
* 🗄️ `ext\` — Core runtime binaries (`avis.dll`, `cbord.dll`, supporting runtime DLLs, and `cboard.cmd`)

#### 🛠️ Installing CVBPHP

* 📂 Extract the CVBPHP package to a permanent folder on your PC (for example, `C:\CVBPHP`).
* 🖱️ Open Command Prompt in your CVBPHP folder or double-click `install.bat`.
* 🛡️ Approve the Windows Administrator prompt.
* ⌨️ Press `Y` to associate `.php` files with AVIS for double-click execution (or `N` to keep your current `.php` editor).
* ✅ Wait for `[DONE]` and press any key to close the installer.

#### ▶️ R.A.D 

* ⚡ **Double-Click Execution:** Launch associated `.php` or `.avis` files directly from File Explorer.
* 📂 **Open With Menu:** Right-click any `.php` or `.avis` file → **Open with > AVIS**.
* 📟 **DOS / Terminal (`cboard`):** Run from any Command Prompt or Terminal (`ext\` is on `PATH`):
---


##### 🗝️ CBORD Win32 Execution Engine — Command-Line & API Reference



######   

📦 This DLL provides a dynamic Win32 API dispatcher (`ExecuteWin32Call`) accessible via `rundll32.exe` (`API` entry point) .
🔥 Direct native/FFI calls (`CbordExec`, `CbordGetConst`).

---

<p align="center">
  <a target="_blank" href="https://mercwar.github.io/CVBPHP/player.html">
    <img src="images/cvbphp-preview.png" alt="CVBPHP Demo Video">
  </a>
</p>

## 1. Command-Line Entry Point (`rundll32.exe`)

The `API` export follows the standard `rundll32` signature:

---

```c
void __stdcall API(HWND hwnd, HINSTANCE hinst, LPSTR lpszCmdLine, int nCmdShow);

```

### Invocation Syntax

```cmd
rundll32.exe <path_to_dll>,API <expression>

```

The parser supports **two expression formats**:

#### A. Space-Delimited Format (Recommended for CLI / Batch)

Omits parentheses and commas; arguments are separated by whitespace.

```cmd
rundll32.exe cbord.dll,API MessageBoxW 0 "Hello World" "CBORD" MB_OK|MB_ICONINFORMATION

```

#### B. C-Style Call Format

Uses parentheses and comma-separated arguments. Outer matching quotes around the entire expression are automatically stripped.

```cmd
rundll32.exe cbord.dll,API "MessageBoxW(0, \"Hello World\", \"CBORD\", MB_OK | MB_ICONINFORMATION)"

```
![avis](images/cvbphp_ul.png)
---

## 2. Expression & Argument Parsing Rules

| Rule / Constraint | Behavior |
| --- | --- |
| **Max Buffer Length** | `4095` characters (`char buf[4096]`). |
| **Max Arguments** | Up to **16** arguments (`INT_PTR args[16]`). Unspecified trailing slots default to `0`. |
| **Function Resolution** | 1. Exact match in `g_cbordFuncs`<br>

<br>2. Fallback to `<name>A`<br>

<br>3. Fallback to `<name>W` |
| **String Literals** | Enclosed in `"..."` or `'...'` (max `511` chars per string).<br>

<br>• Supports `\n`, `\r`, `\t`, and `\"` / `\'` escapes.<br>

<br>• Automatically converted from **UTF-8 to UTF-16 (`wchar_t*`)** if `entry->isWide` is set; otherwise passed as `char*`. |
| **Boolean & Null Literals** | Case-insensitive:<br>

<br>• `null`, `nullptr`, `false` $\rightarrow$ `0`<br>

<br>• `true` $\rightarrow$ `1` |
| **Win32 Constants** | Resolved via `CbordGetConst` against `g_cbordConsts` (e.g., `MB_OK`, `WS_OVERLAPPEDWINDOW`). |
| **Bitwise Combinations** | Supports ` |
| **Numeric Literals** | Parsed via `_strtoi64(..., 0)` — supports decimal (`42`), hex (`0x2A`), and octal (`052`). |

---

## 3. Window & Taskbar Branding Hook (`WH_CBT`)

During execution of any Win32 call, a thread-local `WH_CBT` hook (`CbordCbtProc`) intercepts `HCBT_ACTIVATE` events and automatically configures activated windows:

* **Icons:** Loads icon resource ID `101` from the DLL instance (`ICON_BIG` and `ICON_SMALL`).
* **AppUserModelID:** Sets `PKEY_AppUserModel_ID` to `Mercwar.CBORD.Win32`.
* **Relaunch Metadata:** Sets display name to `CBORD` and icon resource to `<dll_path>,-101`.

---

## 4. Exported Native / FFI Functions

For direct integration (e.g., PHP FFI, C/C++, or scripting hosts):

### `CbordExec`

Parses and executes a Win32 API expression and returns the `INT_PTR` result.

```c
INT_PTR __stdcall CbordExec(const char* expr);

```

* **Returns:** The Win32 function's return value, or `-1` if lookup/execution fails.

### `CbordGetConst`

Looks up a Win32 constant name in the compiled `g_cbordConsts` table.

```c
int __stdcall CbordGetConst(const char* name, INT_PTR* outVal);

```

* **Returns:** `1` if found (writes value to `*outVal`), `0` otherwise.

---

## 5. Quick Examples

```cmd
:: Trigger a simple message box (auto-resolves MessageBox -> MessageBoxA/W)
rundll32.exe cbord.dll,API MessageBox 0 "System Ready" "Status" 0x40

:: Play a system sound (MessageBeep(MB_ICONASTERISK))
rundll32.exe cbord.dll,API MessageBeep MB_ICONASTERISK

:: Sleep for 2000ms
rundll32.exe cbord.dll,API Sleep 2000

:: Launch an executable via ShellExecuteA/W
rundll32.exe cbord.dll,API ShellExecute 0 "open" "notepad.exe" null null SW_SHOWNORMAL

```



#### 🧹 Uninstalling

* 🗑️ **AVIS:** Run `ext\uninstall_avis.bat` or remove AVIS via **Windows Settings → Apps → Installed apps**.
* 🗑️ **CBORD:** Run `ext\uninstall_cbord.bat` or remove CBORD via **Windows Settings → Apps → Installed apps**.
* 💡 *Removes Windows registry entries, file associations, and `PATH` links while leaving local files intact.*

---

### 🏗️ 2. Architecture Overview

* 🧠 **AVIS (`avis.dll`):** 64-bit (x64) embedded PHP 8 (ZTS) host DLL (`php8ts.dll` + `php8embed.lib`) executed via `rundll32.exe` (`Avis_Entry` / `Avis_EntryW`) for `.avis`, `.php`, and `.bin` OPcache modules; sets CWD (`SetCurrentDirectoryW`) to `ext\`.
* 🧬 **CBORD (`cbord.dll`):** Pure 64-bit Win32 runtime DLL (zero `.exe` required) with **3,458 precompiled `<windows.h>` function pointers** (`g_cbordFuncs`) and **13,843 macro constants** (`g_cbordConsts`) bound statically at compile time (zero runtime `GetProcAddress` or `LoadLibrary`), exposing `API`, `CbordExec`, and `CbordGetConst`.
* 📍 **Deployment Directory:** `avis.dll` and `cbord.dll` reside together in `ext\` (e.g., `AVIS\v1.2\ext\` or `C:\CVBPHP\ext\`).

---

### 🔌 3. Calling Win32 APIs from `.avis` / `.php` Scripts via CBORD

#### *AVIS v1.2 + CBORD Win32 Runtime — LLM System Reference*

![avis](images/cvbphp-3.png)

#### 🛸 A. Proven Asynchronous `rundll32.exe` Pattern *(Recommended for UI / Dialogs)*

* 🚀 Because `avis.dll` sets CWD to `ext\`, invoke `cbord.dll` by filename using `pclose(popen('start "" ...', 'r'))` so `rundll32.exe` runs detached without blocking the UI thread or leaving a busy cursor:

```php
<?php
pclose(popen('start "" rundll32.exe cbord.dll,API MessageBox(0, "I am CVBGOD, and I have given it to you!", "CBORD", 0x00040040)', 'r'));

```

#### 📐 B. Command-Line Syntax Rules (`cmd.exe` / `popen` / `rundll32.exe`)

* 🚫 **Never pass unescaped `|` in `cmd.exe` commands** (`cmd.exe` treats `|` as a pipe operator even inside outer single-quoted PHP strings):
* Use hex/integer masks: `0x00040040` (`MB_OK | MB_ICONINFORMATION | MB_TOPMOST`)
* Or use `+` instead of `|`: `MB_OK+MB_ICONINFORMATION+MB_TOPMOST`
* Or quote the flag expression: `"MB_OK|MB_ICONINFORMATION|MB_TOPMOST"`


* 🧩 **Supported Call Formats in `cbord.dll,API`:**
* Parentheses + commas: `MessageBox(0, "Text", "Caption", 0x00040040)`
* Space-separated CLI: `MessageBox 0 "Text" "Caption" 0x00040040`
* Wide (`W`) vs. ANSI (`A`) functions: `cbord_dll.c` converts UTF-8 arguments to UTF-16LE (`wchar_t*`) automatically when `entry->isWide == 1`.


* 🪝 **Taskbar Icon Handling:**
* Embeds `favi-con.ico` as resource `101` and installs a thread-local `WH_CBT` (`HCBT_ACTIVATE`) hook (`CbordCbtProc`) around Win32 calls.
* When any top-level window or dialog activates, `ApplyTaskbarIcon()` sets `WM_SETICON` (`ICON_BIG` / `ICON_SMALL`) and overrides Shell properties (`PKEY_AppUserModel_ID` = `"Mercwar.CBORD.Win32"`, `PKEY_AppUserModel_RelaunchIconResource` = `"<path>\cbord.dll,-101"`) to display the custom icon instead of `rundll32.exe`'s blank icon.



#### 🔄 C. Synchronous In-Process FFI Pattern *(When Return Values Are Needed in PHP)*

* ⚡ Retrieve immediate integer return values from Win32 functions in-process without spawning `rundll32.exe`:

> 💥 **NOW!**  
> 🗝️ **Interface the POWER of AVIS and CBORD through CVBPHP!**

<p align="center">
  <a href="https://github.com/mercwar/CVBPHP/raw/main/images/cvbphp.mp4">
    <img src="images/cvbphp-ss-gdi.png" alt="CVBPHP Demo Video">
  </a>
</p>

---

```php
<?php
$c = FFI::cdef("intptr_t CbordExec(const char* expr);", file_exists("cbord.dll") ? "cbord.dll" : __DIR__ . "/../../ext/cbord.dll");
$h = $c->CbordExec('CreateWindowExA(262144, "Static", "Cursor Morph", 281673984, 300, 220, 260, 140, 0, 0, 0, 0)');
$m = FFI::new("struct { intptr_t h; uint32_t m; uint32_t p0; uintptr_t wp; intptr_t lp; uint32_t t; int32_t x; int32_t y; uint32_t p1; }");
$pm = FFI::cast("intptr_t", FFI::addr($m))->cdata; $rc = FFI::new("int32_t[4]"); $prc = FFI::cast("intptr_t", FFI::addr($rc))->cdata; $pt = FFI::new("int32_t[2]"); $ppt = FFI::cast("intptr_t", FFI::addr($pt))->cdata;
$ids = array(32514, 32650, 32512, 32513, 32515, 32516, 32646, 32648, 32649, 32651); $i = 0; $t0 = 0; $drag = false; $ox = 0; $oy = 0;
while ($c->CbordExec("IsWindow($h)")) {
    while ($c->CbordExec("PeekMessageA($pm, 0, 0, 0, 1)")) { if ($m->m === 16 || $m->m === 2 || ($m->m === 161 && $m->wp == 20) || ($m->m === 274 && (($m->wp & 0xFFF0) === 0xF060))) $c->CbordExec("DestroyWindow($h)"); if ($m->m === 161 && $m->wp == 8) $c->CbordExec("ShowWindow($h, 6)"); $c->CbordExec("TranslateMessage($pm)"); $c->CbordExec("DispatchMessageA($pm)"); }
    if (($c->CbordExec("GetAsyncKeyState(1)") & 32768) !== 0) { $c->CbordExec("GetCursorPos($ppt)"); if (!$drag) { $c->CbordExec("GetWindowRect($h, $prc)"); if ($c->CbordExec("GetForegroundWindow()") == $h && $pt[0] >= $rc[0] && $pt[0] <= $rc[2] && $pt[1] >= $rc[1] && $pt[1] <= $rc[3] && !($pt[1] <= $rc[1] + 32 && $pt[0] >= $rc[2] - 95)) { $drag = true; $ox = $pt[0] - $rc[0]; $oy = $pt[1] - $rc[1]; } } else $c->CbordExec("SetWindowPos($h, 0, " . ($pt[0] - $ox) . ", " . ($pt[1] - $oy) . ", 0, 0, 5)"); } else $drag = false;
    if (($now = $c->CbordExec("GetTickCount64()")) - $t0 >= 250) { $t0 = $now; $cur = $c->CbordExec("LoadCursorA(0, " . $ids[$i++ % 10] . ")"); $c->CbordExec("InvalidateRect($h, 0, 1)"); $c->CbordExec("UpdateWindow($h)"); $hdc = $c->CbordExec("GetDC($h)"); $c->CbordExec("DrawIcon($hdc, 110, 35, $cur)"); $c->CbordExec("ReleaseDC($h, $hdc)"); } usleep(16000);
}

```

---

### 🛠️ 4. Built-in AVIS PHP Extension Functions (`avis_php_ext.c`)

* ✍️ `avis_stream_write(string $data): int` — Appends UTF-8 output to the AVIS internal stream buffer.
* 💾 `avis_set_cdata(string $rawBytes): bool` — Stores binary CData payload in shared AVIS state.
* 📤 `avis_get_cdata(): string` — Retrieves stored binary CData payload.
* 🖥️ `avis_console_exec(string $mode, string $path, string $name, string $ext): int` — Executes console bridge operations.
* 🗜️ `avis_load_bin(string $binFilePath): mixed` — Unpacks an `AVISBIN1` `.bin` module to `ext\cache\` and executes compiled OPcache bytecode.

---

### ⚖️ 5. Critical Rules & Constraints for Code Generation

* 🚫 **No `.exe` wrappers:** Keep CBORD as a pure `.dll` (`cbord.dll`) invoked via `rundll32.exe` or PHP `FFI`; never generate standalone `.exe` launchers.
* 🔒 **No runtime `GetProcAddress` / `LoadLibrary` in `cbord_dll.c`:** Resolve all Win32 APIs through the statically compiled `g_cbordFuncs` binary-search table (`cbord_table.h`).
* 🔨 **MSVC Compiler Requirements:**
* Target **x64** (`vcvars64.bat`, `/MACHINE:X64`).
* Compile `avis.dll` and `cbord.dll` with **`/MD`** (Multi-threaded DLL CRT).
* Compile `cbord_dll.c` with **`/Od`** and **`/bigobj`** (avoids `fatal error C1001` on the 13,843-element `g_cbordConsts` initializer under `/O1` or `/O2`).
* Emit a sentinel entry `{ "", NULL, 0, 0 }` / `{ "", 0 }` at the end of generated C arrays so MSVC never sees a zero-length `{}` initializer.


* 📌 **PHP FFI Rules:**
* Declare `typedef unsigned short wchar_t;` inside `FFI::cdef()` when binding wide-character signatures directly.
* Keep `FFI\CData` string buffers assigned to local PHP variables during Win32 calls; returning an `FFI::cast()` pointer after `FFI::new()` goes out of scope causes a use-after-free (`SEH 0xC0000005`).
* Do not hardcode `MessageBox` stubs or fake fallback text inside `cbord_dll.c` unless explicitly requested.


---


### 🗺️ 6. Package & Directory Layout

```text
🌌 CVBPHP\ (AVIS\v1.2\)
├── 📜 install.bat                # Automated Windows installer
├── 🎛️ install.ini                # Runtime and installer configuration
├── 🗝️ install.reg                # Windows registry association template
├── 📋 install_avis.bat           # Registers .avis file association & Open With -> AVIS
├── 🔨 build_avis.bat             # Compiles 64-bit ext\avis.dll (/MD CRT)
├── 🖼️ favi-con.ico               # Application and file association icon
├── 💻 avis_main.c                # DLL entry points (Avis_Entry / Avis_EntryW), CLI & path setup
├── 🧠 avis_php_ext.c             # Embedded PHP 8 SAPI initialization, Zend error hooks, custom PHP functions
├── 🚨 avis_box_bridge.c          # Native Win32 diagnostic crash/error dialog bridge
├── 📦 avis_cache.c               # .bin OPcache packaging & unpacking (AVISBIN1)
├── 📊 avis_state.c               # Shared runtime state & logging (dll_boot.log)
├── 🗄️ ext\                       # Runtime directory (CWD during execution & added to PATH)
│   ├── 🧩 avis.dll               # Main AVIS PHP 8 host DLL
│   ├── 🌉 cbord.dll              # Precompiled Win32 API DLL
│   ├── ⌨️ cboard.cmd             # Command-line dispatcher wrapper
│   ├── ⚙️ php.ini                # Local PHP configuration (extension_dir, php_ffi.dll, php_opcache.dll)
│   ├── 🐘 php8ts.dll             # PHP 8 Thread-Safe core
│   ├── 🔗 php_ffi.dll            # PHP FFI extension
│   ├── 📚 libffi-8.dll           # Required dependency for php_ffi.dll
│   ├── ⚡ php_opcache.dll        # PHP OPcache extension for .bin compilation
│   ├── 🧹 uninstall_avis.bat     # Standalone AVIS uninstaller
│   └── 🗑️ uninstall_cbord.bat    # Standalone CBORD uninstaller
└── 🏗️ dll\projects\cbord\        # CBORD Win32 DLL build project
    ├── 🧬 cbord_gen.c            # Build-time generator parsing Windows SDK headers & DLL exports
    ├── 🔬 cbord_dll.c            # Runtime parser, static lookup, WH_CBT icon hook, rundll32 API entry
    ├── 🎨 cbord.rc               # Embeds favi-con.ico as resource ID 101
    ├── 📑 cbord_table.h          # Generated static table of 3,458 Win32 functions & 13,843 constants
    ├── 📄 cbord.def              # Export definitions (API, CbordGetConst, CbordExec, + Win32 forwarders)
    ├── 🛠️ build_cbord.bat        # Full build (regenerates SDK tables + compiles cbord.dll + deploys to ext\)
    └── 💨 build_cbord_fast.bat   # Fast compile-only build (reuses existing cbord_table.h & win32_all.lib)

```

---

### ©️ COPYRIGHT NOTICE

**© 2026 MercWar. All Rights Reserved.**


🏢 **Publisher:** Mercwar Systems | 🏷️ **Version:** 1.3

```
ai.avis.fvs.scroll.guid.{avis-002}.mercwar
```


