<?php
/**
 * File datatype class. Manages files inputs and file uploading.
 */
class FileModelElement extends CharModelElement
{
	protected string $files_folder = '';

	protected ?array $uploaded_file_data = null;

	protected bool $transform_file_name = true;
	
	protected ?int $multiple = null;

	protected array $multiple_files = [];

	protected array $multiple_files_uploaded = [];

	protected ?int $max_size = null;

	protected array $allowed_extensions = [];
	
	protected array $allowed_mime_types = [];

	protected array $properties = [];
	
	public function setAllowedExtensions(array $values)
	{
		$this -> allowed_extensions = $values;
 
		return $this;
	}
	
	public function setAllowedMimeTypes(array $values)
	{
		$this -> allowed_mime_types = $values;
 
		return $this;
	}

	public function setValue(mixed $file)
	{
		$this -> drop();

		if(is_string($file) && $file !== '' && Security::checkFilePath($file))
			$this -> value = $file;
		else
			$this -> value = null;
        
        return $this -> obtainFileValueProperties();
	}

	public function obtainFileValueProperties()
	{
		if(is_string($this -> value) && is_file($this -> value))
		{
			$this -> properties = [
				'name' => basename($this -> value),
				'path' => realpath($this -> value),
				'extension' => Service::getExtension($this -> value),
				'mime' => finfo_file(finfo_open(FILEINFO_MIME_TYPE), $this -> value),
				'size' => filesize($this -> value)
			];

			if($this -> properties['extension'] === 'jpeg')
				$this -> properties['extension'] = 'jpg';

			$this -> properties['hash'] = Service::fastHash(json_encode($this -> properties));
		}

		return $this;
	}

	public function drop()
	{
		$this -> value = null;
		$this -> error = null;
		$this -> uploaded_file_data = null;
		$this -> multiple_files = [];
		$this -> multiple_files_uploaded = [];
		$this -> properties = [];

		return $this;
	}
		
	public function validate()
	{
		if($this -> value === null && $this -> uploaded_file_data === null)
		{
			if($this -> required)
				parent::validate();
			
			return $this;
		}

		$is_image = get_class($this) === 'ImageModelElement';
		
		if(is_array($this -> uploaded_file_data))
		{
			if($this -> uploaded_file_data['error'] != UPLOAD_ERR_OK)
			{
				if($this -> uploaded_file_data['error'] == UPLOAD_ERR_INI_SIZE || 
				   $this -> uploaded_file_data['error'] == UPLOAD_ERR_FORM_SIZE)
				{
					$this -> error = $this -> chooseError('max_size', '{too-heavy-'.($is_image ? 'image' : 'file').'}');
				}
				else if($this -> uploaded_file_data['error'] === 'bad-file')
					$this -> error = '{wrong-filemanager-type}';
				else
					$this -> error = '{upload-file-error}';

				return $this;
			}

			$extension = $this -> uploaded_file_data['extension'];
			$extension = $extension === 'jpeg' ? 'jpg' : $extension;

			if(!Security::checkFilePath($this -> uploaded_file_data['tmp_name']))
				$this -> error = '{wrong-filemanager-type}';
			else if(count($this -> allowed_extensions) && !in_array($extension, $this -> allowed_extensions))
				$this -> error = $this -> chooseError('allowed_extensions', '{wrong-'.($is_image ? 'images' : 'file').'-type}');
			else if(count($this -> allowed_mime_types) && !in_array($this -> uploaded_file_data['mime_type'], $this -> allowed_mime_types))
				$this -> error = $this -> chooseError('allowed_mime_types', '{wrong-filemanager-type}');
			else if($this -> max_size && $this -> max_size < filesize($this -> uploaded_file_data['tmp_name']))
				$this -> error = $this -> chooseError('max_size', '{too-heavy-'.($is_image ? 'image' : 'file').'}');
	  		else if(!$is_image)
			{
				if(!Security::checkFileMimeType($this -> uploaded_file_data['tmp_name'], '', $extension))
					$this -> error = '{wrong-files-type}';				
				else if(empty($this -> allowed_extensions) && !in_array($extension, Registry::get('AllowedFiles')))
					$this -> error = '{wrong-files-type}';
				else if(!$this -> max_size && filesize($this -> uploaded_file_data['tmp_name']) > Registry::get('MaxFileSize'))
					$this -> error = $this -> chooseError('max_size', '{too-heavy-file}');
			}
		}
		else if($this -> value)
		{
			$this -> obtainFileValueProperties();

			if([] === $allowed_extensions = $this -> allowed_extensions)
				$allowed_extensions = Registry::get($is_image ? 'AllowedImages' : 'AllowedFiles');

			if([] === $allowed_mime_types = $this -> allowed_mime_types)
				$allowed_mime_types = $is_image ? Registry::get('DefaultImagesMimeTypes') : [];

			if(null === $max_size = $this -> max_size)
				$max_size = Registry::get($is_image ? 'MaxImageSize' : 'MaxFileSize');

			if(self::checkTmpFileBeforeUpload($this -> value, $is_image) === false)
				$this -> error = $this -> chooseError('allowed_mime_types', '{wrong-filemanager-type}');
			else if(!in_array($this -> properties['extension'], $allowed_extensions))
				$this -> error = $this -> chooseError('allowed_extensions', '{wrong-'.($is_image ? 'images' : 'file').'-type}');			
			else if($this -> properties['size'] > $max_size)
				$this -> error = $this -> chooseError('max_size', '{too-heavy-'.($is_image ? 'image' : 'file').'}');
			else if(!empty($allowed_mime_types))
				if(!in_array($this -> properties['mime'], $allowed_mime_types))
					$this -> error = $this -> chooseError('allowed_mime_types', '{wrong-files-type}');
		}

		return $this;
	}

