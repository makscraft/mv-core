<?php
/**
 * Deployment class to copy new files and run migrations.
 */
class Deploy
{
    private $state = [
        'build' => '',
        'settings' => [],
        'configs' => [],
        'migrations' => 0,
        'update' => [],
        'hash' => '',
        'size' => 0,
        'backup' => '',
        'processed' => []
    ];

    public ?Migrations $migrations;

    public function __construct()
    {        
        $this -> state['build'] = Registry::get('Build');

        $this -> state['settings'] = [
            'root_path' => Registry::get('IncludePath'),
            'update_path' => Registry::get('IncludePath').'deploy/update/',
            'backup_path' => Registry::get('IncludePath').'deploy/backups/'
        ];

        $this -> migrations = new Migrations();
    }

    public function getStateFieldValue(string $field)
    {
        return $this -> state[$field] ?? null;
    }

    public function loadConfigSettings(): bool|string
    {
        $file = Registry::get('IncludePath').'config/deploy.php';

        if(!is_file($file))
            return "Deployment configuration file ~/config/deploy.php not found.";

        $data = Registry::loadConfigurationFileData($file);

        if(!is_array($data) || !isset($data['allowed']))
            return "Wrong data in configuration file ~/config/deploy.php";
        else if(!$data['allowed'])
            return "Deployment is restricted in configuration file ~/config/deploy.php";

        $this -> state['configs'] = $data;

        return true;
    }

    public function __destruct()
    {
        if(is_dir($this -> state['backup']) && self::countDirectoryFiles($this -> state['backup']) === 0)
            rmdir($this -> state['backup']);
    }

    public function isAllowed(): bool
    {
        if(!isset($this -> state['configs']['allowed']) || $this -> state['configs']['allowed'] !== true)
            return false;

        $ips = $this -> state['configs']['allowed_ips'] ?? [];

        if(Http::isLocalHost() || empty($ips))
            return true;

        return in_array(Http::getIpAddress(), $ips);
    }

    public function allowForUpdate(string $file): bool
    {
        if(!file_exists($file))
            return false;

        if(str_starts_with(basename($file), '.'))
            return false;

        $root = Registry::get('RootPath');
        $skip = [realpath($root.'/log'),  realpath($root.'/userfiles'), realpath($root.'/deploy')];
        $name = basename($file);
        
        return !(is_dir($file) && in_array(realpath($root.'/'.$name), $skip));
    }    

    public function checkWorkDirectories(): bool|string
    {
        foreach($this -> state['settings'] as $path)            
            if(!is_dir($path))
                return "The required directory does not exist: ".$path;
            else if(!is_writable($path))
                return "The required directory is not writable: ".$path;
        
        return true;
    }

    public function findCurrentUpdateContents(): bool|array
    {
        $files = self::getDirectoryContent($this -> state['settings']['update_path']);
        $filemanager = new Filemanager();

        foreach($files as $file)
            if($this -> allowForUpdate($file))
            {
                if(is_file($file))
                {
                    $this -> state['update'][] = $file;
                    $this -> state['size'] += filesize($file);
                }
                else
                {
                    array_unshift($this -> state['update'], $file);
                    $this -> state['size'] += $filemanager -> defineFolderSize($file);
                }
            }

        if(count($this -> state['update']) === 0 || $this -> state['size'] === 0)
            return false;

        return $this -> state['update'];
    }

    public function generateSecurityHash()
    {
        $build = $this -> findBuildNumberOfCurrentUpdate();
        $hash = json_encode($this -> state['update']).$build.$this -> state['size'].$this -> migrations -> getMigrationsQuantity();
        
        $this -> state['hash'] = Service::createHash($hash, 'sha256');

        return $this -> state['hash'];
    }

    public function findBuildNumberOfCurrentUpdate(): int
    {
        $file = $this -> state['settings']['update_path'].'config/setup.php';

        if(!is_file($file))
            return 0;

        return (int) Registry::loadConfigurationFileData($file)['Build'] ?? 0;
    }

