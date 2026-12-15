$ErrorActionPreference = 'SilentlyContinue'

# --- Configuration ---
$RepoUrl   = "https://github.com/mercwar/CVBPHP.git"
$Branch    = "main"
$SubFolder = "v1.3"
$AppSubDir = "Mercwar-AI\CVBPHP"
$AvisFile  = "cvbphp.avis"

# --- ANSI TrueColor Palette (Obsidian Black Glass + Hot Orange + Gold) ---
$E       = [char]27
$Reset   = "$E[0m"
$BgGlass = "$E[48;2;6;7;12m"         # Deep Obsidian Black Glass (#06070C)
$BgBar   = "$E[48;2;16;12;10m"       # Smoked Ember Glass Footer (#100C0A)
$FgHot   = "$E[38;2;255;85;0m"       # Hot Orange Border (#FF5500)
$FgEmber = "$E[38;2;255;122;0m"      # Bright Ember Accent (#FF7A00)
$FgGold  = "$E[38;2;255;215;0m"      # Pure Gold Logo (#FFD700)
$FgAmber = "$E[38;2;255;179;0m"      # Warm Gold Shadow (#FFB300)
$FgSpec  = "$E[38;2;255;242;178m"    # Glass Specular Highlight (#FFF2B2)
$FgDim   = "$E[38;2;140;115;95m"     # Smoked Bronze Separator

# --- Encoding-Safe Box & Block Glyphs ---
$TL = [char]0x2554; $TR = [char]0x2557; $BL = [char]0x255A; $BR = [char]0x255D
$HZ = [char]0x2550; $VT = [char]0x2551; $ML = [char]0x2560; $MR = [char]0x2563
$FB = [char]0x2588; $S1 = [char]0x2554; $S2 = [char]0x2557; $S3 = [char]0x255A
$S4 = [char]0x255D; $SH = [char]0x2550; $SV = [char]0x2551; $DM = [char]0x25C6

$W = 68
$HLine = "$HZ" * $W
$Empty = " " * $W

$Logo = @(
    "   $FB$FB$FB$FB$FB$FB$S2$FB$FB$S2   $FB$FB$S2$FB$FB$FB$FB$FB$FB$S2 $FB$FB$FB$FB$FB$FB$S2 $FB$FB$S2  $FB$FB$S2$FB$FB$FB$FB$FB$FB$S2 "
    "  $FB$FB$S1$SH$SH$SH$SH$S4$FB$FB$SV   $FB$FB$SV$FB$FB$S1$SH$SH$FB$FB$S2$FB$FB$S1$SH$SH$FB$FB$S2$FB$FB$SV  $FB$FB$SV$FB$FB$S1$SH$SH$FB$FB$S2"
    "  $FB$FB$SV     $FB$FB$SV   $FB$FB$SV$FB$FB$FB$FB$FB$FB$S1$S4$FB$FB$FB$FB$FB$FB$S1$S4$FB$FB$FB$FB$FB$FB$FB$SV$FB$FB$FB$FB$FB$FB$S1$S4"
    "  $FB$FB$SV     $S3$FB$FB$S2 $FB$FB$S1$S4$FB$FB$S1$SH$SH$FB$FB$S2$FB$FB$S1$SH$SH$SH$S4 $FB$FB$S1$SH$SH$FB$FB$SV$FB$FB$S1$SH$SH$SH$S4 "
    "  $S3$FB$FB$FB$FB$FB$FB$S2 $S3$FB$FB$FB$FB$S1$S4 $FB$FB$FB$FB$FB$FB$S1$S4$FB$FB$SV     $FB$FB$SV  $FB$FB$SV$FB$FB$SV     "
    "   $S3$SH$SH$SH$SH$SH$S4  $S3$SH$SH$SH$S4  $S3$SH$SH$SH$SH$SH$S4 $S3$SH$S4     $S3$SH$S4  $S3$SH$S4$S3$SH$S4     "
)

Clear-Host
Write-Host ""
Write-Host "  $BgGlass$FgHot$TL$HLine$TR$Reset"
Write-Host "  $BgGlass$FgHot$VT$FgSpec  $DM  OBSIDIAN CORE   v1.3$($(' ' * [Math]::Max(0, ($W - 25))))$FgHot$VT$Reset"
Write-Host "  $BgGlass$FgHot$VT$FgSpec                         $($(' ' * [Math]::Max(0, ($W - 25))))$FgHot$VT$Reset"
for ($i = 0; $i -lt $Logo.Count; $i++) {
    $row = $Logo[$i]
    $pad = " " * [Math]::Max(0, ($W - $row.Length))
    $rowColor = if ($i -lt 3) { $FgGold } else { $FgAmber }
    Write-Host "  $BgGlass$FgHot$VT$rowColor$row$pad$FgHot$VT$Reset"
}

