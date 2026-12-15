# --- Configuration ---
$RepoUrl   = "https://github.com/mercwar/CVBPHP.git"
$Branch    = "main"
$SubFolder = "v1.3"
$AppSubDir = "Mercwar-AI\CVBPHP\v1.3"
$AvisFile  = "cvbphp.avis"

# --- Step 1: Detect System Drive & Open Native Windows Folder Chooser ---
$DefaultDrive = $env:SystemDrive
if (-not $DefaultDrive) { $DefaultDrive = "C:" }
$DefaultPath = "$DefaultDrive\$AppSubDir"

Write-Host "`n  [1/5] Select installation drive or folder..." -ForegroundColor Cyan

$Shell = New-Object -ComObject Shell.Application
$Folder = $Shell.BrowseForFolder(0, "Select a drive or folder to install CVBPHP v1.3 (Default: $DefaultPath)", 0x0040, 17)

if (-not $Folder) {
    Write-Host "  Installation cancelled by user." -ForegroundColor Yellow
    exit 0
}

$Chosen = $Folder.Self.Path.TrimEnd('\')

# Normalize selected path: if user picked a drive root (e.g., D:\), append Mercwar-AI\CVBPHP
if ($Chosen -match '^[A-Za-z]:$') {
    $InstallRoot = "$Chosen\$AppSubDir"
} elseif ($Chosen -like "*\CVBPHP") {
    $InstallRoot = $Chosen
} else {
    $InstallRoot = Join-Path $Chosen "CVBPHP"
}

Write-Host "  Target Directory: $InstallRoot" -ForegroundColor Green

# --- Step 2: Check / Install Git ---
Write-Host "`n  [2/5] Checking for Git..." -ForegroundColor Cyan

function Refresh-EnvPath {
    $machinePath = [Environment]::GetEnvironmentVariable("Path", "Machine")
    $userPath    = [Environment]::GetEnvironmentVariable("Path", "User")
    $env:Path    = "$machinePath;$userPath"
}

if (-not (Get-Command git -ErrorAction SilentlyContinue)) {
    Write-Host "  Git not found. Installing Git for Windows via winget..." -ForegroundColor Yellow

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
    Write-Host "  Git installed successfully." -ForegroundColor Green
} else {
    Write-Host "  Git is already installed." -ForegroundColor Green
}

# --- Step 3: Clone or Update Repository ---
Write-Host "`n  [3/5] Updating or cloning CVBPHP ($Branch) in $InstallRoot..." -ForegroundColor Cyan

$ErrorActionPreference = 'Continue'

if (Test-Path (Join-Path $InstallRoot ".git")) {
    Write-Host "  Existing repo detected. Fetching and pulling latest changes..." -ForegroundColor Yellow
    & git -C "$InstallRoot" fetch origin "$Branch" --prune
    if ($LASTEXITCODE -eq 0) {
        & git -C "$InstallRoot" pull --ff-only origin "$Branch"
        if ($LASTEXITCODE -ne 0) {
            Write-Host "  Fast-forward pull not possible; trying rebase..." -ForegroundColor Yellow
            & git -C "$InstallRoot" pull --rebase origin "$Branch"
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

if ($LASTEXITCODE -ne 0) {
    Write-Host "  [ERROR] $gitAction failed with exit code $LASTEXITCODE." -ForegroundColor Red
    pause
    exit 1
}

Write-Host "  $gitAction completed cleanly." -ForegroundColor Green

# --- Step 4: Launch v1.3\install.bat ---
$InstallerPath = Join-Path $InstallRoot "$SubFolder\install.bat"
if (-not (Test-Path $InstallerPath)) {
    $InstallerPath = Join-Path $InstallRoot "install.bat"
}

if (Test-Path $InstallerPath) {
    Write-Host "`n  [4/5] Launching installer: $InstallerPath`n" -ForegroundColor Green
    $installProc = Start-Process -FilePath "cmd.exe" -ArgumentList "/c `"$InstallerPath`"" -WorkingDirectory (Split-Path $InstallerPath) -Wait -PassThru
    if ($installProc.ExitCode -ne 0) {
        Write-Host "  [ERROR] install.bat exited with code $($installProc.ExitCode)." -ForegroundColor Red
        pause
        exit $installProc.ExitCode
    }
} else {
    Write-Host "  [ERROR] install.bat not found in $InstallRoot\$SubFolder" -ForegroundColor Red
    pause
    exit 1
}

# --- Step 5: Launch cvbphp.avis in InstallRoot ---
$AvisPath = Join-Path $InstallRoot $AvisFile
if (Test-Path $AvisPath) {
    Write-Host "`n  [5/5] Launching $AvisPath..." -ForegroundColor Green
    Start-Process -FilePath $AvisPath -WorkingDirectory $InstallRoot
} else {
    Write-Host "  [ERROR] $AvisFile not found in $InstallRoot" -ForegroundColor Red
    pause
    exit 1
}