	public function displayAdminFilter(mixed $data)
	{
		return BoolModelElement::createAdminFilterHtml($this -> name, $data);
	}
	
	public function setUploadedFileData(?array $data)
	{
		$this -> drop();
		$this -> uploaded_file_data = $data;

		return $this;
	}

	public function moveUploadedFileIntoTmpDirectory()
	{
		if(!is_array($this -> uploaded_file_data) || !is_null($this -> value) || !is_null($this -> error))
			return $this;

		$data = $this -> uploaded_file_data;

		if($this -> transform_file_name)
			$name = Service::translateFileName($data['name']);
		else
			$name = Service::removeExtension(trim(str_replace(' ', '-', $data['name'])));

		$name .= '-'.$data['hash'].'-'.Service::strongRandomString(5);
		$this -> value = Registry::get('FilesPath').'tmp/uploads/'.$name.'.'.$data['extension'];

		 //Copy the file into temporary folder
		Filemanager::createDirectory(dirname($this -> value));
		move_uploaded_file($data['tmp_name'], $this -> value);
		chmod($this -> value, 0664);
		
		return $this;
	}

	public function packUploadedFileData()
	{
		$token = Registry::get('SecretCode');
		$token = Service::createHash($this -> value.filesize($this -> value).$token);
		$value = [$this -> value, $token];
		
		return Service::encodeBase64(json_encode($value));
	}

	public function unpackUploadedFileData(string $value)
	{
		$value = json_decode(Service::decodeBase64($value), true);
		
		if(!is_array($value) || count($value) !== 2 || !is_file($value[0]))
			return null;

		$token = Service::createHash($value[0].filesize($value[0]).Registry::get('SecretCode'));

		return $token === $value[1] ? $value[0] : null;
	}

	public function displayHtml()
	{
		$html = '';
		$is_frontend = func_get_args()[0] ?? '' === 'frontend';

		if($this -> value && file_exists($this -> value))
		{
			$file_name = preg_replace('/^(.+)\-\w{32}\-\w{5}(\.\w+)$/', '$1$2', basename($this -> value));
			$size = ' ('.I18n::convertFileSize(filesize($this -> value)).')';
			$css_class = $is_frontend ? 'file-params' : 'file-input';
			
			$html = "<div class=\"".$css_class."\">\n<span class=\"file\">".$file_name.$size."</span>\n";
			$html .= "<input type=\"hidden\" value=\"".$this -> packUploadedFileData()."\" ";
			$html .= "name=\"value-".$this -> name."\" />\n";
			
			if($is_frontend)
				$html .= "<span class=\"delete file\">".I18n::locale('delete')."</span>\n";
			else
				$html .= "<span class=\"delete\" title=\"".I18n::locale('delete')."\"></span>\n";
						
			if(!$is_frontend)
			{
				$html .= "<p><a target=\"_blank\" class=\"download\" href=\"";
				$html .= Service::removeDocumentRoot($this -> value)."\">";
				$html .= I18n::locale('view-download')."</a></p>\n";
			}
			
			$html .= "</div>\n";
		}
		
		$css_class = $this -> value && file_exists($this -> value) ? ($is_frontend ? ' hidden' : ' no-display') : '';
		
		$html .= "<div class=\"file-input".$css_class."\"".$this -> addHtmlParams().">\n";
		$html .= "<input type=\"file\" name=\"".$this -> name."\" value=\"\" />\n";
		$html .= $this -> addHelpText()."</div>\n";
		
		return $html;
	}

