<?php
declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    header('Location: ../admin_panel');
    exit;
}

/*
|--------------------------------------------------------------------------
| File Manager Helpers
|--------------------------------------------------------------------------
*/

if (!function_exists('file_manager_css_href')) {
    function file_manager_css_href(): string
    {
        $isEmbeddedView = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__;

        if (function_exists('admin_url')) {
            return admin_url('/assets/css/others/file_manager.css');
        }

        return $isEmbeddedView
            ? 'assets/css/others/file_manager.css'
            : '../assets/css/others/file_manager.css';
    }
}

if (!function_exists('file_manager_session_key')) {
    function file_manager_session_key(string $key): string
    {
        $normalizedKey = preg_replace('/[^a-z0-9_]+/i', '_', trim($key)) ?? 'default';
        $normalizedKey = trim($normalizedKey, '_');

        return 'admin_panel_file_manager_' . ($normalizedKey !== '' ? $normalizedKey : 'default');
    }
}

if (!function_exists('file_manager_project_root')) {
    function file_manager_project_root(): string
    {
        return str_replace('\\', '/', realpath(dirname(__DIR__)) ?: dirname(__DIR__));
    }
}

if (!function_exists('file_manager_allowed_extensions')) {
    function file_manager_allowed_extensions(): array
    {
        return ['php', 'css', 'js', 'txt', 'md', 'json', 'html', 'htaccess'];
    }
}

if (!function_exists('file_manager_is_allowed_upload_extension')) {
    function file_manager_is_allowed_upload_extension(string $fileName): bool
    {
        $name = strtolower(trim($fileName));

        if ($name === '.htaccess') {
            return true;
        }

        $extension = strtolower((string) pathinfo($fileName, PATHINFO_EXTENSION));

        return in_array($extension, file_manager_allowed_extensions(), true);
    }
}

if (!function_exists('file_manager_normalize_relative_path')) {
    function file_manager_normalize_relative_path(string $path): ?string
    {
        $path = trim(str_replace('\\', '/', $path));
        $path = preg_replace('#/+#', '/', $path);
        $path = ltrim((string) $path, '/');

        if ($path === '') {
            return null;
        }

        $segments = [];

        foreach (explode('/', $path) as $segment) {
            $segment = trim($segment);

            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                return null;
            }

            $segments[] = $segment;
        }

        if (!$segments) {
            return null;
        }

        return implode('/', $segments);
    }
}

if (!function_exists('file_manager_normalize_relative_directory')) {
    function file_manager_normalize_relative_directory(string $path): ?string
    {
        $path = trim(str_replace('\\', '/', $path));
        $path = preg_replace('#/+#', '/', $path);
        $path = trim((string) $path, '/');

        if ($path === '') {
            return '';
        }

        return file_manager_normalize_relative_path($path);
    }
}

if (!function_exists('file_manager_is_blocked_relative')) {
    function file_manager_is_blocked_relative(string $relativePath): bool
    {
        $relativePath = ltrim(str_replace('\\', '/', $relativePath), '/');

        foreach (['uploads/', 'assets/uploads/', 'database/', 'logs/', 'tmp/', 'mail/', '.git/', 'vendor/'] as $prefix) {
            if (stripos($relativePath, $prefix) === 0) {
                return true;
            }
        }

        return false;
    }
}

if (!function_exists('file_manager_is_editable_relative')) {
    function file_manager_is_editable_relative(string $relativePath): bool
    {
        $relativePath = trim(str_replace('\\', '/', $relativePath), '/');

        if ($relativePath === '.htaccess') {
            return true;
        }

        $extension = strtolower((string) pathinfo($relativePath, PATHINFO_EXTENSION));

        return in_array($extension, file_manager_allowed_extensions(), true);
    }
}

if (!function_exists('file_manager_is_safe_folder_name')) {
    function file_manager_is_safe_folder_name(string $folderName): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9_\-\. ]+$/', $folderName);
    }
}

if (!function_exists('file_manager_is_safe_file_name')) {
    function file_manager_is_safe_file_name(string $fileName): bool
    {
        if ($fileName === '.htaccess') {
            return true;
        }

        return (bool) preg_match('/^[A-Za-z0-9_\-\. ]+$/', $fileName);
    }
}

if (!function_exists('file_manager_resolve_target')) {
    function file_manager_resolve_target(string $relativePath, bool $allowCreate = false): ?string
    {
        $normalized = file_manager_normalize_relative_path($relativePath);

        if ($normalized === null || file_manager_is_blocked_relative($normalized) || !file_manager_is_editable_relative($normalized)) {
            return null;
        }

        $root = file_manager_project_root();
        $fullPath = $root . '/' . $normalized;

        if (file_exists($fullPath)) {
            $realPath = str_replace('\\', '/', realpath($fullPath) ?: $fullPath);
            return stripos($realPath, $root) === 0 ? $realPath : null;
        }

        if (!$allowCreate) {
            return null;
        }

        $directory = dirname($fullPath);
        $directoryReal = str_replace('\\', '/', realpath($directory) ?: $directory);

        if (stripos($directoryReal, $root) === 0) {
            return $fullPath;
        }

        return null;
    }
}

if (!function_exists('file_manager_resolve_folder_target')) {
    function file_manager_resolve_folder_target(string $relativePath, bool $allowCreate = false): ?string
    {
        $normalized = file_manager_normalize_relative_directory($relativePath);

        if ($normalized === null) {
            return null;
        }

        if ($normalized !== '' && file_manager_is_blocked_relative($normalized . '/')) {
            return null;
        }

        $root = file_manager_project_root();
        $fullPath = $normalized === '' ? $root : $root . '/' . $normalized;

        if (file_exists($fullPath)) {
            $realPath = str_replace('\\', '/', realpath($fullPath) ?: $fullPath);
            return stripos($realPath, $root) === 0 ? $realPath : null;
        }

        if (!$allowCreate) {
            return null;
        }

        $directory = dirname($fullPath);
        $directoryReal = str_replace('\\', '/', realpath($directory) ?: $directory);

        if (stripos($directoryReal, $root) === 0) {
            return $fullPath;
        }

        return null;
    }
}

if (!function_exists('file_manager_build_url')) {
    function file_manager_build_url(string $baseUrl, array $params = []): string
    {
        $query = [];

        foreach ($params as $key => $value) {
            $normalizedKey = trim((string) $key);

            if ($normalizedKey === '' || $value === null) {
                continue;
            }

            $normalizedValue = trim((string) $value);

            if ($normalizedValue === '') {
                continue;
            }

            $query[$normalizedKey] = $normalizedValue;
        }

        if (!$query) {
            return $baseUrl;
        }

        return $baseUrl . '?' . http_build_query($query);
    }
}

if (!function_exists('file_manager_parse_open_folders_from_string')) {
    function file_manager_parse_open_folders_from_string(string $raw): array
    {
        $raw = trim($raw);

        if ($raw === '') {
            return [];
        }

        $items = explode('|', $raw);
        $folders = [];

        foreach ($items as $item) {
            $normalized = file_manager_normalize_relative_directory($item);

            if ($normalized === null || $normalized === '') {
                continue;
            }

            if (file_manager_is_blocked_relative($normalized . '/')) {
                continue;
            }

            $fullPath = file_manager_project_root() . '/' . $normalized;

            if (!is_dir($fullPath)) {
                continue;
            }

            $folders[$normalized] = $normalized;
        }

        return array_values($folders);
    }
}

if (!function_exists('file_manager_panel_url')) {
    function file_manager_panel_url(
        string $baseUrl,
        ?string $relativePath = null,
        string $search = '',
        array $openFolders = [],
        ?string $focusFolder = null
    ): string {
        return file_manager_build_url($baseUrl, [
            'section' => 'file-manager',
            'file' => $relativePath,
            'q' => $search,
            'open' => $openFolders ? implode('|', $openFolders) : null,
            'folder' => $focusFolder,
        ]);
    }
}

