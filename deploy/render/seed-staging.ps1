# One More Rep — one-off STAGING bootstrap, run by the OWNER in their own PowerShell window (not by an agent).
# Render's free plan has no shell, so the staging super admin and the public reference catalogs are created
# from this machine against the staging Neon database. The Neon URL is read as masked input, kept only in this
# process, and never printed or written to disk. Run AFTER the first successful Render deploy (migrations done).
#
#   cd D:\FitnessApp\backend
#   powershell -ExecutionPolicy Bypass -File ..\deploy\render\seed-staging.ps1 [-UsdaPath <FDC export>] [-SkipAdmin]
param(
    [string]$UsdaPath = '',
    [switch]$SkipAdmin
)
$ErrorActionPreference = 'Stop'
Set-Location (Join-Path $PSScriptRoot '..\..\backend')

$secure = Read-Host 'Staging Neon DIRECT connection string (input hidden)' -AsSecureString
$bstr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure)
try { $url = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($bstr) } finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr) }

# Refuse anything that is not a remote Neon staging database.
$u = [Uri]($url -replace '^postgres(ql)?://', 'https://')
if ($u.Host -notmatch '\.neon\.tech$') { throw 'Refusing: host is not a Neon (*.neon.tech) host.' }
if ($u.AbsolutePath.Trim('/') -in @('one_more_rep', 'one_more_rep_test')) { throw 'Refusing: that is a local/dev database name.' }
if ($url -notmatch 'sslmode=require') { $url += ($(if ($url.Contains('?')) { '&' } else { '?' }) + 'sslmode=require') }

# Child processes only. Real environment variables win over backend/.env (Laravel never overwrites them).
$env:DB_CONNECTION = 'pgsql'; $env:DB_URL = $url; $env:APP_ENV = 'production'; $env:APP_DEBUG = 'false'
$env:AI_PROVIDER = ''; $env:QUEUE_CONNECTION = 'sync'; $env:MAIL_MAILER = 'log'
try {
    Write-Host "Target: Neon host $($u.Host), database $($u.AbsolutePath.Trim('/'))"
    php artisan migrate:status --no-ansi | Select-Object -Last 3
    if ($LASTEXITCODE -ne 0) { throw 'Cannot reach the staging database (or migrations have not run yet).' }

    if (-not $SkipAdmin) {
        Write-Host "`nCreating the staging SUPER ADMIN (password typed by you, never shown):"
        php artisan user:create-super-admin
    }

    Write-Host "`nExercise catalog and content (public reference data):"
    php artisan exercises:import-catalog --apply
    php artisan exercises:import-content --apply --operator=staging-bootstrap

    if ($UsdaPath -ne '') {
        Write-Host "`nUSDA foods from $UsdaPath:"
        php -d memory_limit=1024M artisan foods:import-usda $UsdaPath --apply
        php artisan foods:import-aliases database/data/food_aliases_ar.csv --apply
    } else {
        Write-Host "`nFoods skipped (pass -UsdaPath <FoodData Central export> to import them)."
    }
    Write-Host "`nDone. Nothing was printed or stored that contains the connection string."
} finally {
    Remove-Item Env:DB_URL, Env:DB_CONNECTION, Env:APP_ENV, Env:APP_DEBUG, Env:AI_PROVIDER, Env:QUEUE_CONNECTION, Env:MAIL_MAILER -ErrorAction SilentlyContinue
    $url = $null
}
