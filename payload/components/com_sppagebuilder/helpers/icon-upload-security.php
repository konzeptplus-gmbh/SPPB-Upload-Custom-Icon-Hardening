<?php
/**
 * @package SP Page Builder
 * @license GNU General Public License version 2 or later
 */

defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\Filesystem\File;
use Joomla\CMS\Filesystem\Folder;
use Joomla\CMS\Filesystem\Path;

if (!class_exists('SppbIconUploadSecurity'))
{
    /**
     * Security helper for SP Page Builder custom icon package uploads.
     *
     * This helper intentionally accepts ZIP icon-font packages only. It rejects
     * path traversal, symlink entries, server-executable files, oversized
     * archives, and unsafe destination names before anything is copied into a
     * web-accessible directory.
     */
    final class SppbIconUploadSecurity
    {
        private const MAX_ARCHIVE_FILES = 512;
        private const MAX_ARCHIVE_UNCOMPRESSED_BYTES = 52428800; // 50 MB
        private const MAX_ARCHIVE_ENTRY_BYTES = 10485760; // 10 MB

        private const DANGEROUS_EXTENSIONS = [
            'php', 'php2', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8',
            'phtml', 'phar', 'phps', 'shtml', 'cgi', 'pl', 'py', 'rb',
            'asp', 'aspx', 'asa', 'cer', 'cdx', 'jsp', 'jspx', 'cfm',
            'sh', 'bash', 'ksh', 'zsh', 'cmd', 'bat', 'exe', 'dll', 'so'
        ];

        private const DANGEROUS_FILENAMES = [
            '.htaccess', '.htpasswd', '.user.ini', 'php.ini', 'web.config'
        ];

        private const FONT_FILE_EXTENSIONS = ['woff', 'woff2', 'ttf', 'otf', 'eot', 'svg'];
        private const CSS_FILE_EXTENSIONS = ['css'];

        /**
         * Return a safe upload basename.
         */
        public static function cleanUploadFilename($name)
        {
            $name = str_replace('\\', '/', (string) $name);
            $name = basename($name);

            return File::makeSafe($name);
        }

        /**
         * Validate the raw uploaded package before it is moved anywhere.
         */
        public static function validateUploadedZip(array $file)
        {
            if (!isset($file['name'], $file['tmp_name'], $file['error'], $file['size']))
            {
                return 'Missing upload fields.';
            }

            if ((int) $file['error'] !== UPLOAD_ERR_OK)
            {
                return 'Upload did not complete successfully.';
            }

            $filename = self::cleanUploadFilename($file['name']);

            if ($filename === '' || strtolower(File::getExt($filename)) !== 'zip')
            {
                return 'Only ZIP icon-font packages are accepted.';
            }

            if ((int) $file['size'] <= 0)
            {
                return 'The uploaded file is empty.';
            }

            $tmpName = (string) $file['tmp_name'];

            if (!is_file($tmpName))
            {
                return 'The uploaded temporary file is not readable.';
            }

            if (PHP_SAPI !== 'cli' && !is_uploaded_file($tmpName))
            {
                return 'The file was not received through PHP upload handling.';
            }

            if (!self::hasZipMagic($tmpName))
            {
                return 'The uploaded file is not a ZIP archive.';
            }

            return self::validateZipArchive($tmpName);
        }

        /**
         * Generate a unique temporary ZIP path inside Joomla's configured tmp folder.
         */
        public static function makeTempZipPath($tmpPath)
        {
            $tmpPath = Path::clean((string) $tmpPath);

            if (!Folder::exists($tmpPath))
            {
                Folder::create($tmpPath, 0755);
            }

            try
            {
                $token = bin2hex(random_bytes(12));
            }
            catch (Exception $e)
            {
                $token = str_replace('.', '', uniqid('', true));
            }

            return Path::clean($tmpPath . '/builderCustomIcon_' . $token . '.zip');
        }

        /**
         * Validate a ZIP archive's central directory before extraction.
         *
         * This intentionally uses a small PHP parser instead of ZipArchive so the
         * hardening works on older Joomla/PHP hosts where the zip extension is not
         * enabled. ZIP64 and multi-disk archives are rejected because icon-font
         * packages should be small, ordinary ZIP files.
         */
        public static function validateZipArchive($zipPath)
        {
            $fileSize = @filesize($zipPath);

            if ($fileSize === false || $fileSize < 22)
            {
                return 'The ZIP archive is invalid or corrupt.';
            }

            $handle = @fopen($zipPath, 'rb');

            if ($handle === false)
            {
                return 'The ZIP archive is not readable.';
            }

            $tailLength = min($fileSize, 65557);

            if (fseek($handle, $fileSize - $tailLength) !== 0)
            {
                fclose($handle);
                return 'The ZIP archive is invalid or corrupt.';
            }

            $tail = fread($handle, $tailLength);
            $eocdPosition = strrpos($tail, "PK\x05\x06");

            if ($eocdPosition === false || strlen($tail) < $eocdPosition + 22)
            {
                fclose($handle);
                return 'The ZIP archive is invalid or unsupported.';
            }

            $eocd = unpack(
                'Vsignature/vdisk/vcentralDirectoryDisk/ventriesThisDisk/ventries/VcentralDirectorySize/VcentralDirectoryOffset/vcommentLength',
                substr($tail, $eocdPosition, 22)
            );

            if (!$eocd || $eocd['signature'] !== 0x06054b50)
            {
                fclose($handle);
                return 'The ZIP archive is invalid or corrupt.';
            }

            if ((int) $eocd['disk'] !== 0 || (int) $eocd['centralDirectoryDisk'] !== 0 || (int) $eocd['entriesThisDisk'] !== (int) $eocd['entries'])
            {
                fclose($handle);
                return 'Multi-disk ZIP archives are not accepted.';
            }

            if ((int) $eocd['entries'] < 1)
            {
                fclose($handle);
                return 'The ZIP archive is empty.';
            }

            if ((int) $eocd['entries'] === 0xffff || (int) $eocd['centralDirectorySize'] === 0xffffffff || (int) $eocd['centralDirectoryOffset'] === 0xffffffff)
            {
                fclose($handle);
                return 'ZIP64 archives are not accepted for icon-font uploads.';
            }

            $centralDirectoryOffset = (int) $eocd['centralDirectoryOffset'];
            $centralDirectorySize = (int) $eocd['centralDirectorySize'];

            if ($centralDirectoryOffset < 0 || $centralDirectorySize < 1 || $centralDirectoryOffset + $centralDirectorySize > $fileSize)
            {
                fclose($handle);
                return 'The ZIP archive central directory is invalid.';
            }

            if (fseek($handle, $centralDirectoryOffset) !== 0)
            {
                fclose($handle);
                return 'The ZIP archive central directory is not readable.';
            }

            $processedBytes = 0;
            $fileCount = 0;
            $totalUncompressedBytes = 0;

            while ($processedBytes < $centralDirectorySize)
            {
                $header = fread($handle, 46);

                if (strlen($header) !== 46)
                {
                    fclose($handle);
                    return 'The ZIP archive central directory is truncated.';
                }

                $entry = unpack(
                    'Vsignature/vversionMadeBy/vversionNeeded/vflags/vcompression/vmodifiedTime/vmodifiedDate/Vcrc/VcompressedSize/VuncompressedSize/vnameLength/vextraLength/vcommentLength/vdiskStart/vinternalAttributes/VexternalAttributes/VlocalHeaderOffset',
                    $header
                );

                if (!$entry || $entry['signature'] !== 0x02014b50)
                {
                    fclose($handle);
                    return 'The ZIP archive central directory contains an invalid entry.';
                }

                $nameLength = (int) $entry['nameLength'];
                $extraLength = (int) $entry['extraLength'];
                $commentLength = (int) $entry['commentLength'];

                if ($nameLength < 1 || $nameLength > 4096)
                {
                    fclose($handle);
                    return 'The ZIP archive contains an invalid file name.';
                }

                $entryName = fread($handle, $nameLength);

                if (strlen($entryName) !== $nameLength)
                {
                    fclose($handle);
                    return 'The ZIP archive central directory is truncated.';
                }

                if ($extraLength + $commentLength > 0 && fseek($handle, $extraLength + $commentLength, SEEK_CUR) !== 0)
                {
                    fclose($handle);
                    return 'The ZIP archive central directory is truncated.';
                }

                $processedBytes += 46 + $nameLength + $extraLength + $commentLength;
                $entryName = str_replace('\\', '/', $entryName);

                if (self::isUnsafeArchivePath($entryName))
                {
                    fclose($handle);
                    return 'The ZIP archive contains an unsafe path.';
                }

                if (substr($entryName, -1) === '/')
                {
                    continue;
                }

                if (((int) $entry['flags'] & 1) === 1)
                {
                    fclose($handle);
                    return 'Encrypted ZIP entries are not accepted.';
                }

                if (!in_array((int) $entry['compression'], [0, 8], true))
                {
                    fclose($handle);
                    return 'The ZIP archive uses an unsupported compression method.';
                }

                if (self::isDangerousFileName(basename($entryName)))
                {
                    fclose($handle);
                    return 'The ZIP archive contains a server-executable or server-configuration file.';
                }

                $mode = (((int) $entry['externalAttributes']) >> 16) & 0170000;

                if ($mode === 0120000)
                {
                    fclose($handle);
                    return 'The ZIP archive contains a symbolic link.';
                }

                $fileCount++;

                if ($fileCount > self::MAX_ARCHIVE_FILES)
                {
                    fclose($handle);
                    return 'The ZIP archive contains too many files.';
                }

                $entrySize = (int) $entry['uncompressedSize'];

                if ($entrySize > self::MAX_ARCHIVE_ENTRY_BYTES)
                {
                    fclose($handle);
                    return 'The ZIP archive contains an oversized file.';
                }

                $totalUncompressedBytes += $entrySize;

                if ($totalUncompressedBytes > self::MAX_ARCHIVE_UNCOMPRESSED_BYTES)
                {
                    fclose($handle);
                    return 'The ZIP archive is too large after decompression.';
                }
            }

            fclose($handle);

            if ($fileCount < 1)
            {
                return 'The ZIP archive contains no files.';
            }

            return null;
        }

        /**
         * Validate an extracted tree before selected files are copied into media.
         */
        public static function validateExtractedTree($directory)
        {
            $base = realpath($directory);

            if ($base === false || !is_dir($base))
            {
                return 'The extracted package directory is not readable.';
            }

            $fileCount = 0;
            $totalBytes = 0;
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );

            foreach ($iterator as $item)
            {
                $path = $item->getPathname();
                $realPath = $item->getRealPath();

                if ($realPath === false || !self::isPathInside($base, $realPath))
                {
                    return 'The extracted package contains an unsafe path.';
                }

                if ($item->isLink())
                {
                    return 'The extracted package contains a symbolic link.';
                }

                if ($item->isFile())
                {
                    if (self::isDangerousFileName($item->getBasename()))
                    {
                        return 'The extracted package contains a server-executable or server-configuration file.';
                    }

                    $fileCount++;

                    if ($fileCount > self::MAX_ARCHIVE_FILES)
                    {
                        return 'The extracted package contains too many files.';
                    }

                    $size = (int) $item->getSize();

                    if ($size > self::MAX_ARCHIVE_ENTRY_BYTES)
                    {
                        return 'The extracted package contains an oversized file.';
                    }

                    $totalBytes += $size;

                    if ($totalBytes > self::MAX_ARCHIVE_UNCOMPRESSED_BYTES)
                    {
                        return 'The extracted package is too large.';
                    }
                }
            }

            return null;
        }

        public static function sanitizeIdentifier($value)
        {
            $value = trim((string) $value);

            if ($value === '')
            {
                return '';
            }

            if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $value))
            {
                return '';
            }

            return $value;
        }

        public static function sanitizeCssPrefix($value)
        {
            $value = trim((string) $value);

            if ($value === '')
            {
                return '';
            }

            if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $value))
            {
                return '';
            }

            return $value;
        }

        public static function getAllowedFontExtensions()
        {
            return self::FONT_FILE_EXTENSIONS;
        }

        public static function getAllowedCssExtensions()
        {
            return self::CSS_FILE_EXTENSIONS;
        }

        public static function copyDirectoryAllowList($source, $destination, array $allowedExtensions)
        {
            $sourceReal = realpath($source);

            if ($sourceReal === false || !is_dir($sourceReal))
            {
                return false;
            }

            $destination = Path::clean($destination);

            if (!Folder::exists($destination) && !Folder::create($destination, 0755))
            {
                return false;
            }

            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($sourceReal, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );

            foreach ($iterator as $item)
            {
                if ($item->isLink())
                {
                    return false;
                }

                $itemPath = $item->getPathname();
                $relativePath = substr($itemPath, strlen($sourceReal) + 1);
                $relativePath = str_replace('\\', '/', $relativePath);

                if (self::isUnsafeArchivePath($relativePath))
                {
                    return false;
                }

                $target = Path::clean($destination . '/' . $relativePath);

                if ($item->isDir())
                {
                    if (!Folder::exists($target) && !Folder::create($target, 0755))
                    {
                        return false;
                    }

                    continue;
                }

                if (!$item->isFile())
                {
                    continue;
                }

                if (self::isDangerousFileName($item->getBasename()))
                {
                    return false;
                }

                $ext = strtolower(File::getExt($item->getBasename()));

                if (!in_array($ext, $allowedExtensions, true))
                {
                    continue;
                }

                $targetDirectory = dirname($target);

                if (!Folder::exists($targetDirectory) && !Folder::create($targetDirectory, 0755))
                {
                    return false;
                }

                if (!File::copy($itemPath, $target))
                {
                    return false;
                }
            }

            return true;
        }

        public static function copyFileAllowList($source, $destination, array $allowedExtensions)
        {
            $sourceReal = realpath($source);

            if ($sourceReal === false || !is_file($sourceReal))
            {
                return false;
            }

            if (self::isDangerousFileName(basename($sourceReal)))
            {
                return false;
            }

            $ext = strtolower(File::getExt($sourceReal));

            if (!in_array($ext, $allowedExtensions, true))
            {
                return false;
            }

            $destination = Path::clean($destination);
            $destinationDirectory = dirname($destination);

            if (!Folder::exists($destinationDirectory) && !Folder::create($destinationDirectory, 0755))
            {
                return false;
            }

            return File::copy($sourceReal, $destination);
        }

        /**
         * Drop best-effort no-execution protection in the custom icon web folder.
         */
        public static function writeNoExecProtection($rootPath)
        {
            $rootPath = Path::clean($rootPath);

            if (!Folder::exists($rootPath) && !Folder::create($rootPath, 0755))
            {
                return false;
            }

            $htaccess = <<<HTACCESS
# SP Page Builder custom icon upload hardening.
# This directory should serve static icon-font assets only.
<IfModule mod_authz_core.c>
    <FilesMatch "\\.(?:php[0-9]?|phtml|phar|phps|shtml|cgi|pl)$">
        Require all denied
    </FilesMatch>
</IfModule>
<IfModule !mod_authz_core.c>
    <FilesMatch "\\.(?:php[0-9]?|phtml|phar|phps|shtml|cgi|pl)$">
        Deny from all
    </FilesMatch>
</IfModule>
RemoveHandler .php .php2 .php3 .php4 .php5 .php6 .php7 .php8 .phtml .phar .phps .shtml .cgi .pl
RemoveType .php .php2 .php3 .php4 .php5 .php6 .php7 .php8 .phtml .phar .phps .shtml .cgi .pl
HTACCESS;

            return File::write($rootPath . '/.htaccess', $htaccess);
        }

        public static function isPathInside($base, $path)
        {
            $base = rtrim(str_replace('\\', '/', Path::clean($base)), '/') . '/';
            $path = rtrim(str_replace('\\', '/', Path::clean($path)), '/');

            if (DIRECTORY_SEPARATOR === '\\')
            {
                $base = strtolower($base);
                $path = strtolower($path);
            }

            return strpos($path . '/', $base) === 0;
        }

        private static function hasZipMagic($path)
        {
            $handle = @fopen($path, 'rb');

            if ($handle === false)
            {
                return false;
            }

            $bytes = fread($handle, 4);
            fclose($handle);

            return in_array($bytes, ["PK\x03\x04", "PK\x05\x06", "PK\x07\x08"], true);
        }

        private static function isUnsafeArchivePath($path)
        {
            $path = str_replace('\\', '/', (string) $path);

            if ($path === '' || strpos($path, "\0") !== false)
            {
                return true;
            }

            if (preg_match('/[\x00-\x1F\x7F]/', $path))
            {
                return true;
            }

            if ($path[0] === '/' || preg_match('#^[A-Za-z]:/#', $path) || strpos($path, '://') !== false)
            {
                return true;
            }

            $trimmed = trim($path, '/');

            if ($trimmed === '')
            {
                return true;
            }

            foreach (explode('/', $trimmed) as $part)
            {
                if ($part === '' || $part === '.' || $part === '..')
                {
                    return true;
                }
            }

            return false;
        }

        private static function isDangerousFileName($basename)
        {
            $basename = strtolower((string) $basename);

            if ($basename === '')
            {
                return true;
            }

            if (in_array($basename, self::DANGEROUS_FILENAMES, true))
            {
                return true;
            }

            foreach (self::DANGEROUS_EXTENSIONS as $extension)
            {
                if (preg_match('/\.' . preg_quote($extension, '/') . '(?:\.|$)/i', $basename))
                {
                    return true;
                }
            }

            return false;
        }
    }
}
