<#
.SYNOPSIS
  Creates the One More Rep Android UPLOAD keystore OUTSIDE the repository, writes android/key.properties (owner-only ACL)
  and records the PUBLIC certificate fingerprint in android/upload-cert.sha256 (used to pin release verification).

.DESCRIPTION
  Run this ONCE, by the owner, on a trusted machine. Passwords are typed at a secure prompt. They are handed to keytool
  through a process-scoped environment variable (-storepass:env / -keypass:env), so they never appear on a command line,
  in shell history or in logs, and the variable is cleared afterwards.
  Back up the keystore and the password immediately (a password manager and an encrypted offline copy).
  Losing the upload key means asking Google Play support for an upload-key reset.

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File scripts\release\new-upload-keystore.ps1 -KeystoreDir "E:\Secure\onemorerep-signing"
#>
param(
    [Parameter(Mandatory = $true)][string]$KeystoreDir,
    [string]$Alias = 'upload',
    [string]$DName = 'CN=One More Rep, O=One More Rep, C=EG',
    [int]$ValidityDays = 10000
)
$ErrorActionPreference = 'Stop'

$mobileDir = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$repoRoot = (Get-Item (Join-Path $mobileDir '..')).FullName.TrimEnd('\')
$keyProps = Join-Path $mobileDir 'android\key.properties'
$certPin = Join-Path $mobileDir 'android\upload-cert.sha256'

# --- Keystore folder: absolute, no 8.3 short names, no junction/symlink anywhere on the path, outside the repo. ---
if (-not [System.IO.Path]::IsPathRooted($KeystoreDir) -or $KeystoreDir -notmatch '^[A-Za-z]:\\|^\\\\') { throw 'KeystoreDir must be an absolute path (e.g. E:\Secure\onemorerep-signing).' }
if ($KeystoreDir.Contains('~')) { throw 'KeystoreDir must not use 8.3 short names (~).' }
function Test-OutsideRepo([string]$path) {
    -not ($path.TrimEnd('\') + '\').StartsWith($repoRoot + '\', [System.StringComparison]::OrdinalIgnoreCase)
}
$KeystoreDir = [System.IO.Path]::GetFullPath($KeystoreDir)  # absolute input, so this only collapses "..", "." and separators
if (-not (Test-OutsideRepo $KeystoreDir)) { throw "KeystoreDir must be OUTSIDE the repository ($repoRoot)." }
New-Item -ItemType Directory -Force -Path $KeystoreDir | Out-Null
$item = Get-Item -LiteralPath $KeystoreDir -Force
for ($p = $item; $null -ne $p; $p = $p.Parent) {
    if ($p.Attributes -band [System.IO.FileAttributes]::ReparsePoint) { throw "KeystoreDir must not be (or be inside) a junction or symbolic link: $($p.FullName)" }
}
$dir = $item.FullName.TrimEnd('\')
if (-not (Test-OutsideRepo $dir)) { throw "KeystoreDir resolves inside the repository ($repoRoot)." }

$keystore = Join-Path $dir 'onemorerep-upload.jks'
if (Test-Path $keystore) { throw "A keystore already exists at $keystore. Refusing to overwrite it." }
if (Test-Path $keyProps) { throw 'android\key.properties already exists. Refusing to overwrite it.' }

$keytool = if ($env:JAVA_HOME -and (Test-Path (Join-Path $env:JAVA_HOME 'bin\keytool.exe'))) { Join-Path $env:JAVA_HOME 'bin\keytool.exe' } else { (Get-Command keytool -ErrorAction Stop).Source }

function Read-Secret([string]$prompt) {
    $s = Read-Host -AsSecureString $prompt
    $b = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($s)
    try { return [Runtime.InteropServices.Marshal]::PtrToStringBSTR($b) } finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($b) }
}

$p1 = Read-Secret 'Keystore password (12+ printable ASCII characters, no spaces or backslashes)'
$p2 = Read-Secret 'Repeat keystore password'
if ($p1 -cne $p2) { throw 'Passwords do not match.' }
if ($p1.Length -lt 12) { throw 'Use at least 12 characters.' }
# key.properties is read by Java Properties.load (ISO-8859-1, trims leading blanks, backslash escapes).
if ($p1 -cmatch '[^\x21-\x7E]' -or $p1.Contains('\')) { throw 'Use printable ASCII only, without spaces or backslashes.' }

$me = [System.Security.Principal.WindowsIdentity]::GetCurrent().User.Value  # current user SID
try {
    # PKCS12 keystores use one password for the store and the key.
    $env:OMR_KS_PASS = $p1
    $ErrorActionPreference = 'Continue'  # keytool writes progress to stderr; judged by exit code below
    & $keytool -genkeypair -v -keystore $keystore -storetype PKCS12 -alias $Alias -keyalg RSA -keysize 4096 -validity $ValidityDays `
        -dname $DName -storepass:env OMR_KS_PASS -keypass:env OMR_KS_PASS 2>&1 | Out-Null
    $code = $LASTEXITCODE
    if ($code -ne 0) { throw "keytool failed with exit code $code." }

    # Create key.properties EMPTY, restrict it to the current user, and only then write the secret into it.
    New-Item -ItemType File -Path $keyProps | Out-Null
    & icacls $keyProps /inheritance:r /grant:r "*${me}:(R,W)" 2>&1 | Out-Null
    if ($LASTEXITCODE -ne 0) { Remove-Item $keyProps -Force; throw "icacls failed ($LASTEXITCODE); key.properties was not written." }
    $storePath = $keystore -replace '\\', '/'
    [System.IO.File]::WriteAllText($keyProps, "storeFile=$storePath`nstorePassword=$p1`nkeyAlias=$Alias`nkeyPassword=$p1`n", (New-Object System.Text.UTF8Encoding($false)))

    # Public certificate fingerprint -> android/upload-cert.sha256 (safe to commit; pins verify-release.ps1).
    $list = (& $keytool -list -v -keystore $keystore -alias $Alias -storepass:env OMR_KS_PASS 2>&1) -join "`n"
    $sha = (([regex]::Match($list, 'SHA256:\s*([0-9A-F:]{95})')).Groups[1].Value -replace ':', '').ToLower()
    if ($sha.Length -ne 64) { throw 'Could not read the certificate SHA-256 fingerprint.' }
    [System.IO.File]::WriteAllText($certPin, "$sha`n")
    $ErrorActionPreference = 'Stop'
} finally {
    Remove-Item Env:OMR_KS_PASS -ErrorAction SilentlyContinue
    $p1 = $null; $p2 = $null
}

Write-Host "Keystore created: $keystore"
Write-Host 'android\key.properties written (gitignored; access limited to the current user).'
Write-Host "Upload certificate SHA-256 (public; saved to android\upload-cert.sha256 and used by verify-release.ps1): $sha"
Write-Host 'NEXT: back up the .jks and the password now (password manager + encrypted offline copy).'
