<?php
/**
 * File manager for the admin panel of MV framework.
 * Manages files and directories, including cleaning up obsolete files.
 * The root directory is /userfiles/.
 */
class Filemanager
{
	/**
	 * Paginator object to split list of files into single pages.
	 * @var Paginator
	 */ 
	public ?Paginator $pagination;
		
	/**
	 * Current user object of admin panel to check the rights to manage files.
	 * @var User
	 */ 
	public ?User $user;

	/**
	 * Current filesystem path we show the files from.
	 * @var string
	 */ 
	protected ?string $path = null;
	
	/**
	 * CSRF token from AdminPanel core class.
	 * @var string
	 */ 
	private ?string $token = null;

	/**
	 * Total number of items in the current directory, including directories and '..' (but not '.').
	 * @var int
	 */ 
	protected int $total = 0;

	/**
	 * Limit of files to process during the one run of cleanup.
	 * @var int
	 */ 
	private static int $cleanup_limit = 10000;

	/**
	 * Processed files of current cleanup step.
	 * @var mixed can have int or string value
	 */
	private static int|string $cleanup_count = 0;

	/**
	 * Files and directories to protect.
	 * @var array
	 */
	private const FORBIDDEN_FILES = ['tmp', 'cache', 'database'];

	/**
	 * Shows if we are currently at the root allowed derectory.
	 * @var bool
	 */
	private bool $in_root = true;

	public function __construct()
	{
		if(Registry::get('BootFromCLI'))
			return;
		
		Session::start('admin_panel');		
		$data = Session::get('file_manager', []);
		$data['path'] ??= Registry::get('FilesPath');
		$data['cache'] ??= [];

		$regexp = Service::prepareRegularExpression(Registry::get('FilesPath'));
		$path = $data['path'];
		$match = preg_match('/^'.$regexp.'/ui', $path);

		if(!$match || $path === '/' || strpos($path, '..') !== false || !is_dir($path))
			$path = $data['path'] = Registry::get('FilesPath');
		
		foreach(self::FORBIDDEN_FILES as $forbidden)
			if(realpath($path) == realpath(Registry::get('FilesPath').$forbidden))
			{
				$path = $data['path'] = Registry::get('FilesPath');
				break;
			}

		$this -> in_root = realpath(Registry::get('FilesPath')) === realpath($path);

		$data['path'] = $this -> path = preg_replace('/\/$/', '', $path);
		$limit = AdminPanel::getPaginationLimit();
		$this -> total = $this -> countFilesInDirectory($this -> path);

		if($this -> in_root && $this -> total > 0)
			$this -> total --;

		$this -> pagination = new Paginator($this -> total, $limit);
		
		Session::set('file_manager', $data);
	}

	public function setUser(User $user)
	{ 
		$this -> user = $user;
		return $this;
	}
	
	public function setToken(string $token)
	{
		$this -> token = $token;
		return $this;
	}

	static public function setCleanupLimit(int $limit)
	{
		self::$cleanup_limit = $limit;
	}

	static public function getCleanupLimit(): int
	{
		return self::$cleanup_limit;
	}

	private function getCacheDataForDirectory(string $directory)
	{
		if(!is_dir($directory))
			return null;

		$data = Session::get('file_manager');
		$key = Service::fastHash(realpath($directory));

		if(isset($data['cache'][$key]) && time() <= $data['cache'][$key]['until'])
			return $data['cache'][$key];

		$data['cache'][$key] = [
			'count_files' => $this -> countFilesInDirectory($directory) - 1,
			'total_size' => $this -> defineFolderSize($directory),
			'until' => time() + 600
		];

		Session::set('file_manager', $data);

		return $data['cache'][$key];
	}

	public function displayCurrentPath()
	{
		$path = Service::removeFileRoot($this -> path);
		$parts = explode('/', $path);
		$data = [];

		if(count($parts) > 1)
		{
			$next = [];

			foreach($parts as $part)
			{
				$next[] = $part;
				$data[$part] = implode('/', $next);
			}
		}
		else
			return '<span class="slash">/</span><span>'.$parts[0].'</span>';

		$html = [];

		foreach($data as $name => $folder)
		{
			if((count($html) + 1) == count($parts))
			{
				$html[] = '<span>'.$name.'</span>';
				break;
			}

			$html[] = "<a href=\"?view=filemanager&navigation=".urlencode($folder)."\">".$name."</a>";
		}

		return '<span class="slash">/</span>'.implode('<span class="slash">/</span>', $html);
	}

