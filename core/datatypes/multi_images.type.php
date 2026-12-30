<?php
/**
 * Multi images datatype class. Keeps image gallery in the single SQL table cell. 
 */
class MultiImagesModelElement extends CharModelElement
{
	protected ?int $max_size = null;
	
	protected ?int $max_width = null;
	
	protected ?int $max_height = null;
	
	protected array $allowed_extensions = [];
	
	protected array $allowed_mime_types = [];

	protected string $files_folder = '';
	
	public function setValue(mixed $value)
	{
		if(is_string($value) && trim($value) !== '' && $value !== '[]')
			$value = trim($value);
		else if(is_array($value))
			$value = json_encode($value);

		$this -> value = $value ?? $value !== '[]' ? strval($value) : null;

		return $this;
	}

	public function getOverriddenProperty(string $property)
	{
		$settings = [
			'max_size' => 'MaxImageSize', 
			'max_width' => 'MaxImageWidth', 
			'max_height' => 'MaxImageHeight', 
			'allowed_extensions' => 'AllowedImages', 
			'allowed_mime_types' => 'DefaultImagesMimeTypes'
		];
		
		if(property_exists($this, $property) && array_key_exists($property, $settings))
			if(is_array($this -> $property))
				return count($this -> $property) ? $this -> $property : Registry::get($settings[$property]);
			else
				return $this -> $property !== null ? $this -> $property : Registry::get($settings[$property]);
	}
	
	public function validate()
	{
		if($this -> value === null)
		{
			if($this -> required)
				parent::validate();
			
			return $this;
		}

		$images = self::unpackValue($this -> value);
		$checked = [];
		
		foreach($images as $image)
			if(Security::checkFilePath($image['image']) && Security::checkFileMimeType($image['image'], 'image'))
				$checked[] = $image;

		$this -> value = empty($checked) ? null : json_encode($checked);

		return $this; 
	}

	public function displayAdminFilter(mixed $data)
	{
		return BoolModelElement::createAdminFilterHtml($this -> name, $data);
	}
	
	public function displayHtml()
	{
		$is_frontend = func_get_args()[0] ?? '' === 'frontend';
		
		if($is_frontend)
			return $this -> displayHtmlInFrom();
		
		$html = "<div class=\"images-area\" id=\"area-images-".$this -> name."\">\n";
		
		if($this -> value == '' || $this -> value == '[]')
			$html .= "<p class=\"no-images\">".I18n::locale('no-images')."</p>\n";

		$html .= "<div class=\"uploaded-images\">\n";
		$images = self::unpackValue($this -> value);
		$imager = new Imager();
		
		foreach($images as $image)
		{
			$comment = $image['comment'] ?? '';
			$image = $image['image'];
			
			if(is_file($image))
			{
				$src = $imager -> compress($image, 'admin', 150, 150);

				$html .= "<div class=\"images-wrapper\">\n";
				$html .= "<div class=\"controls\" data=\"".$image."\">\n";
				$html .= "<span class=\"first\" title=\"".I18n::locale("move-first")."\"></span> ";
				$html .= "<span class=\"left\" title=\"".I18n::locale("move-left")."\"></span>";
				$html .= "<span class=\"right\" title=\"".I18n::locale("move-right")."\"></span> ";
				$html .= "<span class=\"last\" title=\"".I18n::locale("move-last")."\"></span>";
				$html .= "<span class=\"comment\" title=\"".I18n::locale("add-edit-comment")."\"></span>";
				$html .= "<span class=\"delete\" title=\"".I18n::locale("delete")."\"></span>";					
				$html .= "</div>\n";
				$html .= "<a href=\"".Registry::get("MainPath");
				$html .= Service::removeFileRoot($image)."\" target=\"_blank\">\n";
				$html .= "<img src=\"".$src."\" alt=\"".basename($image)."\" title=\"".$comment."\" /></a></div>\n";
			}
		}
		
		$html .= "</div>\n";

		$max_size = ini_get('post_max_size');
		$max_size = preg_replace('/\D/', '', $max_size) * 1024 * 1024;
		$max_size_text = ' ('.I18n::convertFileSize($max_size).')';
		$maximum = ini_get('max_file_uploads');
		$maximum = $maximum <= 20 ? $maximum : 20;
		$value = $this -> value && $this -> value != '[]' ? Service::encodeBase64(strval($this -> value)) : '';
		
		$html .= "<div class=\"upload-buttons\">\n<div class=\"upload-one\" ";
		$html .= "data-max-quantity=\"".$maximum."\" data-max-size=\"".$max_size."\">\n";
		$html .= "<p class=\"upload-text\">".I18n::locale('maximum-files-one-time', ['number' => $maximum]).$max_size_text.".</p>\n";
		$html .= "<input type=\"file\" multiple class=\"multi-images-upload\" accept=\"image/*\" ";
		$html .= "data=\"".$this -> name."[]\" />\n";
		$html .= "<input type=\"hidden\" name=\"".$this -> name."\" value=\"".$value."\" /></div>\n";
		$html .= "</div></div>\n".$this -> addHelpText();
		
		return $html;
	}

