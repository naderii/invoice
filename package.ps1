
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

    # Never ship machine-specific credentials or private key material.
    $SensitivePaths = @(
        "config\\config.local.php",
        "config\\config.php",
        "config\\secrets.php",
        ".env"
    )

    foreach ($RelativePath in $SensitivePaths) {
        $SensitiveFile = Join-Path $Stage $RelativePath
        if (Test-Path $SensitiveFile -PathType Leaf) {
            Remove-Item $SensitiveFile -Force
        }
    }

    Get-ChildItem -Path $Stage -Recurse -File -Force |
        Where-Object {
            $_.Name -match '\\.(key|pem|p12|pfx|crt|cer)$' -or
            ($_.Name -like '.env.*' -and $_.Name -ne '.env.example')
        } |
        Remove-Item -Force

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

        $ForbiddenEntries = @(
            "config/config.local.php",
            "config/config.php",
            "config/secrets.php",
            ".env"
        )
        foreach ($Forbidden in $ForbiddenEntries) {
            if ($Entries.FullName -contains $Forbidden) {
                throw "Sensitive file found in ZIP: $Forbidden"
            }
        }

        if ($Entries.FullName | Where-Object { $_ -match '\\.(key|pem|p12|pfx|crt|cer)$' }) {
            throw "Private key or certificate material found in ZIP!"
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