    public function findNewMigrations()
    {
        $path = $this -> state['settings']['update_path'].'models';
        $config_models = $this -> state['settings']['update_path'].'config/models.php';

        if(!is_file($config_models))
            $config_models = Registry::get('IncludePath').'config/models.php';

        $config_models = Registry::loadConfigurationFileData($config_models);

        if(!is_dir($path) || !$this -> state['configs']['run_migrations'])
            return [];

        $models = [];
        
        foreach(self::getDirectoryContent($path) as $file)
        {
            if(!is_file($file))
                continue;

            $camel_case = Registry::camelCaseClassName(explode('.', basename($file))[0]);
            $snake_case = Registry::snakeCaseClassName($camel_case);

            if(!in_array($camel_case, $config_models) && !in_array($snake_case, $config_models) && 
               !in_array(strtolower($camel_case), $config_models))
               continue;
            
            require $file;
            $models[$camel_case] = null;

            Registry::add('ModelsLower', strtolower($camel_case), $snake_case);
        }

        foreach(array_keys($models) as $camel_case)
        {
            $snake_case = Registry::snakeCaseClassName($camel_case);
            $models[$camel_case] = (new $camel_case) -> setTable($snake_case);
        }
        
        $this -> migrations -> scanModels($models);
        $this -> state['migrations'] = $this -> migrations -> getMigrationsQuantity();

        return $this;
    }

    public function backup()
    {
        $name = 'backup-'.$this -> state['build'].'-build-'.date('Y-m-d_His');
        $this -> state['backup'] = $this -> state['settings']['backup_path'].$name.DIRECTORY_SEPARATOR;
        Filemanager::createDirectory($this -> state['backup']);

        $files = self::getDirectoryContent($this -> state['settings']['root_path']);

        foreach($files as $file)
            if($this -> allowForUpdate($file))
                Filemanager::copyFileOrDirectory($file, $this -> state['backup'].basename($file));

        return $this;
    }

    public function listBackups(): array
    {
        $backups = [];

        $files = self::getDirectoryContent($this -> state['settings']['backup_path']);
        $filemanager = new Filemanager();

        foreach($files as $file)
        {
            if(!preg_match('/^backup\-\d+\-build\-/', basename($file)) || !is_dir($file))
                continue;

            $name = basename($file);
            $size = $filemanager -> defineFolderSize($file);
            $date = preg_replace('/^backup\-\d+\-build\-/', '', $name);
            $date = preg_replace('/^(\d{4}\-\d{2}-\d{2})\_(\d{2})(\d{2})(\d{2})$/', '$1 $2:$3:$4', $date);
            $timestamp = I18n::dateToTimestamp($date);

            $backups[$timestamp] = [
                'file' => $name,
                'date' => $date,
                'size' => $size,
                'hash' => Service::createHash($name.$size.filemtime($file), 'sha256')
            ];
        }

        krsort($backups);

        return $backups;
    }

    public function runEventCallback(string $method)
    {
        if(isset($this -> state['configs'][$method]) && is_callable($this -> state['configs'][$method]))
            $this -> state['configs'][$method]($this);

        return $this;
    }

    public function runDeploy()
    {
        if(empty($this -> state['update']) || !$this -> isAllowed())
            return $this;

        $root = $this -> state['settings']['root_path'];

        foreach($this -> state['update'] as $file)
        {
            if(!$this -> allowForUpdate($file))
                continue;

            $base = basename($file);
            Filemanager::removeFileOrDirectory($root.$base);
            rename($file, $root.$base);
            
            if(file_exists($root.$base))
                $this -> state['processed'][] = $base;
        }

        if($this -> state['configs']['run_migrations'])
            $this -> migrations -> scanModels() -> runMigrations('all');

        return $this;
    }

    /* Helpers */

    /**
	 * Counts the total number of files in passed directory.
     * @param string $path absolute file path
	 */
	static public function countDirectoryFiles(string $path): int
	{
	    $count = 0;
	    
	    foreach(scandir($path) as $file)
	        if($file !== '.' && $file !== '..')
                $count ++;
        
	    return $count;
	}

    /**
     * Lists the directory files and folders.
     * @param string $path absolute directory path
     */
    static public function getDirectoryContent(string $path): array
    {
        $files = [];
        $path = preg_replace('/\/$/', '', $path);

        foreach(scandir($path) as $file)
	        if($file !== '.' && $file !== '..')
                if(is_file($path.'/'.$file) || is_dir($path.'/'.$file))
                    $files[] = $path.'/'.$file;

        return $files;
    }
}