	/* Navigation */

	/**
	 * Canges current filesystem path stored in session.
	 * @param string $path clicked folder or back action
	 * @return bool true is success
	 */
	public function navigate(string $path): bool
	{
		$path = trim($path);
		$data = Session::get('file_manager');
		$current_path = $data['path'];

		if($path === 'back')
		{
			if($this -> in_root)
				return false;
						
			$back = realpath($current_path.'/..');

			if($back !== false)
			{				
				$data['path'] = str_replace('\\', '/', $back);
				Session::set('file_manager', $data);

				return true;
			}
		}
		else if(preg_match('/^folder-/', $path))
		{
			$folder = preg_replace('/^folder-/', '', $path);

			if($folder == '' || preg_match('/[\.`\/\\\]+/', $folder) || !is_dir($this -> path.'/'.$folder))
				return false;

			$data['path'] .= '/'.$folder;
			Session::set('file_manager', $data);

			return true;
		}
		else if(preg_match('/^userfiles/', $path))
		{
			if($this -> in_root || preg_match('/[\.`]+/', $path))
				return false;
			
			$path = Registry::get('FilesPath').preg_replace('/^userfiles\/?/', '', urldecode($path));
			
			if(realpath($path) !== false && is_dir($path))
			{
				$data['path'] = str_replace('\\', '/', $path);
				Session::set('file_manager', $data);

				return true;
			}
		}

		return false;
	}

	/**
	 * Selects files and folders to display according to rules and pagination.
	 * @return array files and folders to display
	 */
	public function prepareFilesForDisplay(): array
	{
		clearstatcache();

		if(false === $descriptor = $this -> openDirectory($this -> path))
			return [];

		$pagination = $this -> pagination -> getState();
		$count = 0;
		$result = [];
		
		if(!$this -> in_root)
		{
			if($pagination['page'] == 1)
				$result = ['..'];

			$count = 1;
		}

		while(false !== ($file = readdir($descriptor)))
			if($file !== '.' && $file !== '..' && is_dir($this -> path.'/'.$file))
				{
					if($count >= $pagination['item_from'] && $count <= $pagination['item_to'])
						$result[$count] = $this -> path.'/'.$file;

					$count ++;
				}

		rewinddir($descriptor);

		while(false !== ($file = readdir($descriptor)))
			if($file !== '.' && $file !== '..' && is_file($this -> path.'/'.$file))
				{
					if($count >= $pagination['item_from'] && $count <= $pagination['item_to'])
						$result[$count] = $this -> path.'/'.$file;

					if( ++ $count > $pagination['item_to'])
						break;
				}

		closedir($descriptor);

		return $result;
	}