	public function displayHtmlInFrom()
	{
		$images = self::unpackValue($this -> value);
		$has_value = !empty($images);
		$html = $has_value ? "<div class=\"form-multi-images-wrapper\">\n" : '';

		$imager = new Imager();
		$salt = Registry::get('SecretCode');

		foreach($images as $index => $image)
		{
			$src = $imager -> compress($image['image'], 'front', 150, 150);
			$hash = Service::fastHash($salt.$image['image']);
			
			$html .= "<div><img src=\"".$src."\" alt=\"".basename($image['image'])."\" />\n";
			$html .= "<span class=\"delete multiple-image\">".I18n::locale('delete')."</span>\n";
			$html .= "<input type=\"hidden\" name=\"value-".$this -> name."-".($index + 1)."-".$hash."\" ";
			$html .= "value=\"".basename($image['image'])."\" />\n</div>\n";
		}

		if($has_value)
			$html .= "</div>\n";

		$html .= "<input type=\"file\" multiple name=\"".$this -> name."[]\" id=\"multi-images-".$this -> name."\" />\n";

		if($has_value)
		{
			$pack = Service::encodeBase64(strval($this -> value));
			$html .= "<input type=\"hidden\" name=\"value-".$this -> name."\" value=\"".$pack."\" />\n";
		}

		return $html;
	}
	
	public function uploadImage(mixed $file_data, mixed $value)
	{
		$input_value = self::unpackValue($value);
		$properties = [];

		foreach(['allowed_extensions', 'allowed_mime_types', 'max_size', 'max_width', 'max_height'] as $property)
			$properties[$property] = $this -> getOverriddenProperty($property);

		$object = new ImageModelElement($this -> getCaption(), 'image', $this -> name, $properties);
		$object -> setUploadedFileData($file_data) -> validate();

		if($object -> getError() === null)
			$input_value[] = ['image' => $object -> moveUploadedFileIntoTmpDirectory() -> getValue(), 'comment' => ''];

		return [
			'value' => $object -> getValue(),
			'error' => $object -> getError() ? Model::processErrorText([$this -> caption, $object -> getError()], $object) : null,
			'input' => $input_value
		];
	}

	public function defineTargetDirectory(string $model_name = '')
	{
		if($this -> files_folder)
		{
			$folder = preg_replace("/^\/?(.*)\/?$/", '$1', $this -> files_folder);
			return Registry::get('FilesPath').$folder.'/';
		}
		else
			return Registry::get('FilesPath').'models/'.strtolower($model_name).'-images/';
	}

