<#
.SYNOPSIS
  Verifies the signed One More Rep release APK and AAB: signatures, signer (not the debug key, same key in both),
  package id, version (vs pubspec), minSdk/targetSdk, not debuggable, and SHA-256 of each artifact.
  Writes build\release-verification.txt. Prints only PUBLIC data (certificate subject and fingerprints). No secrets.

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File scripts\release\verify-release.ps1
#>
param(
    [string]$Apk = 'build\app\outputs\flutter-apk\app-release.apk',
    [string]$Aab = 'build\app\outputs\bundle\release\app-release.aab',
    [string]$ExpectedPackage = 'com.onemorerep.mobile',
    [int]$ExpectedMinSdk = 24,
    [int]$ExpectedTargetSdk = 36,
    # The upload certificate SHA-256 (hex, colons allowed). Default: android\upload-cert.sha256 written by new-upload-keystore.ps1.
    [string]$ExpectedCertSha256 = '',
    # Only for pipeline tests with a throwaway key: skip the signer pin (the report says so). Never for a real release.
    [switch]$AllowUnpinned,
    [string]$AndroidSdk = $(if ($env:ANDROID_HOME) { $env:ANDROID_HOME } elseif ($env:ANDROID_SDK_ROOT) { $env:ANDROID_SDK_ROOT } else { 'D:\Android\Sdk' })
)
# 'Continue': native tools (apksigner, keytool, jarsigner) write progress to stderr, which PowerShell 5.1 would
# otherwise turn into terminating errors. Every check below is explicit and the script exits 1 on any failure.
$ErrorActionPreference = 'Continue'
$mobileDir = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
Set-Location $mobileDir

$fail = New-Object System.Collections.Generic.List[string]
$report = New-Object System.Collections.Generic.List[string]
function Check([bool]$ok, [string]$label) { $line = $(if ($ok) { 'PASS ' } else { 'FAIL ' }) + $label; $report.Add($line); Write-Host $line; if (-not $ok) { $fail.Add($label) } }

$bt = Get-ChildItem (Join-Path $AndroidSdk 'build-tools') -Directory | Sort-Object { [version]($_.Name -replace '[^0-9.]', '') } | Select-Object -Last 1
$apksigner = Join-Path $bt.FullName 'apksigner.bat'
$aapt2 = Join-Path $bt.FullName 'aapt2.exe'
$javaBin = if ($env:JAVA_HOME) { Join-Path $env:JAVA_HOME 'bin' } else { Split-Path (Get-Command java).Source }
$keytool = Join-Path $javaBin 'keytool.exe'
$jarsigner = Join-Path $javaBin 'jarsigner.exe'

# Expected version from pubspec.yaml ("version: 1.0.0+1").
$ver = (Select-String -Path pubspec.yaml -Pattern '^version:\s*([0-9.]+)\+([0-9]+)').Matches[0]
$expectedName = $ver.Groups[1].Value; $expectedCode = $ver.Groups[2].Value
$report.Add("One More Rep release verification  $(Get-Date -Format s)  build-tools $($bt.Name)")
$report.Add("Expected: $ExpectedPackage  versionName $expectedName  versionCode $expectedCode  minSdk $ExpectedMinSdk  targetSdk $ExpectedTargetSdk")

Check (Test-Path $Apk) "APK exists: $Apk"
Check (Test-Path $Aab) "AAB exists: $Aab"
if ($fail.Count -gt 0) { throw "Missing artifacts: $($fail -join '; ')" }

# --- APK ---
$sig = (& $apksigner verify --verbose --print-certs $Apk 2>&1) -join "`n"
Check ($LASTEXITCODE -eq 0 -and $sig -match '(?m)^Verifies\s*$') 'APK signature verifies (apksigner, exit code 0)'
Check ($sig -match 'Number of signers: 1\b') 'APK has exactly one signer'
# JDK 22+ prints JVM "restricted method / native access" WARNING lines about apksigner itself; those are not APK findings.
$apkWarnings = @($sig -split "`n" | Where-Object { $_ -match 'WARNING' -and $_ -notmatch 'restricted method|loadLibrary|native access|enable-native-access|Restricted methods' })
Check ($apkWarnings.Count -eq 0) "apksigner reported no signature warnings ($($apkWarnings.Count))"
foreach ($w in $apkWarnings | Select-Object -First 5) { $report.Add("  $w") }
Check ($sig -match 'Verified using v2 scheme \(APK Signature Scheme v2\): true') 'APK signed with v2 scheme'
$apkDn = ([regex]::Match($sig, 'Signer #1 certificate DN: (.+)')).Groups[1].Value.Trim()
$apkSha = ([regex]::Match($sig, 'Signer #1 certificate SHA-256 digest: ([0-9a-f]+)')).Groups[1].Value.ToLower()
Check ($apkDn -notmatch 'Android Debug') "APK not signed with the debug key (signer: $apkDn)"

