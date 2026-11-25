# One More Rep — stop LOCAL STAGING immediately: kills the tunnel first (public access ends at once),
# then the Laravel web server, queue worker and scheduler started by start-local-staging.ps1 (whole process trees).
$ErrorActionPreference = 'Continue'
$backend = (Resolve-Path (Join-Path $PSScriptRoot '..\..\backend')).Path
$state = Join-Path $backend 'storage\logs\staging-pids.json'
if (-not (Test-Path $state)) {
    Write-Host 'No staging state file. Fallback: stopping every cloudflared process.'
    Get-Process cloudflared -ErrorAction SilentlyContinue | Stop-Process -Force
    exit 0
}
$s = Get-Content $state -Raw | ConvertFrom-Json
foreach ($name in 'tunnel', 'web', 'queue', 'scheduler') {
    $id = $s.pids.$name
    if ($id) {
        & taskkill.exe /PID $id /T /F *> $null
        Write-Host "stopped $name (pid $id)"
    }
}
Remove-Item $state
Write-Host "Local staging stopped. $($s.url) no longer serves the API."
