<#
.SYNOPSIS
  Automated pre-flight checks for the One More Rep real-phone acceptance run.

.DESCRIPTION
  Read-only towards the backend. On the phone it installs the given APK (adb install -r, keeps app data),
  launches the app and reads package metadata. It covers the machine-checkable parts of
  docs/qa/DEVICE_TEST_PLAN.md and docs/qa/REAL_PHONE_TEST_CHECKLIST.md:
    - device identity (model, Android version, API level, ABI, screen) for the report header
    - APK SHA-256, installed versionName/versionCode, debuggable flag
    - case 17: allowBackup=false (backup exclusion)
    - case 1: the launcher activity resolves and the app reaches the foreground without a crash
    - cold-start time (am start -W), for P7
    - no FATAL EXCEPTION / ANR for the package in logcat during the run
    - a launch screenshot
  Manual cases remain manual; the script never marks them passed.

  By default an emulator is REFUSED, because emulator results do not count as real-phone acceptance.
  Use -AllowEmulator only to test the script itself (the report is then labelled EMULATOR - NOT ACCEPTANCE).

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File docs\qa\real-device\device-preflight.ps1 -Apk mobile\build\app\outputs\flutter-apk\app-release.apk -Tester "Owner"
#>
param(
    [Parameter(Mandatory = $true)][string]$Apk,
    [string]$Serial = '',
    [string]$Tester = 'unspecified',
    [string]$OutDir = (Join-Path $PSScriptRoot 'results'),
    [switch]$AllowEmulator
)
$ErrorActionPreference = 'Stop'
$adb = 'D:\Android\Sdk\platform-tools\adb.exe'
if (-not (Test-Path $adb)) { $adb = (Get-Command adb -ErrorAction Stop).Source }
$pkg = 'com.onemorerep.mobile'

if (-not (Test-Path -LiteralPath $Apk)) { throw "APK not found: $Apk" }
$Apk = (Resolve-Path -LiteralPath $Apk).Path

# --- pick the device -------------------------------------------------------
$devices = & $adb devices | Select-Object -Skip 1 | Where-Object { $_ -match '\tdevice$' } | ForEach-Object { ($_ -split '\t')[0] }
if (-not $Serial) {
    $physical = @($devices | Where-Object { $_ -notmatch '^emulator-' })
    if ($physical.Count -eq 1) { $Serial = $physical[0] }
    elseif ($physical.Count -gt 1) { throw "Several physical devices are connected ($($physical -join ', ')). Pass -Serial." }
    elseif ($AllowEmulator -and @($devices).Count -ge 1) { $Serial = @($devices)[0] }
    else { throw 'No authorized physical Android device found (adb devices). Connect a phone with USB debugging enabled and accept the RSA prompt.' }
}
if ($devices -notcontains $Serial) { throw "Device $Serial is not connected/authorized." }
# adb writes progress to stderr; under Windows PowerShell 5.1 that must not become a terminating error.
function A { $ErrorActionPreference = 'Continue'; & $adb -s $Serial @args 2>&1 | ForEach-Object { "$_" } }
$isEmu = ($Serial -match '^emulator-') -or ((A shell getprop ro.kernel.qemu).Trim() -eq '1')
if ($isEmu -and -not $AllowEmulator) { throw "$Serial is an emulator. Real-phone acceptance needs a physical phone (or pass -AllowEmulator to test this script)." }

New-Item -ItemType Directory -Force -Path $OutDir | Out-Null
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$model = (A shell getprop ro.product.model).Trim()
$report = Join-Path $OutDir ("preflight-$stamp-" + ($model -replace '[^A-Za-z0-9_-]', '_') + '.md')
$results = New-Object System.Collections.Generic.List[object]
function Add-Result($id, $check, $status, $detail) { $results.Add([pscustomobject]@{ Id = $id; Check = $check; Status = $status; Detail = $detail }) }

$info = [ordered]@{
    'Model'           = "$((A shell getprop ro.product.manufacturer).Trim()) $model"
    'Android'         = "$((A shell getprop ro.build.version.release).Trim()) (API $((A shell getprop ro.build.version.sdk).Trim()))"
    'ABI'             = (A shell getprop ro.product.cpu.abi).Trim()
    'Screen'          = ((A shell wm size) -join ' ').Trim() + ' / ' + ((A shell wm density) -join ' ').Trim()
    'System language' = (A shell getprop persist.sys.locale).Trim()
    'Device type'     = $(if ($isEmu) { 'EMULATOR - NOT ACCEPTANCE' } else { 'physical' })
    'APK'             = $Apk
    'APK SHA-256'     = (Get-FileHash -Algorithm SHA256 -LiteralPath $Apk).Hash.ToLower()
    'Tester'          = $Tester
    'Date'            = (Get-Date -Format 'yyyy-MM-dd HH:mm')
}

