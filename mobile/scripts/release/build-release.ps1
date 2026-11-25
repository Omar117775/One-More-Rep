<#
.SYNOPSIS
  Builds the signed One More Rep release APK and AAB, then runs verify-release.ps1.
  Requires android\key.properties (created by new-upload-keystore.ps1). Uploads nothing.

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File scripts\release\build-release.ps1 `
    -ApiBaseUrl https://api.example.com/api/v1 -TermsUrl https://example.com/terms -PrivacyUrl https://example.com/privacy
#>
param(
    [Parameter(Mandatory = $true)][string]$ApiBaseUrl,
    [Parameter(Mandatory = $true)][string]$TermsUrl,
    [Parameter(Mandatory = $true)][string]$PrivacyUrl,
    [string]$ExpectedCertSha256 = '',
    [switch]$AllowUnpinned,
    # Where Dart debug symbols are written (default build\symbols\android\<version>).
    [string]$SymbolsDir = '',
    # Per-request timeout compiled into the app (API_TIMEOUT_SECONDS; app default 20). The local staging server
    # (single-threaded php -S + remote Neon) needs more, e.g. 90. 0 = keep the app default.
    [ValidateRange(0, 300)][int]$ApiTimeoutSeconds = 0,
    # Skip the pre-build check that ApiBaseUrl answers as the One More Rep API (only for a host that is not up yet).
    [switch]$SkipApiHealthCheck
)
$ErrorActionPreference = 'Stop'
$mobileDir = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
Set-Location $mobileDir

foreach ($u in @($ApiBaseUrl, $TermsUrl, $PrivacyUrl)) {
    if ($u -notmatch '^https://[^\s/]+') { throw "Release URLs must be https:// ($u)." }
}
if (-not (Test-Path 'android\key.properties')) { throw 'android\key.properties is missing. Run scripts\release\new-upload-keystore.ps1 first.' }

# The API URL is compiled in. Never bake in a dead or foreign host: a quick-tunnel URL dies when its tunnel stops and is
# never reused (incident 2026-11-23: the staging APK pointed at an expired *.trycloudflare.com host, NXDOMAIN).
if (-not $SkipApiHealthCheck) {
    $healthUrl = "$($ApiBaseUrl.TrimEnd('/'))/health"
    try {
        $health = Invoke-RestMethod -Uri $healthUrl -TimeoutSec 30 -Headers @{ Accept = 'application/json' }
    } catch {
        throw "API health check failed for $healthUrl ($($_.Exception.Message)). Start the backend or fix -ApiBaseUrl (or pass -SkipApiHealthCheck)."
    }
    if ($health.status -ne 'ok' -or $health.service -ne 'one-more-rep') {
        throw "$healthUrl did not answer as the One More Rep API. Fix -ApiBaseUrl (or pass -SkipApiHealthCheck)."
    }
    Write-Host "API health: ok (one-more-rep) at $healthUrl"
}

$ErrorActionPreference = 'Continue'  # flutter/gradle write to stderr; each step is judged by its exit code
$defines = @("--dart-define=API_BASE_URL=$ApiBaseUrl", "--dart-define=TERMS_URL=$TermsUrl", "--dart-define=PRIVACY_URL=$PrivacyUrl")
if ($ApiTimeoutSeconds -gt 0) { $defines += "--dart-define=API_TIMEOUT_SECONDS=$ApiTimeoutSeconds" }

# Dart symbols are moved out of libapp.so (smaller APK/AAB) into a per-version folder. ARCHIVE that folder with the
# release: `flutter symbolize` needs it to read crash stack traces. Not --obfuscate (not validated for this app).
$ver = (Select-String -Path pubspec.yaml -Pattern '^version:\s*([0-9.]+\+[0-9]+)').Matches[0].Groups[1].Value
if (-not $SymbolsDir) { $SymbolsDir = "build\symbols\android\$ver" }
$defines += "--split-debug-info=$SymbolsDir"

flutter build apk --release @defines
if ($LASTEXITCODE -ne 0) { throw 'APK build failed.' }
# Per-ABI APKs (smaller, for sideloading to a known phone). Same key; versionCode gets the ABI offset (e.g. arm64 +2000).
flutter build apk --release --split-per-abi @defines
if ($LASTEXITCODE -ne 0) { throw 'Split APK build failed.' }
flutter build appbundle --release @defines
if ($LASTEXITCODE -ne 0) { throw 'AAB build failed.' }
Write-Host "Dart symbols for crash diagnosis: $SymbolsDir  (archive this folder with the release; do not ship it)"

& (Join-Path $PSScriptRoot 'verify-release.ps1') -ExpectedCertSha256 $ExpectedCertSha256 -AllowUnpinned:$AllowUnpinned
exit $LASTEXITCODE