if (!function_exists('file_manager_normalize_focus_folder')) {
    function file_manager_normalize_focus_folder(?string $folder): ?string
    {
        $folder = trim((string) $folder);

        if ($folder === '') {
            return null;
        }

        $normalized = file_manager_normalize_relative_directory($folder);

        if ($normalized === null || $normalized === '') {
            return null;
        }

        if (file_manager_is_blocked_relative($normalized . '/')) {
            return null;
        }

        $target = file_manager_resolve_folder_target($normalized, false);

        if ($target === null || !is_dir($target)) {
            return null;
        }

        return $normalized;
    }
}

if (!function_exists('file_manager_folder_branch')) {
    function file_manager_folder_branch(?string $folder): array
    {
        $normalized = file_manager_normalize_focus_folder($folder);

        if ($normalized === null) {
            return [];
        }

        $branch = [];
        $path = '';

        foreach (explode('/', $normalized) as $segment) {
            $path = $path === '' ? $segment : $path . '/' . $segment;
            $branch[] = $path;
        }

        return $branch;
    }
}

if (!function_exists('file_manager_selected_file_focus_folder')) {
    function file_manager_selected_file_focus_folder(?string $selectedFile): ?string
    {
        if (!is_string($selectedFile) || trim($selectedFile) === '') {
            return null;
        }

        $normalizedFile = file_manager_normalize_relative_path($selectedFile);

        if ($normalizedFile === null) {
            return null;
        }

        $directory = trim(str_replace('\\', '/', dirname($normalizedFile)), '.');

        return $directory !== '' ? file_manager_normalize_focus_folder($directory) : null;
    }
}

if (!function_exists('file_manager_toggle_focus_folder')) {
    function file_manager_toggle_focus_folder(array $openFolders, string $folderRelative): ?string
    {
        $normalized = file_manager_normalize_focus_folder($folderRelative);

        if ($normalized === null) {
            return null;
        }

        if (in_array($normalized, $openFolders, true)) {
            $parent = trim(str_replace('\\', '/', dirname($normalized)), '.');

            return $parent !== '' ? file_manager_normalize_focus_folder($parent) : null;
        }

        return $normalized;
    }
}

if (!function_exists('file_manager_store_state')) {
    function file_manager_store_state(?string $selectedFile, string $search, array $openFolders, ?string $focusFolder = null): void
    {
        $normalizedSelectedFile = null;

        if (is_string($selectedFile) && trim($selectedFile) !== '') {
            $candidate = file_manager_normalize_relative_path($selectedFile);

            if ($candidate !== null && !file_manager_is_blocked_relative($candidate) && file_manager_is_editable_relative($candidate)) {
                $normalizedSelectedFile = $candidate;
            }
        }

        if ($normalizedSelectedFile !== null) {
            $_SESSION[file_manager_session_key('selected_file')] = $normalizedSelectedFile;
        } else {
            unset($_SESSION[file_manager_session_key('selected_file')]);
        }

        $search = trim($search);

        if ($search !== '') {
            $_SESSION[file_manager_session_key('search')] = $search;
        } else {
            unset($_SESSION[file_manager_session_key('search')]);
        }

        $normalizedFocusFolder = file_manager_normalize_focus_folder($focusFolder);

        if ($normalizedFocusFolder === null) {
            $normalizedFocusFolder = file_manager_selected_file_focus_folder($normalizedSelectedFile);
        }

        $normalizedOpenFolders = [];

        if ($normalizedFocusFolder !== null) {
            foreach (file_manager_folder_branch($normalizedFocusFolder) as $folder) {
                $normalizedOpenFolders[$folder] = $folder;
            }
        } elseif ($normalizedSelectedFile === null) {
            foreach ($openFolders as $folder) {
                $normalized = file_manager_normalize_focus_folder((string) $folder);

                if ($normalized === null) {
                    continue;
                }

                foreach (file_manager_folder_branch($normalized) as $branchFolder) {
                    $normalizedOpenFolders[$branchFolder] = $branchFolder;
                }

                $normalizedFocusFolder = $normalized;
                break;
            }
        }

        if ($normalizedOpenFolders) {
            $_SESSION[file_manager_session_key('open_folders')] = array_values($normalizedOpenFolders);
        } else {
            unset($_SESSION[file_manager_session_key('open_folders')]);
        }

        if ($normalizedFocusFolder !== null) {
            $_SESSION[file_manager_session_key('focus_folder')] = $normalizedFocusFolder;
        } else {
            unset($_SESSION[file_manager_session_key('focus_folder')]);
        }
    }
}

if (!function_exists('file_manager_current_search')) {
    function file_manager_current_search(): string
    {
        return trim((string) ($_SESSION[file_manager_session_key('search')] ?? ''));
    }
}

if (!function_exists('file_manager_parse_open_folders')) {
    function file_manager_parse_open_folders(): array
    {
        $stored = $_SESSION[file_manager_session_key('open_folders')] ?? [];

        if (!is_array($stored)) {
            return [];
        }

        return file_manager_parse_open_folders_from_string(implode('|', array_map('strval', $stored)));
    }
}

if (!function_exists('file_manager_selected_file')) {
    function file_manager_selected_file(): ?string
    {
        $file = trim((string) ($_SESSION[file_manager_session_key('selected_file')] ?? ''));
        $normalized = file_manager_normalize_relative_path($file);

        if ($normalized === null || file_manager_is_blocked_relative($normalized) || !file_manager_is_editable_relative($normalized)) {
            return null;
        }

        return $normalized;
    }
}

if (!function_exists('file_manager_current_focus_folder')) {
    function file_manager_current_focus_folder(): ?string
    {
        return file_manager_normalize_focus_folder((string) ($_SESSION[file_manager_session_key('focus_folder')] ?? ''));
    }
}

if (!function_exists('file_manager_capture_query_state')) {
    function file_manager_capture_query_state(string $panelUrl): void
    {
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
            return;
        }

        $hasSectionParam = array_key_exists('section', $_GET);
        $requestedSection = trim((string) ($_GET['section'] ?? ''));
        $hasFileParam = array_key_exists('file', $_GET);
        $hasSearchParam = array_key_exists('q', $_GET);
        $hasOpenParam = array_key_exists('open', $_GET);
        $hasFolderParam = array_key_exists('folder', $_GET);

        $isFileManagerRequest = ($hasSectionParam && $requestedSection === 'file-manager')
            || $hasFileParam
            || $hasOpenParam
            || $hasFolderParam;

        if (!$isFileManagerRequest) {
            return;
        }

        $selectedFile = null;

        if ($hasFileParam) {
            $candidate = file_manager_normalize_relative_path((string) ($_GET['file'] ?? ''));

            if ($candidate !== null && !file_manager_is_blocked_relative($candidate) && file_manager_is_editable_relative($candidate)) {
                $selectedFile = $candidate;
            }
        }

        $search = $hasSearchParam ? trim((string) ($_GET['q'] ?? '')) : '';
        $openFolders = $hasOpenParam
            ? file_manager_parse_open_folders_from_string((string) ($_GET['open'] ?? ''))
            : [];
        $focusFolder = $hasFolderParam
            ? file_manager_normalize_focus_folder((string) ($_GET['folder'] ?? ''))
            : null;

        file_manager_store_state($selectedFile, $search, $openFolders, $focusFolder);
        $_SESSION['admin_panel_initial_section'] = 'file-manager';
        header('Location: ' . $panelUrl);
        exit;
    }
}

if (!function_exists('file_manager_add_parent_folders')) {
    function file_manager_add_parent_folders(array $openFolders, ?string $relativePath): array
    {
        if ($relativePath === null || trim($relativePath) === '') {
            return array_values(array_unique($openFolders));
        }

        $directory = trim(str_replace('\\', '/', dirname($relativePath)), '.');

        if ($directory === '') {
            return array_values(array_unique($openFolders));
        }

        $path = '';
        foreach (explode('/', $directory) as $segment) {
            $path = $path === '' ? $segment : $path . '/' . $segment;
            $openFolders[] = $path;
        }

        return array_values(array_unique($openFolders));
    }
}

if (!function_exists('file_manager_toggle_folder_state')) {
    function file_manager_toggle_folder_state(array $openFolders, string $folderRelative): array
    {
        $normalized = file_manager_normalize_focus_folder($folderRelative);

        if ($normalized === null) {
            return [];
        }

        if (in_array($normalized, $openFolders, true)) {
            $parent = trim(str_replace('\\', '/', dirname($normalized)), '.');

            return $parent !== '' ? file_manager_folder_branch($parent) : [];
        }

        return file_manager_folder_branch($normalized);
    }
}

