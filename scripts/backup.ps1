# backup.ps1
# Creates a full SQL backup of the Supabase PostgreSQL database.
#
# Credentials are read from the project .env (SUPABASE_DB_* keys, falling back
# to DB_* keys) - nothing is hardcoded here, so this file is safe to commit.
#
# Usage:
#   .\scripts\backup.ps1                     # writes to .\backups\
#   .\scripts\backup.ps1 -OutDir C:\db-dumps # writes somewhere else
#
# Requirement: pg_dump. The script auto-detects it in PATH and in the standard
# PostgreSQL Windows install folders.

param(
    [string]$OutDir = (Join-Path $PSScriptRoot "..\backups")
)

$ErrorActionPreference = "Stop"

# ---------------------------------------------------------------- read .env --
$envFile = Join-Path $PSScriptRoot "..\.env"

if (-Not (Test-Path $envFile)) {
    Write-Host "Error: .env not found at $envFile" -ForegroundColor Red
    exit 1
}

$values = @{}
Get-Content $envFile | ForEach-Object {
    if ($_ -match '^\s*([A-Za-z0-9_]+)\s*=\s*(.*)\s*$') {
        $v = $Matches[2].Trim()
        # Strip one pair of surrounding quotes if present.
        if ($v.Length -ge 2 -and ($v.StartsWith('"') -or $v.StartsWith("'"))) {
            $v = $v.Trim('"', "'")
        }
        $values[$Matches[1]] = $v
    }
}

$DbHost = if ($values["SUPABASE_DB_HOST"])     { $values["SUPABASE_DB_HOST"] }     else { $values["DB_HOST"] }
$Port   = if ($values["SUPABASE_DB_PORT"])     { $values["SUPABASE_DB_PORT"] }     else { $values["DB_PORT"] }
$DbName = if ($values["SUPABASE_DB_DATABASE"]) { $values["SUPABASE_DB_DATABASE"] } else { $values["DB_DATABASE"] }
$User   = if ($values["SUPABASE_DB_USERNAME"]) { $values["SUPABASE_DB_USERNAME"] } else { $values["DB_USERNAME"] }
$Pass   = if ($values["SUPABASE_DB_PASSWORD"]) { $values["SUPABASE_DB_PASSWORD"] } else { $values["DB_PASSWORD"] }

if (-Not $DbHost -or -Not $User -or -Not $Pass) {
    Write-Host "Error: could not find SUPABASE_DB_* (or DB_*) host/user/password in .env" -ForegroundColor Red
    exit 1
}

# ------------------------------------------------------------- locate pg_dump --
$pgDump = (Get-Command pg_dump -ErrorAction SilentlyContinue).Source

if (-Not $pgDump) {
    $candidates = Get-ChildItem "C:\Program Files\PostgreSQL\*\bin\pg_dump.exe" -ErrorAction SilentlyContinue |
        Sort-Object FullName -Descending
    if ($candidates) { $pgDump = $candidates[0].FullName }
}

if (-Not $pgDump) {
    Write-Host "Error: pg_dump not found. Install PostgreSQL client tools or add them to PATH." -ForegroundColor Red
    exit 1
}

# ------------------------------------------------------------------ backup --
if (-Not (Test-Path $OutDir)) {
    New-Item -ItemType Directory -Path $OutDir | Out-Null
}

$File = Join-Path $OutDir ("database_backup_" + (Get-Date -Format "yyyyMMdd_HHmmss") + ".sql")

Write-Host "Starting backup of $DbHost/$DbName ..." -ForegroundColor Cyan

$env:PGPASSWORD = $Pass
try {
    # --no-owner / --no-privileges keep the dump portable: it can be restored
    # into any role without ownership errors.
    & $pgDump -h $DbHost -p $Port -U $User -d $DbName --no-owner --no-privileges -f $File
    if ($LASTEXITCODE -eq 0 -and (Test-Path $File)) {
        $size = "{0:N1} KB" -f ((Get-Item $File).Length / 1KB)
        Write-Host "Backup successful: $File ($size)" -ForegroundColor Green
    } else {
        Write-Host "Backup failed with exit code: $LASTEXITCODE" -ForegroundColor Red
        exit $LASTEXITCODE
    }
} finally {
    $env:PGPASSWORD = $null
}
