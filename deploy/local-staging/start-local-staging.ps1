# One More Rep — start LOCAL STAGING: Laravel (APP_ENV=staging, backend/.env.staging -> Neon + Mailtrap) on
# 127.0.0.1:8081 only, exposed through a temporary Cloudflare quick tunnel (https://<random>.trycloudflare.com).
# Local development (.env, port 8000) is untouched. Nothing secret is printed.
#
#   powershell -ExecutionPolicy Bypass -File D:\FitnessApp\deploy\local-staging\start-local-staging.ps1
#   (stop everything: stop-local-staging.ps1)
#
# Safety order: preflight -> Laravel on loopback -> LOCAL health must return the API's JSON -> only then the tunnel.
# While it runs, this PC must stay on and online; the URL changes on every start.
param(
    [int]$Port = 8081,
    [string]$Cloudflared = 'D:\Tools\cloudflared\cloudflared.exe',
    [switch]$NoWorkers
)
$ErrorActionPreference = 'Stop'
$backend = (Resolve-Path (Join-Path $PSScriptRoot '..\..\backend')).Path
$public = Join-Path $backend 'public'
# API-only router: /api/... reaches Laravel; dashboards, / and static files answer a bare 404 (nothing else is exposed).
$router = Join-Path $PSScriptRoot 'api-only-router.php'
if (-not (Test-Path $router)) { throw "Router not found: $router" }
$logs = Join-Path $backend 'storage\logs'
$state = Join-Path $logs 'staging-pids.json'
$php = (Get-Command php).Source
# Never show PHP errors, paths or version to clients, whatever php.ini says.
$safeIni = '-d display_errors=0 -d display_startup_errors=0 -d html_errors=0 -d log_errors=1 -d expose_php=0 -d zend.exception_ignore_args=1'
# OPcache for these long-lived CLI processes (php -S, queue, scheduler): without it every request recompiled Laravel
# (~2 s per request; the app's home screen then timed out behind the single-threaded php -S). Device QA 2026-11-22.
$safeIni += ' -d opcache.enable_cli=1'
Set-Location $backend

if (Test-Path $state) { throw "Local staging already appears to be running ($state). Run stop-local-staging.ps1 first." }
if (Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue) { throw "Port $Port is already in use." }
if (-not (Test-Path $Cloudflared)) { throw "cloudflared not found at $Cloudflared" }
$sig = Get-AuthenticodeSignature $Cloudflared
if ($sig.Status -ne 'Valid' -or $sig.SignerCertificate.Subject -notmatch 'Cloudflare') { throw 'cloudflared signature is not a valid Cloudflare signature.' }

