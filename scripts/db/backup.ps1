<#
.SYNOPSIS
    Back up the PUP LET Reviewer PostgreSQL database to a custom-format dump.

.DESCRIPTION
    Runs pg_dump inside the running Docker container and copies the dump out to
    the host. Custom format (-Fc) is compressed, and can be restored selectively
    or in parallel by pg_restore. The dump captures schema, data, and the
    migration bookkeeping, so a restore is a complete database, not just rows.

.PARAMETER OutDir
    Directory to write the dump into. A relative path resolves against the repo
    root. Default: backups

.EXAMPLE
    ./scripts/db/backup.ps1
    ./scripts/db/backup.ps1 -OutDir D:\pup-backups
#>
[CmdletBinding()]
param(
    [string]$Container = "let-reviewer-db",
    [string]$Database  = "let_reviewer",
    [string]$DbUser    = "postgres",
    [string]$OutDir    = "backups"
)

$ErrorActionPreference = "Stop"

# scripts/db -> scripts -> repo root
$repoRoot = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
if (-not [System.IO.Path]::IsPathRooted($OutDir)) {
    $OutDir = Join-Path $repoRoot $OutDir
}
New-Item -ItemType Directory -Force -Path $OutDir | Out-Null

$stamp = Get-Date -Format "yyyyMMdd_HHmmss"
$file  = "let_reviewer_$stamp.dump"

Write-Host "Dumping '$Database' from container '$Container' ..."

docker exec $Container pg_dump -U $DbUser -d $Database -Fc -f "/tmp/$file"
if ($LASTEXITCODE -ne 0) { throw "pg_dump exited with code $LASTEXITCODE" }

docker cp "${Container}:/tmp/$file" (Join-Path $OutDir $file)
if ($LASTEXITCODE -ne 0) { throw "docker cp exited with code $LASTEXITCODE" }

docker exec $Container rm -f "/tmp/$file" | Out-Null

$target = Join-Path $OutDir $file
$sizeKb = [math]::Round((Get-Item $target).Length / 1KB, 1)
Write-Host "Backup complete: $target ($sizeKb KB)"