if (!function_exists('file_manager_recursive_delete')) {
    function file_manager_recursive_delete(string $path): bool
    {
        if (!file_exists($path)) {
            return true;
        }

        if (is_file($path) || is_link($path)) {
            return @unlink($path);
        }

        $items = scandir($path);
        if ($items === false) {
            return false;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $child = $path . '/' . $item;

            if (!file_manager_recursive_delete($child)) {
                return false;
            }
        }

        return @rmdir($path);
    }
}

if (!function_exists('file_manager_collect_structure')) {
    function file_manager_collect_structure(string $search = ''): array
    {
        $root = file_manager_project_root();

        $tree = [
            'name' => basename($root),
            'relative' => '',
            'folders' => [],
            'files' => [],
        ];

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $fileInfo) {
            $fullPath = str_replace('\\', '/', $fileInfo->getPathname());
            $relativePath = ltrim(substr($fullPath, strlen($root)), '/');

            if ($relativePath === '') {
                continue;
            }

            if ($fileInfo->isDir()) {
                if (file_manager_is_blocked_relative($relativePath . '/')) {
                    continue;
                }

                if ($search !== '' && stripos($relativePath, $search) === false) {
                    continue;
                }

                file_manager_insert_folder_node($tree, $relativePath);
                continue;
            }

            if (file_manager_is_blocked_relative($relativePath) || !file_manager_is_editable_relative($relativePath)) {
                continue;
            }

            if ($search !== '' && stripos($relativePath, $search) === false) {
                continue;
            }

            file_manager_insert_file_node($tree, [
                'name' => basename($relativePath),
                'relative' => $relativePath,
                'size' => (int) $fileInfo->getSize(),
                'modified_at' => date('d M Y h:i A', $fileInfo->getMTime()),
            ]);
        }

        file_manager_sort_structure($tree);

        return $tree;
    }
}

if (!function_exists('file_manager_insert_folder_node')) {
    function file_manager_insert_folder_node(array &$tree, string $relativePath): void
    {
        $segments = explode('/', trim($relativePath, '/'));
        $node = &$tree;
        $currentPath = '';

        foreach ($segments as $segment) {
            $currentPath = $currentPath === '' ? $segment : $currentPath . '/' . $segment;

            if (!isset($node['folders'][$segment])) {
                $node['folders'][$segment] = [
                    'name' => $segment,
                    'relative' => $currentPath,
                    'folders' => [],
                    'files' => [],
                ];
            }

            $node = &$node['folders'][$segment];
        }
    }
}

if (!function_exists('file_manager_insert_file_node')) {
    function file_manager_insert_file_node(array &$tree, array $file): void
    {
        $relativePath = (string) ($file['relative'] ?? '');
        $segments = explode('/', trim($relativePath, '/'));
        $fileName = array_pop($segments);

        if ($fileName === null || $fileName === '') {
            return;
        }

        $node = &$tree;
        $currentPath = '';

        foreach ($segments as $segment) {
            $currentPath = $currentPath === '' ? $segment : $currentPath . '/' . $segment;

            if (!isset($node['folders'][$segment])) {
                $node['folders'][$segment] = [
                    'name' => $segment,
                    'relative' => $currentPath,
                    'folders' => [],
                    'files' => [],
                ];
            }

            $node = &$node['folders'][$segment];
        }

        $node['files'][$fileName] = $file;
    }
}

if (!function_exists('file_manager_sort_structure')) {
    function file_manager_sort_structure(array &$node): void
    {
        if (!empty($node['folders'])) {
            uksort($node['folders'], static function (string $left, string $right): int {
                return strnatcasecmp($left, $right);
            });

            foreach ($node['folders'] as &$childFolder) {
                file_manager_sort_structure($childFolder);
            }
            unset($childFolder);
        }

        if (!empty($node['files'])) {
            uksort($node['files'], static function (string $left, string $right): int {
                return strnatcasecmp($left, $right);
            });
        }
    }
}

if (!function_exists('file_manager_collect_folder_items')) {
    function file_manager_collect_folder_items(?string $relativeFolder): array
    {
        $relativeFolder = file_manager_normalize_focus_folder($relativeFolder);

        if ($relativeFolder === null) {
            return [];
        }

        $folderPath = file_manager_resolve_folder_target($relativeFolder, false);

        if ($folderPath === null || !is_dir($folderPath)) {
            return [];
        }

        $items = scandir($folderPath);
        if ($items === false) {
            return [];
        }

        $result = [
            'folders' => [],
            'files' => [],
        ];

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $childRelative = $relativeFolder . '/' . $item;
            $childFullPath = $folderPath . '/' . $item;

            if (is_dir($childFullPath)) {
                if (file_manager_is_blocked_relative($childRelative . '/')) {
                    continue;
                }

                $result['folders'][] = [
                    'name' => $item,
                    'relative' => $childRelative,
                ];
                continue;
            }

            if (file_manager_is_blocked_relative($childRelative) || !file_manager_is_editable_relative($childRelative)) {
                continue;
            }

            $result['files'][] = [
                'name' => $item,
                'relative' => $childRelative,
                'size' => (int) @filesize($childFullPath),
                'modified_at' => @filemtime($childFullPath) ? date('d M Y h:i A', (int) @filemtime($childFullPath)) : 'N/A',
            ];
        }

        usort($result['folders'], static function (array $left, array $right): int {
            return strnatcasecmp((string) ($left['name'] ?? ''), (string) ($right['name'] ?? ''));
        });

        usort($result['files'], static function (array $left, array $right): int {
            return strnatcasecmp((string) ($left['name'] ?? ''), (string) ($right['name'] ?? ''));
        });

        return $result;
    }
}

if (!function_exists('file_manager_format_bytes')) {
    function file_manager_format_bytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = (int) floor(log($bytes, 1024));
        $power = max(0, min($power, count($units) - 1));
        $value = $bytes / (1024 ** $power);

        return number_format($value, $power === 0 ? 0 : 2) . ' ' . $units[$power];
    }
}

if (!function_exists('file_manager_redirect_with_message')) {
    function file_manager_redirect_with_message(
        string $panelUrl,
        ?string $selectedFile,
        string $returnQuery,
        array $returnOpenFolders,
        string $type,
        string $message,
        ?string $focusFolder = null
    ): void {
        $_SESSION[$type] = $message;
        file_manager_store_state($selectedFile, $returnQuery, $returnOpenFolders, $focusFolder);
        $_SESSION['admin_panel_initial_section'] = 'file-manager';
        header('Location: ' . $panelUrl);
        exit;
    }
}

