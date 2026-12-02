
$ErrorActionPreference = "Stop"

# Project directory
$Source = $PSScriptRoot
$ProjectName = "invoice"

# Output ZIP outside project
$Timestamp = Get-Date -Format "yyyyMMdd-HHmmss"
$ZipFile = Join-Path (Split-Path $Source -Parent) "$ProjectName-deploy-$Timestamp.zip"

# Temporary staging directory
$Stage = Join-Path $env:TEMP "$ProjectName-deploy-$Timestamp"

Write-Host "`n========== INVOICE DEPLOY PACKAGE ==========" -ForegroundColor Cyan

try {
    New-Item -ItemType Directory -Path $Stage -Force | Out-Null

    Write-Host "[1/4] Copying deployment files..." -ForegroundColor Yellow

    robocopy $Source $Stage /E `
        /XD .git tests docs `
        /XF .gitignore README.md CHANGELOG.md `
        /R:2 /W:1 /NFL /NDL /NJH /NJS

    if ($LASTEXITCODE -ge 8) {
        throw "Robocopy failed with exit code $LASTEXITCODE"
    }

    Write-Host "[2/4] Checking important files..." -ForegroundColor Yellow

    $Required = @(
        "index.php",
        ".htaccess",
        ".user.ini",
        "app.php",
        "config",
        "public",
        "src",
        "sql"
    )

    foreach ($Item in $Required) {
        if (-not (Test-Path (Join-Path $Stage $Item))) {
            throw "Required item missing: $Item"
        }
    }

    Write-Host "[3/4] Creating ZIP..." -ForegroundColor Yellow

    Add-Type -AssemblyName System.IO.Compression.FileSystem

    [System.IO.Compression.ZipFile]::CreateFromDirectory(
        $Stage,
        $ZipFile,
        [System.IO.Compression.CompressionLevel]::Optimal,
        $false
    )

    Write-Host "[4/4] Verifying archive..." -ForegroundColor Yellow

    $Archive = [System.IO.Compression.ZipFile]::OpenRead($ZipFile)

    try {
        $Entries = @($Archive.Entries)

        if (-not ($Entries.FullName -contains ".htaccess")) {
            throw ".htaccess is missing from ZIP!"
        }

        if (-not ($Entries.FullName -contains ".user.ini")) {
            throw ".user.ini is missing from ZIP!"
        }

        Write-Host "`nZIP CONTENTS: $($Entries.Count) files" -ForegroundColor Green
    }
    finally {
        $Archive.Dispose()
    }

    $Size = [math]::Round((Get-Item $ZipFile).Length / 1MB, 2)

    Write-Host "`n============================================" -ForegroundColor Green
    Write-Host "PACKAGE CREATED SUCCESSFULLY" -ForegroundColor Green
    Write-Host "File: $ZipFile"
    Write-Host "Size: $Size MB"
    Write-Host "============================================" -ForegroundColor Green
}
catch {
    Write-Host "`nERROR: $_" -ForegroundColor Red
    if (Test-Path $ZipFile) {
        Remove-Item $ZipFile -Force
    }
}
finally {
    if (Test-Path $Stage) {
        Remove-Item $Stage -Recurse -Force
    }
}
