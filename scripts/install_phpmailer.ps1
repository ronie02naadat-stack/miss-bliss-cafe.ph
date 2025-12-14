# Install PHPMailer via Composer (helper script for Windows/XAMPP)
# Usage: Open an elevated PowerShell in the project root and run: .\scripts\install_phpmailer.ps1

$projectRoot = Split-Path -Parent $MyInvocation.MyCommand.Path | Split-Path -Parent
Write-Host "Project root: $projectRoot"

function Run-ComposerRequire {
    Param($composerCmd)
    Write-Host "Running: $composerCmd require phpmailer/phpmailer --no-interaction --prefer-dist"
    & $composerCmd require phpmailer/phpmailer --no-interaction --prefer-dist
    if ($LASTEXITCODE -eq 0) { Write-Host "PHPMailer installed successfully."; return $true } else { Write-Host "Composer failed with exit code $LASTEXITCODE"; return $false }
}

# Check for composer in PATH
$composerPath = (Get-Command composer -ErrorAction SilentlyContinue)?.Source
if ($composerPath) {
    Write-Host "Found composer at: $composerPath"
    Push-Location $projectRoot
    Run-ComposerRequire composer
    Pop-Location
    exit
}

# Check for php.exe in XAMPP and composer.phar
$xamppPhp = "C:\\xampp\\php\\php.exe"
$composerPhar = "C:\\xampp\\php\\composer.phar"
if (Test-Path $xamppPhp -PathType Leaf -ErrorAction SilentlyContinue -and Test-Path $composerPhar -PathType Leaf -ErrorAction SilentlyContinue) {
    Write-Host "Found php.exe at $xamppPhp and composer.phar at $composerPhar"
    Push-Location $projectRoot
    & $xamppPhp $composerPhar require phpmailer/phpmailer --no-interaction --prefer-dist
    if ($LASTEXITCODE -eq 0) { Write-Host "PHPMailer installed successfully." } else { Write-Host "Composer (phar) failed with exit code $LASTEXITCODE" }
    Pop-Location
    exit
}

Write-Host "Composer not found. Please install Composer on your system and run the following from the project root:" -ForegroundColor Yellow
Write-Host "composer require phpmailer/phpmailer --no-interaction --prefer-dist" -ForegroundColor Cyan
Write-Host "Or, if using XAMPP and you have composer.phar in C:\xampp\php, run:" -ForegroundColor Yellow
Write-Host "\"C:\\xampp\\php\\php.exe\" C:\\xampp\\php\\composer.phar require phpmailer/phpmailer --no-interaction --prefer-dist" -ForegroundColor Cyan