if (!function_exists('file_manager_handle_action')) {
    function file_manager_handle_action(string $action, string $panelUrl): void
    {
        $allowedActions = [
            'file_create',
            'file_save',
            'file_delete',
            'folder_create',
            'folder_delete',
            'file_upload',
            'file_move',
            'folder_move',
        ];

        if (!in_array($action, $allowedActions, true)) {
            return;
        }

        $returnQuery = trim((string) ($_POST['return_query'] ?? ''));
        $returnOpenFoldersRaw = trim((string) ($_POST['return_open_folders'] ?? ''));
        $returnOpenFolders = $returnOpenFoldersRaw !== '' ? explode('|', $returnOpenFoldersRaw) : [];
        $returnOpenFolders = array_values(array_filter(array_map('trim', $returnOpenFolders)));
        $returnFocusFolder = file_manager_normalize_focus_folder((string) ($_POST['return_focus_folder'] ?? ''));

        if ($action === 'file_create' || $action === 'file_save') {
            $relativePath = trim((string) ($_POST['relative_path'] ?? ''));
            $content = (string) ($_POST['content'] ?? '');
            $targetPath = file_manager_resolve_target($relativePath, true);

            $openFolders = file_manager_add_parent_folders($returnOpenFolders, $relativePath);
            $focusFolder = trim(str_replace('\\', '/', dirname($relativePath)), '.');
            $focusFolder = $focusFolder !== '' ? $focusFolder : $returnFocusFolder;

            if ($targetPath === null) {
                file_manager_redirect_with_message(
                    $panelUrl,
                    $relativePath !== '' ? $relativePath : null,
                    $returnQuery,
                    $openFolders,
                    'error',
                    'Only editable project files inside the site root can be managed here.',
                    $focusFolder
                );
            }

            $directory = dirname($targetPath);

            if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
                file_manager_redirect_with_message(
                    $panelUrl,
                    null,
                    $returnQuery,
                    $openFolders,
                    'error',
                    'Target directory could not be created.',
                    $focusFolder
                );
            }

            if (@file_put_contents($targetPath, $content) === false) {
                file_manager_redirect_with_message(
                    $panelUrl,
                    $relativePath,
                    $returnQuery,
                    $openFolders,
                    'error',
                    'File could not be saved.',
                    $focusFolder
                );
            }

            file_manager_redirect_with_message(
                $panelUrl,
                $relativePath,
                $returnQuery,
                $openFolders,
                'success',
                $action === 'file_create' ? 'New file created successfully.' : 'File saved successfully.',
                $focusFolder
            );
        }

        if ($action === 'file_delete') {
            $relativePath = trim((string) ($_POST['relative_path'] ?? ''));
            $targetPath = file_manager_resolve_target($relativePath, false);
            $focusFolder = trim(str_replace('\\', '/', dirname($relativePath)), '.');
            $focusFolder = $focusFolder !== '' ? $focusFolder : $returnFocusFolder;

            if ($targetPath === null || !is_file($targetPath)) {
                file_manager_redirect_with_message(
                    $panelUrl,
                    null,
                    $returnQuery,
                    $returnOpenFolders,
                    'error',
                    'Selected file could not be deleted.',
                    $focusFolder
                );
            }

            if (!@unlink($targetPath)) {
                file_manager_redirect_with_message(
                    $panelUrl,
                    $relativePath,
                    $returnQuery,
                    $returnOpenFolders,
                    'error',
                    'File delete failed.',
                    $focusFolder
                );
            }

            file_manager_redirect_with_message(
                $panelUrl,
                null,
                $returnQuery,
                $returnOpenFolders,
                'success',
                'File deleted successfully.',
                $focusFolder
            );
        }

        if ($action === 'folder_create') {
            $folderPath = trim((string) ($_POST['folder_path'] ?? ''));
            $normalized = file_manager_normalize_relative_directory($folderPath);

            if ($normalized === null) {
                file_manager_redirect_with_message(
                    $panelUrl,
                    null,
                    $returnQuery,
                    $returnOpenFolders,
                    'error',
                    'Invalid folder path.',
                    $returnFocusFolder
                );
            }

            if ($normalized !== '') {
                foreach (explode('/', $normalized) as $segment) {
                    if (!file_manager_is_safe_folder_name($segment)) {
                        file_manager_redirect_with_message(
                            $panelUrl,
                            null,
                            $returnQuery,
                            $returnOpenFolders,
                            'error',
                            'Folder name contains invalid characters.',
                            $returnFocusFolder
                        );
                    }
                }
            }

            $targetPath = file_manager_resolve_folder_target($normalized, true);

            if ($targetPath === null) {
                file_manager_redirect_with_message(
                    $panelUrl,
                    null,
                    $returnQuery,
                    $returnOpenFolders,
                    'error',
                    'Folder path is not allowed.',
                    $returnFocusFolder
                );
            }

            if (is_dir($targetPath)) {
                $openFolders = file_manager_add_parent_folders($returnOpenFolders, $normalized . '/dummy.txt');
                $openFolders[] = $normalized;
                file_manager_redirect_with_message(
                    $panelUrl,
                    null,
                    $returnQuery,
                    array_values(array_unique($openFolders)),
                    'success',
                    'Folder already exists.',
                    $normalized
                );
            }

            if (!@mkdir($targetPath, 0777, true) && !is_dir($targetPath)) {
                file_manager_redirect_with_message(
                    $panelUrl,
                    null,
                    $returnQuery,
                    $returnOpenFolders,
                    'error',
                    'Folder could not be created.',
                    $returnFocusFolder
                );
            }

            $openFolders = file_manager_add_parent_folders($returnOpenFolders, $normalized . '/dummy.txt');
            $openFolders[] = $normalized;

            file_manager_redirect_with_message(
                $panelUrl,
                null,
                $returnQuery,
                array_values(array_unique($openFolders)),
                'success',
                'Folder created successfully.',
                $normalized
            );
        }

        if ($action === 'folder_delete') {
            $folderPath = trim((string) ($_POST['folder_path'] ?? ''));
            $targetPath = file_manager_resolve_folder_target($folderPath, false);
            $normalized = file_manager_normalize_relative_directory($folderPath);

            if ($normalized === null || $normalized === '' || $targetPath === null || !is_dir($targetPath)) {
                file_manager_redirect_with_message(
                    $panelUrl,
                    null,
                    $returnQuery,
                    $returnOpenFolders,
                    'error',
                    'Selected folder could not be deleted.',
                    $returnFocusFolder
                );
            }

            if (!file_manager_recursive_delete($targetPath)) {
                file_manager_redirect_with_message(
                    $panelUrl,
                    null,
                    $returnQuery,
                    $returnOpenFolders,
                    'error',
                    'Folder delete failed.',
                    $returnFocusFolder
                );
            }

            $updatedOpenFolders = [];
            foreach ($returnOpenFolders as $folder) {
                if ($folder === $normalized || stripos($folder . '/', $normalized . '/') === 0) {
                    continue;
                }
                $updatedOpenFolders[] = $folder;
            }

            file_manager_redirect_with_message(
                $panelUrl,
                null,
                $returnQuery,
                $updatedOpenFolders,
                'success',
                'Folder deleted successfully.',
                null
            );
        }

        if ($action === 'file_upload') {
            $targetFolder = trim((string) ($_POST['target_folder'] ?? ''));
            $normalizedFolder = file_manager_normalize_relative_directory($targetFolder);

            if ($normalizedFolder === null) {
                file_manager_redirect_with_message(
                    $panelUrl,
                    null,
                    $returnQuery,
                    $returnOpenFolders,
                    'error',
                    'Invalid target folder.',
                    $returnFocusFolder
                );
            }

            $folderTarget = file_manager_resolve_folder_target($normalizedFolder, true);

            if ($folderTarget === null) {
                file_manager_redirect_with_message(
                    $panelUrl,
                    null,
                    $returnQuery,
                    $returnOpenFolders,
                    'error',
                    'Upload target folder is not allowed.',
                    $returnFocusFolder
                );
            }

            if (!isset($_FILES['upload_file']) || !is_array($_FILES['upload_file'])) {
                file_manager_redirect_with_message(
                    $panelUrl,
                    null,
                    $returnQuery,
                    $returnOpenFolders,
                    'error',
                    'No upload file received.',
                    $returnFocusFolder
                );
            }

            $upload = $_FILES['upload_file'];
            $originalName = trim((string) ($upload['name'] ?? ''));

            if ($originalName === '' || !file_manager_is_safe_file_name($originalName) || !file_manager_is_allowed_upload_extension($originalName)) {
                file_manager_redirect_with_message(
                    $panelUrl,
                    null,
                    $returnQuery,
                    $returnOpenFolders,
                    'error',
                    'Only editable and allowed file types can be uploaded.',
                    $returnFocusFolder
                );
            }

            if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                file_manager_redirect_with_message(
                    $panelUrl,
                    null,
                    $returnQuery,
                    $returnOpenFolders,
                    'error',
                    'Upload failed. Please try again.',
                    $returnFocusFolder
                );
            }

            if (
                empty($upload['tmp_name'])
                || !is_uploaded_file((string) $upload['tmp_name'])
                || (int) ($upload['size'] ?? 0) <= 0
                || (int) $upload['size'] > 10 * 1024 * 1024
            ) {
                file_manager_redirect_with_message(
                    $panelUrl,
                    null,
                    $returnQuery,
                    $returnOpenFolders,
                    'error',
                    'The uploaded file is invalid or larger than 10MB.',
                    $returnFocusFolder
                );
            }

            if (!is_dir($folderTarget) && !@mkdir($folderTarget, 0755, true) && !is_dir($folderTarget)) {
                file_manager_redirect_with_message(
                    $panelUrl,
                    null,
                    $returnQuery,
                    $returnOpenFolders,
                    'error',
                    'Upload folder could not be created.',
                    $returnFocusFolder
                );
            }

            $destination = rtrim($folderTarget, '/') . '/' . $originalName;
            $relativeFile = ($normalizedFolder !== '' ? $normalizedFolder . '/' : '') . $originalName;

            if (file_exists($destination)) {
                file_manager_redirect_with_message(
                    $panelUrl,
                    null,
                    $returnQuery,
                    $returnOpenFolders,
                    'error',
                    'A file with that name already exists. Rename the new file first.',
                    $returnFocusFolder
                );
            }

            if (!@move_uploaded_file((string) $upload['tmp_name'], $destination)) {
                file_manager_redirect_with_message(
                    $panelUrl,
                    null,
                    $returnQuery,
                    $returnOpenFolders,
                    'error',
                    'Uploaded file could not be moved.',
                    $returnFocusFolder
                );
            }

            $openFolders = $returnOpenFolders;
            if ($normalizedFolder !== '') {
                $openFolders = file_manager_add_parent_folders($openFolders, $relativeFile);
            }

            file_manager_redirect_with_message(
                $panelUrl,
                $relativeFile,
                $returnQuery,
                $openFolders,
                'success',
                'File uploaded successfully.',
                $normalizedFolder !== '' ? $normalizedFolder : $returnFocusFolder
            );
        }

        if ($action === 'file_move') {
            $source = trim((string) ($_POST['source_path'] ?? ''));
            $destination = trim((string) ($_POST['destination_path'] ?? ''));

            $sourcePath = file_manager_resolve_target($source, false);
            $destinationPath = file_manager_resolve_target($destination, true);

            if ($sourcePath === null || !is_file($sourcePath)) {
                file_manager_redirect_with_message(
                    $panelUrl,
                    null,
                    $returnQuery,
                    $returnOpenFolders,
                    'error',
                    'Source file not found.',
                    $returnFocusFolder
                );
            }

            if ($destinationPath === null) {
                file_manager_redirect_with_message(
                    $panelUrl,
                    $source,
                    $returnQuery,
                    $returnOpenFolders,
                    'error',
                    'Destination file path is invalid.',
                    $returnFocusFolder
                );
            }

            $destinationDirectory = dirname($destinationPath);

            if (!is_dir($destinationDirectory) && !@mkdir($destinationDirectory, 0777, true) && !is_dir($destinationDirectory)) {
                file_manager_redirect_with_message(
                    $panelUrl,
                    $source,
                    $returnQuery,
                    $returnOpenFolders,
                    'error',
                    'Destination directory could not be created.',
                    $returnFocusFolder
                );
            }

            if (!@rename($sourcePath, $destinationPath)) {
                file_manager_redirect_with_message(
                    $panelUrl,
                    $source,
                    $returnQuery,
                    $returnOpenFolders,
                    'error',
                    'File move failed.',
                    $returnFocusFolder
                );
            }

            $openFolders = file_manager_add_parent_folders($returnOpenFolders, $destination);
            $focusFolder = trim(str_replace('\\', '/', dirname($destination)), '.');

            file_manager_redirect_with_message(
                $panelUrl,
                $destination,
                $returnQuery,
                $openFolders,
                'success',
                'File moved successfully.',
                $focusFolder !== '' ? $focusFolder : $returnFocusFolder
            );
        }

        if ($action === 'folder_move') {
            $source = trim((string) ($_POST['source_folder_path'] ?? ''));
            $destination = trim((string) ($_POST['destination_folder_path'] ?? ''));

            $normalizedSource = file_manager_normalize_relative_directory($source);
            $normalizedDestination = file_manager_normalize_relative_directory($destination);

            $sourcePath = $normalizedSource !== null ? file_manager_resolve_folder_target($normalizedSource, false) : null;
            $destinationPath = $normalizedDestination !== null ? file_manager_resolve_folder_target($normalizedDestination, true) : null;

            if ($normalizedSource === null || $normalizedSource === '' || $sourcePath === null || !is_dir($sourcePath)) {
                file_manager_redirect_with_message(
                    $panelUrl,
                    null,
                    $returnQuery,
                    $returnOpenFolders,
                    'error',
                    'Source folder not found.',
                    $returnFocusFolder
                );
            }

            if ($normalizedDestination === null || $normalizedDestination === '' || $destinationPath === null) {
                file_manager_redirect_with_message(
                    $panelUrl,
                    null,
                    $returnQuery,
                    $returnOpenFolders,
                    'error',
                    'Destination folder path is invalid.',
                    $returnFocusFolder
                );
            }

            foreach (explode('/', $normalizedDestination) as $segment) {
                if (!file_manager_is_safe_folder_name($segment)) {
                    file_manager_redirect_with_message(
                        $panelUrl,
                        null,
                        $returnQuery,
                        $returnOpenFolders,
                        'error',
                        'Destination folder contains invalid characters.',
                        $returnFocusFolder
                    );
                }
            }

            $destinationDirectory = dirname($destinationPath);

            if (!is_dir($destinationDirectory) && !@mkdir($destinationDirectory, 0777, true) && !is_dir($destinationDirectory)) {
                file_manager_redirect_with_message(
                    $panelUrl,
                    null,
                    $returnQuery,
                    $returnOpenFolders,
                    'error',
                    'Destination parent directory could not be created.',
                    $returnFocusFolder
                );
            }

            if (!@rename($sourcePath, $destinationPath)) {
                file_manager_redirect_with_message(
                    $panelUrl,
                    null,
                    $returnQuery,
                    $returnOpenFolders,
                    'error',
                    'Folder move failed.',
                    $returnFocusFolder
                );
            }

            $updatedOpenFolders = [];
            foreach ($returnOpenFolders as $folder) {
                if ($folder === $normalizedSource || stripos($folder . '/', $normalizedSource . '/') === 0) {
                    continue;
                }
                $updatedOpenFolders[] = $folder;
            }

            $updatedOpenFolders[] = $normalizedDestination;

            file_manager_redirect_with_message(
                $panelUrl,
                null,
                $returnQuery,
                array_values(array_unique($updatedOpenFolders)),
                'success',
                'Folder moved successfully.',
                $normalizedDestination
            );
        }
    }
}

