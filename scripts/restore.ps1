# restore.ps1
# Restores a SQL backup (made by backup.ps1) to the Supabase PostgreSQL database.
#
# Credentials are read from the project .env (SUPABASE_DB_* keys, falling back
# to DB_* keys) - nothing is hardcoded here, so this file is safe to commit.
#
# Usage:
#   .\scripts\restore.ps1 .\backups\database_backup_20261222_120000.sql
#
# WARNING: this runs every statement in the dump against the live database.
# It asks for typed confirmation before doing anything.
#
# Requirement: psql. Auto-detected in PATH and in standard PostgreSQL folders.

param(
    [Parameter(Mandatory = $true)]
    [string]$File
)

$ErrorActionPreference = "Stop"

if (-Not (Test-Path $File)) {
    Write-Host "Error: file not found: $File" -ForegroundColor Red
    exit 1
}

# ---------------------------------------------------------------- read .env --
$envFile = Join-Path $PSScriptRoot "..\.env"

$values = @{}
Get-Content $envFile | ForEach-Object {
    if ($_ -match '^\s*([A-Za-z0-9_]+)\s*=\s*(.*)\s*$') {
        $v = $Matches[2].Trim()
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

# --------------------------------------------------------------- locate psql --
$psql = (Get-Command psql -ErrorAction SilentlyContinue).Source

if (-Not $psql) {
    $candidates = Get-ChildItem "C:\Program Files\PostgreSQL\*\bin\psql.exe" -ErrorAction SilentlyContinue |
        Sort-Object FullName -Descending
    if ($candidates) { $psql = $candidates[0].FullName }
}

if (-Not $psql) {
    Write-Host "Error: psql not found. Install PostgreSQL client tools or add them to PATH." -ForegroundColor Red
    exit 1
}

# ----------------------------------------------------------------- confirm --
Write-Host "You are about to restore:" -ForegroundColor Yellow
Write-Host "  from: $File"
Write-Host "  to:   $DbHost/$DbName (user: $User)" -ForegroundColor Yellow
Write-Host "This will apply every statement in the dump to the live database."
$answer = Read-Host "Type RESTORE to continue"
if ($answer -cne "RESTORE") {
    Write-Host "Restore cancelled." -ForegroundColor Green
    exit 0
}

# ----------------------------------------------------------------- restore --
Write-Host "Starting restore ..." -ForegroundColor Cyan

$env:PGPASSWORD = $Pass
try {
    # ON_ERROR_STOP makes psql exit non-zero on the first failed statement,
    # so a broken restore is loud instead of silently half-done.
    & $psql -h $DbHost -p $Port -U $User -d $DbName -v ON_ERROR_STOP=1 -f $File
    if ($LASTEXITCODE -eq 0) {
        Write-Host "Restore successful." -ForegroundColor Green
    } else {
        Write-Host "Restore failed with exit code: $LASTEXITCODE" -ForegroundColor Red
        exit $LASTEXITCODE
    }
} finally {
    $env:PGPASSWORD = $null
}