	static public function checkTmpFileBeforeUpload(string $file, bool $is_image = false): bool|string
	{
		if(!Security::checkFilePath($file))
			return false;

		$is_image = $is_image || static::class == 'ImageModelElement' ? 'image' : '';

		if(!Security::checkFileMimeType($file, $is_image))
			return false;

		$tmp_folder = Registry::get('FilesPath').'tmp/uploads';

		if(realpath($tmp_folder) !== realpath(dirname($file)))
			return 'moved';		

		$hash = preg_replace('/^.+\-(\w{32})\-\w{5}\.\w+$/', '$1', basename($file));		
		
		if($hash !== Security::generateUploadedFileHash($file))
			return false;

		return true;
	}

	public function defineTargetDirectory(string $model_class = ''): string
	{
		if($model_class === '' && $this -> files_folder === '')
			return '';

		$directory = '';

		if($this -> files_folder !== '')
		{
			$directory = preg_replace('/^\/?(.*)\/?$/', '$1', $this -> files_folder);
			$directory = trim(str_replace('.', '', $directory));
			$directory = Registry::get('FilesPath').$directory.'/';
		}
		else
		{
			$class_name = strtolower($model_class);
			$type = str_replace(['modelelement', '_model_element'], '', strtolower(get_class($this))).'s';
			$directory = Registry::get('FilesPath').'models/'.$class_name.'-'.$type.'/';
		}

		return $directory;
	}	
	
	public function saveUploadedFile(string $model_class = ''): ?string
	{
		if($this -> value === null)
			return null;

		$check = self::checkTmpFileBeforeUpload($this -> value);

		//If we don't have the valid file or it's the already uploaded file
		if($check === false)
			return null;
		else if($check === 'moved')
			return $this -> value;

		$directory = $this -> defineTargetDirectory($model_class);
		
		if($model_class !== Filemanager::class)
			Filemanager::createDirectory($directory);

		$extension = Service::getExtension($this -> value);
		$extension = $extension === 'jpeg' ? 'jpg' : $extension;

		$target_path = $directory.preg_replace('/^(.+)\-\w{32}\-\w{5}\.\w+$/ui', '$1', basename($this -> value));

		if($model_class === '' && !in_array($this -> files_folder, ['files', 'images']))
			$target_path .= '-'.Service::strongRandomString(5);
		
		if(is_file($target_path.'.'.$extension))
		{
			$counter = intval(Registry::getDatabaseSetting('files_counter')) + 1;
			$target_path .= '-'.$counter;
			Registry::setDatabaseSetting('files_counter', $counter);
		}

		$target_path .= '.'.$extension;

		if(!file_exists($target_path))
		{
			rename($this -> value, $target_path);
			chmod($target_path, 0664);
		}

		$this -> drop();
		$this -> value = is_file($target_path) ? $target_path : null;
		$this -> obtainFileValueProperties();

		return $this -> value;
	}

	public function removeFileRoot()
	{
		if($this -> value !== null)
			$this -> value = Service::removeFileRoot($this -> value);

		return $this;
	}

	//Multiple files processing

	public function getMultipleFiles()
	{
		return $this -> multiple_files;
	}

	public function getMultipleFilesPaths()
	{
		$paths = [];

		foreach($this -> multiple_files as $file)
			$paths[] = $file['file'];

		return $paths;
	}	

	public function setMultipleFiles(array $files)
	{
		$this -> multiple_files = $files;
		$this -> value = empty($this -> multiple_files) ? null : $this -> getMultipleFilesPaths();

		return $this;
	}

	public function addMultipleFile(FileModelElement|ImageModelElement $object)
	{
		if(is_file($object -> getProperty('value') ?? ''))
			$this -> multiple_files[] = [
				'name' => basename($object -> getValue()),
				'file' => $object -> getValue()
			];

		$this -> value = empty($this -> multiple_files) ? null : $this -> getMultipleFilesPaths();

		return $this;
	}

	public function displayMultipleFilesHtml()
	{
		$html = "<div class=\"multiple-files-data\">\n";
		$salt = Registry::get('SecretCode');

		foreach($this -> multiple_files as $file)
		{
			$file_name = preg_replace('/^(.+)\-\w{32}\-\w{5}(\.\w+)$/', '$1$2', basename($file['name']));

			$html .= "<div class=\"file-element\">\n";
			$html .= "<span class=\"file\">".$file_name."</span>\n";
			$html .= "<span class=\"delete multiple-file\">".I18n::locale('delete')."</span>\n";
			$html .= "<input type=\"hidden\" value=\"".Service::serializeArray($file)."\" ";
			$html .= "name=\"multiple-".$this -> name."-".Service::fastHash($file['file'].$salt)."\" />\n";			
			$html .= "</div>\n";
		}

		$html .= "<div class=\"file-input\"".$this -> addHtmlParams().">\n";
		$html .= "<input type=\"file\" multiple name=\"".$this -> name."[]\" value=\"\" />\n";
		$html .= $this -> addHelpText()."</div>\n";		

		return $html."</div>\n";
	}	
}