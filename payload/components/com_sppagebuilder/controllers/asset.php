<?php
/**
 * @package SP Page Builder
 * @author JoomShaper http://www.joomshaper.com
 * @copyright Copyright (c) 2010 - 2025 JoomShaper
 * @license http://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or later
 */

// No direct access
defined('_JEXEC') or die('Restricted access');

use Joomla\Archive\Archive;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Filesystem\File;
use Joomla\CMS\Filesystem\Folder;
use Joomla\CMS\Filesystem\Path;
use Joomla\CMS\Helper\MediaHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;

require_once JPATH_ROOT . '/components/com_sppagebuilder/helpers/assets-css-parser.php';
require_once JPATH_ROOT . '/components/com_sppagebuilder/helpers/icon-upload-security.php';
/**
 * Asset Controller class
 *
 * @since 4.0.0
 */
class SppagebuilderControllerAsset extends FormController
{

	public function __construct($config = [])
	{
		parent::__construct($config);

		$user = Factory::getUser();
		$authorised = $user->authorise('core.admin', 'com_sppagebuilder') || $user->authorise('core.manage', 'com_sppagebuilder');

		if (!$authorised)
		{
			$response['message'] = Text::_('COM_SPPAGEBUILDER_EDITOR_ADMIN_ACCESS_REQUIRED');
			$this->sendResponse($response, 403, true);
		}

		if (!$user->id)
		{
			$response['message'] = Text::_('COM_SPPAGEBUILDER_EDITOR_LOGIN_SESSION_EXPIRED');
			$this->sendResponse($response, 401, true);
		}

		if (!Session::checkToken())
		{
			$response['message'] = Text::_('COM_SPPAGEBUILDER_EDITOR_SESSION_MISMATCHED');
			$this->sendResponse($response, 403, true);
		}
	}


