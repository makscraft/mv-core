<?php
/**
 * Security features including the cureent PHP version checking.
 */
final class Security
{
    public const DENY_FILE_EXTENSIONS = [
        'phtml', 'php', 'php3', 'php4', 'php5', 'inc', 'pl', 'pm', 'cgi', 'lib', 'py', 'asp', 'aspx', 'jsp', 'jspx', 
        'jsw', 'jsv', 'jspf', 'cfm', 'cfml', 'cfc', 'dbm', 'js', 'mjs', 'cjs', 'jsx', 'ts', 'tsx', 'sh', 'bash', 'zsh',
        'command'
    ];

    static public function checkPhpVersion(): bool|string
    {
        $current = PHP_VERSION;
        $major_and_minor = PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;

        if(version_compare($current, '8.2.0', '<'))
            return 'Ensure the application runs on PHP version 8.2 or higher for full compatibility and security.';

        $safe = [
            '8.2' => '8.2.35',
            '8.3' => '8.3.36',
            '8.4' => '8.4.27',
            '8.5' => '8.5.12',
        ];

        $min_safe = $safe[$major_and_minor];

        if(version_compare($current, $min_safe, '<'))
        {
            $message = 'In the production environment, update your PHP '.$major_and_minor.' to at least version '.$min_safe;
            $message .= ' to avoid security threats.';

            return $message;
        }

        return true;
    }

    static public function checkHashValues(mixed $known, mixed $check): bool
    {
        if(!is_string($known) || !is_string($check))
            return false;

        $known = trim($known);
        $check = trim($check);

        if($known === '' || $check === '')
            return false;

        return hash_equals($known, $check);
    }

    static public function checkFilePath(string $file): bool
    {
        if(!is_file($file) || mb_strpos(basename($file), '.') === false)
            return false;

        $extension = Service::getExtension($file);
		
		if(in_array($extension, self::DENY_FILE_EXTENSIONS))
			return false;

		if(strpos($file, '..') !== false || strpos($file, './') !== false || str_starts_with(basename($file), '.'))
			return false;

        return true;
    }

    static public function checkFileMimeType(string $file, string $type = '', string $extension = ''): bool
    {
        if(!is_file($file))
            return false;

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file);
        $extension = $extension ? $extension : Service::getExtension($file);
        $extension = $extension === 'jpeg' ? 'jpg' : $extension;

        $threats = [
            'application/x-httpd-php', 'application/x-php', 'text/x-php', 'application/php', 'text/x-server-parsed-html',
            'application/x-cgi', 'application/x-perl', 'text/x-python', 'application/x-ruby', 'application/x-asp',
            'application/x-aspx', 'application/jsp', 'text/x-jsp', 'application/x-sh', 'application/x-shellscript',
            'text/x-shellscript', 'application/javascript', 'text/javascript', 'application/x-javascript', 'application/node',
            'text/x-ruby'
        ];

        if(in_array($mime, $threats))
            return false;

        if($type === 'image' && !in_array($mime, Registry::get('DefaultImagesMimeTypes')))
            return false;

        if($extension === 'svg' || $mime === 'image/svg+xml')
        {
            $content = file_get_contents($file);

            if($content === false || trim($content) === '')
                return false;

            $content = trim($content);

            if(preg_match('/<!DOCTYPE|<!ENTITY|<\s*script|<\s*iframe|<\s*embed|base64/iu', $content))
                return false;

            if(!preg_match('/^<svg(\s|>)/iu', $content))
                return false;
        }
        else if($type === 'image' || strpos($mime, 'image/') !== false)
        {
            if(@getimagesize($file) === false)
                return false;

            $allowed_mime_types = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/gif' => 'gif',
                'image/webp' => 'webp'
            ];

            if(!isset($allowed_mime_types[$mime]) || $allowed_mime_types[$mime] !== $extension)
                return false;
        }

        return true;
    }

    static public function generateUploadedFileHash(array|string $uploaded): string
    {
        if(is_string($uploaded))
        {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
        
            $uploaded = [
                'tmp_name' => $uploaded,
                'extension' => Service::getExtension($uploaded),
                'mime_type' => finfo_file($finfo, $uploaded)
            ];
        }

        $hash = Http::getIpAddress().Http::getUserAgent().$uploaded['extension'];
        $hash .= $uploaded['mime_type'].filesize($uploaded['tmp_name']);
        $hash .= Registry::get('SecretCode');

        return Service::fastHash($hash);
    }
}