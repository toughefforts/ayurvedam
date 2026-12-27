<?php

/**
 * Secure Environment Configuration Loader
 * Loads environment variables from .env file
 */

class AyurVedamEnv {
    private static $loaded = false;
    private static $vars = [];

    public static function load($path = null) {
        if (self::$loaded) {
            return;
        }

        $path = $path ?: dirname(__DIR__) . '/.env';
        
        if (!file_exists($path)) {
            throw new Exception("Environment file not found: {$path}");
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        
        foreach ($lines as $line) {
            // Skip comments and empty lines
            if (strpos(trim($line), '#') === 0 || trim($line) === '') {
                continue;
            }

            // Parse key=value pairs
            if (strpos($line, '=') !== false) {
                list($key, $value) = explode('=', $line, 2);
                $key = trim($key);
                $value = trim($value);
                
                // Remove quotes if present
                if ((substr($value, 0, 1) === '"' && substr($value, -1) === '"') ||
                    (substr($value, 0, 1) === "'" && substr($value, -1) === "'")) {
                    $value = substr($value, 1, -1);
                }
                
                self::$vars[$key] = $value;
                
                // Also set as environment variable
                putenv("{$key}={$value}");
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
            }
        }

        self::$loaded = true;
    }

    public static function get($key, $default = null) {
        if (!self::$loaded) {
            self::load();
        }

        return self::$vars[$key] ?? $default;
    }

    public static function require($key) {
        $value = self::get($key);
        if ($value === null) {
            throw new Exception("Required environment variable '{$key}' is not set");
        }
        return $value;
    }

    public static function all() {
        if (!self::$loaded) {
            self::load();
        }
        return self::$vars;
    }
}

// Auto-load environment variables
try {
    AyurVedamEnv::load();
} catch (Exception $e) {
    // In production, you might want to handle this differently
    error_log("Environment loading failed: " . $e->getMessage());
}