# Detached start (no inherited handles, so this script returns); output goes to a log file via cmd redirection.
# WMI-created processes do NOT inherit this script's environment, so the staging variables are set explicitly
# inside the child's own cmd.exe (values are non-secret: APP_ENV, APP_URL, TRUSTED_HOSTS).
function Start-Detached([string]$CommandLine, [string]$Cwd, [string]$Log, [hashtable]$Env = @{}, [switch]$Append) {
    $prefix = ($Env.GetEnumerator() | ForEach-Object { "set `"$($_.Key)=$($_.Value)`"&& " }) -join ''
    $redirect = if ($Append) { '>>' } else { '>' }
    $r = Invoke-CimMethod -ClassName Win32_Process -MethodName Create -Arguments @{
        CommandLine = "cmd.exe /d /c `"$prefix$CommandLine $redirect `"$Log`" 2>&1`""; CurrentDirectory = $Cwd
    }
    if ($r.ReturnValue -ne 0) { throw "Could not start: $CommandLine" }
    return [int]$r.ProcessId
}
function Stop-Tree([int]$ProcessId) { & taskkill.exe /PID $ProcessId /T /F *> $null }
# Proves the STAGING env is live: only the staging host allow-list rejects a foreign Host header (dev has none).
function Test-StagingEnvLive {
    # curl.exe (Windows 10+): Windows PowerShell 5.1 cannot override the Host header.
    $code = & curl.exe -s -o NUL -m 10 -w '%{http_code}' -H 'Host: attacker.example' "http://127.0.0.1:$Port/api/v1/health"
    return ([int]$code -ge 400)
}
function Test-LocalHealth {
    for ($i = 0; $i -lt 15; $i++) {
        try {
            $h = Invoke-RestMethod "http://127.0.0.1:$Port/api/v1/health" -TimeoutSec 10
            if ($h.status -eq 'ok' -and $h.service -eq 'one-more-rep') { return $true }
        } catch { }
        Start-Sleep -Seconds 1
    }
    return $false
}

# 1. Preflight (APP_ENV=staging -> .env.staging): refuses debug, non-Neon DB, Paymob keys, AI, wrong proxy.
$env:APP_ENV = 'staging'
& $php ..\deploy\local-staging\preflight.php --db
if ($LASTEXITCODE -ne 0) { throw 'Preflight failed; nothing was started or exposed.' }

$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$webCmd = "`"$php`" $safeIni -S 127.0.0.1:$Port -t `"$public`" `"$router`""
$pids = [ordered]@{}
try {
    # 2. Laravel on loopback only, from public/ (Laravel's router resolves the web root from the working directory).
    $pids.web = Start-Detached $webCmd $public (Join-Path $logs "staging-web-$stamp.log") @{ APP_ENV = 'staging'; TRUSTED_HOSTS = '127.0.0.1' }
    if (-not (Test-LocalHealth)) { throw 'Local health check failed; the tunnel was NOT started.' }
    if (-not (Test-StagingEnvLive)) { throw 'Staging environment not confirmed (foreign Host accepted); the tunnel was NOT started.' }

    # 3. Quick tunnel to that one port only (no Cloudflare account; no other local service is reachable).
    $tunnelLog = Join-Path $logs "staging-tunnel-$stamp.log"
    $pids.tunnel = Start-Detached "`"$Cloudflared`" tunnel --no-autoupdate --url http://127.0.0.1:$Port" $backend $tunnelLog
    $url = $null
    for ($i = 0; $i -lt 60 -and -not $url; $i++) {
        Start-Sleep -Seconds 1
        $m = Select-String -Path $tunnelLog -Pattern 'https://[a-z0-9-]+\.trycloudflare\.com' -ErrorAction SilentlyContinue | Select-Object -First 1
        if ($m) { $url = $m.Matches[0].Value }
    }
    if (-not $url) { throw 'Tunnel URL not received within 60 s.' }

    # 4. Restart Laravel with this run's public URL (signed links, host allow-list). Real env vars win over .env.staging.
    Stop-Tree $pids.web
    Start-Sleep -Seconds 1
    $runEnv = @{ APP_ENV = 'staging'; APP_URL = $url; TRUSTED_HOSTS = "$(([Uri]$url).Host),127.0.0.1" }
    $pids.web = Start-Detached $webCmd $public (Join-Path $logs "staging-web-$stamp-run.log") $runEnv
    if (-not (Test-LocalHealth)) { throw 'Local health check failed after restart; everything stopped.' }
    if (-not (Test-StagingEnvLive)) { throw 'Staging environment not confirmed after restart; everything stopped.' }

    # 5. Queue worker + scheduler for staging (same env), unless -NoWorkers.
    if (-not $NoWorkers) {
        # queue:work exits after --max-time (bounded memory, picks up code changes). Run it in a restart loop so the worker
        # comes back instead of silently stopping after an hour (QA 2026-11-23: queued jobs stopped being processed).
        # stop-local-staging.ps1 kills the whole tree; `ping` is a console-free 3 s pause between restarts.
        $queueLoop = "for /l %i in (0,0,1) do @(`"$php`" $safeIni artisan queue:work --sleep=3 --tries=3 --max-time=3600 & ping -n 4 127.0.0.1 >nul)"
        $pids.queue = Start-Detached $queueLoop $backend (Join-Path $logs "staging-queue-$stamp.log") $runEnv -Append
        $pids.scheduler = Start-Detached "`"$php`" $safeIni artisan schedule:work" $backend (Join-Path $logs "staging-scheduler-$stamp.log") $runEnv
    }
    @{ pids = $pids; url = $url; port = $Port; started = (Get-Date).ToString('s') } | ConvertTo-Json | Set-Content -Encoding utf8 $state

    # 6. Remote check through the tunnel (DNS for a new quick tunnel can take a few seconds).
    $remote = $null
    for ($i = 0; $i -lt 15 -and -not $remote; $i++) {
        try { $remote = Invoke-RestMethod "$url/api/v1/health" -TimeoutSec 20 } catch { Start-Sleep -Seconds 3 }
    }
    Write-Host 'Local health:  ok (one-more-rep); staging env confirmed (foreign Host rejected)'
    Write-Host "Tunnel health: $(if ($remote) { "$($remote.status) ($($remote.service))" } else { 'not reachable yet (DNS can take a minute)' })"
    Write-Host ''
    Write-Host "STAGING API BASE URL: $url/api/v1"
    Write-Host 'Temporary: valid only while this PC and these processes run. Stop with stop-local-staging.ps1'
} catch {
    foreach ($p in @($pids.Values)) { Stop-Tree $p }
    Remove-Item $state -ErrorAction SilentlyContinue
    throw
}
