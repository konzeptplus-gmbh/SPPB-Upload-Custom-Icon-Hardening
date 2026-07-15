<?php
/**
 * Joomla 3.x / 4.x / 5.x / 6.x installer script for SP Page Builder uploadCustomIcon hardening.
 *
 * Creator: Agon Partners Innovation AG
 * Package: files_sppb_uploadcustomicon_hardening
 * Version: 1.3.1
 */
defined('_JEXEC') or die;

if (!function_exists('hash_equals'))
{
    function hash_equals($known_string, $user_string)
    {
        if (!is_string($known_string) || !is_string($user_string))
        {
            return false;
        }

        $knownLen = strlen($known_string);
        $userLen  = strlen($user_string);

        if ($knownLen !== $userLen)
        {
            return false;
        }

        $result = 0;

        for ($i = 0; $i < $knownLen; $i++)
        {
            $result |= ord($known_string[$i]) ^ ord($user_string[$i]);
        }

        return $result === 0;
    }
}

if (!class_exists('AgonSppbUploadcustomiconHardeningInstallerCore', false))
{
    class AgonSppbUploadcustomiconHardeningInstallerCore
    {
        /** @var array<int,array<string,string>> */
        protected $files = array(
            array(
                'label'  => 'Frontend Asset controller',
                'source' => 'payload/components/com_sppagebuilder/controllers/asset.php',
                'target' => 'components/com_sppagebuilder/controllers/asset.php',
                'sha256' => '2412dfdc81efb26f15d10f3b78f4c0bcb3a201eb5737088028f342bbe95a0e47',
            ),
            array(
                'label'  => 'Icon upload security helper',
                'source' => 'payload/components/com_sppagebuilder/helpers/icon-upload-security.php',
                'target' => 'components/com_sppagebuilder/helpers/icon-upload-security.php',
                'sha256' => 'bb26d7eb0dd3d98eacbc203375ef3bf3fba34d3f611b3642c3dbf1df4c36f404',
            ),
            array(
                'label'  => 'Frontend helper asset loader',
                'source' => 'payload/components/com_sppagebuilder/helpers/helper.php',
                'target' => 'components/com_sppagebuilder/helpers/helper.php',
                'sha256' => '6562a392eb49dd09f3667dfde2720f978af9a6b62084965c22d653f54be2cab1',
            ),
            array(
                'label'  => 'Administrator IconsTrait',
                'source' => 'payload/administrator/components/com_sppagebuilder/editor/traits/IconsTrait.php',
                'target' => 'administrator/components/com_sppagebuilder/editor/traits/IconsTrait.php',
                'sha256' => '82f58381b2df1193eb83e44a156397e00f72994b4023446d6fe1aee370fdc9f3',
            ),
        );

        /** @var array<string,bool> */
        protected $allowedTargets = array(
            'components/com_sppagebuilder/controllers/asset.php' => true,
            'components/com_sppagebuilder/helpers/icon-upload-security.php' => true,
            'components/com_sppagebuilder/helpers/helper.php' => true,
            'administrator/components/com_sppagebuilder/editor/traits/IconsTrait.php' => true,
        );

        /** @var string|null */
        protected $backupDir = null;

        /** @var string|null */
        protected $restoreManifestPath = null;

        /** @var string|null */
        protected $restoreOperationBackupDir = null;

        /** @var string|null */
        protected $diagnosticReportDir = null;

        public function preflight($type, $adapter)
        {
            if ($type === 'uninstall')
            {
                return true;
            }

            if (!defined('JVERSION') || version_compare(JVERSION, '3.9.0', '<') || version_compare(JVERSION, '7.0.0', '>='))
            {
                $this->message('This hardening installer supports Joomla 3.x, 4.x, 5.x, and 6.x only.', 'error');
                return false;
            }

            if (!defined('JPATH_ROOT') || !defined('JPATH_ADMINISTRATOR'))
            {
                $this->message('Joomla path constants are not available. Installation cannot continue.', 'error');
                return false;
            }

            if (!is_dir(JPATH_ROOT . '/components/com_sppagebuilder') || !is_dir(JPATH_ADMINISTRATOR . '/components/com_sppagebuilder'))
            {
                $this->message('SP Page Builder was not found. Install SP Page Builder first, then apply this hardening package.', 'error');
                return false;
            }

            $sourceRoot = $this->getSourcePath($adapter);

            foreach ($this->files as $file)
            {
                $source = $sourceRoot . '/' . $file['source'];
                $target = JPATH_ROOT . '/' . $file['target'];
                $targetDir = dirname($target);

                if (!is_file($source))
                {
                    $this->message('Package payload file is missing: ' . $file['source'], 'error');
                    return false;
                }

                if (!is_dir($targetDir))
                {
                    $this->message('Target directory is missing: /' . dirname($file['target']), 'error');
                    return false;
                }

                if (basename($file['target']) !== 'icon-upload-security.php' && !is_file($target))
                {
                    $this->message('Expected SP Page Builder file is missing: /' . $file['target'], 'error');
                    return false;
                }

                if (is_file($target) && !is_writable($target))
                {
                    $this->message('Target file is not writable: /' . $file['target'], 'error');
                    return false;
                }

                if (!is_file($target) && !is_writable($targetDir))
                {
                    $this->message('Target directory is not writable: /' . dirname($file['target']), 'error');
                    return false;
                }
            }

            if ($this->allTargetsAlreadyMatchPayload($sourceRoot))
            {
                $this->message('The SP Page Builder hardening files already match this package. No new backup was created.', 'notice');
                return true;
            }

            return $this->createBackups($sourceRoot);
        }

        public function install($adapter)
        {
            return $this->applyPayload($adapter, 'installed');
        }

        public function update($adapter)
        {
            return $this->applyPayload($adapter, 'updated');
        }

        public function uninstall($adapter)
        {
            if (!defined('JPATH_ROOT') || !defined('JPATH_ADMINISTRATOR'))
            {
                $this->message('Joomla path constants are not available. Restore cannot continue.', 'error');
                return false;
            }

            return $this->restoreLatestBackup('Joomla extension uninstall');
        }

        public function postflight($type, $adapter)
        {
            if ($type === 'uninstall')
            {
                return true;
            }

            $sourceRoot = $this->getSourcePath($adapter);

            foreach ($this->files as $file)
            {
                $source = $sourceRoot . '/' . $file['source'];
                $target = JPATH_ROOT . '/' . $file['target'];

                if (!is_file($target))
                {
                    $this->message('Verification failed; target file missing: /' . $file['target'], 'error');
                    return false;
                }

                $expected = is_file($source) ? hash_file('sha256', $source) : $file['sha256'];
                $actual = hash_file('sha256', $target);

                if (!is_string($expected) || !hash_equals($expected, $actual))
                {
                    $this->message('Verification failed; checksum mismatch for /' . $file['target'], 'error');
                    return false;
                }
            }

            $this->runCleanupAndDiagnostics();

            $this->message('SP Page Builder uploadCustomIcon hardening package installed and checksum-verified on Joomla ' . JVERSION . '.', 'message');

            if ($this->backupDir !== null)
            {
                $this->message('Backups were written to: /' . $this->toRelativePath($this->backupDir), 'notice');
            }

            return true;
        }

        protected function applyPayload($adapter, $operation)
        {
            $sourceRoot = $this->getSourcePath($adapter);

            foreach ($this->files as $file)
            {
                $source = $sourceRoot . '/' . $file['source'];
                $target = JPATH_ROOT . '/' . $file['target'];

                if (!is_file($source))
                {
                    $this->message('Package payload file is missing: ' . $file['source'], 'error');
                    return false;
                }

                $sourceHash = hash_file('sha256', $source);

                if (!hash_equals($file['sha256'], $sourceHash))
                {
                    $this->message('Package payload checksum mismatch before copy: ' . $file['source'], 'error');
                    return false;
                }

                if (!$this->copyFile($source, $target))
                {
                    $this->message('Could not copy ' . $file['label'] . ' to /' . $file['target'], 'error');
                    return false;
                }
            }

            $this->message('SP Page Builder uploadCustomIcon hardening files were ' . $operation . '.', 'message');
            return true;
        }

        protected function createBackups($sourceRoot)
        {
            $base = JPATH_ADMINISTRATOR . '/components/com_sppagebuilder/backups/agon_sppb_uploadcustomicon_hardening';
            $stamp = gmdate('Ymd-His');
            $suffix = function_exists('random_bytes') ? bin2hex(random_bytes(4)) : str_replace('.', '', uniqid('', true));
            $backupDir = $base . '/' . $stamp . '-' . $suffix;

            if (!$this->ensureDirectory($backupDir))
            {
                $this->message('Could not create backup directory: /' . $this->toRelativePath($backupDir), 'error');
                return false;
            }

            $manifest = array(
                'package' => 'files_sppb_uploadcustomicon_hardening',
                'version' => '1.3.1',
                'creator' => 'Agon Partners Innovation AG',
                'joomla_version' => defined('JVERSION') ? JVERSION : null,
                'supported_joomla' => '3.x, 4.x, 5.x, 6.x',
                'created_utc' => gmdate('c'),
                'files' => array(),
            );

            foreach ($this->files as $file)
            {
                $target = JPATH_ROOT . '/' . $file['target'];
                $backup = $backupDir . '/' . $file['target'];
                $entry = array(
                    'target' => $file['target'],
                    'backup' => null,
                    'existed' => is_file($target),
                    'source_sha256' => is_file($sourceRoot . '/' . $file['source']) ? hash_file('sha256', $sourceRoot . '/' . $file['source']) : null,
                    'previous_sha256' => null,
                );

                if (is_file($target))
                {
                    if (!$this->ensureDirectory(dirname($backup)) || !@copy($target, $backup))
                    {
                        $this->message('Could not back up existing file: /' . $file['target'], 'error');
                        return false;
                    }

                    @chmod($backup, 0644);
                    $entry['backup'] = $this->toRelativePath($backup);
                    $entry['previous_sha256'] = hash_file('sha256', $backup);
                }

                $manifest['files'][] = $entry;
            }

            $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

            if ($json !== false)
            {
                @file_put_contents($backupDir . '/backup-manifest.json', $json . "\n");
            }

            $this->backupDir = $backupDir;
            $this->message('Existing SP Page Builder files were backed up before applying the hardening patch.', 'notice');

            return true;
        }

        protected function allTargetsAlreadyMatchPayload($sourceRoot)
        {
            foreach ($this->files as $file)
            {
                $source = $sourceRoot . '/' . $file['source'];
                $target = JPATH_ROOT . '/' . $file['target'];

                if (!is_file($source) || !is_file($target))
                {
                    return false;
                }

                $sourceHash = hash_file('sha256', $source);
                $targetHash = hash_file('sha256', $target);

                if (!is_string($sourceHash) || !is_string($targetHash) || !hash_equals($sourceHash, $targetHash))
                {
                    return false;
                }
            }

            return true;
        }

        protected function restoreLatestBackup($reason)
        {
            $candidate = $this->findBestRestoreManifest();

            if ($candidate === null)
            {
                $this->message('No suitable pre-hardening backup manifest was found. Nothing was restored.', 'warning');
                return true;
            }

            $manifest = $candidate['manifest'];
            $this->restoreManifestPath = isset($candidate['path']) && is_string($candidate['path']) ? $candidate['path'] : null;

            if (isset($candidate['source_paths']) && is_array($candidate['source_paths']))
            {
                $relativePaths = array();

                foreach ($candidate['source_paths'] as $sourcePath)
                {
                    $relativePaths[] = '/' . $this->toRelativePath($sourcePath);
                }

                $this->message('Using restore manifest(s): ' . implode(', ', $relativePaths), 'notice');
            }
            elseif ($this->restoreManifestPath !== null)
            {
                $this->message('Using restore manifest: /' . $this->toRelativePath($this->restoreManifestPath), 'notice');
            }

            if (!$this->createRestoreOperationBackup($manifest))
            {
                return false;
            }

            $changed = 0;
            $skipped = 0;
            $failed = 0;

            foreach ($manifest['files'] as $entry)
            {
                if (!isset($entry['target']) || !is_string($entry['target']) || !isset($this->allowedTargets[$entry['target']]))
                {
                    $this->message('Skipped unknown target from backup manifest.', 'warning');
                    $skipped++;
                    continue;
                }

                $target = JPATH_ROOT . '/' . $entry['target'];
                $targetDir = dirname($target);
                $existedBeforeHardening = !empty($entry['existed']);
                $sourceHash = isset($entry['source_sha256']) && is_string($entry['source_sha256']) ? $entry['source_sha256'] : null;
                $currentHash = is_file($target) ? hash_file('sha256', $target) : null;

                if ($existedBeforeHardening)
                {
                    $backup = $this->getBackupFilePath($entry);

                    if ($backup === null || !is_file($backup))
                    {
                        $this->message('Backup file missing for /' . $entry['target'] . '; skipped.', 'warning');
                        $skipped++;
                        continue;
                    }

                    if (isset($entry['previous_sha256']) && is_string($entry['previous_sha256']))
                    {
                        $backupHash = hash_file('sha256', $backup);

                        if (!hash_equals($entry['previous_sha256'], $backupHash))
                        {
                            $this->message('Backup checksum mismatch for /' . $entry['target'] . '; skipped.', 'error');
                            $failed++;
                            continue;
                        }
                    }

                    if (is_file($target) && $sourceHash !== null && !hash_equals($sourceHash, (string) $currentHash))
                    {
                        $this->message('Current file has changed since the hardening patch was installed; skipped restore for /' . $entry['target'] . ' to avoid overwriting newer vendor or manual changes.', 'warning');
                        $skipped++;
                        continue;
                    }

                    if (!is_dir($targetDir) && !$this->ensureDirectory($targetDir))
                    {
                        $this->message('Target directory cannot be created for /' . $entry['target'], 'error');
                        $failed++;
                        continue;
                    }

                    if (!$this->copyFile($backup, $target))
                    {
                        $this->message('Could not restore /' . $entry['target'], 'error');
                        $failed++;
                        continue;
                    }

                    $this->message('Restored /' . $entry['target'], 'message');
                    $changed++;
                    continue;
                }

                // File did not exist before hardening. Remove it only if it is still the exact hardening payload.
                if (!is_file($target))
                {
                    $this->message('Already absent: /' . $entry['target'], 'notice');
                    $skipped++;
                    continue;
                }

                if ($sourceHash === null || !hash_equals($sourceHash, (string) $currentHash))
                {
                    $this->message('Created file has changed since the hardening patch was installed; left in place: /' . $entry['target'], 'warning');
                    $skipped++;
                    continue;
                }

                if (!@unlink($target))
                {
                    $this->message('Could not remove hardening-created file: /' . $entry['target'], 'error');
                    $failed++;
                    continue;
                }

                $this->message('Removed hardening-created file: /' . $entry['target'], 'message');
                $changed++;
            }

            $this->removeIconfontHtaccess();

            if ($this->restoreOperationBackupDir !== null)
            {
                $this->message('The pre-restore state was backed up to: /' . $this->toRelativePath($this->restoreOperationBackupDir), 'notice');
            }

            if ($failed > 0)
            {
                $this->message('Restore completed with errors. Changed: ' . $changed . '; skipped: ' . $skipped . '; failed: ' . $failed . '.', 'error');
                return false;
            }

            $this->message('Restore completed. Changed: ' . $changed . '; skipped: ' . $skipped . '. Trigger: ' . $reason . '.', 'message');
            return true;
        }

        protected function findBestRestoreManifest()
        {
            $base = JPATH_ADMINISTRATOR . '/components/com_sppagebuilder/backups/agon_sppb_uploadcustomicon_hardening';

            if (!is_dir($base))
            {
                return null;
            }

            $manifests = array();
            $handle = @opendir($base);

            if ($handle === false)
            {
                return null;
            }

            while (($name = readdir($handle)) !== false)
            {
                if ($name === '.' || $name === '..')
                {
                    continue;
                }

                $path = $base . '/' . $name . '/backup-manifest.json';

                if (!is_file($path))
                {
                    continue;
                }

                $json = @file_get_contents($path);
                $manifest = is_string($json) ? json_decode($json, true) : null;

                if (!is_array($manifest) || !$this->isValidBackupManifest($manifest))
                {
                    continue;
                }

                $time = isset($manifest['created_utc']) && is_string($manifest['created_utc']) ? strtotime($manifest['created_utc']) : false;
                $time = $time !== false ? $time : @filemtime($path);
                $manifests[] = array(
                    'path' => $path,
                    'manifest' => $manifest,
                    'time' => (int) $time,
                );
            }

            closedir($handle);

            if (empty($manifests))
            {
                return null;
            }

            $selected = array();
            $sourcePaths = array();

            foreach ($this->allowedTargets as $target => $_)
            {
                $candidates = array();

                foreach ($manifests as $manifestInfo)
                {
                    foreach ($manifestInfo['manifest']['files'] as $entry)
                    {
                        if (!is_array($entry) || !isset($entry['target']) || $entry['target'] !== $target)
                        {
                            continue;
                        }

                        $score = $this->scoreRestoreEntry($entry);

                        if ($score <= 0)
                        {
                            continue;
                        }

                        $entry['__manifest_path'] = $manifestInfo['path'];
                        $entry['__manifest_time'] = $manifestInfo['time'];
                        $entry['__restore_score'] = $score;
                        $candidates[] = $entry;
                    }
                }

                if (empty($candidates))
                {
                    continue;
                }

                usort($candidates, function ($a, $b) {
                    if ($a['__restore_score'] === $b['__restore_score'])
                    {
                        return $a['__manifest_time'] <=> $b['__manifest_time'];
                    }

                    return $b['__restore_score'] <=> $a['__restore_score'];
                });

                $best = $candidates[0];
                $sourcePaths[$best['__manifest_path']] = true;
                unset($best['__manifest_path'], $best['__manifest_time'], $best['__restore_score']);
                $selected[] = $best;
            }

            if (empty($selected))
            {
                return null;
            }

            return array(
                'path' => implode(',', array_keys($sourcePaths)),
                'source_paths' => array_keys($sourcePaths),
                'manifest' => array(
                    'package' => 'files_sppb_uploadcustomicon_hardening',
                    'creator' => 'Agon Partners Innovation AG',
                    'files' => $selected,
                ),
            );
        }

        protected function scoreRestoreEntry(array $entry)
        {
            $source = isset($entry['source_sha256']) && is_string($entry['source_sha256']) ? $entry['source_sha256'] : null;
            $previous = isset($entry['previous_sha256']) && is_string($entry['previous_sha256']) ? $entry['previous_sha256'] : null;
            $existed = !empty($entry['existed']);

            if ($existed)
            {
                if ($source !== null && $previous !== null && !hash_equals($source, $previous))
                {
                    return 4;
                }

                if ($previous !== null)
                {
                    return 1;
                }

                return 1;
            }

            if ($source !== null)
            {
                return 3;
            }

            return 0;
        }

        protected function findBestBackupManifest()
        {
            $base = JPATH_ADMINISTRATOR . '/components/com_sppagebuilder/backups/agon_sppb_uploadcustomicon_hardening';

            if (!is_dir($base))
            {
                return null;
            }

            $candidates = array();
            $handle = @opendir($base);

            if ($handle === false)
            {
                return null;
            }

            while (($name = readdir($handle)) !== false)
            {
                if ($name === '.' || $name === '..')
                {
                    continue;
                }

                $path = $base . '/' . $name . '/backup-manifest.json';

                if (!is_file($path))
                {
                    continue;
                }

                $json = @file_get_contents($path);
                $manifest = is_string($json) ? json_decode($json, true) : null;

                if (!is_array($manifest) || !$this->isValidBackupManifest($manifest))
                {
                    continue;
                }

                $score = $this->scoreBackupManifest($manifest);

                if ($score <= 0)
                {
                    continue;
                }

                $time = isset($manifest['created_utc']) && is_string($manifest['created_utc']) ? strtotime($manifest['created_utc']) : false;
                $time = $time !== false ? $time : @filemtime($path);
                $candidates[] = array(
                    'path' => $path,
                    'manifest' => $manifest,
                    'score' => $score,
                    'time' => (int) $time,
                );
            }

            closedir($handle);

            if (empty($candidates))
            {
                return null;
            }

            usort($candidates, function ($a, $b) {
                if ($a['time'] === $b['time'])
                {
                    return $b['score'] <=> $a['score'];
                }

                return $b['time'] <=> $a['time'];
            });

            return $candidates[0];
        }

        protected function isValidBackupManifest(array $manifest)
        {
            if (!isset($manifest['package']) || $manifest['package'] !== 'files_sppb_uploadcustomicon_hardening')
            {
                return false;
            }

            if (!isset($manifest['creator']) || $manifest['creator'] !== 'Agon Partners Innovation AG')
            {
                return false;
            }

            if (!isset($manifest['files']) || !is_array($manifest['files']))
            {
                return false;
            }

            foreach ($manifest['files'] as $entry)
            {
                if (!is_array($entry) || !isset($entry['target']) || !is_string($entry['target']) || !isset($this->allowedTargets[$entry['target']]))
                {
                    return false;
                }
            }

            return true;
        }

        protected function scoreBackupManifest(array $manifest)
        {
            $score = 0;

            foreach ($manifest['files'] as $entry)
            {
                $existed = !empty($entry['existed']);
                $source = isset($entry['source_sha256']) && is_string($entry['source_sha256']) ? $entry['source_sha256'] : null;
                $previous = isset($entry['previous_sha256']) && is_string($entry['previous_sha256']) ? $entry['previous_sha256'] : null;

                if ($existed && $source !== null && $previous !== null && !hash_equals($source, $previous))
                {
                    $score += 2;
                }
                elseif (!$existed && $source !== null)
                {
                    $score += 1;
                }
            }

            return $score;
        }

        protected function getBackupFilePath(array $entry)
        {
            if (!isset($entry['backup']) || !is_string($entry['backup']) || !$this->isSafeRelativePath($entry['backup']))
            {
                return null;
            }

            $path = JPATH_ROOT . '/' . str_replace('\\', '/', $entry['backup']);
            $real = realpath($path);
            $base = realpath(JPATH_ADMINISTRATOR . '/components/com_sppagebuilder/backups/agon_sppb_uploadcustomicon_hardening');

            if ($real === false || $base === false)
            {
                return null;
            }

            $real = rtrim(str_replace('\\', '/', $real), '/');
            $base = rtrim(str_replace('\\', '/', $base), '/') . '/';

            if (strpos($real . '/', $base) !== 0)
            {
                return null;
            }

            return $real;
        }

        protected function createRestoreOperationBackup(array $manifest)
        {
            $base = JPATH_ADMINISTRATOR . '/components/com_sppagebuilder/backups/agon_sppb_uploadcustomicon_hardening_deinstaller';
            $stamp = gmdate('Ymd-His');
            $suffix = function_exists('random_bytes') ? bin2hex(random_bytes(4)) : str_replace('.', '', uniqid('', true));
            $dir = $base . '/' . $stamp . '-' . $suffix;

            if (!$this->ensureDirectory($dir))
            {
                $this->message('Could not create pre-restore backup directory: /' . $this->toRelativePath($dir), 'error');
                return false;
            }

            $backupManifest = array(
                'package' => 'files_sppb_uploadcustomicon_hardening',
                'operation' => 'pre-restore safety backup',
                'creator' => 'Agon Partners Innovation AG',
                'created_utc' => gmdate('c'),
                'restore_manifest' => $this->restoreManifestPath !== null ? $this->toRelativePath($this->restoreManifestPath) : null,
                'files' => array(),
            );

            foreach ($manifest['files'] as $entry)
            {
                if (!isset($entry['target']) || !is_string($entry['target']) || !isset($this->allowedTargets[$entry['target']]))
                {
                    continue;
                }

                $target = JPATH_ROOT . '/' . $entry['target'];
                $backup = $dir . '/' . $entry['target'];
                $row = array(
                    'target' => $entry['target'],
                    'existed' => is_file($target),
                    'backup' => null,
                    'sha256' => null,
                );

                if (is_file($target))
                {
                    if (!$this->ensureDirectory(dirname($backup)) || !@copy($target, $backup))
                    {
                        $this->message('Could not create pre-restore copy of /' . $entry['target'], 'error');
                        return false;
                    }

                    @chmod($backup, 0644);
                    $row['backup'] = $this->toRelativePath($backup);
                    $row['sha256'] = hash_file('sha256', $backup);
                }

                $backupManifest['files'][] = $row;
            }

            $htaccess = JPATH_ROOT . '/media/com_sppagebuilder/assets/iconfont/.htaccess';

            if (is_file($htaccess))
            {
                $backup = $dir . '/media/com_sppagebuilder/assets/iconfont/.htaccess';

                if (!$this->ensureDirectory(dirname($backup)) || !@copy($htaccess, $backup))
                {
                    $this->message('Could not create pre-restore copy of iconfont .htaccess.', 'error');
                    return false;
                }

                @chmod($backup, 0644);
                $backupManifest['files'][] = array(
                    'target' => 'media/com_sppagebuilder/assets/iconfont/.htaccess',
                    'existed' => true,
                    'backup' => $this->toRelativePath($backup),
                    'sha256' => hash_file('sha256', $backup),
                );
            }

            $json = json_encode($backupManifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

            if ($json !== false)
            {
                @file_put_contents($dir . '/pre-restore-manifest.json', $json . "\n");
            }

            $this->restoreOperationBackupDir = $dir;
            return true;
        }

        protected function removeIconfontHtaccess()
        {
            $path = JPATH_ROOT . '/media/com_sppagebuilder/assets/iconfont/.htaccess';

            if (!is_file($path))
            {
                return;
            }

            $current = @file_get_contents($path);
            $expected = $this->expectedIconfontHtaccess();

            if (is_string($current) && hash_equals(hash('sha256', $expected), hash('sha256', $current)))
            {
                if (@unlink($path))
                {
                    $this->message('Removed hardening-created iconfont .htaccess.', 'message');
                }
                else
                {
                    $this->message('Could not remove iconfont .htaccess.', 'warning');
                }

                return;
            }

            if (is_string($current) && strpos($current, 'SP Page Builder custom icon upload hardening') !== false)
            {
                $this->message('Iconfont .htaccess contains the hardening marker but was modified; left it in place.', 'warning');
            }
        }

        protected function runCleanupAndDiagnostics()
        {
            $report = array(
                'package' => 'files_sppb_uploadcustomicon_hardening',
                'version' => '1.3.1',
                'creator' => 'Agon Partners Innovation AG',
                'created_utc' => gmdate('c'),
                'joomla_version' => defined('JVERSION') ? JVERSION : null,
                'database_cleanup' => null,
                'database_search' => array(),
                'file_search' => array(),
                'errors' => array(),
            );

            try
            {
                $report['database_cleanup'] = $this->cleanupOrphanedIconfontAssets();
            }
            catch (\Exception $e)
            {
                $report['errors'][] = 'Database cleanup failed: ' . $e->getMessage();
                $report['database_cleanup'] = array(
                    'table_exists' => false,
                    'scanned_count' => 0,
                    'orphan_count' => 0,
                    'disabled_count' => 0,
                    'orphan_rows' => array(),
                    'asset_names' => array(),
                    'errors' => array($e->getMessage()),
                );
            }

            $assetNames = isset($report['database_cleanup']['asset_names']) && is_array($report['database_cleanup']['asset_names'])
                ? $report['database_cleanup']['asset_names']
                : array();
            $needles = $this->buildIconfontSearchNeedles($assetNames);

            try
            {
                $report['database_search'] = $this->scanDatabaseForIconfontReferences($needles);
            }
            catch (\Exception $e)
            {
                $report['errors'][] = 'Database reference scan failed: ' . $e->getMessage();
            }

            try
            {
                $report['file_search'] = $this->scanFilesForIconfontReferences($needles);
            }
            catch (\Exception $e)
            {
                $report['errors'][] = 'File reference scan failed: ' . $e->getMessage();
            }

            $dir = $this->createDiagnosticReportDirectory();

            if ($dir === null)
            {
                $this->message('Could not create the SP Page Builder iconfont diagnostic report directory. Cleanup still ran, but no report file was written.', 'warning');
                return $report;
            }

            $json = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

            if ($json !== false)
            {
                @file_put_contents($dir . '/sppb-iconfont-cleanup-report.json', $json . "\n");
            }

            @file_put_contents($dir . '/sppb-iconfont-cleanup-report.txt', $this->renderDiagnosticTextReport($report));
            $this->diagnosticReportDir = $dir;

            $cleanup = is_array($report['database_cleanup']) ? $report['database_cleanup'] : array();
            $disabled = isset($cleanup['disabled_count']) ? (int) $cleanup['disabled_count'] : 0;
            $orphans = isset($cleanup['orphan_count']) ? (int) $cleanup['orphan_count'] : 0;
            $dbRefs = isset($report['database_search']['result_count']) ? (int) $report['database_search']['result_count'] : 0;
            $fileRefs = isset($report['file_search']['result_count']) ? (int) $report['file_search']['result_count'] : 0;

            $this->message('SP Page Builder iconfont cleanup: ' . $orphans . ' orphaned asset row(s) found, ' . $disabled . ' published row(s) disabled.', 'notice');
            $this->message('SP Page Builder iconfont diagnostics: ' . $dbRefs . ' database reference(s) and ' . $fileRefs . ' file reference(s) reported.', 'notice');
            $this->message('Diagnostic report written to: /' . $this->toRelativePath($dir), 'notice');

            return $report;
        }

        protected function cleanupOrphanedIconfontAssets()
        {
            $result = array(
                'table_exists' => false,
                'scanned_count' => 0,
                'orphan_count' => 0,
                'disabled_count' => 0,
                'orphan_rows' => array(),
                'asset_names' => array(),
                'errors' => array(),
            );

            $db = $this->getDbo();

            if ($db === null)
            {
                $result['errors'][] = 'Could not access the Joomla database object.';
                return $result;
            }

            $table = '#__sppagebuilder_assets';
            $columns = $this->getTableColumns($table);

            if (empty($columns))
            {
                $result['errors'][] = 'Table #__sppagebuilder_assets does not exist or could not be inspected.';
                return $result;
            }

            $result['table_exists'] = true;
            $required = array('id', 'type', 'name', 'title', 'css_path', 'published');
            $select = array();

            foreach ($required as $column)
            {
                if (isset($columns[$column]))
                {
                    $select[] = $column;
                }
            }

            if (!isset($columns['id']) || !isset($columns['css_path']))
            {
                $result['errors'][] = 'The #__sppagebuilder_assets table does not contain the expected id/css_path columns.';
                return $result;
            }

            $where = array();

            if (isset($columns['type']))
            {
                $where[] = $db->quoteName('type') . ' = ' . $db->quote('iconfont');
            }

            $where[] = $db->quoteName('css_path') . ' LIKE ' . $db->quote('%media/com_sppagebuilder/assets/iconfont/%');

            $query = $db->getQuery(true)
                ->select($db->quoteName($select))
                ->from($db->quoteName($table))
                ->where('(' . implode(' OR ', $where) . ')');

            $db->setQuery($query);

            try
            {
                $rows = $db->loadObjectList();
            }
            catch (\Exception $e)
            {
                $result['errors'][] = 'Could not read #__sppagebuilder_assets: ' . $e->getMessage();
                return $result;
            }

            if (!is_array($rows))
            {
                $rows = array();
            }

            $result['scanned_count'] = count($rows);
            $names = array();

            foreach ($rows as $row)
            {
                $id = isset($row->id) ? (int) $row->id : 0;
                $name = isset($row->name) ? (string) $row->name : '';
                $type = isset($row->type) ? (string) $row->type : '';
                $title = isset($row->title) ? (string) $row->title : '';
                $cssPath = isset($row->css_path) ? (string) $row->css_path : '';
                $published = isset($row->published) ? (int) $row->published : 0;
                $classification = $this->classifyIconfontCssPath($cssPath);

                if ($name !== '' && preg_match('/^[A-Za-z0-9_-]{3,100}$/', $name))
                {
                    $names[$name] = true;
                }

                if ($classification['is_orphan'] === false)
                {
                    continue;
                }

                $result['orphan_count']++;
                $entry = array(
                    'id' => $id,
                    'type' => $type,
                    'name' => $name,
                    'title' => $title,
                    'css_path' => $cssPath,
                    'normalised_css_path' => $classification['normalised_path'],
                    'reason' => $classification['reason'],
                    'published_before' => $published,
                    'changed' => false,
                );

                if ($published !== 0 && $id > 0 && isset($columns['published']))
                {
                    $query = $db->getQuery(true)
                        ->update($db->quoteName($table))
                        ->set($db->quoteName('published') . ' = 0')
                        ->where($db->quoteName('id') . ' = ' . (int) $id);
                    $db->setQuery($query);

                    try
                    {
                        $db->execute();
                        $entry['changed'] = true;
                        $entry['published_after'] = 0;
                        $result['disabled_count']++;
                    }
                    catch (\Exception $e)
                    {
                        $entry['error'] = $e->getMessage();
                        $result['errors'][] = 'Could not disable orphaned icon asset row id ' . $id . ': ' . $e->getMessage();
                    }
                }

                $result['orphan_rows'][] = $entry;
            }

            $result['asset_names'] = array_keys($names);
            sort($result['asset_names']);

            return $result;
        }

        protected function classifyIconfontCssPath($cssPath)
        {
            $info = array(
                'is_orphan' => true,
                'reason' => 'empty_css_path',
                'normalised_path' => null,
                'file_exists' => false,
            );

            $normalised = $this->normalisePublicAssetPath($cssPath);
            $info['normalised_path'] = $normalised;

            if ($normalised === null)
            {
                $info['reason'] = 'invalid_or_unsafe_css_path';
                return $info;
            }

            if (stripos($normalised, 'media/com_sppagebuilder/assets/iconfont/') !== 0)
            {
                $info['reason'] = 'css_path_outside_iconfont_directory';
                return $info;
            }

            if (!preg_match('#\.css$#i', $normalised))
            {
                $info['reason'] = 'css_path_is_not_css_file';
                return $info;
            }

            $file = JPATH_ROOT . '/' . $normalised;

            if (!is_file($file))
            {
                $info['reason'] = 'css_file_missing_on_disk';
                return $info;
            }

            $info['is_orphan'] = false;
            $info['reason'] = null;
            $info['file_exists'] = true;
            return $info;
        }

        protected function normalisePublicAssetPath($path)
        {
            if (!is_string($path))
            {
                return null;
            }

            $path = trim($path);

            if ($path === '')
            {
                return null;
            }

            $path = preg_replace('/[?#].*$/', '', $path);
            $path = str_replace('\\', '/', $path);
            $path = ltrim($path, '/');

            if ($path === ''
                || strpos($path, '://') !== false
                || preg_match('/[\x00-\x1F\x7F]/', $path)
                || preg_match('#(^|/)\.\.(/|$)#', $path)
                || preg_match('#^[a-z]:/#i', $path)
            )
            {
                return null;
            }

            return $path;
        }

        protected function buildIconfontSearchNeedles(array $assetNames)
        {
            $needles = array('media/com_sppagebuilder/assets/iconfont/');
            $added = array($needles[0] => true);
            $count = 0;

            foreach ($assetNames as $name)
            {
                $name = (string) $name;

                if (!preg_match('/^[A-Za-z0-9_-]{3,100}$/', $name))
                {
                    continue;
                }

                foreach (array('iconfont/' . $name . '/', $name . '/style.css') as $needle)
                {
                    if (!isset($added[$needle]))
                    {
                        $needles[] = $needle;
                        $added[$needle] = true;
                    }
                }

                $count++;

                if ($count >= 50)
                {
                    break;
                }
            }

            return $needles;
        }

        protected function scanDatabaseForIconfontReferences(array $needles)
        {
            $result = array(
                'searched_needles' => $needles,
                'result_count' => 0,
                'truncated' => false,
                'results' => array(),
                'errors' => array(),
            );

            $db = $this->getDbo();

            if ($db === null)
            {
                $result['errors'][] = 'Could not access the Joomla database object.';
                return $result;
            }

            $locations = array(
                '#__sppagebuilder_assets' => array('id', 'name', 'title', 'assets', 'css_path'),
                '#__sppagebuilder' => array('id', 'title', 'text', 'content', 'attribs', 'css', 'og_title', 'og_image', 'og_description'),
                '#__sppagebuilder_sections' => array('id', 'title', 'section'),
                '#__sppagebuilder_addons' => array('id', 'title', 'code'),
                '#__spmedia' => array('id', 'title', 'path', 'thumb', 'description', 'media_attr'),
                '#__modules' => array('id', 'title', 'content', 'params'),
                '#__template_styles' => array('id', 'template', 'title', 'params'),
                '#__extensions' => array('extension_id', 'name', 'element', 'folder', 'manifest_cache', 'params', 'custom_data'),
                '#__content' => array('id', 'title', 'introtext', 'fulltext', 'attribs', 'images'),
                '#__menu' => array('id', 'title', 'link', 'params'),
            );

            $maxResults = 300;

            foreach ($locations as $table => $wantedColumns)
            {
                $columns = $this->getTableColumns($table);

                if (empty($columns))
                {
                    continue;
                }

                $pk = null;

                foreach ($wantedColumns as $candidate)
                {
                    if (($candidate === 'id' || $candidate === 'extension_id') && isset($columns[$candidate]))
                    {
                        $pk = $candidate;
                        break;
                    }
                }

                foreach ($wantedColumns as $column)
                {
                    if ($column === $pk || !isset($columns[$column]))
                    {
                        continue;
                    }

                    $where = array();

                    foreach ($needles as $needle)
                    {
                        $where[] = $db->quoteName($column) . ' LIKE ' . $db->quote('%' . $needle . '%');
                    }

                    if (empty($where))
                    {
                        continue;
                    }

                    $select = array();
                    $select[] = $pk !== null ? $db->quoteName($pk) . ' AS ' . $db->quoteName('record_id') : '0 AS ' . $db->quoteName('record_id');
                    $select[] = $db->quoteName($column) . ' AS ' . $db->quoteName('matched_value');

                    $query = $db->getQuery(true)
                        ->select($select)
                        ->from($db->quoteName($table))
                        ->where('(' . implode(' OR ', $where) . ')');

                    $db->setQuery($query, 0, 25);

                    try
                    {
                        $rows = $db->loadObjectList();
                    }
                    catch (\Exception $e)
                    {
                        $result['errors'][] = 'Could not scan ' . $table . '.' . $column . ': ' . $e->getMessage();
                        continue;
                    }

                    if (!is_array($rows))
                    {
                        continue;
                    }

                    foreach ($rows as $row)
                    {
                        $value = isset($row->matched_value) ? (string) $row->matched_value : '';
                        $needle = $this->findFirstNeedle($value, $needles);

                        $result['results'][] = array(
                            'table' => $table,
                            'column' => $column,
                            'record_id' => isset($row->record_id) ? (string) $row->record_id : null,
                            'needle' => $needle,
                            'snippet' => $this->makeSnippet($value, $needle),
                        );

                        $result['result_count']++;

                        if ($result['result_count'] >= $maxResults)
                        {
                            $result['truncated'] = true;
                            return $result;
                        }
                    }
                }
            }

            return $result;
        }

        protected function scanFilesForIconfontReferences(array $needles)
        {
            $result = array(
                'searched_roots' => array(),
                'searched_files' => 0,
                'skipped_large_files' => 0,
                'result_count' => 0,
                'truncated' => false,
                'results' => array(),
                'errors' => array(),
            );

            $relativeRoots = array(
                'cache',
                'administrator/cache',
                'media',
                'templates',
                'modules',
                'plugins',
                'components',
                'administrator/components',
                'images',
            );
            $allowedExtensions = array(
                'php' => true,
                'phtml' => true,
                'css' => true,
                'js' => true,
                'json' => true,
                'html' => true,
                'htm' => true,
                'txt' => true,
                'xml' => true,
                'ini' => true,
                'less' => true,
                'scss' => true,
                'sql' => true,
                'log' => true,
            );
            $maxFiles = 15000;
            $maxResults = 300;
            $maxBytes = 2097152;

            foreach ($relativeRoots as $relativeRoot)
            {
                $root = JPATH_ROOT . '/' . $relativeRoot;

                if (!is_dir($root))
                {
                    continue;
                }

                $result['searched_roots'][] = $relativeRoot;

                try
                {
                    $iterator = new \RecursiveIteratorIterator(
                        new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
                        \RecursiveIteratorIterator::SELF_FIRST
                    );
                }
                catch (\Exception $e)
                {
                    $result['errors'][] = 'Could not iterate /' . $relativeRoot . ': ' . $e->getMessage();
                    continue;
                }

                foreach ($iterator as $fileInfo)
                {
                    if ($result['searched_files'] >= $maxFiles)
                    {
                        $result['truncated'] = true;
                        return $result;
                    }

                    try
                    {
                        if (!$fileInfo->isFile() || $fileInfo->isLink())
                        {
                            continue;
                        }

                        $path = $fileInfo->getPathname();
                    }
                    catch (\Exception $e)
                    {
                        continue;
                    }

                    $normalisedPath = str_replace('\\', '/', $path);

                    if ($this->shouldSkipDiagnosticFile($normalisedPath))
                    {
                        continue;
                    }

                    $extension = strtolower(pathinfo($normalisedPath, PATHINFO_EXTENSION));

                    if (!isset($allowedExtensions[$extension]))
                    {
                        continue;
                    }

                    $size = @filesize($path);

                    if ($size !== false && $size > $maxBytes)
                    {
                        $result['skipped_large_files']++;
                        continue;
                    }

                    $result['searched_files']++;
                    $contents = @file_get_contents($path);

                    if (!is_string($contents) || $contents === '')
                    {
                        continue;
                    }

                    $needle = $this->findFirstNeedle($contents, $needles);

                    if ($needle === null)
                    {
                        continue;
                    }

                    $pos = stripos($contents, $needle);
                    $line = $pos === false ? null : substr_count(substr($contents, 0, $pos), "\n") + 1;

                    $result['results'][] = array(
                        'path' => $this->toRelativePath($path),
                        'line' => $line,
                        'needle' => $needle,
                        'snippet' => $this->makeSnippet($contents, $needle),
                    );
                    $result['result_count']++;

                    if ($result['result_count'] >= $maxResults)
                    {
                        $result['truncated'] = true;
                        return $result;
                    }
                }
            }

            return $result;
        }

        protected function shouldSkipDiagnosticFile($normalisedPath)
        {
            $skipParts = array(
                '/.git/',
                '/node_modules/',
                '/vendor/',
                '/administrator/components/com_sppagebuilder/backups/agon_sppb_uploadcustomicon_hardening/',
                '/administrator/components/com_sppagebuilder/backups/agon_sppb_uploadcustomicon_hardening_deinstaller/',
            );

            foreach ($skipParts as $part)
            {
                if (strpos($normalisedPath, $part) !== false)
                {
                    return true;
                }
            }

            return false;
        }

        protected function findFirstNeedle($haystack, array $needles)
        {
            foreach ($needles as $needle)
            {
                if ($needle !== '' && stripos((string) $haystack, (string) $needle) !== false)
                {
                    return $needle;
                }
            }

            return null;
        }

        protected function makeSnippet($value, $needle)
        {
            $value = (string) $value;

            if ($needle === null || $needle === '')
            {
                $snippet = substr($value, 0, 220);
            }
            else
            {
                $pos = stripos($value, (string) $needle);
                $pos = $pos === false ? 0 : $pos;
                $start = max(0, $pos - 90);
                $snippet = substr($value, $start, 240);
            }

            $snippet = preg_replace('/\s+/', ' ', $snippet);

            return trim((string) $snippet);
        }

        protected function createDiagnosticReportDirectory()
        {
            $base = JPATH_ADMINISTRATOR . '/components/com_sppagebuilder/backups/agon_sppb_uploadcustomicon_hardening/reports';
            $stamp = gmdate('Ymd-His');
            $suffix = function_exists('random_bytes') ? bin2hex(random_bytes(4)) : str_replace('.', '', uniqid('', true));
            $dir = $base . '/' . $stamp . '-' . $suffix;

            if (!$this->ensureDirectory($dir))
            {
                return null;
            }

            return $dir;
        }

        protected function renderDiagnosticTextReport(array $report)
        {
            $lines = array();
            $lines[] = 'SP Page Builder uploadCustomIcon cleanup and diagnostics';
            $lines[] = 'Creator: Agon Partners Innovation AG';
            $lines[] = 'Package version: 1.3.1';
            $lines[] = 'Created UTC: ' . (isset($report['created_utc']) ? $report['created_utc'] : '');
            $lines[] = 'Joomla version: ' . (isset($report['joomla_version']) ? $report['joomla_version'] : 'unknown');
            $lines[] = '';
            $lines[] = 'DATABASE CLEANUP';

            $cleanup = isset($report['database_cleanup']) && is_array($report['database_cleanup']) ? $report['database_cleanup'] : array();
            $lines[] = '- scanned asset rows: ' . (isset($cleanup['scanned_count']) ? (int) $cleanup['scanned_count'] : 0);
            $lines[] = '- orphaned asset rows: ' . (isset($cleanup['orphan_count']) ? (int) $cleanup['orphan_count'] : 0);
            $lines[] = '- published rows disabled: ' . (isset($cleanup['disabled_count']) ? (int) $cleanup['disabled_count'] : 0);

            if (!empty($cleanup['orphan_rows']) && is_array($cleanup['orphan_rows']))
            {
                $lines[] = '';
                $lines[] = 'Orphaned #__sppagebuilder_assets rows:';
                $i = 0;

                foreach ($cleanup['orphan_rows'] as $row)
                {
                    $i++;
                    if ($i > 120)
                    {
                        $lines[] = '- ... truncated in text report; see JSON report for full details.';
                        break;
                    }

                    $lines[] = '- id=' . (isset($row['id']) ? $row['id'] : '')
                        . '; name=' . (isset($row['name']) ? $row['name'] : '')
                        . '; changed=' . (!empty($row['changed']) ? 'yes' : 'no')
                        . '; reason=' . (isset($row['reason']) ? $row['reason'] : '')
                        . '; css_path=' . (isset($row['css_path']) ? $row['css_path'] : '');
                }
            }

            $lines[] = '';
            $lines[] = 'DATABASE REFERENCES';
            $dbSearch = isset($report['database_search']) && is_array($report['database_search']) ? $report['database_search'] : array();
            $lines[] = '- results: ' . (isset($dbSearch['result_count']) ? (int) $dbSearch['result_count'] : 0) . (!empty($dbSearch['truncated']) ? ' (truncated)' : '');

            if (!empty($dbSearch['results']) && is_array($dbSearch['results']))
            {
                $i = 0;
                foreach ($dbSearch['results'] as $row)
                {
                    $i++;
                    if ($i > 120)
                    {
                        $lines[] = '- ... truncated in text report; see JSON report for full details.';
                        break;
                    }

                    $lines[] = '- ' . (isset($row['table']) ? $row['table'] : '')
                        . '.' . (isset($row['column']) ? $row['column'] : '')
                        . ' id=' . (isset($row['record_id']) ? $row['record_id'] : '')
                        . ' needle=' . (isset($row['needle']) ? $row['needle'] : '')
                        . ' snippet=' . (isset($row['snippet']) ? $row['snippet'] : '');
                }
            }

            $lines[] = '';
            $lines[] = 'FILE REFERENCES';
            $fileSearch = isset($report['file_search']) && is_array($report['file_search']) ? $report['file_search'] : array();
            $lines[] = '- searched files: ' . (isset($fileSearch['searched_files']) ? (int) $fileSearch['searched_files'] : 0);
            $lines[] = '- results: ' . (isset($fileSearch['result_count']) ? (int) $fileSearch['result_count'] : 0) . (!empty($fileSearch['truncated']) ? ' (truncated)' : '');

            if (!empty($fileSearch['results']) && is_array($fileSearch['results']))
            {
                $i = 0;
                foreach ($fileSearch['results'] as $row)
                {
                    $i++;
                    if ($i > 120)
                    {
                        $lines[] = '- ... truncated in text report; see JSON report for full details.';
                        break;
                    }

                    $lines[] = '- /' . (isset($row['path']) ? $row['path'] : '')
                        . ':' . (isset($row['line']) ? $row['line'] : '')
                        . ' needle=' . (isset($row['needle']) ? $row['needle'] : '')
                        . ' snippet=' . (isset($row['snippet']) ? $row['snippet'] : '');
                }
            }

            if (!empty($report['errors']) && is_array($report['errors']))
            {
                $lines[] = '';
                $lines[] = 'ERRORS';
                foreach ($report['errors'] as $error)
                {
                    $lines[] = '- ' . $error;
                }
            }

            $lines[] = '';
            $lines[] = 'Automatic changes performed by this routine:';
            $lines[] = '- Only orphaned published rows in #__sppagebuilder_assets were changed, by setting published = 0.';
            $lines[] = '- No page content, module content, template parameters, cache files, or media files were deleted by this diagnostic routine.';

            return implode("\n", $lines) . "\n";
        }

        protected function getDbo()
        {
            try
            {
                if (class_exists('Joomla\\CMS\\Factory'))
                {
                    return \Joomla\CMS\Factory::getDbo();
                }

                if (class_exists('JFactory'))
                {
                    return \JFactory::getDbo();
                }
            }
            catch (\Exception $e)
            {
                return null;
            }

            return null;
        }

        protected function getTableColumns($table)
        {
            $db = $this->getDbo();

            if ($db === null)
            {
                return array();
            }

            $actual = $this->replaceDbPrefix($table, $db);

            try
            {
                $columns = $db->getTableColumns($actual, false);
            }
            catch (\Exception $e)
            {
                return array();
            }

            if (!is_array($columns))
            {
                return array();
            }

            $normalised = array();

            foreach ($columns as $name => $definition)
            {
                if (is_string($name))
                {
                    $normalised[$name] = true;
                }
            }

            return $normalised;
        }

        protected function replaceDbPrefix($table, $db)
        {
            if (method_exists($db, 'replacePrefix'))
            {
                return $db->replacePrefix($table);
            }

            if (method_exists($db, 'getPrefix'))
            {
                return str_replace('#__', $db->getPrefix(), $table);
            }

            return $table;
        }


        protected function expectedIconfontHtaccess()
        {
            return <<<'HTACCESS'
# SP Page Builder custom icon upload hardening.
# This directory should serve static icon-font assets only.
<IfModule mod_authz_core.c>
    <FilesMatch "\.(?:php[0-9]?|phtml|phar|phps|shtml|cgi|pl)$">
        Require all denied
    </FilesMatch>
</IfModule>
<IfModule !mod_authz_core.c>
    <FilesMatch "\.(?:php[0-9]?|phtml|phar|phps|shtml|cgi|pl)$">
        Deny from all
    </FilesMatch>
</IfModule>
RemoveHandler .php .php2 .php3 .php4 .php5 .php6 .php7 .php8 .phtml .phar .phps .shtml .cgi .pl
RemoveType .php .php2 .php3 .php4 .php5 .php6 .php7 .php8 .phtml .phar .phps .shtml .cgi .pl
HTACCESS;
        }

        protected function isSafeRelativePath($path)
        {
            if (!is_string($path) || $path === '')
            {
                return false;
            }

            $path = str_replace('\\', '/', $path);

            if ($path[0] === '/' || preg_match('#^[a-z]:/#i', $path) || strpos($path, '://') !== false || preg_match('/[\x00-\x1F\x7F]/', $path))
            {
                return false;
            }

            foreach (explode('/', $path) as $part)
            {
                if ($part === '' || $part === '.' || $part === '..')
                {
                    return false;
                }
            }

            return true;
        }

        protected function copyFile($source, $target)
        {
            if (!$this->ensureDirectory(dirname($target)))
            {
                return false;
            }

            $tmp = dirname($target) . '/.' . basename($target) . '.tmp.' . str_replace('.', '', uniqid('', true));

            if (!@copy($source, $tmp))
            {
                return false;
            }

            @chmod($tmp, 0644);

            if (!@rename($tmp, $target))
            {
                @unlink($tmp);
                return false;
            }

            @chmod($target, 0644);
            return true;
        }

        protected function ensureDirectory($path)
        {
            if (is_dir($path))
            {
                return true;
            }

            return @mkdir($path, 0755, true) || is_dir($path);
        }

        protected function getSourcePath($adapter)
        {
            if (is_object($adapter) && method_exists($adapter, 'getParent'))
            {
                $installer = $adapter->getParent();

                if (is_object($installer) && method_exists($installer, 'getPath'))
                {
                    $source = $installer->getPath('source');

                    if (is_string($source) && $source !== '')
                    {
                        return rtrim(str_replace('\\', '/', $source), '/');
                    }
                }
            }

            return rtrim(str_replace('\\', '/', dirname(__FILE__)), '/');
        }

        protected function toRelativePath($path)
        {
            $root = defined('JPATH_ROOT') ? rtrim(str_replace('\\', '/', JPATH_ROOT), '/') : '';
            $path = str_replace('\\', '/', $path);

            if ($root !== '' && strpos($path, $root . '/') === 0)
            {
                return substr($path, strlen($root) + 1);
            }

            return $path;
        }

        protected function message($message, $type = 'message')
        {
            try
            {
                if (class_exists('Joomla\\CMS\\Factory'))
                {
                    \Joomla\CMS\Factory::getApplication()->enqueueMessage($message, $type);
                    return;
                }
            }
            catch (Exception $e)
            {
                // Fall back to echo below.
            }

            echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . "<br>\n";
        }
    }
}

// Legacy Joomla 3.x / 4.0 / 4.1 fallback class names. Joomla 4.2+ / 5 / 6 use the InstallerScriptInterface bridge below.
if (!class_exists('files_sppb_uploadcustomicon_hardeningInstallerScript', false))
{
    class files_sppb_uploadcustomicon_hardeningInstallerScript extends AgonSppbUploadcustomiconHardeningInstallerCore
    {
    }
}

if (!class_exists('FilesSppbUploadcustomiconHardeningInstallerScript', false))
{
    class FilesSppbUploadcustomiconHardeningInstallerScript extends AgonSppbUploadcustomiconHardeningInstallerCore
    {
    }
}

// Joomla 4.2+ / 5 / 6 support. Wrapped in eval so the file remains parse-safe for legacy Joomla 3/PHP stacks.
if (interface_exists('Joomla\\CMS\\Installer\\InstallerScriptInterface'))
{
    if (!class_exists('AgonSppbUploadcustomiconHardeningInstallerScriptBridge', false))
    {
        eval(<<<'PHP'
class AgonSppbUploadcustomiconHardeningInstallerScriptBridge implements \Joomla\CMS\Installer\InstallerScriptInterface
{
    /** @var AgonSppbUploadcustomiconHardeningInstallerCore */
    private $core;

    public function __construct()
    {
        $this->core = new AgonSppbUploadcustomiconHardeningInstallerCore();
    }

    public function install(\Joomla\CMS\Installer\InstallerAdapter $adapter): bool
    {
        return $this->core->install($adapter);
    }

    public function update(\Joomla\CMS\Installer\InstallerAdapter $adapter): bool
    {
        return $this->core->update($adapter);
    }

    public function uninstall(\Joomla\CMS\Installer\InstallerAdapter $adapter): bool
    {
        return $this->core->uninstall($adapter);
    }

    public function preflight(string $type, \Joomla\CMS\Installer\InstallerAdapter $adapter): bool
    {
        return $this->core->preflight($type, $adapter);
    }

    public function postflight(string $type, \Joomla\CMS\Installer\InstallerAdapter $adapter): bool
    {
        return $this->core->postflight($type, $adapter);
    }
}
PHP
        );
    }

    return new AgonSppbUploadcustomiconHardeningInstallerScriptBridge();
}
