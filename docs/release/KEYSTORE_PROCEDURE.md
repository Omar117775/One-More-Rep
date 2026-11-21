# Permanent upload keystore: creation procedure (owner-only)

**Status (2026-11-12):** approved location **`D:\SecureKeys\OneMoreRep`**. Claude started the creation script in a separate PowerShell window; the folder now exists but is **empty**, because the script is waiting for the owner to type the password at its hidden prompt. Claude cannot type or see that password. If the window was closed, run step 1 below.

**Earlier status:** not created. `mobile/android/key.properties` and `mobile/android/upload-cert.sha256` do not exist. The release build stops by design at "android/key.properties is missing". Claude never generates the permanent key, because the storage location and the passwords are owner decisions.

**Scripts** (already in the repo; tested end to end with a throwaway key that was then deleted, and security-reviewed). All are in `mobile/scripts/release/`:

| Script | What it does |
|---|---|
| `new-upload-keystore.ps1` | Creates a PKCS12 RSA-4096 upload key, valid 10,000 days. **Location rules:** the folder must be absolute, outside the repo, with no 8.3 short names and no junctions or symlinks. **Passwords:** entered at a hidden prompt (12+ printable ASCII characters, no spaces or backslashes) and passed to keytool via an environment variable, never on a command line or in history. **Outputs:** writes `android\key.properties` (locked to your Windows user) and the public pin `android\upload-cert.sha256`. Refuses to overwrite anything |
| `build-release.ps1` | Builds the signed APK and AAB (https URLs only), then verifies them |
| `verify-release.ps1` | Checks signatures (apksigner, jarsigner), that there is exactly one signer, that the signer equals the pinned certificate, the package id, the version, minSdk 24 / targetSdk 36, that the build is not debuggable, and the SHA-256 of each artifact |

## Before you start (decisions)
1. **Storage location** for the keystore, outside `D:\FitnessApp`. Recommended: an encrypted drive or BitLocker-protected folder, for example `E:\Secure\onemorerep-signing`.
2. **Backup plan.** A password manager entry with the password, plus an encrypted offline copy of the `.jks` file. Losing the upload key means a Google Play upload-key reset.
3. **Production URLs** (https): the API base URL, the Terms URL and the Privacy URL.

## Exact commands (PowerShell)
```powershell
cd D:\FitnessApp\mobile
# 1. Create the upload key (hidden password prompts; nothing is printed except the PUBLIC certificate fingerprint)
powershell -ExecutionPolicy Bypass -File scripts\release\new-upload-keystore.ps1 -KeystoreDir "D:\SecureKeys\OneMoreRep"
# 2. Back up D:\SecureKeys\OneMoreRep\onemorerep-upload.jks and the password NOW (see Backup below)
# 3. Build and verify (must end with "ALL CHECKS PASSED")
powershell -ExecutionPolicy Bypass -File scripts\release\build-release.ps1 -ApiBaseUrl "https://<api-host>/api/v1" -TermsUrl "https://<site>/terms" -PrivacyUrl "https://<site>/privacy"
# 4. Re-run verification at any time
powershell -ExecutionPolicy Bypass -File scripts\release\verify-release.ps1
```

**Outputs:**
- `mobile\build\app\outputs\flutter-apk\app-release.apk`: for real-phone testing (`adb install -r`).
- `mobile\build\app\outputs\bundle\release\app-release.aab`: for Play, **only after explicit publication approval**.
- `mobile\build\release-verification.txt`: the verification report with each artifact's SHA-256.

## Rules
- **Commit** only `mobile/android/upload-cert.sha256` (public). It lets anyone verify future builds against the same key.
- **Never commit or share** `key.properties`, the `.jks` file or the password. `.gitignore` already ignores `key.properties`, `*.jks`, `*.keystore`, `*.p12` and `*.pfx` anywhere in the repo.
- **Play App Signing.** Enable it when creating the Play listing; Google holds the app-signing key and your key is the upload key.
- **Versioning.** Bump `version: 1.0.0+N` in `mobile/pubspec.yaml` before every Play upload.

## Backup (owner; never into the repository)
`D:\SecureKeys\OneMoreRep` is on the same physical disk as the repository, so a disk failure would lose both. Right after creation:
1. Store the password in a password manager entry ("One More Rep upload key").
2. Copy `onemorerep-upload.jks` to **two** offline locations, for example an encrypted USB drive (BitLocker To Go) and an encrypted cloud vault. Copy the `.jks` only, never `key.properties`, which contains the password in plain text.
3. Verify each copy with `keytool -list -v -keystore <copy>.jks`. It prompts for the password and must show one `PrivateKeyEntry` whose SHA-256 matches `mobile\android\upload-cert.sha256`.
4. Restrict the folder to your Windows user: `icacls D:\SecureKeys\OneMoreRep /inheritance:r /grant:r "%USERNAME%:(OI)(CI)F"`. Optionally enable BitLocker on D:.
