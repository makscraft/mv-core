<?php
/**
 * Session manager for MV applications, utilizing native PHP sessions.
 * Stores session data in separate containers with hashed keys.
 * The default session is labeled 'front' and can be accessed using 
 * Session::get/set('key', 'value') anywhere in the application.
 */
class Session
{
    /**
     * Label of current container.
     * @var string
     */
    private static ?string $current = null;

    /**
     * Data and parameters of current container, loaded on Session::start().
     * @var array
     */
    private static ?array $container = null;

    /**
     * 
     */
    private static array $lazy_containers = [];

    /**
     * Disabled constructor.
     */
    private function __construct() {}

	/**
	 * Checks if PHP session is already started.
	 * @return bool
	 */
	static public function isStarted(): bool
	{
		return session_status() === PHP_SESSION_ACTIVE;
	}

    /**
     * Checks if session cookie has come with current http request.
     */
    static public function hasSessionCookie(): bool
    {
        return Http::getCookie(session_name(), '') !== '';
    }

    /**
     * Starts the session for certain container.
     * @param string $container label of needed container
     */
    static public function start(string $container = 'front')
    {
        if($container === '')
            return;

        if(!Service::sessionIsStarted())
            session_start([
                'cookie_lifetime' => 0,
                'cookie_path' => Registry::get('MainPath'),
                'cookie_httponly' => Registry::get('HttpOnlyCookie', true),
                'cookie_secure' => Http::isHttps(),
                'cookie_samesite' => 'Lax',
                'use_strict_mode' => true,
                'use_only_cookies' => true
            ]);
        
        $key = self::generateKey($container);
        
        if(!array_key_exists($key, $_SESSION))
            $_SESSION[$key] = [
                'key' => $key,
                'ip_hash' => Service::fastHash(Http::getIpAddress()),
                'browser_name' => Debug::browser(),
                'browser_hash' => Service::fastHash(Http::getUserAgent()),
                'start_time' => time(),
                'data' => []            
            ];

        self::$current = $container;
        self::$container = $_SESSION[$key];
    }

    /**
     * 
     */
    static public function lazyStart(string $container = 'front')
    {
        if($container === '')
            return;
        
        if(!in_array($container, self::$lazy_containers))
            self::$lazy_containers[] = $container;

        if(self::hasSessionCookie())
            self::start($container);
        else
        {
            self::$current = $container;
            self::$container = ['key' => null, 'data' => []];
        }
    }
    
    /**
     * Creates hashed key for container to store data in session.
     * @param string $container label of needed container
     */
    static private function generateKey(string $container): string
    {
        return $container.'_'.Service::fastHash($container.Registry::get('SecretCode').session_id());
    }
    
    /**
     * Saves the current container data into session global array.
     */
    private static function flush()
    {
        if(self::$current && self::$container['key'])
            $_SESSION[self::$container['key']] = self::$container;
    }

    /**
     * Returns the label of current session container.
     */
    static public function current(): ?string
    {
        return self::$current;
    }

    /**
     * Returns one parameter of current session.
     * @param string $key like 'start_time', 'ip_hash', 'browser_hash'
     */
    static public function getParameter(string $key)
    {
        if(self::$current !== null && is_array(self::$container))
            if(array_key_exists($key, self::$container) && $key !== 'key')
                return self::$container[$key];
    }

    /**
     * Checks if the certain session container was started before.
     * @param string $container label of needed container
     * @return bool true if the continer exists in global session
     */
    static public function exists(string $container = 'front'): bool
    {
        if($container === '' || !Service::sessionIsStarted())
            return false;

        return array_key_exists(self::generateKey($container), $_SESSION);
    }

    /**
     * Removes all container data from global session.
     * @param string $container label of needed container
     * @return bool true if the operation was performed
     */
    static public function destroy(string $container): bool
    {
        if(!self::exists($container))
            return false;

        unset($_SESSION[self::generateKey($container)]);

        if(self::$current === $container)
            self::$current = self::$container = null;

        return true;
    }

