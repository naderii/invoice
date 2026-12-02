$ErrorActionPreference = 'Stop'

$Source = $PSScriptRoot
$ProjectName = 'invoice'
$Timestamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$ZipFile = Join-Path (Split-Path $Source -Parent) "$ProjectName-cpanel-$Timestamp.zip"
$Stage = Join-Path $env:TEMP "$ProjectName-cpanel-$Timestamp"

Write-Host "`n========== INVOICE CPANEL PACKAGE ==========" -ForegroundColor Cyan

try {
    New-Item -ItemType Directory -Path $Stage -Force | Out-Null

    Write-Host '[1/4] Copying application files...' -ForegroundColor Yellow
    & robocopy $Source $Stage /E /XD .git tests docs vendor node_modules .idea .vscode /XF package.ps1 '*.zip' '*.log' '*.bak' /R:2 /W:1 /NFL /NDL /NJH /NJS
    $RobocopyExit = $LASTEXITCODE
    if ($RobocopyExit -ge 8) {
        throw "Robocopy failed with exit code $RobocopyExit"
    }

    Write-Host '[2/4] Removing local secrets and private material...' -ForegroundColor Yellow
    $SensitiveRelativePaths = @(
        'config/config.local.php',
        'config/config.php',
        'config/secrets.php',
        '.env',
        'install.token',
        'config/.installed'
    )
    foreach ($RelativePath in $SensitiveRelativePaths) {
        $Path = Join-Path $Stage $RelativePath
        if (Test-Path -LiteralPath $Path -PathType Leaf) {
            Remove-Item -LiteralPath $Path -Force
        }
    }

    $CompanyUploads = Join-Path $Stage 'uploads/company'
    if (Test-Path -LiteralPath $CompanyUploads -PathType Container) {
        Get-ChildItem -LiteralPath $CompanyUploads -File -Force |
            Where-Object { $_.Name -notin @('.htaccess', 'index.html') } |
            Remove-Item -Force
    }

    Get-ChildItem -LiteralPath (Join-Path $Stage 'config') -File -Force -ErrorAction SilentlyContinue |
        Where-Object { $_.Name -like '*.tmp*' -or $_.Name -eq '.installed' } |
        Remove-Item -Force

    Get-ChildItem -LiteralPath $Stage -Recurse -File -Force |
        Where-Object {
            $_.Name -match '\.(key|pem|p12|pfx|crt|cer|der|jks|keystore)$' -or
            ($_.Name -like '.env.*' -and $_.Name -ne '.env.example')
        } |
        Remove-Item -Force

    Write-Host '[3/4] Checking required deployment files...' -ForegroundColor Yellow
    $Required = @(
        'index.php', 'login.php', 'logout.php', 'app.php', 'install.php', 'install.token.example', 'DEPLOYMENT-CPANEL.md', '.gitignore',
        '.htaccess', '.user.ini', 'README.md',
        'config/load.php', 'config/config.local.php.example',
        'public/bootstrap.php', 'public/index.php', 'public/login.php', 'public/app.php',
        'src/InvoiceService.php', 'sql/schema.sql', 'bin/create-admin.php', 'uploads/company/.htaccess', 'uploads/company/index.html'
    )
    foreach ($Item in $Required) {
        if (-not (Test-Path -LiteralPath (Join-Path $Stage $Item))) {
            throw "Required deployment file missing: $Item"
        }
    }

    Write-Host '[4/4] Creating and verifying ZIP...' -ForegroundColor Yellow
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    if (Test-Path -LiteralPath $ZipFile) { Remove-Item -LiteralPath $ZipFile -Force }
    [System.IO.Compression.ZipFile]::CreateFromDirectory(
        $Stage,
        $ZipFile,
        [System.IO.Compression.CompressionLevel]::Optimal,
        $false
    )

    $Archive = [System.IO.Compression.ZipFile]::OpenRead($ZipFile)
    try {
        $Entries = @($Archive.Entries | ForEach-Object { $_.FullName -replace '\\', '/' })
        foreach ($RequiredFile in @('.htaccess', '.user.ini', '.gitignore', 'install.php', 'install.token.example', 'DEPLOYMENT-CPANEL.md', 'sql/schema.sql', 'config/config.local.php.example', 'uploads/company/.htaccess', 'uploads/company/index.html')) {
            if ($Entries -notcontains $RequiredFile) { throw "ZIP verification failed: $RequiredFile is missing" }
        }
        $Forbidden = @('config/config.local.php', 'config/config.php', 'config/secrets.php', '.env', 'install.token', 'config/.installed')
        foreach ($ForbiddenFile in $Forbidden) {
            if ($Entries -contains $ForbiddenFile) { throw "Secret file found in ZIP: $ForbiddenFile" }
        }
        $PrivateMaterial = @($Entries | Where-Object { $_ -match '\.(key|pem|p12|pfx|crt|cer|der|jks|keystore)$' })
        if ($PrivateMaterial.Count -gt 0) { throw "Private key/certificate material found: $($PrivateMaterial -join ', ')" }
        if ($Entries | Where-Object { $_ -match '(^|/)\.git(/|$)' }) { throw 'Git metadata must not be included in deployment ZIP.' }
        Write-Host "Verified $($Entries.Count) files; no local secrets or key material found." -ForegroundColor Green
    }
    finally {
        $Archive.Dispose()
    }

    $Size = [math]::Round((Get-Item -LiteralPath $ZipFile).Length / 1MB, 2)
    Write-Host "`nPACKAGE CREATED: $ZipFile" -ForegroundColor Green
    Write-Host "SIZE: $Size MB"
}
catch {
    Write-Host "`nPACKAGE ERROR: $_" -ForegroundColor Red
    if (Test-Path -LiteralPath $ZipFile) { Remove-Item -LiteralPath $ZipFile -Force }
    exit 1
}
finally {
    if (Test-Path -LiteralPath $Stage) { Remove-Item -LiteralPath $Stage -Recurse -Force }
}
