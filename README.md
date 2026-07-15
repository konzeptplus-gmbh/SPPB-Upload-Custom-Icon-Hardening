# SP Page Builder uploadCustomIcon Hardening

Temporary security hardening package for the SP Page Builder 6.x `uploadCustomIcon` workflow.

**Creator:** Agon Partners Innovation AG / Konzeptplus GmbH  
**Target:** SP Page Builder 6.x  
**Joomla support:** Joomla 3.9+, Joomla 4.x, Joomla 5.x, Joomla 6.x  
**Package type:** Joomla installer package with restore/deinstaller support  
**License:** GPL-2.0-or-later  
**Status:** Emergency hardening overlay / defensive patch

---

## Important notice

This package is **not an official JoomShaper release** and does **not replace vendor updates**.

It was created because we observed that the latest SP Page Builder version available to us did not fully harden the underlying custom icon upload and archive-handling logic. The package adds additional defensive checks around upload validation, ZIP validation, extraction, file copying, and stale custom-icon asset handling.

Use this package only if you understand that it modifies SP Page Builder files. Test on staging before production.

This package does **not** clean a compromised Joomla installation completely. If a site was already hacked, perform a full incident-response review: users, files, templates, modules, database content, access logs, credentials, hosting account, and backups.

---

## Repository packages

The current release contains two Joomla-installable ZIP packages.

