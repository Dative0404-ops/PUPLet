$ErrorActionPreference = "Stop"
$base = "http://127.0.0.1:8000"
$session = New-Object Microsoft.PowerShell.Commands.WebRequestSession

# 1. Load the register page, confirm the new fields render, and grab the CSRF token.
$page = Invoke-WebRequest -Uri "$base/register" -WebSession $session -UseBasicParsing
$token = ([regex]'name="_token"\s+value="([^"]+)"').Match($page.Content).Groups[1].Value
Write-Host "CSRF captured."

foreach ($needle in @('name="exam_type"', 'name="specialization"', 'value="secondary"', 'value="English"', 'Select Role')) {
    $found = if ($page.Content -match [regex]::Escape($needle)) { "FOUND" } else { "absent" }
    Write-Host ("  form: {0,-28} {1}" -f $needle, $found)
}

# 2. Submit a valid registration using the same names the form now uses.
$email = "newstudent" + (Get-Random) + "@letreviewer.test"
$body = @{
    _token                = $token
    name                  = "Juan Dela Cruz"
    email                 = $email
    password              = "password123"
    password_confirmation = "password123"
    exam_type             = "secondary"
    specialization        = "English"
}

$resp = Invoke-WebRequest -Uri "$base/register" -Method POST -Body $body -WebSession $session -UseBasicParsing -MaximumRedirection 5
Write-Host "`nSTATUS: $($resp.StatusCode)  FINAL URL: $($resp.BaseResponse.ResponseUri)"
$errs = [regex]::Matches($resp.Content, '<li>([^<]+)</li>')
if ($errs.Count -gt 0) {
    Write-Host "ERRORS:" -ForegroundColor Red
    foreach ($e in $errs) { Write-Host " - $($e.Groups[1].Value)" }
} else {
    Write-Host "No validation errors returned." -ForegroundColor Green
}
Write-Host "Registered email: $email"
