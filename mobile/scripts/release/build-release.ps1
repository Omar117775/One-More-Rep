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
    [string]$SymbolsDir = ''
)
$ErrorActionPreference = 'Stop'
$mobileDir = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
Set-Location $mobileDir

foreach ($u in @($ApiBaseUrl, $TermsUrl, $PrivacyUrl)) {
    if ($u -notmatch '^https://[^\s/]+') { throw "Release URLs must be https:// ($u)." }
}
if (-not (Test-Path 'android\key.properties')) { throw 'android\key.properties is missing. Run scripts\release\new-upload-keystore.ps1 first.' }

$ErrorActionPreference = 'Continue'  # flutter/gradle write to stderr; each step is judged by its exit code
$defines = @("--dart-define=API_BASE_URL=$ApiBaseUrl", "--dart-define=TERMS_URL=$TermsUrl", "--dart-define=PRIVACY_URL=$PrivacyUrl")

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