Write-Host "  $BgGlass$FgHot$VT$Empty$VT$Reset"
Write-Host "  $BgBar$FgEmber$ML$HLine$MR$Reset"

$LeftTag  = "  $DM MERCWAR AI"
$MidTag   = " :: "
$RightTag = "CVBPHP SDK LAUNCHER"
$SubLen   = $LeftTag.Length + $MidTag.Length + $RightTag.Length
$SubPad   = " " * [Math]::Max(0, ($W - $SubLen))

Write-Host "  $BgBar$FgEmber$VT$FgGold$LeftTag$FgDim$MidTag$FgSpec$RightTag$SubPad$FgEmber$VT$Reset"
Write-Host "  $BgGlass$FgHot$BL$HLine$BR$Reset"
Write-Host ""

$ErrorActionPreference = 'Continue'

# --- Step 1: Detect System Drive & Open Native Windows Folder Chooser ---
$DefaultDrive = $env:SystemDrive
if (-not $DefaultDrive) { $DefaultDrive = "C:" }
$DefaultPath = "$DefaultDrive\$AppSubDir"

Write-Host "  $FgHot[1/5]$Reset Select installation drive or folder..."

$Shell = New-Object -ComObject Shell.Application
$Folder = $Shell.BrowseForFolder(0, "Select a drive or folder to install CVBPHP v1.3 (Default: $DefaultPath)", 0x0040, 17)

if (-not $Folder) {
    Write-Host "  $FgAmber[!] Installation cancelled by user.$Reset"
    exit 0
}