	public function copyImages(string $model_name)
	{
		clearstatcache();
		
		$images = self::unpackValue($this -> value);
		$model_name = strtolower($model_name);
		
		$directory = $this -> defineTargetDirectory($model_name);
		Filemanager::createDirectory($directory);
		$moved_images = [];

		foreach($images as $image)
		{
			$params = ['files_folder' => $this -> files_folder];
			$object = new ImageModelElement($this -> caption, 'image', $this -> name, $params);
			$uploaded = $object -> setValue($image['image']) -> saveUploadedFile($model_name);			

			if(is_file($uploaded ?? ''))
				$moved_images[] = [
					'image' => Service::removeFileRoot($uploaded),
					'comment' => $image['comment'] ?? ''
				];
		}

		$this -> value = empty($moved_images) ? null : json_encode($moved_images);
	}
	
	public function deleteImages(mixed $images)
	{
		$images = self::unpackValue($images);
		
		foreach($images as $image)
			Filemanager::deleteFile(Service::addFileRoot($image['image']));
	}
	
	public function setValuesWithRoot(mixed $images)
	{
		$images = self::unpackValue($images);
		
		//Add current system file root for images
		foreach($images as $key => $image)
		{
			$file = $image['image'];

			if(preg_match('/^userfiles\/models\//', dirname($file)))
				$file = Service::addFileRoot($file);
			
			if(is_file($file))
				$images[$key]['image'] = $file;
			else
				unset($images[$key]);
		}
			
		$this -> value = json_encode($images);

		return $this;
	}
	
	static public function packValue(mixed $value)
	{
		if(!is_string($value) && !is_array($value))
			return '';

		$result = [];

		if(is_string($value))
			$result[] = ['image' => $value, 'comment' => ''];
		else
			foreach($value as $key => $data)
			{
				if(is_numeric($key) && is_string($data))
					$result[] = ['image' => $data, 'comment' => ''];

				if(is_array($data) && isset($data['image']) && is_string($data['image']))
					$result[] = ['image' => $data['image'], 'comment' => $data['comment'] ?? ''];
			}

		return count($result) ? json_encode($result) : '';
	}

	static public function unpackValue(mixed $value)
	{
		if(is_array($value))
			return $value;

		$value = trim(htmlspecialchars_decode(strval($value)));

		if($value === '[]' || $value === '')
			return [];

		$result = [];
		
		if(strpos($value, '-*//*-') !== false || strpos($value, '(*') !== false)
		{
			$images = explode("-*//*-", $value);

			foreach($images as $image)
				if($image)
				{
					$comment = '';

					if(strpos($image, "(*") !== false)
					{
						$data = explode("(*", $image);
						$image = $data[0];
						$comment = str_replace("*)", "", $data[1]);
					}

					$result[] = ['image' => $image, 'comment' => $comment];
				}
		}
		else if(strpos($value, 'userfiles/') === 0)
			$result[] = ['image' => $value, 'comment' => ''];
		else if(strpos($value, '[') !== false)
			$result = json_decode($value, true);

		return $result;
	}

	public function processMultipleImagesInForm(mixed $images, mixed $old_value)
	{
		$value = $errors = [];
		$old = self::unpackValue($old_value);
		$old = is_array($old) ? $old : [];
		$salt = Registry::get('SecretCode');
		
		foreach($old as $image)
			foreach($_POST as $key => $val)
				if(preg_match('/^value-'.$this -> name.'-\d+-\w+$/', $key) && $val === basename($image['image']))
				{
					$hash = preg_replace('/.*-(\w+)$/', '$1', $key);
					$check = Service::fastHash($salt.$image['image']);

					if($hash === $check)
					{
						$value[] = $image;
						continue 2;
					}
				}

		foreach($images as $image)
		{
			$this -> error = null;
			$uploaded = $this -> uploadImage($image, []);

			if(isset($uploaded['value']) && is_file($uploaded['value']) && $uploaded['error'] === null)
				$value[] = ['image' => $uploaded['value'], 'comment' => ''];
			else if($uploaded['error'] !== null)
			{
				$error = [$this -> caption, $uploaded['error'], $this -> name];
				$error = Model::processErrorText($error, $this);
				
				$errors[] = $image['name'].' '.$error;
			}
		}

		$this -> value = count($value) ? json_encode($value) : null;
		$this -> error = count($errors) ? implode('<br>', $errors) : null;
	}
}