<#
.SYNOPSIS
  Screenshot every .html in a snapshot directory with headless Chrome at four widths.
.EXAMPLE
  powershell -File docs/ui/tools/screenshots.ps1 -Dir D:\FitnessApp\docs\ui\snapshots\before
  Output: <Dir>-png\<width>\<name>.png
#>
param(
    [Parameter(Mandatory = $true)][string]$Dir,
    [string]$Filter = '*',
    [int[]]$Widths = @(1920, 1366, 768, 390),
    [string]$Chrome = 'C:\Program Files\Google\Chrome\Application\chrome.exe'
)

$ErrorActionPreference = 'Continue'
$sizes = @(@(1920, 1600), @(1366, 1200), @(768, 1400), @(390, 1800))
$Dir = (Resolve-Path $Dir).Path.TrimEnd('\')
$out = "$Dir-png"
# Isolated profile so a running Chrome does not swallow the headless invocation.
$profile = Join-Path $env:TEMP 'omr-shot-profile'

foreach ($size in $sizes) {
    $w = $size[0]; $h = $size[1]
    if ($Widths -notcontains $w) { continue }
    $target = Join-Path $out $w
    New-Item -ItemType Directory -Force -Path $target | Out-Null
    foreach ($file in Get-ChildItem -Path $Dir -Filter "$Filter.html") {
        $png = Join-Path $target ($file.BaseName + '.png')
        $url = 'file:///' + ($file.FullName -replace '\\', '/')
        $winW = $w
        if ($w -lt 500) {
            # Headless Chrome enforces a minimum window width of about 500px, so narrow widths are rendered
            # inside an iframe of the exact width: media queries then see the true viewport.
            $wrap = Join-Path $env:TEMP ('omr-wrap-' + $file.BaseName + '.html')
            $html = '<!DOCTYPE html><html><body style="margin:0;background:#fff"><iframe src="' + $url + '" style="width:' + $w + 'px;height:' + $h + 'px;border:0;display:block"></iframe></body></html>'
            Set-Content -Path $wrap -Value $html -Encoding UTF8
            $url = 'file:///' + ($wrap -replace '\\', '/')
            $winW = 500
        }
        & $Chrome --headless=new --disable-gpu --hide-scrollbars --virtual-time-budget=2500 "--user-data-dir=$profile" "--screenshot=$png" "--window-size=$winW,$h" $url 2>$null | Out-Null
    }
}
Write-Output "Screenshots written to $out"
