# Maps each API route to (a) backend test files that call it, (b) live device requests seen in the dev-server logs.
$inv = Get-Content 'D:\FitnessApp\docs\qa\evidence\api-route-inventory.json' -Raw | ConvertFrom-Json
$testFiles = Get-ChildItem 'D:\FitnessApp\backend\tests' -Recurse -Filter *.php
$testText = @{}
foreach ($f in $testFiles) { $testText[$f.Name] = [System.IO.File]::ReadAllText($f.FullName) }
$live = @()
foreach ($log in Get-ChildItem "$env:TEMP" -Filter 'omr-serve*.log') {
    $live += Get-Content $log.FullName | Select-String -Pattern '/api/v1/[^\s]+' -AllMatches | ForEach-Object { $_.Matches.Value }
}
$live = $live | ForEach-Object { ($_ -split '\?')[0] } | Sort-Object -Unique
$rows = foreach ($r in $inv) {
    $path = '/' + $r.uri
    # Route params -> regex wildcard; also accept PHP interpolation like {$id} in tests.
    $rx = '^' + ([regex]::Escape($path) -replace '\\\{[^}]+\}', '[^/]+') + '$'
    $rxTest = [regex]::Escape($path) -replace '\\\{[^}]+\}', '[^/''"]+'
    $tests = @($testText.Keys | Where-Object { $testText[$_] -match $rxTest })
    $hit = @($live | Where-Object { $_ -match $rx }).Count -gt 0
    [pscustomobject]@{ Method = $r.method; Uri = $path; Area = $r.area; Guards = $r.mw; Tests = $tests.Count; TestFiles = ($tests | Select-Object -First 3) -join ', '; LiveDevice = $hit }
}
$rows | ConvertTo-Json -Depth 3 | Set-Content -Encoding utf8 'D:\FitnessApp\docs\qa\evidence\api-coverage.json'
"routes: $($rows.Count)"
"with >=1 backend test: $(@($rows | Where-Object Tests -gt 0).Count)"
"with no backend test: $(@($rows | Where-Object Tests -eq 0).Count)"
"exercised live from the device: $(@($rows | Where-Object LiveDevice).Count)"
'--- routes with NO test reference:'
$rows | Where-Object Tests -eq 0 | ForEach-Object { "  $($_.Method) $($_.Uri)" }