    /**
     * Upload Custom Icons.
     *
     * @return void
     * @since 4.0.0
     */
    public function uploadCustomIcon()
    {
        $model = $this->getModel();
        $input = Factory::getApplication()->input;
        $customIcon = $input->files->get('custom_icon', null);

        // Tmp path
        $tmp_path = Factory::getConfig()->get('tmp_path');

        // Root path
        $rootPath = JPATH_ROOT . '/media/com_sppagebuilder/assets/iconfont/';
        $rootUrl = 'media/com_sppagebuilder/assets/iconfont/';
        $report = array();

        if ($input->getMethod() !== 'POST')
        {
            $report['status'] = false;
            $report['output'] = Text::_('COM_SPPAGEBUILDER_EDITOR_METHOD_NOT_ALLOWED');
            $report['message'] = Text::_('COM_SPPAGEBUILDER_EDITOR_METHOD_NOT_ALLOWED');
            $this->sendResponse($report, 405, true);
        }

        if (empty($customIcon) || !is_array($customIcon))
        {
            $report['status'] = false;
            $report['output'] = Text::_('COM_SPPAGEBUILDER_MEDIA_MANAGER_UPLOAD_FAILED');
            $report['message'] = Text::_('COM_SPPAGEBUILDER_MEDIA_MANAGER_UPLOAD_FAILED');
            $this->sendResponse($report, 400, true);
        }

        $params = ComponentHelper::getParams('com_media');
        $contentLength = isset($_SERVER['CONTENT_LENGTH']) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
        $mediaHelper = new MediaHelper;
        $postMaxSize = $mediaHelper->toBytes(ini_get('post_max_size'));
        $memoryLimit = $mediaHelper->toBytes(ini_get('memory_limit'));

        // Check for the total size of post back data before reading the archive.
        if (($postMaxSize > 0 && $contentLength > $postMaxSize) || ($memoryLimit != -1 && $contentLength > $memoryLimit))
        {
            $report['status'] = false;
            $report['output'] = Text::_('COM_SPPAGEBUILDER_MEDIA_MANAGER_MEDIA_TOTAL_SIZE_EXCEEDS');
            $report['message'] = Text::_('COM_SPPAGEBUILDER_MEDIA_MANAGER_MEDIA_TOTAL_SIZE_EXCEEDS');
            $this->sendResponse($report, 400, true);
        }

        $uploadMaxSize = $params->get('upload_maxsize', 0) * 1024 * 1024;
        $uploadMaxFileSize = $mediaHelper->toBytes(ini_get('upload_max_filesize'));

        if ((int) $customIcon['error'] === UPLOAD_ERR_INI_SIZE || ($uploadMaxSize > 0 && (int) $customIcon['size'] > $uploadMaxSize) || ($uploadMaxFileSize > 0 && (int) $customIcon['size'] > $uploadMaxFileSize))
        {
            $report['status'] = false;
            $report['output'] = Text::_('COM_SPPAGEBUILDER_MEDIA_MANAGER_MEDIA_LARGE');
            $report['message'] = Text::_('COM_SPPAGEBUILDER_MEDIA_MANAGER_MEDIA_LARGE');
            $this->sendResponse($report, 400, true);
        }

        $uploadValidationError = SppbIconUploadSecurity::validateUploadedZip($customIcon);

        if ($uploadValidationError !== null)
        {
            $report['status'] = false;
            $report['output'] = Text::_('COM_SPPAGEBUILDER_MEDIA_MANAGER_FILE_NOT_SUPPORTED');
            $report['message'] = Text::_('COM_SPPAGEBUILDER_MEDIA_MANAGER_FILE_NOT_SUPPORTED');
            $this->sendResponse($report, 400, true);
        }

        // Check and protect the root path before writing any public files.
        if (!Folder::exists($rootPath) && !Folder::create($rootPath, 0755))
        {
            $report['status'] = false;
            $report['output'] = Text::_('COM_SPPAGEBUILDER_MEDIA_MANAGER_UPLOAD_FAILED');
            $report['message'] = Text::_('COM_SPPAGEBUILDER_MEDIA_MANAGER_UPLOAD_FAILED');
            $this->sendResponse($report, 500, true);
        }

        SppbIconUploadSecurity::writeNoExecProtection($rootPath);

        // Get file name and file extension.
        $name = File::stripExt(SppbIconUploadSecurity::cleanUploadFilename($customIcon['name']));
        $report['name'] = $name;
        $tmp_src = $customIcon['tmp_name'];
        $valid_icon = false;
        $zip_file = SppbIconUploadSecurity::makeTempZipPath($tmp_path);
        $extract = null;

        // Move the uploaded file into a unique temporary path. Do not pass allowUnsafe=true.
        if (File::upload($tmp_src, $zip_file, false, false))
        {
            $zipValidationError = SppbIconUploadSecurity::validateZipArchive($zip_file);

            if ($zipValidationError === null)
            {
                $extract = $this->unpack($zip_file);
            }

            if ($extract)
            {
                $extract_path = $extract['dir'];
                $extractValidationError = SppbIconUploadSecurity::validateExtractedTree($extract['extractdir']);

                if ($extractValidationError === null)
                {
                    // IcoFont
                    if (File::exists($extract_path . '/fonts/icofont.woff') && File::exists($extract_path . '/icofont.css') && File::exists($extract_path . '/icofont.min.css'))
                    {
                        $targetPath = $rootPath . '/icofont';

                        if (SppbIconUploadSecurity::isPathInside($rootPath, $targetPath))
                        {
                            if (Folder::exists($targetPath))
                            {
                                Folder::delete($targetPath);
                            }

                            Folder::create($targetPath, 0755);

                            $fontsCopied = SppbIconUploadSecurity::copyDirectoryAllowList(
                                $extract_path . '/fonts',
                                $targetPath . '/fonts',
                                SppbIconUploadSecurity::getAllowedFontExtensions()
                            );
                            $cssCopied = SppbIconUploadSecurity::copyFileAllowList(
                                $extract_path . '/icofont.css',
                                $targetPath . '/icofont.css',
                                SppbIconUploadSecurity::getAllowedCssExtensions()
                            );
                            $minCssCopied = SppbIconUploadSecurity::copyFileAllowList(
                                $extract_path . '/icofont.min.css',
                                $targetPath . '/icofont.min.css',
                                SppbIconUploadSecurity::getAllowedCssExtensions()
                            );

                            if ($fontsCopied && $cssCopied && $minCssCopied && File::exists($targetPath . '/icofont.css'))
                            {
                                $css = file_get_contents($targetPath . '/icofont.css');

                                $name = 'icofont';
                                $title = 'IcoFont';
                                $assets = SppbAssetCssParser::getClassName($css, 'icofont');
                                $css_path = $rootUrl . 'icofont/icofont.min.css';

                                $valid_icon = true;
                            }
                        }
                    }
                    // custom font
                    elseif (File::exists($extract_path . '/config.json') || File::exists($extract_path . '/selection.json'))
                    {
                        if (File::exists($extract_path . '/selection.json'))
                        {
                            // Icomoon
                            $config = json_decode(file_get_contents($extract_path . '/selection.json'));
                            $fontFamily = isset($config->preferences->fontPref->metadata->fontFamily) ? SppbIconUploadSecurity::sanitizeIdentifier($config->preferences->fontPref->metadata->fontFamily) : '';
                            $prefix = isset($config->preferences->fontPref->prefix) ? SppbIconUploadSecurity::sanitizeCssPrefix($config->preferences->fontPref->prefix) : '';
                            $font_path = 'fonts';
                            $font_css = 'style.css';
                        }
                        else
                        {
                            // Fontello
                            $config = json_decode(file_get_contents($extract_path . '/config.json'));

                            if (File::exists($extract_path . '/font/fontello.woff') && File::exists($extract_path . '/css/fontello.css'))
                            {
                                $fontFamily = 'fontello';
                                $prefix = isset($config->css_prefix_text) ? SppbIconUploadSecurity::sanitizeCssPrefix($config->css_prefix_text) : 'icon-';
                                $font_path = 'font';
                                $font_css = 'css/fontello.css';
                            }
                            else
                            {
                                $fontFamily = isset($config->name) ? SppbIconUploadSecurity::sanitizeIdentifier($config->name) : '';
                                $prefix = isset($config->css_prefix_text) ? SppbIconUploadSecurity::sanitizeCssPrefix($config->css_prefix_text) : '';
                                $font_path = 'font';
                                $font_css = 'css/' . $fontFamily . '.css';
                            }
                        }

                        if ($fontFamily && $prefix && Folder::exists($extract_path . '/' . $font_path) && File::exists($extract_path . '/' . $font_css))
                        {
                            $targetPath = $rootPath . '/' . $fontFamily;

                            if (SppbIconUploadSecurity::isPathInside($rootPath, $targetPath))
                            {
                                if (Folder::exists($targetPath))
                                {
                                    Folder::delete($targetPath);
                                }

                                Folder::create($targetPath, 0755);

                                $fontsCopied = SppbIconUploadSecurity::copyDirectoryAllowList(
                                    $extract_path . '/' . $font_path,
                                    $targetPath . '/' . $font_path,
                                    SppbIconUploadSecurity::getAllowedFontExtensions()
                                );
                                $cssCopied = SppbIconUploadSecurity::copyFileAllowList(
                                    $extract_path . '/' . $font_css,
                                    $targetPath . '/' . $font_css,
                                    SppbIconUploadSecurity::getAllowedCssExtensions()
                                );

                                if ($fontsCopied && $cssCopied && File::exists($targetPath . '/' . $font_css))
                                {
                                    $css = file_get_contents($targetPath . '/' . $font_css);

                                    $name = $fontFamily;
                                    $title = $fontFamily == 'icomoon' ? 'IcoMoon' : ucfirst($fontFamily);

                                    if (File::exists($extract_path . '/selection.json'))
                                    {
                                        $assets = SppbAssetCssParser::getClassName($css, rtrim($prefix, '-'), true);
                                    }
                                    else
                                    {
                                        $assets = SppbAssetCssParser::getClassName($css, rtrim($prefix, '-'));
                                    }

                                    $css_path = $rootUrl . $fontFamily . '/' . $font_css;

                                    $valid_icon = true;
                                }
                            }
                        }
                    }
                }
            }
        }

        if (File::exists($zip_file))
        {
            File::delete($zip_file);
        }

        if (is_array($extract) && isset($extract['extractdir']) && Folder::exists($extract['extractdir']))
        {
            Folder::delete($extract['extractdir']);
        }

        // Valid upload.
        if ($valid_icon)
        {
            $assetData = [
                'type' => 'iconfont',
                'name' => $name,
                'title' => $title,
                'assets' => $assets,
                'css_path' => $css_path,
                'created' => Factory::getDate()->toSql(),
                'created_by' => Factory::getUser()->id,
                'published' => 1,
                'access' => 1
            ];

            $newIcon = $model->insertAsset($assetData);

            $report['data'] = $newIcon;
            $report['status'] = true;
            $report['output'] = Text::_('COM_SPPAGEBUILDER_MEDIA_MANAGER_UPLOAD_DONE');
            $this->sendResponse($report);
        }

        $report['status'] = false;
        $report['output'] = Text::_('COM_SPPAGEBUILDER_MEDIA_MANAGER_FILE_NOT_SUPPORTED');
        $report['message'] = Text::_('COM_SPPAGEBUILDER_MEDIA_MANAGER_FILE_NOT_SUPPORTED');
        $this->sendResponse($report, 400, true);
    }

