<?php
/**
 * Manages users and their access rights in the admin panel.
 * Core class for verifying user authorization within the MV admin area.
 * Also controls user permissions for accessing MV modules.
 */
class User
{
	/**
	 * Object with settings.
	 * @var object Registry
	 */ 
	public ?Registry $registry = null;
   
	/**
	 * Database manager object.
	 * @var object Database
	 */ 
	public ?Database $db = null;

	/**
	 * UserSession object to control the session.
	 * @var object UserSession
	 */  
	public ?UserSession $session = null;
	
	/**
	 * Current SQL table name.
	 * @var string
	 */ 
	private const TABLE = 'users';
	
	/**
	 * Table with users rights.
	 * @var string
	 */ 
	private const RIGHTS_TABLE = 'users_rights';
	
	/**
	 * All data related to current user (login, name, ...)
	 * @var array
	 */ 
	private ?array $content = null;
	
	/**
	 * Id of current user.
	 * @var int
	 */ 
	private ?int $id = null;
	
	/**
	 * Error message text.
	 * @var string
	 */
	private ?string $error = null;

	/**
	 * List of current user's rights.
	 * @var array
	 */ 
	private array $rights = [];
	
	/**
	 * Sets tables and needed objects, also gets the users rights and starts session.
	 */
	public function __construct(int $id)
	{
		$this -> registry = Registry::instance(); //Langs and settings
		$this -> db = DataBase::instance(); //Manages database

		 //Current user's data
		$this -> content = $this -> db -> getRow("SELECT * FROM `".self::TABLE."` WHERE `id`=".intval($id));
		
		if(!isset($this -> content['id']) || !$this -> content['id'])
		{
			$this -> content = null;
			return;
		}
											
		$this -> id = $this -> content['id']; //Sets current user id
		
		//Gets user's rights in amdin panel
		$this -> rights = $this -> db -> getAll("SELECT * FROM `".self::RIGHTS_TABLE."` WHERE `user_id`='".$this -> id."'");
		
		//Changes the format of rights for the class methods
		$this -> rights = Users::arrangeRights($this -> rights);
		
		if($this -> id)  //Object to control the session for this user	
			$this -> session = new UserSession($this -> id);

		if(Registry::get('BootFromCLI'))
			return;

		Session::start('admin_panel');
		
		if(Session::get('settings', []) === [])
			Session::set('settings', $this -> loadSettings());
	}
	
	public function getContent() { return $this -> content; }
	public function getId() { return $this -> id; }
 	public function getField(string $field) { return $this -> content[$field]; }
 	public function getError() { return $this -> error; }

	static public function updateLoginData(string $login, string $password)
 	{
		Session::start('admin_panel');
        $auth = Session::get('user');

 		$auth['login'] = $login;
 		
 		if($password)
 		{
 			$password = Registry::getInitialVersion() >= 2.2 ? $password : md5($password);
 			$auth['password'] = Service::fastHash($password);
 		}

		 Session::set('user', $auth);
 	}
 	
 	public function saveSettings(array $settings)
 	{
 		$settings = Service::encodeBase64(json_encode($settings));
 		
 		$this -> db -> query("UPDATE `".self::TABLE."` 
 							  SET `settings`=".$this -> db -> secure($settings)." 
 							  WHERE `id`='".$this -> id."'");
 	}
 	
 	public function loadSettings()
 	{
 		$data = $this -> db -> getCell("SELECT `settings` 
 										FROM `".self::TABLE."`  
 										WHERE `id`='".$this -> id."'");
 		
		return json_decode(Service::decodeBase64(strval($data)), true);
 	}
 	
 	public function updateSetting(string $key, mixed $value)
 	{
 		$settings = $this -> loadSettings();
 		$settings[$key] = $value;
 		$this -> saveSettings($settings);
 		
 		return $this;
 	}
 	
	/**
	 * Checks if the user's credential for the model allowed.
	 */
	public function checkModelRights(string $module, string $right, int $id = 0): bool
	{
		//Root user has access to any module othe users must have rights via policy
		if($this -> id == 1)
			return true;
		else if($module === 'users' && $id == 1)
			return false;

		$all_modules = array_merge(array_keys(Registry::get('ModelsLower')), ['users', 'log', 'garbage', 'file_manager']);
		$module = strtolower($module);
		
		if(!isset($this -> rights[$module]) || !in_array($module, $all_modules))
			return false;
				
		return (bool) $this -> rights[$module][$right];
	}

	/**
	 * Check the rights inside the any amdin panel page related to module (edit, create, ...) 
	 * and redirects if no rights.
	 */
	public function extraCheckModelRights(string $module, string $right, int $id = 0)
	{
		if(!$this -> checkModelRights($module, $right, $id))
		{
			$interal_error_text = I18n::locale('error-no-rights');
            include $this -> registry -> getSetting('IncludeAdminPath').'controls/internal-error.php';
		}
	}
	
	public function checkModelRightsJS(string $module, string $right, string $href)
	{
		if($this -> checkModelRights($module, $right))
    		return $href;
		else
			return "javascript:$.modalWindow.open(mVobject.locale('no_rights'), {css_class: 'alert'});";
	}
	
	public function getUserSkin()
	{
		$path = $this -> registry -> getSetting("IncludeAdminPath")."interface/skins/";
		Session::start('admin_panel');
        $settings = Session::get('settings');
		
		if(isset($settings['user-skin']))
			if($settings['user-skin'] == 'none')
				return 'none';
			else if(is_dir($path.$settings['user-skin']) && is_file($path.$settings['user-skin']."/skin.css"))
				return $settings['user-skin'];
	}
	
	public function getAvailableSkins()
	{
		$skins = ['mountains'];
		$path = $this -> registry -> getSetting("IncludeAdminPath")."interface/skins/";
		
		$folders = scandir($path);
		
		foreach($folders as $folder)
			if(!preg_match("/^\./", $folder) && $folder != 'mountains' && $folder != 'default')
				$skins[] = $folder;

		$skins[] = 'none';
				
		return $skins;
	}
	
	public function setUserSkin(string $name) 
	{
		$path = $this -> registry -> getSetting("IncludeAdminPath")."interface/skins/";
		
		if((is_dir($path.$name) && is_file($path.$name."/skin.css")) || $name == "none")
		{
			Session::start('admin_panel');
			$settings = Session::get('settings');
			$settings['user-skin'] = $name;
			Session::set('settings', $settings);

			$this -> updateSetting('user-skin', $name);
			
			return 1;
		}		
	}
	
	public function displayUserSkinSelect()
	{
		Session::start('admin_panel');
		$settings = Session::get('settings');

		$path = $this -> registry -> getSetting("IncludeAdminPath")."interface/skins/";
		$html = "<select name=\"admin_panel_skin\" id=\"user-settings-skin-select\">\n";
		$folders = array("none") + scandir($path);
		
		foreach($folders as $folder)
			if(!preg_match("/^\./", $folder))
			{
				$selected = '';
				
				if(Http::fromPost('admin_panel_skin') == $folder)
					$selected = ' selected="selected"';
				else if(Http::isGetRequest() && isset($settings['user-skin']) && $settings['user-skin'] === $folder)
					$selected = ' selected="selected"';
				
				$html .= "<option".$selected." value=\"".$folder."\">".$folder."</option>\n";
			}
		
		return $html."</select>\n";
	}
}