<?php
declare(strict_types=1);

if (!function_exists('dm_doctor_image_root_path')) {
    function dm_doctor_image_root_path(): string
    {
        return dirname(__DIR__);
    }
}

if (!function_exists('dm_public_path_to_absolute')) {
    function dm_public_path_to_absolute(string $publicPath): string
    {
        return dm_doctor_image_root_path() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim($publicPath, '/'));
    }
}

if (!function_exists('dm_try_existing_public_image_path')) {
    function dm_try_existing_public_image_path(string $publicPath): string
    {
        $publicPath = ltrim(str_replace('\\', '/', trim($publicPath)), '/');
        if ($publicPath === '') {
            return '';
        }

        $absolutePath = dm_public_path_to_absolute($publicPath);
        if (is_file($absolutePath)) {
            return $publicPath;
        }

        $pathInfo = pathinfo($publicPath);
        $dirname = isset($pathInfo['dirname']) && $pathInfo['dirname'] !== '.' ? $pathInfo['dirname'] . '/' : '';
        $filename = (string) ($pathInfo['filename'] ?? '');
        $extension = strtolower((string) ($pathInfo['extension'] ?? ''));

        if ($filename === '' || $extension === '') {
            return '';
        }

        foreach (['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif'] as $alternateExtension) {
            if ($alternateExtension === $extension) {
                continue;
            }

            $alternatePath = $dirname . $filename . '.' . $alternateExtension;
            if (is_file(dm_public_path_to_absolute($alternatePath))) {
                return $alternatePath;
            }
        }

        return '';
    }
}

if (!function_exists('dm_build_doctor_image_index')) {
    function dm_build_doctor_image_index(): array
    {
        $directories = [
            dm_doctor_image_root_path() . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'doctors',
            dm_doctor_image_root_path() . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'doctors',
        ];

        $index = [
            'basename' => [],
            'stem' => [],
        ];

        foreach ($directories as $directory) {
            if (!is_dir($directory)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
            );

            foreach ($iterator as $fileInfo) {
                if (!$fileInfo instanceof SplFileInfo || !$fileInfo->isFile()) {
                    continue;
                }

                $absolutePath = str_replace('\\', '/', $fileInfo->getPathname());
                $rootPath = str_replace('\\', '/', dm_doctor_image_root_path()) . '/';
                if (strpos($absolutePath, $rootPath) !== 0) {
                    continue;
                }

                $publicPath = substr($absolutePath, strlen($rootPath));
                $basenameKey = strtolower($fileInfo->getFilename());
                $stemKey = strtolower(pathinfo($fileInfo->getFilename(), PATHINFO_FILENAME));

                if ($basenameKey !== '' && !isset($index['basename'][$basenameKey])) {
                    $index['basename'][$basenameKey] = $publicPath;
                }

                if ($stemKey !== '' && !isset($index['stem'][$stemKey])) {
                    $index['stem'][$stemKey] = $publicPath;
                }
            }
        }

        return $index;
    }
}

if (!function_exists('dm_resolve_doctor_image_public_path')) {
    function dm_resolve_doctor_image_public_path(string $path): string
    {
        static $cache = [];
        static $imageIndex = null;

        $path = trim($path);
        if ($path === '') {
            return '';
        }

        if (preg_match('/^https?:\/\//i', $path)) {
            return $path;
        }

        $normalized = ltrim(str_replace('\\', '/', $path), '/');
        $cacheKey = strtolower($normalized);

        if (array_key_exists($cacheKey, $cache)) {
            return $cache[$cacheKey];
        }

        $aliases = [$normalized];
        if (stripos($normalized, 'prdiatrics/') === 0) {
            $aliases[] = 'pediatrics/' . substr($normalized, strlen('prdiatrics/'));
        }

        $candidatePaths = [];
        foreach ($aliases as $alias) {
            $candidatePaths[] = $alias;

            if (!preg_match('#^(?:assets/|uploads/)#i', $alias)) {
                $candidatePaths[] = 'assets/images/' . $alias;
                $candidatePaths[] = 'assets/images/doctors/' . $alias;
                $candidatePaths[] = 'assets/images/doctors/treatments/' . $alias;
            }
        }

        $candidatePaths = array_values(array_unique(array_filter($candidatePaths)));

        foreach ($candidatePaths as $candidatePath) {
            $resolved = dm_try_existing_public_image_path($candidatePath);
            if ($resolved !== '') {
                $cache[$cacheKey] = $resolved;
                return $resolved;
            }
        }

        if ($imageIndex === null) {
            $imageIndex = dm_build_doctor_image_index();
        }

        $basenameKey = strtolower(basename($normalized));
        $stemKey = strtolower((string) pathinfo($normalized, PATHINFO_FILENAME));

        if ($basenameKey !== '' && isset($imageIndex['basename'][$basenameKey])) {
            $cache[$cacheKey] = $imageIndex['basename'][$basenameKey];
            return $cache[$cacheKey];
        }

        if ($stemKey !== '' && isset($imageIndex['stem'][$stemKey])) {
            $cache[$cacheKey] = $imageIndex['stem'][$stemKey];
            return $cache[$cacheKey];
        }

        $cache[$cacheKey] = '';
        return '';
    }
}

if (!function_exists('dm_build_image_url')) {
    function dm_build_image_url(string $path): string
    {
        $resolvedPath = dm_resolve_doctor_image_public_path($path);
        if ($resolvedPath === '') {
            return '';
        }

        if (preg_match('/^https?:\/\//i', $resolvedPath)) {
            return $resolvedPath;
        }

        $resolvedPath = '/' . ltrim($resolvedPath, '/');

        if (function_exists('reception_url')) {
            return reception_url($resolvedPath);
        }

        if (function_exists('admin_url')) {
            return admin_url($resolvedPath);
        }

        return ltrim($resolvedPath, '/');
    }
}
