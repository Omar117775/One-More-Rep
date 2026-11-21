<#
.SYNOPSIS
  Synthetic coach + paid-service + discount + payment fixtures for device QA (coach screens, payments, receipts with a
  discount line). Local development backend ONLY. DRY RUN by default: prints every planned API call and changes nothing.

.DESCRIPTION
  Uses only the real API and its business rules (no direct database writes):
    1. POST /admin/users                 synthetic coach (reset-password link goes to the dev mail log)
    2. POST /admin/relationships         coach <-> QA trainee, service 'workout'
    3. POST /admin/subscription-plans    paid coach-service plan (service=workout, so it never appears in the general
                                         activation catalog)
    4. POST /admin/discounts             fixed discount for the QA trainee on that plan
    5. POST /payments (as the trainee)   payment with a synthetic PNG evidence file
    6. POST /admin/payments/{id}/approve -> receipt with original charge, negative discount line, final amount
  Requires OWNER APPROVAL. Tokens are read from files and never printed:
    - Super Admin token: create it with docs\qa\fixtures\admin-token.ps1 (hidden password prompt), revoke afterwards.
    - QA trainee token: an existing session token for user 8.

.EXAMPLE
  # Review the plan (no changes):
  powershell -ExecutionPolicy Bypass -File docs\qa\fixtures\create-qa-fixtures.ps1
  # Execute after approval:
  powershell -ExecutionPolicy Bypass -File docs\qa\fixtures\create-qa-fixtures.ps1 -Apply -AdminTokenFile <path> -TraineeTokenFile <path>
#>
param(
    [switch]$Apply,
    [string]$ApiBase = 'http://127.0.0.1:8000/api/v1',
    [string]$AdminTokenFile = '',
    [string]$TraineeTokenFile = '',
    [int]$TraineeId = 8,
    [int]$PriceMinor = 50000,      # 500.00 EGP
    [string]$DiscountAmount = '100.00'
)
$ErrorActionPreference = 'Stop'
if ($ApiBase -notmatch '^http://(127\.0\.0\.1|localhost)(:\d+)?/') { throw 'Refusing: fixtures are for the LOCAL dev backend only.' }
$stamp = Get-Date -Format 'yyyyMMddHHmm'
$coachEmail = "qa.coach.$stamp@example.com"
$final = '{0:0.00}' -f (($PriceMinor / 100) - [double]$DiscountAmount)

$plan = @(
    "1. POST /admin/users            name='QA Coach (synthetic)' email=$coachEmail role=coach locale=en timezone=Africa/Cairo",
    "2. POST /admin/relationships    coach_id=<step 1> trainee_id=$TraineeId services=[workout] reason='QA fixture: synthetic coach for device tests'",
    "3. POST /admin/subscription-plans name='QA Fixture - Coach Workout (synthetic)' account_type=trainee service=workout duration=1 month price_minor=$PriceMinor EGP",
    "4. POST /admin/discounts        trainee_id=$TraineeId type=fixed amount=$DiscountAmount EGP plan_id=<step 3>",
    "5. POST /payments (trainee)     plan_id=<3> relationship_id=<2> discount_id=<4> method=vodafone_cash payer_identifier=QA-SYNTHETIC transaction_reference=QA-FIXTURE-$stamp amount=$final evidence=<generated PNG>",
    "6. POST /admin/payments/<5>/approve amount=$final  -> expect receipt lines: $('{0:0.00}' -f ($PriceMinor/100)), -$DiscountAmount, final $final"
)
'Planned fixture calls:'; $plan | ForEach-Object { "  $_" }
if (-not $Apply) { ''; 'DRY RUN: nothing was changed. Re-run with -Apply after owner approval.'; return }

foreach ($f in @($AdminTokenFile, $TraineeTokenFile)) { if (-not $f -or -not (Test-Path $f)) { throw "Token file missing: '$f'" } }
$admin = @{ Accept = 'application/json'; Authorization = 'Bearer ' + (Get-Content $AdminTokenFile -Raw).Trim() }
$trainee = @{ Accept = 'application/json'; Authorization = 'Bearer ' + (Get-Content $TraineeTokenFile -Raw).Trim() }
function Post($path, $headers, $body) { Invoke-RestMethod -Method Post -Uri "$ApiBase$path" -Headers $headers -ContentType 'application/json' -Body ($body | ConvertTo-Json -Depth 5) }

$coach = (Post '/admin/users' $admin @{ name = 'QA Coach (synthetic)'; email = $coachEmail; email_confirmation = $coachEmail; role = 'coach'; locale = 'en'; timezone = 'Africa/Cairo' }).data
"coach id $($coach.id)"
$rel = (Post '/admin/relationships' $admin @{ coach_id = $coach.id; trainee_id = $TraineeId; services = @('workout'); reason = 'QA fixture: synthetic coach for device tests' }).data
"relationship id $($rel.id) status $($rel.status)"
$svcPlan = (Post '/admin/subscription-plans' $admin @{ name = 'QA Fixture - Coach Workout (synthetic)'; description = 'Synthetic QA fixture. Not a real offering.'; account_type = 'trainee'; service = 'workout'; duration_unit = 'months'; duration_value = 1; price_minor = $PriceMinor; currency = 'EGP'; is_active = $true }).data
"plan id $($svcPlan.id)"
$disc = (Post '/admin/discounts' $admin @{ trainee_id = $TraineeId; type = 'fixed'; amount = $DiscountAmount; currency = 'EGP'; plan_id = $svcPlan.id }).data
"discount id $($disc.id)"

# Synthetic evidence image (solid colour PNG with a label), generated locally.
$png = Join-Path $env:TEMP "qa-fixture-evidence-$stamp.png"
& (Join-Path $env:LOCALAPPDATA 'Microsoft\WinGet\Links\ffmpeg.exe') -hide_banner -loglevel error -y -f lavfi -i 'color=c=0x15171B:s=600x400' -frames:v 1 $png
$form = @{ plan_id = "$($svcPlan.id)"; relationship_id = "$($rel.id)"; discount_id = "$($disc.id)"; method = 'vodafone_cash'; payer_identifier = 'QA-SYNTHETIC'; transaction_reference = "QA-FIXTURE-$stamp"; amount = $final; transaction_date = (Get-Date -Format 'yyyy-MM-dd'); evidence = Get-Item $png }
# Windows PowerShell 5.1 has no -Form: multipart via curl.exe; the token goes through a header FILE (not the command line).
$hdr = Join-Path $env:TEMP "qa-fixture-hdr-$stamp.txt"
[System.IO.File]::WriteAllText($hdr, "Accept: application/json`nAuthorization: Bearer $((Get-Content $TraineeTokenFile -Raw).Trim())`n")
try {
    $curlArgs = @('-s', '-X', 'POST', "$ApiBase/payments", '-H', "@$hdr")
    foreach ($k in $form.Keys) { if ($k -eq 'evidence') { $curlArgs += @('-F', "evidence=@$png;type=image/png") } else { $curlArgs += @('-F', "$k=$($form[$k])") } }
    $pay = ((& curl.exe @curlArgs) -join '' | ConvertFrom-Json).data
} finally { Remove-Item $hdr -Force -ErrorAction SilentlyContinue }
"payment id $($pay.id) status $($pay.status)"
$approved = Post "/admin/payments/$($pay.id)/approve" $admin @{ amount = $final }
"approved; receipt: $($approved.data.receipt.number)"
'Done. Revoke the admin token now (POST /auth/logout with it).'