	/**
	 * Shows the list of all files / folders in directory, according to pagination.
	 * @return string html markup
	 */
	public function display(array $files): string
	{
		clearstatcache();
		self::cleanTemporaryFiles(['filemanager'], 600);

		$html = '';
		$images_types = Registry::get('AllowedImages');
		$all_types = Registry::get('AllowedFiles');
		$tmp = Registry::get('FilesPath').'tmp';
		$imager = new Imager();
		$img_max_weight = 1024 * 1024 * 3;
		$secret = Registry::get('SecretCode');
		$highlight = Session::get('highlight', '');
		$can_delete = $this -> user -> checkModelRights('filemanager', 'delete');
		
		foreach($files as $file)
		{
			if($file === '..')
				$size = 0;
			else
				$size = is_dir($file) ? $this -> getCacheDataForDirectory($file)['total_size'] : filesize($file);

			$params = '-';
			$disable = false;
			$href = Service::removeDocumentRoot($file);
			
			$identity = [
				'type' => '',
				'path' => $file,
				'token' => Service::fastHash(filemtime($file).$file.$secret)
			];

			if(is_dir($file) && $file !== '..')
			{
				if(in_array(basename($file), self::FORBIDDEN_FILES))
					$disable = true;

				$total_in = $this -> getCacheDataForDirectory($file)['count_files'];
				
				if($total_in > 0)
					$params = I18n::locale('number-files', ['number' => $total_in, 'files' => '*number']);

				$identity['type'] = 'directory';
			}
			else if(is_file($file))
			{
				$extension = Service::getExtension($file);

				if(!in_array($extension, $all_types) || preg_match('/^\.[^\.]+/', $file))
					$disable = true;
				else
				{
					if(in_array($extension, $images_types))
					{
						if($extension === 'svg')
						{
							$thumb = Service::removeDocumentRoot($file);
							$params = "<img class=\"svg-image\" src=\"".$thumb."\" alt=\"".basename($file)."\" />\n";
						}
						else if(filesize($file) <= $img_max_weight)
						{
							$tmp_file = $tmp.'/'.Service::fastHash($file).'.'.$extension;
							copy($file, $tmp_file);
							$thumb = $imager -> compress($tmp_file, 'filemanager', 60, 60);
							self::deleteFile($tmp_file);

							if($thumb)
								$params = "<img src=\"".$thumb."\" alt=\"".basename($thumb)."\" />\n";
						}

						if(strpos($params, '<img ') !== false)
						{
							$params = "<div>\n<a target=\"_blank\" href=\"".$href."\">".$params."</a>\n";
							
							if(Service::checkImageFile($file) && $dimentions = @getimagesize($file))
								$params .= "<div>".$dimentions[0].' x '.$dimentions[1]." px</div>\n";

							$params .= "</div>\n";
						}
					}

					$identity['type'] = 'file';
				}
			}

			$css = $file === '..' ? 'back' : '';
			$css = is_dir($file) && $file !== '..' ? 'folder' : $css;
			$css .= $disable ? ' disabled' : '';
			$css .= $highlight === $file ? ' moved-line' : '';

			$html .= "<tr".($css ? ' class="'.$css.'"' : '').">\n";
			$html .= "<td class=\"name\">";

			if($file === '..')
				$html .= "<a href=\"?view=filemanager&navigation=back\"> .. ".mb_strtolower(I18n::locale('back'))."</a>";
			else if($disable)
				$html .= basename($file);
			else if(is_dir($file))
				$html .= "<a href=\"?view=filemanager&navigation=folder-".urlencode(basename($href))."\">".basename($file)."</a>";
			else
				$html .= "<a target=\"_blank\" href=\"".$href."\">".basename($file)."</a>";

			$html .= "</td>\n";				
			
			$html .= "<td>".(($file === '..' || !$size) ? '-' : I18n::convertFileSize($size))."</td>\n";			
			$html .= "<td class=\"params\">".$params."</td>\n";
			$html .= "<td>".I18n::timestampToDate(filemtime($file))."</td>\n";

			if(is_dir($file) && count(scandir($file)) > 2 || !is_writable($file))
				$disable = true;

			if($file !== '..')
			{
				$identity = Service::encodeBase64(json_encode($identity));
				$type = is_file($file) ? 'is-file' : 'is-folder';
				$css = '';

				if($disable || !$can_delete || !is_writable($file))
				{
					$css = ' disabled';
					$identity = '';
				}

				$html .= "<td class=\"operations\"><div class=\"actions\">";
				$html .= "<a class=\"single-action action-delete ".$type.$css."\"";
				$html .= " data=\"".$identity."\"></a></div></td>\n";
			}
			else
				$html .= "<td></td>\n";
			
			$html .= "</tr>\n";
		}

		Session::remove('highlight');

		return $html;
	}

	/* Actions in admin panel */

	/**
	 * Uploads a file using FileModelElement functions.
	 * @param string $name field name in $_FILES array
	 */
	public function uploadFile(string $name)
	{
		$folder = Service::removeFileRoot($this -> path);
		$folder = preg_replace('/^\/?userfiles\/?/', '', $folder);
		$object = new FileModelElement('File', 'file', $name, ['files_folder' => $folder]);

		if(null !== $file = Http::getSingleUploadedFile($name))
			$object -> setUploadedFileData($file) -> validate() -> moveUploadedFileIntoTmpDirectory();

		$result = ['success' => false, 'message' => ''];
		$uploaded = $object -> getValue();

		if(is_null($uploaded) || !is_file($uploaded))
		{
			if($object -> getError())
				$result['message'] = Model::processErrorText(['File', $object -> getError()], $object);

			return $result;
		}

		$file_name = preg_replace('/^(.+)\-\w{32}\-\w{5}(\.\w+)$/', '$1$2', basename($uploaded));

		if(file_exists($this -> path.'/'.$file_name))
		{
			$result['message'] = I18n::locale('file-exists');
			return $result;
		}

		if('' !== $object -> saveUploadedFile(Filemanager::class))
		{
			$result = [
				'success' => true,
				'message' => I18n::locale('file-uploaded')
			];

			Session::set('highlight', $this -> path.'/'.$object -> getProperty('file_name'));
		}

		return $result;
	}