if (!function_exists('file_manager_render_tree_nodes')) {
    function file_manager_render_tree_nodes(
        array $node,
        string $panelUrl,
        string $search,
        array $openFolders,
        ?string $selectedFile,
        ?string $focusFolder
    ): string {
        ob_start();

        if (!empty($node['folders']) || !empty($node['files'])) {
            echo '<ul class="file-tree-list">';

            if (!empty($node['folders'])) {
                foreach ($node['folders'] as $folder) {
                    $folderName = (string) ($folder['name'] ?? 'Folder');
                    $folderRelative = (string) ($folder['relative'] ?? '');
                    $isOpen = in_array($folderRelative, $openFolders, true);
                    $isFocusedFolder = $focusFolder === $folderRelative;

                    $toggleOpenFolders = file_manager_toggle_folder_state($openFolders, $folderRelative);
                    $toggleFocusFolder = file_manager_toggle_focus_folder($openFolders, $folderRelative);
                    $folderToggleUrl = file_manager_panel_url($panelUrl, null, $search, $toggleOpenFolders, $toggleFocusFolder);

                    echo '<li class="file-tree-item">';
                    echo '<div class="file-tree-row">';
                    echo '<a class="file-tree-folder' . ($isOpen ? ' is-open' : '') . ($isFocusedFolder ? ' is-focused' : '') . '" href="' . htmlspecialchars($folderToggleUrl, ENT_QUOTES, 'UTF-8') . '">';
                    echo '<i class="fa-regular ' . ($isOpen ? 'fa-folder-open' : 'fa-folder') . '" aria-hidden="true"></i>';
                    echo '<span>' . htmlspecialchars($folderName, ENT_QUOTES, 'UTF-8') . '</span>';
                    echo '</a>';
                    echo '</div>';

                    if ($isOpen) {
                        echo file_manager_render_tree_nodes($folder, $panelUrl, $search, $openFolders, $selectedFile, $focusFolder);
                    }

                    echo '</li>';
                }
            }

            if (!empty($node['files'])) {
                foreach ($node['files'] as $file) {
                    $relativePath = (string) ($file['relative'] ?? '');
                    $isSelectedFile = $selectedFile === $relativePath;
                    $fileDirectory = trim(str_replace('\\', '/', dirname($relativePath)), '.');
                    $fileUrl = file_manager_panel_url(
                        $panelUrl,
                        $relativePath,
                        $search,
                        file_manager_add_parent_folders($openFolders, $relativePath),
                        $fileDirectory !== '' ? $fileDirectory : $focusFolder
                    );

                    echo '<li class="file-tree-file-item">';
                    echo '<a class="file-tree-file' . ($isSelectedFile ? ' is-selected' : '') . '" href="' . htmlspecialchars($fileUrl, ENT_QUOTES, 'UTF-8') . '">';
                    echo '<i class="fa-regular fa-file-code" aria-hidden="true"></i>';
                    echo '<span>' . htmlspecialchars((string) ($file['name'] ?? basename($relativePath)), ENT_QUOTES, 'UTF-8') . '</span>';
                    echo '</a>';
                    echo '</li>';
                }
            }

            echo '</ul>';
        }

        return (string) ob_get_clean();
    }
}

