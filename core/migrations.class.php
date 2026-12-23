<?php
/**
 * Class for managing database modifications from admin panel or CLI.
 */
class Migrations
{
	/**
	 * Object with settings and configurations of the system.
	 * @var Registry
	 */
	private ?Registry $registry = null;
	
	/**
	 * Database manager object.
	 * @var Database
	 */
	private ?Database $db = null;
	
	/**
	 * List of currently found migrations.
	 * @var array
	 */
	private array $migrations_list = [];

	/**
	 * Marks if we run migrations in the CLI.
	 * @var bool
	 */
	private bool $in_console = false;
	
	public function __construct(bool $in_console = false)
	{
		$this -> registry = Registry::instance();
		$this -> db = Database::instance();
		$this -> in_console = $in_console;
	}

	public function getMigrationsList()
	{
		return $this -> migrations_list;
	}
	
	public function getMigrationsQuantity()
	{
		return count($this -> migrations_list);
	}
	
	public function scanModels(array $models = [])
	{
		$sql = $models_objects = [];
		
		if(empty($models))
		{
			if($this -> in_console)
				$models = Registry::get('Models');
			else
				$models = array_keys(Registry::get('ModelsLower'));

			foreach($models as $name)
			{
				if(!$this -> in_console)
					$name = mb_strtolower($name, 'utf-8');

				$models_objects[] = new $name();
			}
		}
		else
			$models_objects = $models;
		
		foreach($models_objects as $model_object)
		{
			$table = $model_object -> getTable();
			$table_exists = Database::$adapter -> ifTableExists($table);
			
			if(!$table_exists)
			{				
				$data = Database::$adapter -> addTable($model_object, $table);
				$sql = array_merge($sql, $data);
			}
			else if(!$model_object -> isSimpleModel())
			{
				foreach($model_object -> getElements() as $element)
				{
					$column = $element -> getName();
					$type = $element -> getType();
					
					if($type == "text" && $element -> getProperty("virtual"))
						continue;
					
					if($type == "many_to_many")
					{
						$sql = Database::$adapter -> addManyToManyTable($element, $sql);
						continue;
					}
					
					if($type == "many_to_one")
					{
						$sql = Database::$adapter -> addManyToOneField($model_object, $element, $sql);
						continue;
					}
					
					if(!Database::$adapter -> ifTableColumnExists($table, $column))
					{
						$key = "add-column-".$table."-".$column;
						$data = Database::$adapter -> addTableColumn($model_object, $column);
						$sql[$key] = $data;
					}
				}
			}
			
			$model_migrations = $model_object -> getMigrations();
			
			if($model_migrations && !$model_object -> isSimpleModel())
			{
				foreach($model_migrations as $key => $data)
				{
					if(!is_array($data) || !count($data))
						continue;
					
					if($key == "add_index" || $key == "drop_index")
					{
						$to_drop = ($key == "drop_index");
						
						foreach($data as $field)
						{
							$index_name = $field;
							$columns = 1;
							
							if(strpos($field, ",") !== false)
							{
								$parts = preg_split("/\s*\,\s*/", $field);
								$columns = count($parts);
								$index_name = implode("_", $parts);
							}
							
							if($table_exists && !$to_drop)
								if(Database::$adapter -> ifTableIndexExists($table, $index_name, $columns))
									continue;
								
							if($table_exists && $to_drop)
								if(!Database::$adapter -> ifTableIndexExists($table, $index_name, $columns))
									continue;
							
							if($to_drop)
							{
								$key = "drop-index-".$table."-".$field;
								$sql[$key] = Database::$adapter -> dropTableColumnIndex($model_object, $field);
							}
							else
							{
								$key = "add-index-".$table."-".$field;
								$sql[$key] = Database::$adapter -> addTableColumnIndex($model_object, $field);
							}
						}
					}
					else if($key == "drop_column")
					{
						foreach($data as $field)
						{
							if(!$table_exists || !Database::$adapter -> ifTableColumnExists($table, $field))
								continue;
							
							$key = "drop-column-".$table."-".$field;
							$sql[$key] = Database::$adapter -> dropTableColumn($model_object, $field);
						}
					}
					else if($key == "rename_column")
						foreach($data as $old_name => $new_name)
						{
							if(!$table_exists || !Database::$adapter -> ifTableColumnExists($table, $old_name))
								continue;
							
							$key = "rename-column-".$table."-".$old_name;
							$sql[$key] = Database::$adapter -> renameTableColumn($model_object, $old_name, $new_name);
							
							if(isset($sql["add-column-".$table."-".$new_name]))
								unset($sql["add-column-".$table."-".$new_name]);
						}
				}
			}
		}
		
		foreach($sql as $key => $query)
			if(preg_match("/^create-table-/", $key))
				$this -> migrations_list[$key] = $query;
		
		foreach($sql as $key => $query)
			if(preg_match("/^add-column-/", $key))
				$this -> migrations_list[$key] = $query;
		
		foreach($sql as $key => $query)
			if(!preg_match("/^create-table-/", $key) && !preg_match("/^add-column-/", $key))
				$this -> migrations_list[$key] = $query;
		
		return $this;
	}
	
	public function displayMigrationsList()
	{
		if(!count($this -> migrations_list))
			return "<div class=\"flash-message info\"><div>New migrations not found.</div></div>\n";
		
		$html = "";
		
		foreach($this -> migrations_list as $key => $sql)
		{
			$can_run = true;
			
			if(strpos($key, "add-index-") !== false)
			{
				$parts = explode("-", $key);
				
				if(!Database::$adapter -> ifTableExists($parts[2]))
					$can_run = false;
			}
			
			$html .= "<div>\n";
			
			if($can_run)
			{
				$html .= "<input type=\"button\" id=\"migration-".Service::fastHash($key)."\" class=\"button-light run-one-migration\"";
				$html .= " value=\"Run migration\" />\n";
			}
			
			$html .= "<p>".nl2br($sql)."</p>\n";
			$html .= "</div>\n";
		}
		
		return $html;
	}
	
	public function checkMigrationKeyToken(string $token)
	{
		foreach($this -> migrations_list as $key => $sql)
			if(Service::fastHash($key) == $token)
				return $key;
	}
	
	public function createAllMigrationsToken()
	{
		$token = implode("/", array_keys($this -> migrations_list)).Http::getIpAddress().Http::getUserAgent();
		
		return Service::fastHash($token);
	}
	
	public function runMigrations(string $key)
	{
		$data = ($key == "all") ? array_values($this -> migrations_list) : array($this -> migrations_list[$key]);
		$sql_list = [];
		
		foreach($data as $string)
			foreach(explode(";", $string) as $query)
				if(trim($query) != "")
					$sql_list[] = trim($query);

		foreach($sql_list as $sql)
			$this -> db -> query($sql);
	}

	public function getMigrationsShortList()
	{
		$result = [];

		foreach($this -> migrations_list as $sql)
			$result[] = str_replace(["\n", "\r"], [' ', ''], $sql).PHP_EOL;
		
		return $result;
	}
}