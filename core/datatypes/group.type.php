<?php
/**
 * Group datatype class. Contains links to the records of the same model.
 */
class GroupModelElement extends ModelElement
{
	protected bool $long_list = false;
	
	protected string $name_field = 'name';
	
	protected ?string $table = null;
	
	protected ?int $id = null;
	
	public function setTable(string $table)
	{
		$this -> table = $table;
		return $this;
	}
	
	public function setId(int $id)
	{
		$this -> id = $id;
		return $this;
	}
	
	public function validate()
	{
		if($this -> required && !$this -> value)
			$this -> error = $this -> chooseError('required', '{error-required-enum}');
			
		return $this;
	}

	public function getValue() 
	{
		return strval($this -> value);
	}
	
	public function displayAdminFilter(mixed $data)
	{
		return EnumModelElement::createAdminFilterHtml($this -> name, $data);
	}

	public function countGroupRecords(mixed $value)
	{
		return $value ? Database::instance() -> getCount($this -> table, "`id` IN(".$value.")") : 0;
	}
	
	public function checkGroupRecords(?string $value)
	{
		if(is_null($value) || $value === '')
			return '';

		$ids = [];

		foreach(explode(',', $value) as $id)
			if(is_numeric(trim($id)))
				$ids[] = intval(trim($id));

		if(!count($ids))
			return '';

		$value = implode(',', $ids);
		$ids = Database::instance() -> getColumn("SELECT `id` FROM `".$this -> table."` WHERE `id` IN(".$value.")");
		
		return count($ids) ? implode(',', $ids) : '';
	}
	
	public function getTableRecords()
	{
		$db = Database::instance();
		
		$result = $db -> query("SELECT `id`,`".$this -> name_field."` 
					 		    FROM `".$this -> table."` 
								ORDER BY `".$this -> name_field."` ASC");		
		
		$ids = $names = []; //Collects names and ids of records
		
		while($row = $db -> fetch($result, 'ASSOC'))
		{
			$ids[] = $row['id'];
			$names[] = trim($row[$this -> name_field]) ? trim($row[$this -> name_field]) : '-';
		}
		
		if(count($ids) && count($names)) //Creates the array to use it in interface
			return array_combine($ids, $names);
		else
			return [];		
	}
	
	public function displayHtml()
	{
		$all_records = $this -> getTableRecords();
		$selected_ids = $this -> value ? array_unique(explode(',', $this -> value)) : [];
		$current_id = $this -> id ? " id=\"group-self-id-".$this -> id."\"" : '';
		
		$html = "<div class=\"m2m-wrapper group-datatype".($this -> long_list ? " with-search" : '')."\"".$current_id.">\n";
		$html .= "<div class=\"column\">\n";
		
		//Multi select tag with not selected elements
		$html .= "<div class=\"header\">".I18n::locale("not-selected");
		
		if($this -> long_list)
			$html .= "\n<input type=\"text\" class=\"m2m-not-selected-search\" />\n";
		
		$html .= "</div>\n";

		$html .= "<select class=\"m2m-not-selected\" multiple=\"multiple\">\n";
		
		if(!$this -> long_list)
			foreach($all_records as $id => $name)
				if(!in_array($id, $selected_ids) && (!$this -> id || $this -> id != $id))
					$html .= "<option value=\"".$id."\" title=\"".$name."\">".$name."</option>\n";
				
		$html .= "</select>\n";		
		$html .= "</div>\n";
		
		//Buttons to move options of selects
		$html .= "<div class=\"m2m-buttons\">\n<span class=\"m2m-right\"></span>\n";
		$html .= "<span class=\"m2m-left\"></span></div>\n";
		
		$html .= "<div class=\"column\">\n<div class=\"header\">".I18n::locale("selected");
		
		if($this -> long_list)
			$html .= "\n<input type=\"text\" class=\"m2m-selected-search\" />\n";

		$html .= "</div>\n";
		
		//Multi select tag with selected elements		
		$html .= "<select class=\"m2m-selected\" multiple=\"multiple\">\n";
		
		foreach($selected_ids as $id)
			if(isset($all_records[$id]))
			{
				$html .= "<option value=\"".$id."\" title=\"";
				$html .= $all_records[$id]."\">".$all_records[$id]."</option>\n";
			}
		
		$html .= "</select>\n";
		$html .= "</div>\n";
		
		$html .= "<div class=\"m2m-buttons\">\n<span class=\"m2m-up\"></span>\n";
		$html .= "<span class=\"m2m-down\"></span>\n</div>\n";
		
		$html .= "<input type=\"hidden\" value=\"".$this -> checkGroupRecords($this -> value)."\"";
		$html .= " name=\"".$this -> name."\" />\n";
		
		if($this -> long_list)
			$html .= "<div class=\"no-display search-buffer\"></div>\n";
		
		return $html."</div>".$this -> addHelpText();
	}
		
	public function getOptionsForSearch(string $request, array $ids = [], ?int $self_id = null)
	{
		$db = Database::instance();
		$html = '';
		$request_like = str_replace("%", "[%]", $request);
		
		if($request_like == '')
			return '';
		
		$request_like = $db -> secure("%".$request_like."%");
		
		$where = count($ids) ? " WHERE `id` NOT IN(".implode(",", $ids).") " : '';		
		$where .= $where ? " AND " : " WHERE ";
		$where .= $self_id ? "`id`!='".$self_id."' AND " : '';
		$where .= "`".$this -> name_field."` LIKE ".$request_like;
		
		$result = $db -> query("SELECT `id`,`".$this -> name_field."` 
					  		    FROM `".$this -> table."`"
								.$where." 
								ORDER BY `".$this -> name_field."` ASC");
		
		while($row = $db -> fetch($result, "ASSOC"))
		{
			$html .= "<option title=\"".$row[$this -> name_field]."\" value=\"".$row['id']."\">";
			$html .= $row[$this -> name_field]."</option>\n";
		}
		
		return $html;
	}
	
	public function getDataForAutocomplete(string $request)
	{
		$db = Database::instance();
		$result_rows = [];
		$request_like = str_replace("%", "[%]", $request);
		$request_like = $db -> secure("%".$request_like."%");
		
		$query = "SELECT `id`,`".$this -> name_field."` 
		 		  FROM `".$this -> table."`
				  WHERE `".$this -> name_field."` LIKE ".$request_like."
				  ORDER BY `".$this -> name_field."` ASC
				  LIMIT 10";
								
		$rows = $db -> getAll($query);
			
		//Collects suggestions
		foreach($rows as $row)
			$result_rows[$row['id']] = htmlspecialchars_decode($row[$this -> name_field], ENT_QUOTES);
		
		return [
			'query' => $request,  
			'suggestions' => array_values($result_rows),
			'data' => array_keys($result_rows)
		];
	}
	
	public function checkValue(mixed $id)
	{
		return Database::instance() -> getCell("SELECT `".$this -> name_field."` 
												FROM `".$this -> table."` 
												WHERE `id`='".intval($id)."'");
	}
	
	public function getDataForMultiAction()
	{
		$options_xml = "<value id=\"\">".I18n::locale("select-value")."</value>\n";
		$data_for_options = $this -> getTableRecords();
			
		if(is_array($data_for_options))
			foreach($data_for_options as $id => $name)
				$options_xml .= "<value id=\"".$id."\">".$name."</value>\n";
				
		return $options_xml;
	}
}