if (!function_exists('file_manager_build_context')) {
    function file_manager_build_context(string $panelUrl, string $searchQuery = '', string $csrfToken = ''): array
    {
        $filesSearch = file_manager_current_search();
        $selectedFile = file_manager_selected_file();
        $selectedFileContent = '';
        $openFolders = file_manager_parse_open_folders();
        $focusFolder = file_manager_current_focus_folder();
        $selectedDirectory = '';
        $autoScrollWorkspace = false;

        if ($selectedFile !== null) {
            $selectedPath = file_manager_resolve_target($selectedFile, false);

            if ($selectedPath !== null && is_file($selectedPath)) {
                $selectedFileContent = (string) file_get_contents($selectedPath);
            }

            $selectedDirectory = trim(str_replace('\\', '/', dirname($selectedFile)), '.');

            if ($focusFolder === null && $selectedDirectory !== '') {
                $focusFolder = $selectedDirectory;
            }

            $autoScrollWorkspace = true;
        }

        if ($focusFolder !== null) {
            $openFolders = file_manager_folder_branch($focusFolder);
            $autoScrollWorkspace = true;
        } elseif ($selectedDirectory !== '') {
            $openFolders = file_manager_folder_branch($selectedDirectory);
        }

        $baseUrl = file_manager_panel_url($panelUrl, null, '', $openFolders, $focusFolder);
        $folderItems = file_manager_collect_folder_items($focusFolder);

        return [
            'panel_url' => $panelUrl,
            'csrf_token' => $csrfToken,
            'files_search' => $filesSearch,
            'selected_file' => $selectedFile,
            'selected_file_content' => $selectedFileContent,
            'selected_directory' => $selectedDirectory,
            'open_folders' => $openFolders,
            'focus_folder' => $focusFolder,
            'folder_items' => $folderItems,
            'tree' => file_manager_collect_structure($filesSearch),
            'base_url' => $baseUrl,
            'clear_url' => file_manager_panel_url($panelUrl, null, '', [], null),
            'selected_url' => $selectedFile !== null
                ? file_manager_panel_url($panelUrl, $selectedFile, $filesSearch, $openFolders, $focusFolder)
                : $baseUrl,
            'auto_scroll_workspace' => $autoScrollWorkspace,
        ];
    }
}