    /**
     * Returns all session data for current container.
     */
    static public function all(): array
    {
        return self::$container !== null && is_array(self::$container['data']) ? self::$container['data'] : [];
    }

    /**
     * Sets one value by key into current session container.
     */
    static public function set(string $key, mixed $value): mixed
    {
        if(self::$current === null)
            Debug::displayError('Session container is not started. You need to run Session::start() before.');

        if(in_array(self::$current, self::$lazy_containers) && self::$container['key'] === null && !self::hasSessionCookie())
            self::start(self::$current);

        self::$container['data'][$key] = $value;
        self::flush();

        return $value;
    }

    /**
     * Returns one value by key from current session container.
     */
    static public function get(string $key, mixed $default = null)
    {
        if(self::$current === null)
            Debug::displayError('Session container is not started. You need to run Session::start() before.');

        if(array_key_exists($key, self::$container['data']))
            return self::$container['data'][$key];
        else
            return $default;
    }

    /**
     * Checks if the current session data has passed keys.
     */
    static public function has(string ...$keys): bool
    {
        if(!isset(self::$container['data']) || !count($keys))
            return false;

        foreach($keys as $key)
            if(!array_key_exists($key, self::$container['data']))
                return false;

        return true;
    }

    /**
     * Removes one value by key from current session container.
     * @return bool true if the operation was performed
     */
    static public function remove(string $key): bool
    {
        if(self::$current === null)
            Debug::displayError('Session container is not started. You need to run Session::start() before.');

        if(array_key_exists($key, self::$container['data']))
        {
            unset(self::$container['data'][$key]);
            self::flush();

            return true;
        }

        return false;
    }

    /**
     * Removes all session data from current container.
     * @param string $container label of needed container
     * @return bool true if the operation was performed
     */
    static public function clear(string $container = 'front'): bool
    {
        if(self::exists($container))
        {
            self::$container['data'] = [];
            self::flush();

            return true;
        }

        return false;
    }

    /**
     * Gets value right from passed container without switch of current session container.
     */
    static public function getFromContainer(string $container, string $key, mixed $default = null)
    {
        if($container === '')
            Debug::displayError('Session container name has not been passed in first argument.');

        if(!self::exists($container) || $key === '')
            return $default;

        $container_key = self::generateKey($container);

        if(isset($_SESSION[$container_key]['data'][$key]))
            return $_SESSION[$container_key]['data'][$key];
        else
            return $default;
    }

    /**
     * Puts value right into passed container (if started) without switch of current session container.
     */
    static public function addToContainer(string $container, string $key, mixed $value)
    {
        if($container === '')
            Debug::displayError('Session container name has not been passed in first argument.');
        
        if(!self::exists($container))
            Debug::displayError("Session container is not started. You need to run Session::start('".$container."') before.");

        $container_key = self::generateKey($container);

        if($key)
            $_SESSION[$container_key]['data'][$key] = $value;
    }

    /**
     * Removes the value by key right from passed container without switch of current session container.
     */
    static public function removeFromContainer(string $container, string $key)
    {
        if($container === '')
            Debug::displayError('Session container name has not been passed in first argument.');

        if(!self::exists($container) || $key === '')
            return;

        $container_key = self::generateKey($container);

        if(isset($_SESSION[$container_key]['data'][$key]))
            unset($_SESSION[$container_key]['data'][$key]);
    }

    /**
     * Takes the value directly from $_SESSION global array.
     */
    static public function getValueDirectly(string $key, mixed $default = null): mixed
    {
        return isset($_SESSION, $_SESSION[$key]) ? trim($_SESSION[$key]) : $default;
    }

    /**
     * Puts the value directly into $_SESSION global array.
     */
    static public function putValueDirectly(string $key, mixed $value)
    {
        if(isset($_SESSION))
            $_SESSION[$key] = $value;
    }    
}