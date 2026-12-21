<#
.SYNOPSIS
    Restore a PUP LET Reviewer dump and prove it round-trips.

.DESCRIPTION
    Copies a custom-format dump into the running database container, recreates
    the target database, restores into it, then compares per-table row counts
    between the source database and the restored copy. The comparison is the
    proof: if every table matches, the backup is a faithful restore, not just a
    file that was written.

    By default it restores into a scratch database (let_reviewer_restore) so the
    live database is never touched, and drops it again once verified.

.PARAMETER Dump
    Path to the .dump file produced by backup.ps1.

.PARAMETER TargetDb
    Database to restore into. Defaults to the scratch database.

.PARAMETER Keep
    Leave the scratch database in place after a verified restore (useful for the
    live demo / oral defense).

.EXAMPLE
    ./scripts/db/restore.ps1 -Dump backups/let_reviewer_20261221_010000.dump
    ./scripts/db/restore.ps1 -Dump backups/x.dump -TargetDb let_reviewer_restore -Keep
#>
[CmdletBinding()]
param(
    [Parameter(Mandatory)][string]$Dump,
    [string]$Container = "let-reviewer-db",
    [string]$SourceDb  = "let_reviewer",
    [string]$TargetDb  = "let_reviewer_restore",
    [string]$DbUser    = "postgres",
    [switch]$Keep
)

$ErrorActionPreference = "Stop"

if (-not (Test-Path $Dump)) { throw "Dump not found: $Dump" }
$dumpPath = (Resolve-Path $Dump).Path

Write-Host "Restoring '$dumpPath' into '$TargetDb' ..."

docker cp $dumpPath "${Container}:/tmp/restore.dump"
if ($LASTEXITCODE -ne 0) { throw "docker cp exited with code $LASTEXITCODE" }

# Recreate the target from scratch so the restore is measured against an empty
# database. WITH (FORCE) drops lingering connections (PG 13+).
docker exec $Container psql -U $DbUser -d postgres -v ON_ERROR_STOP=1 -c "DROP DATABASE IF EXISTS ""$TargetDb"" WITH (FORCE);"
if ($LASTEXITCODE -ne 0) { throw "DROP DATABASE failed" }

docker exec $Container psql -U $DbUser -d postgres -v ON_ERROR_STOP=1 -c "CREATE DATABASE ""$TargetDb"";"
if ($LASTEXITCODE -ne 0) { throw "CREATE DATABASE failed" }

docker exec $Container pg_restore -U $DbUser -d $TargetDb --no-owner --no-privileges "/tmp/restore.dump"
$restoreCode = $LASTEXITCODE
# pg_restore returns 1 for non-fatal warnings (e.g. comments on roles that do
# not exist); only a code above that means it actually failed. The count
# comparison below is the real verdict either way.
if ($restoreCode -gt 1) { throw "pg_restore exited with code $restoreCode" }

docker exec $Container rm -f "/tmp/restore.dump" | Out-Null

# --- Verification: compare per-table row counts, source vs restored ---
$tables = @(
    'users', 'subjects', 'topics', 'documents', 'document_pages',
    'document_events', 'questions', 'exams', 'exam_attempts',
    'attempt_answers', 'study_goals'
)
$selects = ($tables | ForEach-Object { "SELECT '$_' AS tbl, count(*) AS n FROM $_" }) -join " UNION ALL "
$query = "$selects ORDER BY tbl;"

$src = (docker exec $Container psql -U $DbUser -d $SourceDb -t -A -F ',' -c $query) -join "`n"
$dst = (docker exec $Container psql -U $DbUser -d $TargetDb -t -A -F ',' -c $query) -join "`n"

Write-Host ""
Write-Host ("{0,-18} {1,10} {2,10}" -f "table", "source", "restored")
foreach ($t in $tables) {
    $s = ([regex]::Match($src, "(?m)^$t,(\d+)$").Groups[1].Value)
    $d = ([regex]::Match($dst, "(?m)^$t,(\d+)$").Groups[1].Value)
    Write-Host ("{0,-18} {1,10} {2,10}" -f $t, $s, $d)
}

if ($src.Trim() -ne $dst.Trim()) {
    Write-Host ""
    Write-Host "MISMATCH: restored row counts do not match the source." -ForegroundColor Red
    exit 1
}

Write-Host ""
Write-Host "VERIFIED: every table restored with the same row count as the source." -ForegroundColor Green

if (-not $Keep) {
    docker exec $Container psql -U $DbUser -d postgres -v ON_ERROR_STOP=1 -c "DROP DATABASE IF EXISTS ""$TargetDb"" WITH (FORCE);" | Out-Null
    Write-Host "Scratch database '$TargetDb' dropped (pass -Keep to retain it)."
}