if (!function_exists('file_manager_render')) {
    function file_manager_render(array $context): string
    {
        $panelUrl = (string) ($context['panel_url'] ?? '');
        $csrfToken = (string) ($context['csrf_token'] ?? '');
        $filesSearch = (string) ($context['files_search'] ?? '');
        $selectedFile = $context['selected_file'] ?? null;
        $selectedFile = is_string($selectedFile) && trim($selectedFile) !== '' ? trim($selectedFile) : null;
        $selectedFileContent = (string) ($context['selected_file_content'] ?? '');
        $selectedDirectory = (string) ($context['selected_directory'] ?? '');
        $openFolders = is_array($context['open_folders'] ?? null) ? $context['open_folders'] : [];
        $focusFolder = isset($context['focus_folder']) && is_string($context['focus_folder']) && trim((string) $context['focus_folder']) !== ''
            ? trim((string) $context['focus_folder'])
            : null;
        $folderItems = is_array($context['folder_items'] ?? null) ? $context['folder_items'] : ['folders' => [], 'files' => []];
        $tree = is_array($context['tree'] ?? null) ? $context['tree'] : [];
        $fileManagerBaseUrl = (string) ($context['base_url'] ?? $panelUrl);
        $fileManagerClearUrl = (string) ($context['clear_url'] ?? $fileManagerBaseUrl);
        $fileManagerSelectedUrl = (string) ($context['selected_url'] ?? $fileManagerBaseUrl);
        $autoScrollWorkspace = (bool) ($context['auto_scroll_workspace'] ?? false);
        $openFoldersValue = implode('|', $openFolders);
        $fileManagerCssHref = file_manager_css_href();
        static $fileManagerStylesLoaded = false;

        $focusedFolderName = $focusFolder !== null ? basename($focusFolder) : '';
        $focusedFolders = is_array($folderItems['folders'] ?? null) ? $folderItems['folders'] : [];
        $focusedFiles = is_array($folderItems['files'] ?? null) ? $folderItems['files'] : [];
        $totalFocusedItems = count($focusedFolders) + count($focusedFiles);

        ob_start();
        ?>
        <?php if (!$fileManagerStylesLoaded && $fileManagerCssHref !== ''): ?>
            <link rel="stylesheet" href="<?= htmlspecialchars($fileManagerCssHref, ENT_QUOTES, 'UTF-8') ?>">
            <?php $fileManagerStylesLoaded = true; ?>
        <?php endif; ?>

        <div class="file-manager-shell" data-file-manager-shell>
            <div class="section-header">
                <div>
                    <p class="admin-kicker">Project workspace</p>
                    <h2>Professional File Manager</h2>
                </div>

                <a class="admin-btn primary" href="<?= htmlspecialchars($fileManagerBaseUrl, ENT_QUOTES, 'UTF-8') ?>">
                    <i class="fa-solid fa-file-circle-plus" aria-hidden="true"></i>
                    <span>New Workspace Action</span>
                </a>
            </div>

            <p class="admin-muted">
                Left side me folder tree rahega, upar feature cards rahengi, aur niche selected folder/file ka working panel show hoga.
                Folder click karte hi niche us folder ki files dikhengi, aur file click karte hi code editor open hoga.
            </p>

            <div class="file-manager-features">
                <button class="file-manager-feature-card" type="button" data-file-manager-target="create-file">
                    <span class="file-manager-feature-icon"><i class="fa-solid fa-file-circle-plus" aria-hidden="true"></i></span>
                    <span class="file-manager-feature-copy">
                        <strong>Create File</strong>
                        <span>New editable file create karein</span>
                    </span>
                </button>

                <button class="file-manager-feature-card" type="button" data-file-manager-target="create-folder">
                    <span class="file-manager-feature-icon"><i class="fa-solid fa-folder-plus" aria-hidden="true"></i></span>
                    <span class="file-manager-feature-copy">
                        <strong>Create Folder</strong>
                        <span>Project structure organize karein</span>
                    </span>
                </button>

                <button class="file-manager-feature-card" type="button" data-file-manager-target="upload-file">
                    <span class="file-manager-feature-icon"><i class="fa-solid fa-upload" aria-hidden="true"></i></span>
                    <span class="file-manager-feature-copy">
                        <strong>Upload File</strong>
                        <span>Allowed source code files upload karein</span>
                    </span>
                </button>

                <button class="file-manager-feature-card" type="button" data-file-manager-target="manage-folders">
                    <span class="file-manager-feature-icon"><i class="fa-solid fa-folder-tree" aria-hidden="true"></i></span>
                    <span class="file-manager-feature-copy">
                        <strong>Manage Folders</strong>
                        <span>Move, rename aur delete folder</span>
                    </span>
                </button>
            </div>

            <form class="admin-search file-manager-search" method="get" action="<?= htmlspecialchars($panelUrl, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="section" value="file-manager">
                <?php if ($selectedFile !== null): ?>
                    <input type="hidden" name="file" value="<?= htmlspecialchars($selectedFile, ENT_QUOTES, 'UTF-8') ?>">
                <?php endif; ?>
                <?php if ($focusFolder !== null): ?>
                    <input type="hidden" name="folder" value="<?= htmlspecialchars($focusFolder, ENT_QUOTES, 'UTF-8') ?>">
                <?php endif; ?>
                <?php if ($openFoldersValue !== ''): ?>
                    <input type="hidden" name="open" value="<?= htmlspecialchars($openFoldersValue, ENT_QUOTES, 'UTF-8') ?>">
                <?php endif; ?>

                <input
                    type="search"
                    name="q"
                    value="<?= htmlspecialchars($filesSearch, ENT_QUOTES, 'UTF-8') ?>"
                    placeholder="Search files and folders"
                    aria-label="Search editable files"
                >

                <button class="admin-btn primary" type="submit">Search</button>

                <?php if ($filesSearch !== ''): ?>
                    <a class="admin-btn secondary" href="<?= htmlspecialchars($fileManagerClearUrl, ENT_QUOTES, 'UTF-8') ?>">Clear</a>
                <?php endif; ?>
            </form>

            <div class="file-manager-main-layout">
                <section class="file-browser" aria-labelledby="file-browser-title">
                    <div class="editor-header">
                        <div>
                            <h3 id="file-browser-title">Project Structure</h3>
                            <p class="admin-muted">Folders first, then files.</p>
                        </div>
                    </div>

                    <?php if ($tree): ?>
                        <div class="file-tree-wrapper">
                            <?= file_manager_render_tree_nodes($tree, $panelUrl, $filesSearch, $openFolders, $selectedFile, $focusFolder) ?>
                        </div>
                    <?php else: ?>
                        <div class="file-empty-state">
                            <i class="fa-regular fa-folder-open" aria-hidden="true"></i>
                            <p class="admin-muted">No editable files or folders matched the current search.</p>
                        </div>
                    <?php endif; ?>
                </section>

                <div class="file-manager-right-stack file-editor-anchor-target" id="file-manager-workspace">
                    <section class="file-folder-preview-panel" aria-labelledby="file-folder-preview-title">
                        <div class="file-folder-preview-head">
                            <div>
                                <h3 id="file-folder-preview-title">Folder Preview</h3>
                                <p class="admin-muted">
                                    <?= htmlspecialchars(
                                        $focusFolder !== null
                                            ? 'Selected folder ke andar jo folders aur files hain, wo yahan show ho rahi hain.'
                                            : 'Kisi folder par click karke uski files niche dekhein.',
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                </p>
                            </div>

                            <?php if ($focusFolder !== null): ?>
                                <span class="file-folder-chip">
                                    <i class="fa-regular fa-folder-open" aria-hidden="true"></i>
                                    <?= htmlspecialchars($focusFolder, ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <?php if ($focusFolder !== null): ?>
                            <?php if ($totalFocusedItems > 0): ?>
                                <div class="file-folder-items">
                                    <?php foreach ($focusedFolders as $folderItem): ?>
                                        <?php
                                        $itemRelative = (string) ($folderItem['relative'] ?? '');
                                        $itemName = (string) ($folderItem['name'] ?? basename($itemRelative));
                                        $itemUrl = file_manager_panel_url(
                                            $panelUrl,
                                            null,
                                            $filesSearch,
                                            file_manager_toggle_folder_state($openFolders, $itemRelative),
                                            $itemRelative
                                        );
                                        ?>
                                        <a class="file-folder-item is-folder" href="<?= htmlspecialchars($itemUrl, ENT_QUOTES, 'UTF-8') ?>">
                                            <span class="file-folder-item-main">
                                                <i class="fa-regular fa-folder" aria-hidden="true"></i>
                                                <span class="file-folder-item-copy">
                                                    <strong><?= htmlspecialchars($itemName, ENT_QUOTES, 'UTF-8') ?></strong>
                                                    <span><?= htmlspecialchars($itemRelative, ENT_QUOTES, 'UTF-8') ?></span>
                                                </span>
                                            </span>
                                            <span class="file-folder-item-meta">Open folder</span>
                                        </a>
                                    <?php endforeach; ?>

                                    <?php foreach ($focusedFiles as $fileItem): ?>
                                        <?php
                                        $itemRelative = (string) ($fileItem['relative'] ?? '');
                                        $itemName = (string) ($fileItem['name'] ?? basename($itemRelative));
                                        $fileUrl = file_manager_panel_url(
                                            $panelUrl,
                                            $itemRelative,
                                            $filesSearch,
                                            file_manager_add_parent_folders($openFolders, $itemRelative),
                                            $focusFolder
                                        );
                                        ?>
                                        <a class="file-folder-item is-file" href="<?= htmlspecialchars($fileUrl, ENT_QUOTES, 'UTF-8') ?>">
                                            <span class="file-folder-item-main">
                                                <i class="fa-regular fa-file-code" aria-hidden="true"></i>
                                                <span class="file-folder-item-copy">
                                                    <strong><?= htmlspecialchars($itemName, ENT_QUOTES, 'UTF-8') ?></strong>
                                                    <span><?= htmlspecialchars($itemRelative, ENT_QUOTES, 'UTF-8') ?></span>
                                                </span>
                                            </span>
                                            <span class="file-folder-item-meta">
                                                <?= htmlspecialchars(file_manager_format_bytes((int) ($fileItem['size'] ?? 0)), ENT_QUOTES, 'UTF-8') ?><br>
                                                <?= htmlspecialchars((string) ($fileItem['modified_at'] ?? 'N/A'), ENT_QUOTES, 'UTF-8') ?>
                                            </span>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="file-editor-placeholder">
                                    <div>
                                        <i class="fa-regular fa-folder-open" aria-hidden="true"></i>
                                        <h4><?= htmlspecialchars($focusedFolderName !== '' ? $focusedFolderName : 'Selected folder', ENT_QUOTES, 'UTF-8') ?></h4>
                                        <p>Is folder ke andar editable folders ya files available nahi hain.</p>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="file-editor-placeholder">
                                <div>
                                    <i class="fa-solid fa-folder-tree" aria-hidden="true"></i>
                                    <h4>No folder selected</h4>
                                    <p>Left side tree se kisi folder par click kijiye. System automatically niche scroll karega aur us folder ki files yahan show ho jayengi.</p>
                                </div>
                            </div>
                        <?php endif; ?>
                    </section>

                    <section class="file-operations-panel<?= $selectedFile === null ? ' is-hidden' : '' ?>" id="file-code-panel" aria-labelledby="file-editor-title">
                        <?php if ($selectedFile !== null): ?>
                            <div class="file-operations-head">
                                <div>
                                    <h3 id="file-editor-title"><?= htmlspecialchars(basename($selectedFile), ENT_QUOTES, 'UTF-8') ?></h3>
                                    <p class="admin-muted"><?= htmlspecialchars($selectedFile, ENT_QUOTES, 'UTF-8') ?></p>
                                </div>
                            </div>

                            <form class="admin-form file-editor-form" method="post">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="panel_action" value="file_save">
                                <input type="hidden" name="relative_path" value="<?= htmlspecialchars($selectedFile, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="return_query" value="<?= htmlspecialchars($filesSearch, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="return_open_folders" value="<?= htmlspecialchars($openFoldersValue, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="return_focus_folder" value="<?= htmlspecialchars((string) $focusFolder, ENT_QUOTES, 'UTF-8') ?>">

                                <label>File Content</label>
                                <textarea class="file-editor-textarea" name="content" spellcheck="false"><?= htmlspecialchars($selectedFileContent, ENT_QUOTES, 'UTF-8') ?></textarea>

                                <div class="editor-actions file-editor-actions">
                                    <button class="admin-btn primary" type="submit">Save File</button>
                                    <a class="admin-btn secondary" href="<?= htmlspecialchars($fileManagerSelectedUrl, ENT_QUOTES, 'UTF-8') ?>">Reload</a>
                                </div>
                            </form>

                            <hr>

                            <form class="admin-form" method="post">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="panel_action" value="file_move">
                                <input type="hidden" name="source_path" value="<?= htmlspecialchars($selectedFile, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="return_query" value="<?= htmlspecialchars($filesSearch, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="return_open_folders" value="<?= htmlspecialchars($openFoldersValue, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="return_focus_folder" value="<?= htmlspecialchars((string) $focusFolder, ENT_QUOTES, 'UTF-8') ?>">

                                <label for="destination_path">Move / Rename File To</label>
                                <input id="destination_path" type="text" name="destination_path" value="<?= htmlspecialchars($selectedFile, ENT_QUOTES, 'UTF-8') ?>" required>

                                <div class="editor-actions file-editor-actions">
                                    <button class="admin-btn secondary" type="submit">Move / Rename File</button>
                                </div>
                            </form>

                            <hr>

                            <form class="file-delete-form" method="post" onsubmit="return confirm('Are you sure you want to delete this file?');">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="panel_action" value="file_delete">
                                <input type="hidden" name="relative_path" value="<?= htmlspecialchars($selectedFile, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="return_query" value="<?= htmlspecialchars($filesSearch, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="return_open_folders" value="<?= htmlspecialchars($openFoldersValue, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="return_focus_folder" value="<?= htmlspecialchars((string) $focusFolder, ENT_QUOTES, 'UTF-8') ?>">

                                <button class="admin-btn danger" type="submit">Delete File</button>
                            </form>
                        <?php endif; ?>
                    </section>

                    <section class="file-operations-panel" id="file-actions-panel">
                        <div class="file-operations-head">
                            <div>
                                <h3>Workspace Actions</h3>
                                <p class="admin-muted">Top feature buttons se bhi yahi forms par jump hoga.</p>
                            </div>
                        </div>

                        <div class="admin-grid">
                            <form class="admin-form file-create-form" method="post" id="create-file">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="panel_action" value="file_create">
                                <input type="hidden" name="return_query" value="<?= htmlspecialchars($filesSearch, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="return_open_folders" value="<?= htmlspecialchars($openFoldersValue, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="return_focus_folder" value="<?= htmlspecialchars((string) $focusFolder, ENT_QUOTES, 'UTF-8') ?>">

                                <label for="new-file-path">Relative File Path</label>
                                <input
                                    id="new-file-path"
                                    type="text"
                                    name="relative_path"
                                    placeholder="patient_management/new_file.php"
                                    value="<?= htmlspecialchars($focusFolder !== null ? $focusFolder . '/' : '', ENT_QUOTES, 'UTF-8') ?>"
                                    required
                                >

                                <label for="new-file-content">Starter Content</label>
                                <textarea id="new-file-content" class="file-editor-textarea" name="content" spellcheck="false" placeholder="<?= htmlspecialchars("<?php\n\n", ENT_QUOTES, 'UTF-8') ?>"></textarea>

                                <div class="editor-actions file-editor-actions">
                                    <button class="admin-btn primary" type="submit">Create File</button>
                                </div>
                            </form>

                            <form class="admin-form" method="post" id="create-folder">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="panel_action" value="folder_create">
                                <input type="hidden" name="return_query" value="<?= htmlspecialchars($filesSearch, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="return_open_folders" value="<?= htmlspecialchars($openFoldersValue, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="return_focus_folder" value="<?= htmlspecialchars((string) $focusFolder, ENT_QUOTES, 'UTF-8') ?>">

                                <label for="new-folder-path">Create Folder</label>
                                <input
                                    id="new-folder-path"
                                    type="text"
                                    name="folder_path"
                                    placeholder="patient_management/assets"
                                    value="<?= htmlspecialchars($focusFolder !== null ? $focusFolder . '/' : '', ENT_QUOTES, 'UTF-8') ?>"
                                    required
                                >

                                <div class="editor-actions file-editor-actions">
                                    <button class="admin-btn primary" type="submit">Create Folder</button>
                                </div>
                            </form>

                            <form class="admin-form" method="post" enctype="multipart/form-data" id="upload-file">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="panel_action" value="file_upload">
                                <input type="hidden" name="return_query" value="<?= htmlspecialchars($filesSearch, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="return_open_folders" value="<?= htmlspecialchars($openFoldersValue, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="return_focus_folder" value="<?= htmlspecialchars((string) $focusFolder, ENT_QUOTES, 'UTF-8') ?>">

                                <label for="target-folder">Upload Target Folder</label>
                                <input
                                    id="target-folder"
                                    type="text"
                                    name="target_folder"
                                    value="<?= htmlspecialchars($focusFolder ?? $selectedDirectory, ENT_QUOTES, 'UTF-8') ?>"
                                    placeholder="patient_management"
                                >

                                <label for="upload-file-input">Choose File</label>
                                <input id="upload-file-input" type="file" name="upload_file" required>

                                <div class="editor-actions file-editor-actions">
                                    <button class="admin-btn primary" type="submit">Upload File</button>
                                </div>
                            </form>

                            <div id="manage-folders">
                                <form class="admin-form" method="post">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="panel_action" value="folder_move">
                                    <input type="hidden" name="return_query" value="<?= htmlspecialchars($filesSearch, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="return_open_folders" value="<?= htmlspecialchars($openFoldersValue, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="return_focus_folder" value="<?= htmlspecialchars((string) $focusFolder, ENT_QUOTES, 'UTF-8') ?>">

                                    <label for="source-folder-path">Move / Rename Folder From</label>
                                    <input
                                        id="source-folder-path"
                                        type="text"
                                        name="source_folder_path"
                                        placeholder="old_folder_name"
                                        value="<?= htmlspecialchars((string) $focusFolder, ENT_QUOTES, 'UTF-8') ?>"
                                        required
                                    >

                                    <label for="destination-folder-path">Move / Rename Folder To</label>
                                    <input id="destination-folder-path" type="text" name="destination_folder_path" placeholder="new_folder_name" required>

                                    <div class="editor-actions file-editor-actions">
                                        <button class="admin-btn secondary" type="submit">Move / Rename Folder</button>
                                    </div>
                                </form>

                                <form class="admin-form" method="post" onsubmit="return confirm('Are you sure you want to delete this folder and all its contents?');">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="panel_action" value="folder_delete">
                                    <input type="hidden" name="return_query" value="<?= htmlspecialchars($filesSearch, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="return_open_folders" value="<?= htmlspecialchars($openFoldersValue, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="return_focus_folder" value="<?= htmlspecialchars((string) $focusFolder, ENT_QUOTES, 'UTF-8') ?>">

                                    <label for="delete-folder-path">Delete Folder</label>
                                    <input
                                        id="delete-folder-path"
                                        type="text"
                                        name="folder_path"
                                        placeholder="folder_to_delete"
                                        value="<?= htmlspecialchars((string) $focusFolder, ENT_QUOTES, 'UTF-8') ?>"
                                        required
                                    >

                                    <div class="editor-actions file-editor-actions">
                                        <button class="admin-btn danger" type="submit">Delete Folder</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </section>
                </div>
            </div>
        </div>

        <script>
            (function () {
                var shell = document.querySelector('[data-file-manager-shell]');
                if (!shell) {
                    return;
                }

                var workspace = document.getElementById('file-manager-workspace');
                var featureButtons = shell.querySelectorAll('[data-file-manager-target]');

                featureButtons.forEach(function (button) {
                    button.addEventListener('click', function () {
                        var targetId = button.getAttribute('data-file-manager-target');
                        if (!targetId) {
                            return;
                        }

                        var target = document.getElementById(targetId);
                        if (!target) {
                            return;
                        }

                        target.scrollIntoView({ behavior: 'smooth', block: 'start' });

                        var firstField = target.querySelector('input, textarea, select, button');
                        if (firstField && typeof firstField.focus === 'function') {
                            firstField.focus({ preventScroll: true });
                        }
                    });
                });

                <?php if ($autoScrollWorkspace): ?>
                window.requestAnimationFrame(function () {
                    if (workspace) {
                        workspace.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                });
                <?php endif; ?>
            })();
        </script>
        <?php

        return (string) ob_get_clean();
    }
}