	/**
	 * Creates a new folder (directory) in current directory.
	 */
	public function createFolder(string $name): array
	{
		$name = trim(strval($name));
		$result = ['success' => false, 'message' => ''];
		
		if($name === '' || $name === '/')
			return $result;

		if(preg_match("/[^\w\-\s]/ui", $name))
		{
			$result['message'] = I18n::locale('bad-folder-name');
			return $result;
		}
		
		if(file_exists($this -> path.'/'.$name))
		{
			$result['message'] = I18n::locale('folder-exists');
			return $result;
		}

		if(self::createDirectory($this -> path.'/'.$name))
		{
			$result = [
				'success' => true,
				'message' => I18n::locale('folder-created')
			];

			Session::set('highlight', $this -> path.'/'.$name);
		}

		return $result;
	}

	/**
	 * Common delete processor for files and folders.
	 * @param string $target packed identifier
	 */
	public function deleteAction(string $target)
	{
		$result = ['success' => false, 'message' => ''];
		$target = json_decode(Service::decodeBase64($target), true);

		if(!is_array($target) || !isset($target['path']))
			return $result;

		$in_path = $this -> path.'/'.basename($target['path']);
		$token = Service::fastHash(filemtime($target['path']).$target['path'].Registry::get('SecretCode'));

		if(!file_exists($target['path']) || $target['token'] !== $token || $in_path !== $target['path'])
			return $result;

		if(!is_writable($target['path']))
			$result['message'] = I18n::locale('no-rights');
		else
		{
			if($target['type'] === 'file')
				$result['success'] = $this -> deleteFile($target['path']);
			else if($target['type'] === 'directory')
				$result['success'] = $this -> deleteFolder($target['path']);

			$key = $result['success'] ? 'done-delete' : 'not-deleted';
			$result['message'] = I18n::locale($key);		
		}

		return $result;
	}

	/**
	 * Deletes folder in current directory.
	 */
	static public function deleteFolder(string $path): bool
	{
		return self::removeFileOrDirectory($path);
	}

	/**
	 * Deletes the one file in current directory.	
	 */
	static public function deleteFile(string $path): bool
	{
        if($path === '.' || strpos($path, '..') !== false || !is_file($path))
            return false;

		if(!is_writable($path) || !is_writable(dirname($path)))
			return false;
		
		@unlink($path);

		return !is_file($path);
	}

	/* Cleanup support */

	/**
	 * Removes filemeneger temporary files form certain directories.
	 */
	static public function cleanTemporaryFiles(array $subfolders = [], int $keep_time = 3600)
	{
		$tmp_folder = Registry::get('FilesPath').'tmp/';
		$folders = [$tmp_folder];

		foreach($subfolders as $subfolder)
			if(is_dir($tmp_folder.$subfolder))
				$folders[] = $tmp_folder.$subfolder.'/';
		
		foreach($folders as $folder)
			if($descriptor = opendir($folder))
				while(false !== $file = readdir($descriptor))
					if(is_file($folder.$file) && !preg_match('/^\./', $file))
						if(time() - filemtime($folder.$file) > $keep_time)
							self::deleteFile($folder.$file);
	}

	/**
	 * Deletes temporary images which are not reladted to any image from main folder.
	 * There must be a dir with initial images and dirs like tmp, tmpsmall with thumbs.
	 */
	static public function cleanModelImages(string $path)
	{
		if(!is_dir($path))
			return;
		
		clearstatcache();
		
		$tmp_folders = $parents = []; //Folders with temporary images and array of deleted images in main folder
		$dir = opendir($path);

		$registry = Registry::instance();
		$step = (int) $registry -> getDatabaseSetting('admin_cleanup_step');
		$start = $step * self::$cleanup_limit;
		$stop = $start + self::$cleanup_limit;
		
		while(false !== ($file = readdir($dir)))
		{
			if($file == '.' || $file == '..')
				continue;
			
			if(is_dir($path.$file))
				$tmp_folders[] = $file;
			else if(is_file($path.$file))
			{
				self::$cleanup_count ++;

				if(self::$cleanup_count < $start)
					continue;
				else if(self::$cleanup_count > $stop)
					break;

				$parents[] = $file;
			}
		}

		if(self::$cleanup_count > $stop)
		{
			$registry -> setDatabaseSetting('admin_cleanup_step', $step + 1);
			self::$cleanup_count = 'stop';
		}

		closedir($dir);
		
		//Search the temporary copies of deleted file
		foreach($tmp_folders as $folder)
		{
			$sub_dir = $path.$folder.'/';

			if(!is_dir($sub_dir))
				continue;

			$dir = opendir($sub_dir);
			
			while(false !== ($file = readdir($dir)))
			{
				if($file == '.' || $file == '..' || !is_file($sub_dir.$file))
					continue;
								
				$real_name = str_replace($folder.'_', '', $file); //Takes real name of file

				if(!in_array($real_name, $parents)) //If the temp copy not related to any initial file we delete it
					self::removeFileOrDirectory($sub_dir.$file);
			}			
		    
			closedir($dir);
		}
	}
	