    public function getIconProviders()
    {
        $model = $this->getModel();
        $report = $model->getAssetProviders();
        echo json_encode($report);
        die();
    }

    public function loadIcons()
    {
        $input 	= Factory::getApplication()->input;
        $name 	= $input->json->get('name', NULL, 'STRING');
        $title  = $input->json->get('title', NULL, 'STRING');

        $rootPath = Uri::base(true) . '/media/com_sppagebuilder/assets/iconfont/';
        $report = array();

        $css = $rootPath . $name . '/' . $name . '.css';

        $model = $this->getModel();
        $assets = $model->getIconList($name);
        $report['iconList'] = $assets;
        $report['css'] = $css;

        echo json_encode($report);
        die();

    }

    /**
     * Unpacks a file and verifies it as a icofont package
     * Supports .gz .tar .tar.gz and .zip
     *
     * @param   string   $fontPackage    The uploaded icon font package file
     * @param     string     $name    File name.
     * @return  boolean  boolean false on failure
     *
     * @since   4.0.0
     */
    private static function unpack($packageFilename)
	{
		// Path to the archive
		$archivename = $packageFilename;

		// Temporary folder to extract the archive into
		$tmpdir = uniqid('builderCustomIcon_');

		// Clean the paths to use for archive extraction
		$extractdir = Path::clean(dirname($packageFilename) . '/' . $tmpdir);
		$archivename = Path::clean($archivename);

		// Do the unpacking of the archive
		try
		{
			$archive = new Archive(array('tmp_path' => Factory::getConfig()->get('tmp_path')));
			$extract = $archive->extract($archivename, $extractdir);
		}
		catch (\Exception $e)
		{
			return false;
		}

		if (!$extract)
		{
			return false;
		}

		/*
		 * Let's set the extraction directory and package file in the result array so we can
		 * cleanup everything properly later on.
		 */
		$retval['extractdir'] = $extractdir;
		$retval['packagefile'] = $archivename;

		/*
		 * Try to find the correct install directory.  In case the package is inside a
		 * subdirectory detect this and set the install directory to the correct path.
		 *
		 * List all the items in the installation directory.  If there is only one, and
		 * it is a folder, then we will set that folder to be the installation folder.
		 */
		$dirList = array_merge((array) Folder::files($extractdir, ''), (array) Folder::folders($extractdir, ''));

		if (count($dirList) === 1)
		{
			if (Folder::exists($extractdir . '/' . $dirList[0]))
			{
				$extractdir = Path::clean($extractdir . '/' . $dirList[0]);
			}
		}

		/*
		 * We have found the install directory so lets set it and then move on
		 * to detecting the extension type.
		 */
		$retval['dir'] = $extractdir;

        return $retval;
	}

	/**
	 * Send JSON Response to the client.
	 *
	 * @param	array	$response	The response array or data.
	 * @param	int		$statusCode	The status code of the HTTP response.
	 * @param	bool	$error		True to mark the JSON response as an error.
	 *
	 * @return	void
	 * @since	4.0.0
	 */
	private function sendResponse($response, int $statusCode = 200, bool $error = false) : void
	{
		$app = Factory::getApplication();
		$app->setHeader('status', $statusCode, true);
		$app->sendHeaders();
		echo new JsonResponse($response, null, $error);
		$app->close();
	}
}
