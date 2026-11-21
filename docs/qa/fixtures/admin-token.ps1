<#
  One-time Super Admin authorization for the emulator QA run (local dev backend only).
  Prompts for the Super Admin password at a hidden prompt, signs in to http://127.0.0.1:8000,
  and saves ONLY the resulting API token (never the password) to admin-token.txt next to this
  script, readable by the current user only. Claude revokes the token (POST /auth/logout) after use.
#>
param([string]$Email = 'admin@onemorerep.fit')
$ErrorActionPreference = 'Stop'
$out = Join-Path (Split-Path $MyInvocation.MyCommand.Path) 'admin-token.txt'
$sec = Read-Host -AsSecureString "Super Admin password for $Email (input hidden)"
$b = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($sec)
try { $pw = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($b) } finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($b) }
try {
    $body = @{ email = $Email; password = $pw; device_name = 'emulator-qa-2026-11-11' } | ConvertTo-Json
    $r = Invoke-RestMethod -Method Post -Uri 'http://127.0.0.1:8000/api/v1/auth/login' -ContentType 'application/json' -Headers @{ Accept = 'application/json' } -Body $body
} catch {
    Write-Host "Sign-in failed: $($_.Exception.Message)"; exit 1
} finally { $pw = $null; $body = $null }
$tok = if ($r.data.token) { $r.data.token } elseif ($r.token) { $r.token } else { $r.data.access_token }
if (-not $tok) { Write-Host 'Signed in, but no token was found in the response.'; exit 1 }
New-Item -ItemType File -Path $out -Force | Out-Null
$me = [System.Security.Principal.WindowsIdentity]::GetCurrent().User.Value
& icacls $out /inheritance:r /grant:r "*${me}:(R,W)" | Out-Null
[System.IO.File]::WriteAllText($out, $tok)
Write-Host 'Done. A Super Admin API token was saved for Claude (password not stored). Tell Claude to continue.'
