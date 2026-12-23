<?php
/**
 * Image datatype class. Manages images inputs and uploading.
 */ 
class ImageModelElement extends FileModelElement
{	
	protected ?int $max_width = null;
	
	protected ?int $max_height = null;	

	protected ?int $form_preview_width = null;
	
	protected ?int $form_preview_height = null;
	
	public function validate()
	{
		parent::validate();

		if($this -> error || $this -> uploaded_file_data === null)
			return $this;

		$extension = $this -> uploaded_file_data['extension'];
		$max_width = $this -> max_width ? $this -> max_width : Registry::get('MaxImageWidth');
		$max_height = $this -> max_height ? $this -> max_height : Registry::get('MaxImageHeight');
		$default_mimes = Registry::get('DefaultImagesMimeTypes');

		if(!Security::checkFileMimeType($this -> uploaded_file_data['tmp_name'], 'image', $extension))
			$this -> error = '{wrong-files-type}';		
		else if(empty($this -> allowed_extensions) && !in_array($extension, Registry::get('AllowedImages')))
			$this -> error = '{wrong-images-type}';
		else if(empty($this -> allowed_mime_types) && !in_array($this -> uploaded_file_data['mime_type'], $default_mimes))
			$this -> error = '{wrong-files-type}';
		else if(!$this -> max_size && filesize($this -> uploaded_file_data['tmp_name']) > Registry::get('MaxImageSize'))
			$this -> error = $this -> chooseError('max_size', '{too-heavy-image}');
		else if($extension !== 'svg')
		{
			$size = @getimagesize($this -> uploaded_file_data['tmp_name']);
			
			if($size[0] > $max_width)
				$this -> error = $this -> chooseError('max_width', '{too-large-image}');
			else if($size[1] > $max_height)
				$this -> error = $this -> chooseError('max_height', '{too-large-image}');	
		}

		return $this;
	}

	public function displayHtml()
	{
		$html = '';
		$is_frontend = func_get_args()[0] ?? '' === 'frontend';
		
		$preview_width = $is_frontend && $this -> form_preview_width ? $this -> form_preview_width : 150;
		$preview_height = $is_frontend && $this -> form_preview_height ? $this -> form_preview_height : 150;
		$preview_folder = $is_frontend ? 'front' : 'admin';
				
		if($this -> value && Security::checkFileMimeType($this -> value, true))
		{
			$file_name = preg_replace('/^(.+)\-\w{32}\-\w{5}(\.\w+)$/', '$1$2', basename($this -> value));
			$src = (new Imager) -> compress($this -> value, $preview_folder, $preview_width, $preview_height);
			$size = @getimagesize($this -> value);
			
			$html .= "<div class=\"".($is_frontend ? 'file-params' : 'image-input')."\">\n";
			
			if($is_frontend)
			{
				$html .= "<img src=\"".$src."\" />\n";
				$html .= "<p><span class=\"file\">".$file_name."</span>\n";
				$html .= "<span class=\"delete image\">".I18n::locale('delete')."</span></p>\n";
			}
			else
			{
				$html .= "<div class=\"picture\">\n";
				$html .= "<img src=\"".$src."\" />\n</div>\n";
				$html .= "<div class=\"params\">\n";
				$html .= "<div class=\"name\">".$file_name."</div>\n";
				$html .= "<span class=\"delete\" title=\"".I18n::locale('delete')."\"></span>\n";
				$html .= "<p>".I18n::locale('size').": ".I18n::convertFileSize(filesize($this -> value))."</p>\n";

				if(Service::getExtension($this -> value) != "svg")
				{
					$html .= "<p>".I18n::locale('width').": ".$size[0]."</p>\n";
					$html .= "<p>".I18n::locale('height').": ".$size[1]."</p>\n";
				}

				$html .= "<p><a target=\"_blank\" class=\"download\" href=\"";
				$html .= Service::removeDocumentRoot($this -> value)."\">";
				$html .= I18n::locale('view-download')."</a></p>\n";
			}
			
			$html .= "<input type=\"hidden\" value=\"".$this -> packUploadedFileData()."\" ";
			$html .= "name=\"value-".$this -> name."\" />\n</div>\n";
			$html .= $is_frontend ? '' : "</div>\n";
		}
		
		$css_class = ($this -> value && file_exists($this -> value)) ? ($is_frontend ? ' hidden' : ' no-display') : '';
		
		$html .= "<div class=\"image-input".$css_class."\"".$this -> addHtmlParams().">\n";
		$html .= "<input type=\"file\" name=\"".$this -> name."\" value=\"\" />\n";
		$html .= $this -> addHelpText()."</div>\n";
		
		return $html;
	}
}