	static public function makeModelsFilesCleanUp()
	{
		$models = array_keys(Registry::get('ModelsLower'));
		$path = Registry::get("FilesPath")."models/";
		
		foreach($models as $model)
		{
			if(is_dir($path.$model."-images/"))
				Filemanager::cleanModelImages($path.$model."-images/");

			if(self::$cleanup_count == "stop")
				return;

			if(is_dir($path.$model."-files/"))
				Filemanager::cleanModelImages($path.$model."-files/");

			if(self::$cleanup_count == "stop")
				return;
		}

		if(self::$cleanup_count != "stop")
			Registry::setDatabaseSetting("admin_cleanup_step", 0);
	}

	static public function deleteResizedCopiesOfOneImage(string $image_path)
	{
		if(!is_file($image_path))
			return;

		clearstatcache();

		$path = dirname($image_path);
		$image_name = basename($image_path);
		$tmp_folders = [];
		$dir = opendir($path);
		
		while(false !== $file = readdir($dir))
		{
			if($file == '.' || $file == '..')
				continue;
			
			if(is_dir($path.'/'.$file))
				$tmp_folders[] = $file;			
		}

		closedir($dir);
		
		foreach($tmp_folders as $folder)
		{
			$sub_dir = $path.'/'.$folder;
			$dir = opendir($sub_dir);
			
			while(false !== $file = readdir($dir))
			{
				if($file == '.' || $file == '..' || !is_file($sub_dir.'/'.$file))
					continue;
								
				if($file == $image_name)
				{
					self::deleteFile($sub_dir.'/'.$image_name);
					break;
				}
			}
		    
			closedir($dir);
		}		
	}


	/* Heplers */

	public function openDirectory(string $path = '')
	{
		$folder = $path === '' ? $this -> path : $path;
		$descriptor = @opendir($folder);
		
		if($descriptor === false)
		{
			Debug::displayError('Unable to open the directory:'.$folder);
			return false;
		}
		else 
			return $descriptor;
	}

	/**
	 * Counts the total number of files in directory for pagination.
	 */
	public function countFilesInDirectory(string $directory): int
	{
		if(false === $descriptor = $this -> openDirectory($directory))
			return 0;
		
		$count = 0;
				
		while(false !== $file = readdir($descriptor))
		{
			if($file === '.')
				continue;
			
			//Counts only real files and folders
			if(is_file($directory.'/'.$file) || is_dir($directory.'/'.$file))
				$count ++;
		}

		closedir($descriptor);
		
		return $count;
	}	

	/**
	 * Calculates total size of directory with all it's content.
	 */
	public function defineFolderSize(string $path): int
	{
	    $size = 0;
	    $directory = scandir($path);
	    
	    foreach($directory as $file)
	        if($file !== '.' && $file !== '..')
	            if(is_dir($path.'/'.$file))
	                 $size += $this -> defineFolderSize($path.'/'.$file);
	            else
	                 $size += filesize($path.'/'.$file);
	    
	    return $size;
	}


	/**
	 * Creates new directory and sets permissions according to OS.
	 * @return bool true if created succesfully, false if not
	 */
	static public function createDirectory(string $path): bool
	{
		if(!file_exists($path))
			mkdir($path, 0755, true);

		if(PHP_OS_FAMILY === 'Darwin')
			chmod($path, 0777);

		return is_dir($path);
	}

	/**
	 * Returns list of all files from passed directory.
	 * @return array absolute files paths
	 */
	static public function getDirectoryFiles(string $path): array
	{
		if(!file_exists($path) || !is_dir($path) || false === $data = scandir($path))
			return [];

		$files = [];

	    foreach($data as $file)
	        if($file !== '.' && $file !== '..' && is_file($path.'/'.$file))
				$files[] = $path.'/'.$file;

		return $files;
	}

