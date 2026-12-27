<?php

if (!function_exists('app_root')) {
    function app_root(): string
    {
        static $appRoot = null;

        if ($appRoot !== null) {
            return $appRoot;
        }

        $documentRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
        $projectRoot = str_replace('\\', '/', realpath(dirname(__DIR__)) ?: dirname(__DIR__));
        $projectName = trim(basename($projectRoot), '/');

        if ($documentRoot !== '' && $projectRoot !== '' && stripos($projectRoot, $documentRoot) === 0) {
            $relativePath = trim(substr($projectRoot, strlen($documentRoot)), '/');
            $appRoot = $relativePath === '' ? '' : '/' . $relativePath;
            return $appRoot;
        }

        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        if ($scriptName !== '' && $projectName !== '') {
            $segments = array_values(array_filter(explode('/', trim($scriptName, '/'))));
            $projectIndex = array_search($projectName, $segments, true);

            if ($projectIndex !== false) {
                $appRoot = '/' . implode('/', array_slice($segments, 0, $projectIndex + 1));
                return $appRoot === '/' ? '' : $appRoot;
            }
        }

        if ($projectName === '' || $projectName === 'htdocs') {
            $appRoot = '';
            return $appRoot;
        }

        $appRoot = '/' . $projectName;
        return $appRoot;
    }
}

if (!function_exists('app_url')) {
    function app_url(string $path = ''): string
    {
        if ($path === '') {
            return app_root();
        }

        return app_root() . '/' . ltrim($path, '/');
    }
}

if (!defined('BASE_URL')) {
    define('BASE_URL', app_root());
}