| Package                                                             | Repository URL                                                                                                             | Purpose                                                                       |
|---------------------------------------------------------------------|----------------------------------------------------------------------------------------------------------------------------|-------------------------------------------------------------------------------|
| `sppb-uploadcustomicon-hardening-<version>_j3_j4_j5_j6_cleanup.zip` | [SPPB-Upload-Custom-Icon-Hardening](https://github.com/konzeptplus-gmbh/SPPB-Upload-Custom-Icon-Hardening)                 | Main hardening installer with database cleanup and diagnostic search routine. |
| `sppb-uploadcustomicon-hardening-restore-<versio>_j3_j4_j5_j6.zip`  | [SPPB-Upload-Custom-Icon-Hardening-Restore](https://github.com/konzeptplus-gmbh/SPPB-Upload-Custom-Icon-Hardening-Restore) | Standalone restore/deinstaller package for rollback.                          |

Verify the downloads from the releases before installation:

[SPPB-Upload-Custom-Icon-Hardening Release](https://github.com/konzeptplus-gmbh/SPPB-Upload-Custom-Icon-Hardening/releases)

[SPPB-Upload-Custom-Icon-Hardening-Restore Release](https://github.com/konzeptplus-gmbh/SPPB-Upload-Custom-Icon-Hardening-Restore/releases)

```bash
# Show case example.
#
# use the -c flag if you have downloaded the ZIP file from the release page with the checksum file.
sha256sum sppb-uploadcustomicon-hardening-1.3.0_j3_j4_j5_j6_cleanup.zip
sha256sum sppb-uploadcustomicon-hardening-restore-1.1.0_j3_j4_j5_j6.zip
```

> The exact hashes are available in the release notes.

---

## What the hardening package does

The package hardens the SP Page Builder custom icon ZIP upload workflow.

It adds protection for:

- ZIP-only upload validation.
- ZIP magic-header validation.
- ZIP central-directory validation before extraction.
- Path traversal protection, for example rejecting `../file` entries.
- Rejection of absolute paths and Windows drive paths inside archives.
- Rejection of NUL/control characters in ZIP entry names.
- Rejection of executable/server-side file types such as `.php`, `.phtml`, `.phar`, `.cgi`, `.pl`, `.asp`, `.aspx`, `.jsp`, `.cfm`, `.sh`, `.cmd`, `.bat`, and `.exe`.
- Rejection of sensitive server config files such as `.htaccess`, `.user.ini`, `php.ini`, and `web.config`.
- Rejection of symlink entries inside ZIP files.
- Rejection of encrypted ZIP entries.
- File-count, per-file-size, and total-uncompressed-size limits.
- Unique temporary ZIP filenames instead of predictable temporary names.
- Safer upload handling without enabling unsafe file uploads.
- Sanitized custom icon font-family names.
- Sanitized CSS icon prefixes.
- Allow-listed file copying only.
- Copying only expected font and CSS files into the public iconfont media folder.
- Best-effort `.htaccess` protection inside the iconfont media folder to deny PHP execution on Apache/LiteSpeed.

---

## Version 1.3.0 additions

Version `1.3.0` also adds cleanup and diagnostic logic for stale custom icon references.

### 1. Prevent loading missing icon CSS files

The package patches:

```text
/components/com_sppagebuilder/helpers/helper.php
```

SP Page Builder should no longer output a custom icon CSS asset if the configured CSS file does not exist on disk or if the path is unsafe.

This prevents frontend 404 requests like:

```text
/media/com_sppagebuilder/assets/iconfont/example/style.css?hash
```

when the file was already deleted from FTP but the database still references it.

### 2. Database cleanup

During install/update, the package checks:

```text
#__sppagebuilder_assets
```

It looks for custom icon/iconfont entries pointing into:

```text
media/com_sppagebuilder/assets/iconfont/
```

If the referenced CSS file is missing or the path is unsafe, the package does **not delete** the row. It conservatively disables it:

```sql
published = 0
```

This keeps the cleanup reversible and avoids destructive database changes.

### 3. Database and file search report

The installer searches common Joomla/SP Page Builder locations for stale iconfont references.

Typical database tables checked include:

```text
#__sppagebuilder_assets
#__sppagebuilder
#__sppagebuilder_sections
#__sppagebuilder_addons
#__spmedia
#__modules
#__template_styles
#__extensions
#__content
#__menu
```

Typical filesystem locations checked include:

```text
/cache
/administrator/cache
/media
/templates
/modules
/plugins
/components
/administrator/components
/images
```

The search routine is diagnostic only. It does not delete files or modify content outside the explicit `#__sppagebuilder_assets` cleanup described above.

Reports are written to:

```text
/administrator/components/com_sppagebuilder/backups/agon_sppb_uploadcustomicon_hardening/reports/
```

Generated report files:

```text
sppb-iconfont-cleanup-report.json
sppb-iconfont-cleanup-report.txt
```

---

## Files modified by the main package

The package installs or updates these files:

```text
/components/com_sppagebuilder/controllers/asset.php
/components/com_sppagebuilder/helpers/icon-upload-security.php
/components/com_sppagebuilder/helpers/helper.php
/administrator/components/com_sppagebuilder/editor/traits/IconsTrait.php
```

New helper file:

```text
/components/com_sppagebuilder/helpers/icon-upload-security.php
```

Existing SP Page Builder files are backed up before replacement.

---

## Backup locations

The main installer stores original-file backups here:

```text
/administrator/components/com_sppagebuilder/backups/agon_sppb_uploadcustomicon_hardening/
```

The restore/deinstaller process creates a safety backup of the current state here:

```text
/administrator/components/com_sppagebuilder/backups/agon_sppb_uploadcustomicon_hardening_deinstaller/
```

Backups are intentionally left on disk after restore/uninstall.

---

## Installation

Install from the Joomla administrator area:

```text
System → Install → Extensions → Upload Package File
```

Upload:

```text
files_sppb_uploadcustomicon_hardening_1.3.0_j3_j4_j5_j6_cleanup.zip
```

After installation:

1. Clear Joomla cache.
2. Clear SP Page Builder cache, if available.
3. Clear template/Helix cache.
4. Clear server cache, LiteSpeed/Nginx cache, proxy cache, WAF cache, or CDN cache.
5. Clear PHP OPcache if enabled.
6. Test on staging before production rollout.

---

## Post-install checks

### Normal custom icon upload

1. Log in as a Joomla Super User.
2. Open SP Page Builder.
3. Upload a normal IcoMoon, Fontello, or compatible custom icon ZIP.
4. Confirm that the icon set appears and can be selected.

### Unsafe ZIP rejection

Confirm upload is rejected for ZIP files containing entries such as:

```text
shell.php
shell.phtml
payload.phar
.htaccess
.user.ini
php.ini
web.config
../traversal.css
../../shell.php
```

Expected result:

```text
File not supported.
```

or an equivalent SP Page Builder upload error.

### Missing icon CSS references

Check whether the frontend still outputs missing iconfont CSS files:

```text
/media/com_sppagebuilder/assets/iconfont/*/style.css
```

If old references were found, check the cleanup report:

```text
/administrator/components/com_sppagebuilder/backups/agon_sppb_uploadcustomicon_hardening/reports/sppb-iconfont-cleanup-report.txt
```

### Public media folder check

Check that no executable PHP-like files exist in the iconfont media folder:

```bash
find media/com_sppagebuilder/assets/iconfont -type f \
  \( -iname '*.php' -o -iname '*.phtml' -o -iname '*.phar' -o -iname '*.cgi' -o -iname '*.pl' -o -iname '*.shtml' \)
```

Expected result:

```text
No output
```

---

## Restore / deinstall

There are two restore options.

### Option 1: Built-in deinstaller

If the main package is installed, uninstall it via Joomla:

```text
System → Manage → Extensions
```

Search for:

```text
files_sppb_uploadcustomicon_hardening
```

Then uninstall the package.

The deinstaller restores only files that still match the known hardening payload hashes. If a file was changed later by a vendor update or manual edit, it is skipped instead of being overwritten.

### Option 2: Standalone restore package

Use the standalone restore package if:

- The main package is already removed but patched files remain.
- An older package version was installed.
- You prefer a separate rollback step.

Install via Joomla extension installer:

```text
files_sppb_uploadcustomicon_hardening_restore_1.1.0_j3_j4_j5_j6.zip
```

The restore package uses the backup folder created by the main package and restores known files conservatively.

---

## Compatibility

Supported environments:

```text
Joomla 3.9+
Joomla 4.x
Joomla 5.x
Joomla 6.x
SP Page Builder 6.x
```

Not supported:

```text
Joomla 2.5
Joomla 3.0–3.8
Joomla 7.x or later until explicitly tested
SP Page Builder versions outside the 6.x line unless separately reviewed
```

---

## Operational security notes

This package is only one defensive layer. Continue using normal security controls:

- Joomla core updates.
- SP Page Builder updates.
- Template/framework updates, especially Helix/Spectrum-related stacks.
- Extension updates.
- WAF/proxy rules.
- Server-side upload and execution restrictions.
- Admin Tools or equivalent server protection.
- File integrity monitoring.
- Backups.
- Log review.

For already-compromised sites, additionally check:

- Rogue Super User accounts.
- Suspicious email domains such as `@secure.local`.
- Unknown PHP files in `images/`, `media/`, `tmp/`, `cache/`, `templates/`, `plugins/`, and `components/`.
- Modified template files.
- Suspicious modules with custom HTML/JavaScript.
- Unknown scheduled tasks or cron jobs.
- Stolen FTP/SFTP/SSH, hosting panel, database, and Joomla credentials.

Rotate all relevant credentials after cleanup.

---

## Git ignore recommendation

Do not commit generated ZIPs unless you intentionally want release artifacts in the repository. Prefer attaching ZIPs to GitHub/GitLab Releases.

Suggested `.gitignore` entry for release artifacts:

```gitignore
/dist/*
/release/
!/dist/.gitkeep
*.zip
*.tar
*.tar.gz
*.tgz
*.7z
*.rar
```

---

## Legal / license note

This repository/package is licensed as:

```text
GPL-2.0-or-later
```

Do not publish this package under Apache-2.0.

The package includes modified Joomla/SP Page Builder PHP code, which is GPL-based. Keep original upstream headers where applicable and mark Agon Partners Innovation AG / Konzeptplus GmbH modifications clearly.

For a public repository, consider publishing patches, build scripts, metadata, and documentation. If full modified SP Page Builder Pro files are included, ensure that publication is acceptable for your legal/commercial context.

---

## Changelog

### 1.3.0

- Added patch for `/components/com_sppagebuilder/helpers/helper.php`.
- Prevented loading custom icon CSS assets when the CSS file is missing or the path is unsafe.
- Added conservative cleanup for orphaned `#__sppagebuilder_assets` iconfont entries.
- Added database search routine for stale iconfont references.
- Added filesystem search routine for stale iconfont references.
- Added JSON and TXT cleanup reports.
- Added Joomla 3.9+ compatibility while keeping Joomla 4.x, 5.x, and 6.x support.

### 1.2.0

- Added safe restore-on-uninstall support to the main installer.
- Added conservative hash-based restore behaviour.
- Added deinstaller safety backup location.
- Kept Joomla 4.x, 5.x, and 6.x compatibility.

### 1.1.0

- Rebuilt as a Joomla file-extension installer wrapper.
- Added Joomla 4.x, 5.x, and 6.x compatibility.
- Added manifest, installer script, metadata, and copy information.

### 1.0.0

- Initial hardening payload for the SP Page Builder 6.x `uploadCustomIcon` workflow.

---

## References

- Main hardening repository: <https://github.com/konzeptplus-gmbh/SPPB-Upload-Custom-Icon-Hardening>
- Restore/deinstaller repository: <https://github.com/konzeptplus-gmbh/SPPB-Upload-Custom-Icon-Hardening-Restore>