$badging = (& $aapt2 dump badging $Apk 2>&1) -join "`n"
$pkg = [regex]::Match($badging, "package: name='([^']+)' versionCode='([^']+)' versionName='([^']+)'")
Check ($pkg.Groups[1].Value -eq $ExpectedPackage) "APK package id = $($pkg.Groups[1].Value)"
Check ($pkg.Groups[2].Value -eq $expectedCode) "APK versionCode = $($pkg.Groups[2].Value)"
Check ($pkg.Groups[3].Value -eq $expectedName) "APK versionName = $($pkg.Groups[3].Value)"
$min = [regex]::Match($badging, "minSdkVersion:'(\d+)'").Groups[1].Value
$tgt = [regex]::Match($badging, "targetSdkVersion:'(\d+)'").Groups[1].Value
Check ($min -eq "$ExpectedMinSdk") "APK minSdk = $min"
Check ($tgt -eq "$ExpectedTargetSdk") "APK targetSdk = $tgt"
Check ($badging -notmatch 'application-debuggable') 'APK is not debuggable'
$label = [regex]::Match($badging, "application-label:'([^']+)'").Groups[1].Value
Check ($label -eq 'One More Rep') "APK label = $label"

# --- AAB ---
# Not -strict: Android upload keys are self-signed by design (no CA chain, no timestamp), which -strict always reports as
# exit code 4. Integrity is still enforced: exit code 0, "jar verified", and no unsigned or unprotected entries.
$js = (& $jarsigner -verify $Aab 2>&1) -join "`n"
$jsCode = $LASTEXITCODE
Check ($jsCode -eq 0 -and $js -match 'jar verified' -and $js -notmatch 'unsigned entries|not been integrity-checked|not signed by alias|signed with an unrecognized') "AAB signature verifies (jarsigner exit code $jsCode, every entry signed)"
$pc = (& $keytool -printcert -jarfile $Aab 2>&1) -join "`n"
$aabDn = ([regex]::Match($pc, 'Owner: (.+)')).Groups[1].Value.Trim()
$aabShas = [regex]::Matches($pc, 'SHA256: ([0-9A-F:]+)')
Check ($aabShas.Count -eq 1) "AAB has exactly one signer certificate ($($aabShas.Count) found)"
$aabSha = if ($aabShas.Count -ge 1) { ($aabShas[0].Groups[1].Value -replace ':', '').ToLower() } else { '' }
Check ($aabDn -notmatch 'Android Debug') "AAB not signed with the debug key (signer: $aabDn)"
Check ($apkSha.Length -eq 64 -and $aabSha -eq $apkSha) 'APK and AAB are signed with the same certificate'
$pinFile = Join-Path $mobileDir 'android\upload-cert.sha256'
if ($ExpectedCertSha256 -eq '' -and (Test-Path $pinFile)) { $ExpectedCertSha256 = (Get-Content $pinFile -Raw).Trim() }
$pin = ($ExpectedCertSha256 -replace '[:\s]', '').ToLower()
if ($pin -ne '') {
    Check ($pin -match '^[0-9a-f]{64}$' -and $apkSha -eq $pin) 'Signer is the pinned upload certificate (SHA-256)'
} elseif ($AllowUnpinned) {
    $report.Add('WARNING signer NOT pinned (-AllowUnpinned): pipeline test only, NOT a releasable verification'); Write-Warning 'Signer not pinned (-AllowUnpinned).'
} else {
    Check $false 'Signer pin missing: pass -ExpectedCertSha256 or create android\upload-cert.sha256 (new-upload-keystore.ps1 does this)'
}

# --- Integrity ---
foreach ($f in @($Apk, $Aab)) {
    $h = (Get-FileHash -Algorithm SHA256 $f).Hash.ToLower()
    $size = (Get-Item $f).Length
    $report.Add("SHA-256 $h  $size bytes  $f")
    Write-Host "SHA-256 $h  $f"
}
$report.Add("Signer certificate SHA-256: $apkSha")

$out = Join-Path $mobileDir 'build\release-verification.txt'
[System.IO.File]::WriteAllLines($out, $report)
Write-Host "Report: $out"
if ($fail.Count -gt 0) { Write-Error "Verification FAILED: $($fail -join '; ')"; exit 1 }
Write-Host 'ALL CHECKS PASSED. Artifacts are for owner device testing only; do not distribute.'