    /**
     * Lists the directory files and folders.
     * @param string $path absolute directory path
     * @param bool $sorted a-z sort of the result with directories first
     */
    static public function getDirectoryContent(string $path, bool $sorted = true): array
    {
        $files = [];
        $path = preg_replace('/\/$/', '', $path);

        foreach(scandir($path) as $file)
	        if($file !== '.' && $file !== '..')
                if(is_file($path.'/'.$file) || is_dir($path.'/'.$file))
                    $files[] = $path.'/'.$file;

        if($sorted)
        {
            usort($files, function(string $a, string $b): int {
                $a_is_dir = is_dir($a);
                $b_is_dir = is_dir($b);

                return ($b_is_dir <=> $a_is_dir) ?: strnatcasecmp($a, $b);
            });        
        }

        return $files;
    }	

	/**
	 * Saves passed content into file according to current OS.
	 * @return bool if success
	 */
	static public function saveContentIntoFile(string $file_path, string $content): bool
	{
		$temp_file = $file_path.'.'.bin2hex(random_bytes(8)).'.tmp';

		try{

			if(file_put_contents($temp_file, $content, LOCK_EX) === false)
        		return false;

			chmod($temp_file, 0664);

			if(strtoupper(substr(PHP_OS, 0, 3)) === 'WIN' && file_exists($file_path))
				self::removeFileOrDirectory($file_path);

			if(@rename($temp_file, $file_path))
        		return true;

			throw new Exception('Unable to save content into file: '.$file_path);
		}
		catch(Throwable $error)
		{
			Filemanager::deleteFile($temp_file);
			return false;
		}
	}

	/**
     * Removes directory recursively.
     */
    static public function removeDirectory(string $directory): bool
    {
        if(!is_dir($directory) || $directory === '/' || strpos($directory, '..') !== false)
            return false;

		$objects = scandir($directory);

		foreach($objects as $object)
		{
			if($object != '.' && $object != '..')
			{ 
				if(is_dir($directory.DIRECTORY_SEPARATOR.$object) && !is_link($directory.DIRECTORY_SEPARATOR.$object))
					self::removeDirectory($directory.DIRECTORY_SEPARATOR.$object);
				else
					self::deleteFile($directory. DIRECTORY_SEPARATOR.$object); 
			} 
		}
		
		rmdir($directory);

		return !is_dir($directory);
    }

    /**
     * Removes all directory contents recursively.
     */
    static public function emptyDirectory(string $directory): bool
    {
        if($directory == '/' || strpos($directory, '..') !== false || !is_dir($directory))
            return false;

        $root = realpath($directory).DIRECTORY_SEPARATOR;

        foreach(scandir($root) as $file)
			self::removeFileOrDirectory($file);

        return count(scandir($root)) === 2;
    }

    /**
     * Copies the directory recursively.
     */
    static public function copyDirectory(string $from, string $to)
    {
        if($from === '/' || strpos($from, '..') !== false || strpos($to, '..') !== false)
            return;

        self::createDirectory($to);

        $objects = scandir($from);

        foreach($objects as $object)
        {
            if($object != '.' && $object != '..')
            {
                $one_from = $from.DIRECTORY_SEPARATOR.$object;
                $one_to = $to.DIRECTORY_SEPARATOR.$object;

                if(is_dir($one_from))
                    self::copyDirectory($one_from, $one_to);
                else
				{
					copy($one_from, $one_to);
					chmod($one_to, 0664);
				}
            }
        }
    }

	/**
     * Copies the given file or directory (recursively).
     */
    static public function copyFileOrDirectory(string $from, string $to)
    {
        if(is_file($from))
		{
            copy($from, $to);
			chmod($to, 0664);
		}
        else if(is_dir($from))
			self::copyDirectory($from, $to);
	}

	/**
	 * Removes given file or directory recursively.
	 */
	static public function removeFileOrDirectory(string $path): bool
	{
        if($path === '/' || $path === '.' || strpos($path, '..') !== false || !file_exists($path))
            return false;

		if(!is_writable($path) || !is_writable(dirname($path)))
			return false;
		
		if(is_file($path))
			return self::deleteFile($path);
		else if(is_dir($path))
			return self::removeDirectory($path);
		
		return false;
	}
}