$Chosen = $Folder.Self.Path.TrimEnd('\')

if ($Chosen -match '^[A-Za-z]:$') {
    $InstallRoot = "$Chosen\$AppSubDir"
} elseif ($Chosen -like "*\CVBPHP") {
    $InstallRoot = $Chosen
} else {
    $InstallRoot = Join-Path $Chosen "CVBPHP"
}

Write-Host "  $FgGold[+] Target Directory :$Reset $InstallRoot"

# --- Step 2: Check / Install Git ---
Write-Host "`n  $FgHot[2/5]$Reset Checking for Git..."
Write-Host ""
function Refresh-EnvPath {
    $machinePath = [Environment]::GetEnvironmentVariable("Path", "Machine")
    $userPath    = [Environment]::GetEnvironmentVariable("Path", "User")
    $env:Path    = "$machinePath;$userPath"
}

if (-not (Get-Command git -ErrorAction SilentlyContinue)) {
    Write-Host "  $FgEmber[!] Git not found. Installing Git for Windows via winget...$Reset"
    Write-Host ""
    if (Get-Command winget -ErrorAction SilentlyContinue) {
        winget install --id Git.Git -e --source winget --accept-package-agreements --accept-source-agreements --silent
        Refresh-EnvPath
    }

    if (-not (Get-Command git -ErrorAction SilentlyContinue)) {
        $defaultGit = "$env:ProgramFiles\Git\cmd"
        if (Test-Path "$defaultGit\git.exe") {
            $env:Path += ";$defaultGit"
        } else {
            Write-Host "  [ERROR] Automatic Git install failed. Install Git from https://git-scm.com and re-run." -ForegroundColor Red
            pause
            exit 1
        }
    }
    Write-Host "  $FgGold[+] Git installed successfully.$Reset"
} else {
    Write-Host "  $FgGold[+] Git is already installed.$Reset"
}
Write-Host ""

# --- Step 3: Clone or Update Repository ---
Write-Host "`n  $FgHot[3/5]$Reset Syncing CVBPHP ($Branch) in $InstallRoot..."
Write-Host ""
if (Test-Path (Join-Path $InstallRoot ".git")) {
    Write-Host "  $FgEmber[~] Existing repo detected. Syncing latest changes...$Reset"
    Write-Host ""
    & git -C "$InstallRoot" fetch origin "$Branch" --prune
    Write-Host ""
    if ($LASTEXITCODE -eq 0) {
        & git -C "$InstallRoot" reset --hard "origin/$Branch"
        Write-Host ""
    }
    $gitAction = "Git update"
} else {
    if (Test-Path $InstallRoot) {
        Remove-Item $InstallRoot -Recurse -Force -ErrorAction SilentlyContinue
    }
    $ParentDir = Split-Path $InstallRoot -Parent
    if (-not (Test-Path $ParentDir)) {
        New-Item -ItemType Directory -Path $ParentDir -Force | Out-Null
    }
    & git clone --branch $Branch --single-branch "$RepoUrl" "$InstallRoot"
    $gitAction = "Git clone"
}
Write-Host ""
if ($LASTEXITCODE -ne 0) {
    Write-Host "  [ERROR] $gitAction failed with exit code $LASTEXITCODE." -ForegroundColor Red
    pause
    exit 1
}
Write-Host ""
Write-Host "  $FgGold[+] $gitAction completed cleanly.$Reset"

# --- Step 4: Launch v1.3\install.bat ---
$VersionDir    = Join-Path $InstallRoot $SubFolder
$InstallerPath = Join-Path $VersionDir "install.bat"
Write-Host ""
if (Test-Path $InstallerPath) {
    Write-Host "`n  $FgHot[4/5]$Reset Launching installer: $InstallerPath`n"
    $installProc = Start-Process -FilePath "cmd.exe" -ArgumentList "/c `"$InstallerPath`"" -WorkingDirectory $VersionDir -Wait -PassThru
    if ($installProc.ExitCode -ne 0) {
        Write-Host "  [ERROR] install.bat exited with code $($installProc.ExitCode)." -ForegroundColor Red
        pause
        exit $installProc.ExitCode
    }
} else {
    Write-Host "  [ERROR] install.bat not found at $InstallerPath" -ForegroundColor Red
    pause
    exit 1
}
Write-Host ""

# --- Step 5: Launch cvbphp.avis via AVIS Runtime (Maximized) ---
$AvisPath = Join-Path $InstallRoot $AvisFile
if (-not (Test-Path $AvisPath)) {
    $AvisPath = Join-Path $VersionDir $AvisFile
}

$AvisDll = Join-Path $VersionDir "ext\avis.dll"
if (-not (Test-Path $AvisDll)) {
    $AvisDll = Join-Path $InstallRoot "ext\avis.dll"
}

Write-Host ""
if ((Test-Path $AvisPath) -and (Test-Path $AvisDll)) {
    Write-Host "`n  $FgHot[5/5]$Reset Launching $AvisPath via AVIS..."
    $ExtDir   = Split-Path $AvisDll
    $CbordDll = Join-Path $ExtDir "cbord.dll"

    $proc = Start-Process -FilePath "$env:SystemRoot\System32\rundll32.exe" `
                          -ArgumentList "`"$AvisDll`",Avis_Entry `"$AvisPath`"" `
                          -WorkingDirectory $ExtDir `
                          -WindowStyle Maximized `
                          -PassThru

    if (Test-Path $CbordDll) {
        Start-Sleep -Milliseconds 900
        $hwnd = $proc.MainWindowHandle
        if ($hwnd -and $hwnd -ne [IntPtr]::Zero) {
            Start-Process -FilePath "$env:SystemRoot\System32\rundll32.exe" `
                          -ArgumentList "`"$CbordDll`",API ShowWindow($hwnd, 3)" `
                          -WorkingDirectory $ExtDir `
                          -WindowStyle Hidden
        } else {
            Start-Process -FilePath "$env:SystemRoot\System32\rundll32.exe" `
                          -ArgumentList "`"$CbordDll`",API ShowWindow(GetForegroundWindow(), 3)" `
                          -WorkingDirectory $ExtDir `
                          -WindowStyle Hidden
        }
    }
} elseif (-not (Test-Path $AvisDll)) {
    Write-Host "  [ERROR] avis.dll not found at $AvisDll" -ForegroundColor Red
    pause
    exit 1
} else {
    Write-Host "  [ERROR] $AvisFile not found in $InstallRoot or $VersionDir" -ForegroundColor Red
    pause
    exit 1
}

    }
    Write-Host "  $FgGold[+] Git installed successfully.$Reset"
} else {
    Write-Host "  $FgGold[+] Git is already installed.$Reset"
}
Write-Host ""
# --- Step 3: Clone or Update Repository ---
Write-Host "`n  $FgHot[3/5]$Reset Syncing CVBPHP ($Branch) in $InstallRoot..."
Write-Host ""
$ErrorActionPreference = 'Continue'
Write-Host ""
if (Test-Path (Join-Path $InstallRoot ".git")) {
    Write-Host "  $FgEmber[~] Existing repo detected. Fetching and pulling latest changes...$Reset" 
	& Write-Host ""
    & git -C "$InstallRoot" fetch origin "$Branch" --prune
	Write-Host ""
    if ($LASTEXITCODE -eq 0) {
        & git -C "$InstallRoot" pull --ff-only origin "$Branch"
        if ($LASTEXITCODE -ne 0) {
            Write-Host "  $FgEmber[~] Fast-forward pull not possible; trying rebase...$Reset"
            & git -C "$InstallRoot" pull --rebase origin "$Branch"
			Write-Host ""
        }
    }
    $gitAction = "Git update"
} else {
    if (Test-Path $InstallRoot) {
        Remove-Item $InstallRoot -Recurse -Force -ErrorAction SilentlyContinue
    }
    $ParentDir = Split-Path $InstallRoot -Parent
    if (-not (Test-Path $ParentDir)) {
        New-Item -ItemType Directory -Path $ParentDir -Force | Out-Null
    }
    & git clone --branch $Branch --single-branch "$RepoUrl" "$InstallRoot"
    $gitAction = "Git clone"
}
Write-Host ""
if ($LASTEXITCODE -ne 0) {
    Write-Host "  [ERROR] $gitAction failed with exit code $LASTEXITCODE." -ForegroundColor Red
    pause
    exit 1
}
Write-Host ""
Write-Host "  $FgGold[+] $gitAction completed cleanly.$Reset"

# --- Step 4: Launch v1.3\install.bat ---
$VersionDir    = Join-Path $InstallRoot $SubFolder
$InstallerPath = Join-Path $VersionDir "install.bat"
Write-Host ""
if (Test-Path $InstallerPath) {
    Write-Host "`n  $FgHot[4/5]$Reset Launching installer: $InstallerPath`n"
    $installProc = Start-Process -FilePath "cmd.exe" -ArgumentList "/c `"$InstallerPath`"" -WorkingDirectory $VersionDir -Wait -PassThru
    if ($installProc.ExitCode -ne 0) {
        Write-Host "  [ERROR] install.bat exited with code $($installProc.ExitCode)." -ForegroundColor Red
        pause
        exit $installProc.ExitCode
    }
} else {
    Write-Host "  [ERROR] install.bat not found at $InstallerPath" -ForegroundColor Red
    pause
    exit 1
}
Write-Host ""
# --- Step 5: Launch cvbphp.avis via AVIS Runtime ---
$AvisPath = Join-Path $InstallRoot $AvisFile
if (-not (Test-Path $AvisPath)) {
    $AvisPath = Join-Path $VersionDir $AvisFile
}

$AvisDll = Join-Path $VersionDir "ext\avis.dll"
if (-not (Test-Path $AvisDll)) {
    $AvisDll = Join-Path $InstallRoot "ext\avis.dll"
}
Write-Host ""
if ((Test-Path $AvisPath) -and (Test-Path $AvisDll)) {
    Write-Host "`n  $FgHot[5/5]$Reset Launching $AvisPath via AVIS..."
    $ExtDir   = Split-Path $AvisDll
    $CbordDll = Join-Path $ExtDir "cbord.dll"

    $proc = Start-Process -FilePath "$env:SystemRoot\System32\rundll32.exe" `
                          -ArgumentList "`"$AvisDll`",Avis_Entry `"$AvisPath`"" `
                          -WorkingDirectory $ExtDir `
                          -WindowStyle Maximized `
                          -PassThru

    # Wait briefly for the CVBPHP window to initialize, then force-maximize it via CBORD
    if (Test-Path $CbordDll) {
        Start-Sleep -Milliseconds 900
        $hwnd = $proc.MainWindowHandle
        if ($hwnd -and $hwnd -ne [IntPtr]::Zero) {
            Start-Process -FilePath "$env:SystemRoot\System32\rundll32.exe" `
                          -ArgumentList "`"$CbordDll`",API ShowWindow($hwnd, 3)" `
                          -WorkingDirectory $ExtDir `
                          -WindowStyle Hidden
        } else {
            Start-Process -FilePath "$env:SystemRoot\System32\rundll32.exe" `
                          -ArgumentList "`"$CbordDll`",API ShowWindow(GetForegroundWindow(), 3)" `
                          -WorkingDirectory $ExtDir `
                          -WindowStyle Hidden
        }
    }
} elseif (-not (Test-Path $AvisDll)) {
    Write-Host "  [ERROR] avis.dll not found at $AvisDll" -ForegroundColor Red
    pause
    exit 1
} else {
    Write-Host "  [ERROR] $AvisFile not found in $InstallRoot or $VersionDir" -ForegroundColor Red
    pause
    exit 1
}
