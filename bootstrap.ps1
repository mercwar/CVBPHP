$ErrorActionPreference = 'Stop'

# --- Configuration ---
$RepoUrl   = "https://github.com"
$Branch    = "main"
$SubFolder = "v1.3"
$AppSubDir = "Mercwar-AI\CVBPHP"

# --- Step 1: Detect System Drive & Open Windows Folder Chooser ---
Add-Type -AssemblyName System.Windows.Forms
[System.Windows.Forms.Application]::EnableVisualStyles()

$DefaultDrive = $env:SystemDrive
if (-not $DefaultDrive) { $DefaultDrive = "C:" }
$DefaultPath = "$DefaultDrive\$AppSubDir"

Write-Host "`n  [1/4] Select installation drive or folder..." -ForegroundColor Cyan

$Dialog = New-Object System.Windows.Forms.FolderBrowserDialog
$Dialog.Description = "Select a drive or folder to install CVBPHP v1.3 (Default: $DefaultPath)"
$Dialog.SelectedPath = "$DefaultDrive\"
$Dialog.ShowNewFolderButton = $true

# Force dialog to appear on top of PowerShell window
$TopForm = New-Object System.Windows.Forms.Form
$TopForm.TopMost = $true
$Result = $Dialog.ShowDialog($TopForm)
$TopForm.Dispose()

if ($Result -ne [System.Windows.Forms.DialogResult]::OK -or [string]::IsNullOrWhiteSpace($Dialog.SelectedPath)) {
    Write-Host "  Installation cancelled by user." -ForegroundColor Yellow
    exit 0
}

# Normalize selected path: if user picked a drive root (e.g., D:\), append Mercwar-AI\CVBPHP
$Chosen = $Dialog.SelectedPath.TrimEnd('\')
if ($Chosen -match '^[A-Za-z]:$') {
    $InstallRoot = "$Chosen\$AppSubDir"
} elseif ($Chosen -like "*\CVBPHP") {
    $InstallRoot = $Chosen
} else {
    $InstallRoot = Join-Path $Chosen "CVBPHP"
}

Write-Host "  Target Directory: $InstallRoot" -ForegroundColor Green

# --- Step 2: Check / Install Git ---
Write-Host "`n  [2/4] Checking for Git..." -ForegroundColor Cyan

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
            exit 1
        }
    }
    Write-Host "  Git installed successfully." -ForegroundColor Green
} else {
    Write-Host "  Git is already installed." -ForegroundColor Green
}

# --- Step 3: Clone or Update Repository ---
Write-Host "`n  [3/4] Cloning CVBPHP ($Branch) to $InstallRoot..." -ForegroundColor Cyan

if (Test-Path (Join-Path $InstallRoot ".git")) {
    Write-Host "  Existing repo detected. Pulling latest changes..." -ForegroundColor Yellow
    git -C $InstallRoot pull --rebase
} else {
    if (Test-Path $InstallRoot) {
        Remove-Item $InstallRoot -Recurse -Force
    }
    New-Item -ItemType Directory -Path (Split-Path $InstallRoot) -Force | Out-Null
    git clone --branch $Branch --single-branch $RepoUrl $InstallRoot
}

# --- Step 4: Launch v1.3\install.bat ---
$InstallerPath = Join-Path $InstallRoot "$SubFolder\install.bat"
if (-not (Test-Path $InstallerPath)) {
    $InstallerPath = Join-Path $InstallRoot "install.bat"
}

if (Test-Path $InstallerPath) {
    Write-Host "`n  [4/4] Launching installer: $InstallerPath`n" -ForegroundColor Green
    Start-Process -FilePath "cmd.exe" -ArgumentList "/c `"$InstallerPath`"" -WorkingDirectory (Split-Path $InstallerPath) -Wait
} else {
    Write-Host "  [ERROR] install.bat not found in $InstallRoot\$SubFolder" -ForegroundColor Red
    exit 1
}