# --- install (keeps data: -r) ----------------------------------------------
$inst = (A install -r $Apk 2>&1) -join ' '
if ($inst -match 'Success') { Add-Result 'setup' 'adb install -r (data kept)' 'PASS' 'Success' }
else { Add-Result 'setup' 'adb install -r (data kept)' 'FAIL' $inst; }

$dump = (A shell dumpsys package $pkg) -join "`n"
$vn = if ($dump -match 'versionName=(\S+)') { $Matches[1] } else { '?' }
$vc = if ($dump -match 'versionCode=(\d+)') { $Matches[1] } else { '?' }
$info['Installed build'] = "$vn ($vc)"
$flags = if ($dump -match 'pkgFlags=\[([^\]]*)\]') { $Matches[1] } else { '' }
$debuggable = $flags -match 'DEBUGGABLE'
$info['Debuggable'] = $debuggable
Add-Result '17' 'allowBackup=false (tokens never backed up)' $(if ($flags -match 'ALLOW_BACKUP') { 'FAIL' } elseif ($flags) { 'PASS' } else { 'UNKNOWN' }) "pkgFlags=[$flags]"
Add-Result 'P7/B' 'Release build is not debuggable' $(if ($debuggable) { 'INFO (debug build)' } else { 'PASS' }) ''

# --- launch: cold start ----------------------------------------------------
A logcat -c | Out-Null
A shell am force-stop $pkg | Out-Null
$resolve = (A shell cmd package resolve-activity --brief -c android.intent.category.LAUNCHER $pkg) | Select-Object -Last 1
$launchOk = $resolve -match '/'
Add-Result '1' 'Launcher activity resolves' $(if ($launchOk) { 'PASS' } else { 'FAIL' }) "$resolve"
if ($launchOk) {
    $start = (A shell am start -W -n $resolve.Trim()) -join "`n"
    $total = if ($start -match 'TotalTime:\s*(\d+)') { [int]$Matches[1] } else { $null }
    $wait = if ($start -match 'WaitTime:\s*(\d+)') { [int]$Matches[1] } else { $null }
    if ($total) { Add-Result 'P7' 'Cold start (am start -W TotalTime)' 'MEASURED' "$total ms" }
    elseif ($start -match 'Status: timeout' -and $wait) { Add-Result 'P7' 'Cold start (am start -W TotalTime)' 'SLOW' "launch-wait timeout; WaitTime $wait ms (first frame later than the activity manager limit)" }
    else { Add-Result 'P7' 'Cold start (am start -W TotalTime)' 'FAIL' ($start -replace "`n", ' ') }
    Start-Sleep -Seconds 8
    $top = (A shell dumpsys activity activities | Select-String -Pattern 'topResumedActivity|mResumedActivity' | Select-Object -First 1)
    Add-Result '1' 'App in the foreground after launch' $(if ("$top" -match $pkg) { 'PASS' } else { 'FAIL' }) "$("$top".Trim())"
    $shot = Join-Path $OutDir "preflight-$stamp-launch.png"
    A shell screencap -p /sdcard/omr_preflight.png | Out-Null
    A pull /sdcard/omr_preflight.png $shot 2>&1 | Out-Null
    A shell rm /sdcard/omr_preflight.png | Out-Null
    $info['Launch screenshot'] = $shot
}

# --- crash / ANR scan --------------------------------------------------------
$log = (A logcat -d -b crash,main -v brief) -join "`n"
$fatal = ([regex]::Matches($log, "FATAL EXCEPTION[\s\S]{0,400}?$([regex]::Escape($pkg))")).Count
$anr = ([regex]::Matches($log, "ANR in $([regex]::Escape($pkg))")).Count
Add-Result 'crash' 'No FATAL EXCEPTION / ANR for the app during the run' $(if ($fatal + $anr -eq 0) { 'PASS' } else { 'FAIL' }) "fatal=$fatal anr=$anr"

# --- report --------------------------------------------------------------------
$lines = @('# Real-device pre-flight report', '')
foreach ($k in $info.Keys) { $lines += "- **${k}:** $($info[$k])" }
$lines += '', '| Case | Check | Status | Detail |', '|---|---|---|---|'
foreach ($r in $results) { $lines += "| $($r.Id) | $($r.Check) | $($r.Status) | $(($r.Detail -replace '\|', '/') -replace "`n", ' ') |" }
$lines += '', 'Automated checks only. Every other case in DEVICE_TEST_PLAN.md and REAL_PHONE_TEST_CHECKLIST.md stays UNTESTED until a person runs it on this phone.'
[System.IO.File]::WriteAllLines($report, $lines, (New-Object System.Text.UTF8Encoding($true)))
$results | Format-Table -AutoSize | Out-String | Write-Host
Write-Host "Report: $report"
if ($results.Status -contains 'FAIL') { exit 1 }
