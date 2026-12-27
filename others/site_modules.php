<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/upload_validation.php';

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    header('Location: ../admin_panel');
    exit;
}

if (!function_exists('site_modules_table_exists')) {
    function site_modules_table_exists(mysqli $conn, string $table): bool
    {
        $safe = mysqli_real_escape_string($conn, $table);
        $res = mysqli_query($conn, "SHOW TABLES LIKE '{$safe}'");
        if (!$res) {
            return false;
        }
        $exists = mysqli_num_rows($res) > 0;
        mysqli_free_result($res);
        return $exists;
    }
}

if (!function_exists('site_modules_fetch_all')) {
    function site_modules_fetch_all(mysqli $conn, string $sql): array
    {
        $res = mysqli_query($conn, $sql);
        if (!$res) {
            return [];
        }
        $rows = mysqli_fetch_all($res, MYSQLI_ASSOC);
        mysqli_free_result($res);
        return $rows;
    }
}

if (!function_exists('site_modules_redirect')) {
    function site_modules_redirect(string $panelUrl, string $section, string $panelType): void
    {
        if ($panelType === 'reception') {
            $_SESSION['reception_panel_initial_section'] = $section;
        } else {
            $_SESSION['admin_panel_initial_section'] = $section;
        }
        header('Location: ' . $panelUrl);
        exit;
    }
}

if (!function_exists('site_modules_slugify')) {
    function site_modules_slugify(string $text): string
    {
        $slug = strtolower(trim($text));
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
        return trim($slug, '-');
    }
}

if (!function_exists('site_modules_handle_blog_upload')) {
    function site_modules_handle_blog_upload(string $fallbackImage = ''): string
    {
        if (empty($_FILES['image_file']['name']) || ($_FILES['image_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return $fallbackImage;
        }

        $tmpPath = (string) ($_FILES['image_file']['tmp_name'] ?? '');
        $origName = (string) ($_FILES['image_file']['name'] ?? '');
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowedExt = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

        if (!in_array($ext, $allowedExt, true) || !is_uploaded_file($tmpPath)) {
            return $fallbackImage;
        }

        $imageMimes = [
            'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'],
            'png' => ['image/png'], 'webp' => ['image/webp'], 'gif' => ['image/gif'],
        ];
        if (!upload_matches_allowed_mime($_FILES['image_file'], $imageMimes, 5 * 1024 * 1024)) {
            return $fallbackImage;
        }

        $targetDir = dirname(__DIR__) . '/assets/images/blog';
        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0755, true);
        }

        $safeBase = site_modules_slugify(pathinfo($origName, PATHINFO_FILENAME));
        $filename = ($safeBase !== '' ? $safeBase : 'blog') . '-' . time() . '.' . $ext;
        if (@move_uploaded_file($tmpPath, $targetDir . '/' . $filename)) {
            return $filename;
        }

        return $fallbackImage;
    }
}

if (!function_exists('site_modules_handle_action')) {
    function site_modules_handle_action(mysqli $conn, string $action, string $panelUrl, string $panelType = 'admin'): void
    {
        $sectionMap = [
            'blog_create' => 'blog',
            'blog_update' => 'blog',
            'blog_toggle_status' => 'blog',
            'blog_delete' => 'blog',
            'wellness_create' => 'wellness',
            'wellness_update' => 'wellness',
            'wellness_delete' => 'wellness',
            'department_create' => 'departments',
            'department_update' => 'departments',
            'department_toggle_status' => 'departments',
            'department_delete' => 'departments',
            'blood_donation_status' => 'donation',
            'organ_donation_status' => 'donation',
            'service_create' => 'hospital',
            'service_delete' => 'hospital',
            'about_update' => 'hospital',
            'testimonial_create' => 'hospital',
            'testimonial_delete' => 'hospital',
            'settings_update' => 'settings',
        ];

        if (!isset($sectionMap[$action])) {
            return;
        }

        $targetSection = $sectionMap[$action];

        if ($action === 'blog_create' && site_modules_table_exists($conn, 'blog_posts')) {
            $title = trim((string) ($_POST['title'] ?? ''));
            $content = trim((string) ($_POST['content'] ?? ''));
            $imageInput = trim((string) ($_POST['image'] ?? 'eat-well.png'));
            $image = site_modules_handle_blog_upload($imageInput !== '' ? $imageInput : 'eat-well.png');
            $imageLabel = trim((string) ($_POST['image_label'] ?? 'Ayurveda'));
            $excerpt = trim((string) ($_POST['excerpt'] ?? ''));
            $status = in_array($_POST['status'] ?? 'published', ['published', 'draft'], true) ? (string) $_POST['status'] : 'published';
            $slug = site_modules_slugify($title);

            if ($title === '' || $content === '') {
                $_SESSION['error'] = 'Blog title and content are required.';
                site_modules_redirect($panelUrl, $targetSection, $panelType);
            }

            $stmt = mysqli_prepare($conn, "INSERT INTO blog_posts (title, slug, content, image, image_label, excerpt, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'sssssss', $title, $slug, $content, $image, $imageLabel, $excerpt, $status);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                $_SESSION['success'] = 'Blog post created successfully.';
            }
            site_modules_redirect($panelUrl, $targetSection, $panelType);
        }

        if ($action === 'blog_update' && site_modules_table_exists($conn, 'blog_posts')) {
            $id = (int) ($_POST['id'] ?? 0);
            $title = trim((string) ($_POST['title'] ?? ''));
            $content = trim((string) ($_POST['content'] ?? ''));
            $imageInput = trim((string) ($_POST['image'] ?? ''));
            $image = site_modules_handle_blog_upload($imageInput !== '' ? $imageInput : 'eat-well.png');
            $imageLabel = trim((string) ($_POST['image_label'] ?? ''));
            $excerpt = trim((string) ($_POST['excerpt'] ?? ''));
            $status = in_array($_POST['status'] ?? 'published', ['published', 'draft'], true) ? (string) $_POST['status'] : 'published';
            $slug = site_modules_slugify($title);

            if ($id > 0 && $title !== '' && $content !== '') {
                $stmt = mysqli_prepare($conn, "UPDATE blog_posts SET title = ?, slug = ?, content = ?, image = ?, image_label = ?, excerpt = ?, status = ? WHERE id = ? LIMIT 1");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, 'sssssssi', $title, $slug, $content, $image, $imageLabel, $excerpt, $status, $id);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                    $_SESSION['success'] = 'Blog post updated successfully.';
                }
            } else {
                $_SESSION['error'] = 'Select a valid blog post and enter title and content.';
            }
            site_modules_redirect($panelUrl, $targetSection, $panelType);
        }

        if ($action === 'blog_toggle_status' && site_modules_table_exists($conn, 'blog_posts')) {
            $id = (int) ($_POST['id'] ?? 0);
            $nextStatus = ($_POST['next_status'] ?? 'published') === 'draft' ? 'draft' : 'published';
            if ($id > 0) {
                $stmt = mysqli_prepare($conn, "UPDATE blog_posts SET status = ? WHERE id = ? LIMIT 1");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, 'si', $nextStatus, $id);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                    $_SESSION['success'] = 'Blog status updated.';
                }
            }
            site_modules_redirect($panelUrl, $targetSection, $panelType);
        }

        if ($action === 'blog_delete' && site_modules_table_exists($conn, 'blog_posts')) {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id > 0) {
                $stmt = mysqli_prepare($conn, "DELETE FROM blog_posts WHERE id = ? LIMIT 1");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, 'i', $id);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                    $_SESSION['success'] = 'Blog post removed.';
                }
            }
            site_modules_redirect($panelUrl, $targetSection, $panelType);
        }

        if ($action === 'wellness_create' && site_modules_table_exists($conn, 'treatments')) {
            $department = trim((string) ($_POST['department'] ?? 'Mental Wellness'));
            $title = trim((string) ($_POST['title'] ?? ''));
            $description = trim((string) ($_POST['description'] ?? ''));
            $imagePath = trim((string) ($_POST['image_path'] ?? 'wellness.jpg'));

            if ($title === '' || $description === '') {
                $_SESSION['error'] = 'Program title and description are required.';
                site_modules_redirect($panelUrl, $targetSection, $panelType);
            }

            $stmt = mysqli_prepare($conn, "INSERT INTO treatments (department, title, description, image_path) VALUES (?, ?, ?, ?)");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'ssss', $department, $title, $description, $imagePath);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                $_SESSION['success'] = 'Wellness program added.';
            }
            site_modules_redirect($panelUrl, $targetSection, $panelType);
        }

        if ($action === 'wellness_update' && site_modules_table_exists($conn, 'treatments')) {
            $id = (int) ($_POST['id'] ?? 0);
            $department = trim((string) ($_POST['department'] ?? 'Mental Wellness'));
            $title = trim((string) ($_POST['title'] ?? ''));
            $description = trim((string) ($_POST['description'] ?? ''));
            $imagePath = trim((string) ($_POST['image_path'] ?? ''));

            if ($id > 0 && $title !== '' && $description !== '') {
                $stmt = mysqli_prepare($conn, "UPDATE treatments SET department = ?, title = ?, description = ?, image_path = ? WHERE id = ? LIMIT 1");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, 'ssssi', $department, $title, $description, $imagePath, $id);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                    $_SESSION['success'] = 'Wellness program updated.';
                }
            }
            site_modules_redirect($panelUrl, $targetSection, $panelType);
        }

        if ($action === 'wellness_delete' && site_modules_table_exists($conn, 'treatments')) {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id > 0) {
                $stmt = mysqli_prepare($conn, "DELETE FROM treatments WHERE id = ? LIMIT 1");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, 'i', $id);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                    $_SESSION['success'] = 'Wellness program removed.';
                }
            }
            site_modules_redirect($panelUrl, $targetSection, $panelType);
        }

        if ($action === 'department_create' && site_modules_table_exists($conn, 'departments')) {
            $name = trim((string) ($_POST['name'] ?? ''));
            $description = trim((string) ($_POST['description'] ?? ''));
            $icon = trim((string) ($_POST['icon'] ?? 'fa-solid fa-hospital'));
            $link = trim((string) ($_POST['link'] ?? site_modules_slugify($name)));
            $type = ($_POST['type'] ?? 'more') === 'top' ? 'top' : 'more';
            $status = isset($_POST['status']) ? (int) $_POST['status'] : 1;

            if ($name === '') {
                $_SESSION['error'] = 'Department name is required.';
                site_modules_redirect($panelUrl, $targetSection, $panelType);
            }

            $stmt = mysqli_prepare($conn, "INSERT INTO departments (name, description, icon, link, type, status) VALUES (?, ?, ?, ?, ?, ?)");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'sssssi', $name, $description, $icon, $link, $type, $status);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                $_SESSION['success'] = 'Department added.';
            }
            site_modules_redirect($panelUrl, $targetSection, $panelType);
        }

        if ($action === 'department_update' && site_modules_table_exists($conn, 'departments')) {
            $id = (int) ($_POST['id'] ?? 0);
            $name = trim((string) ($_POST['name'] ?? ''));
            $description = trim((string) ($_POST['description'] ?? ''));
            $link = trim((string) ($_POST['link'] ?? site_modules_slugify($name)));
            $type = ($_POST['type'] ?? 'more') === 'top' ? 'top' : 'more';
            $status = (int) ($_POST['status'] ?? 1) === 1 ? 1 : 0;

            if ($id > 0 && $name !== '') {
                $stmt = mysqli_prepare($conn, "UPDATE departments SET name = ?, description = ?, link = ?, type = ?, status = ? WHERE id = ? LIMIT 1");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, 'ssssii', $name, $description, $link, $type, $status, $id);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                    $_SESSION['success'] = 'Department updated.';
                }
            }
            site_modules_redirect($panelUrl, $targetSection, $panelType);
        }

        if ($action === 'department_toggle_status' && site_modules_table_exists($conn, 'departments')) {
            $id = (int) ($_POST['id'] ?? 0);
            $nextStatus = (int) ($_POST['next_status'] ?? 1) === 1 ? 1 : 0;
            if ($id > 0) {
                $stmt = mysqli_prepare($conn, "UPDATE departments SET status = ? WHERE id = ? LIMIT 1");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, 'ii', $nextStatus, $id);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                    $_SESSION['success'] = 'Department status updated.';
                }
            }
            site_modules_redirect($panelUrl, $targetSection, $panelType);
        }

        if ($action === 'department_delete' && site_modules_table_exists($conn, 'departments')) {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id > 0) {
                $stmt = mysqli_prepare($conn, "DELETE FROM departments WHERE id = ? LIMIT 1");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, 'i', $id);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                    $_SESSION['success'] = 'Department removed.';
                }
            }
            site_modules_redirect($panelUrl, $targetSection, $panelType);
        }

        if ($action === 'blood_donation_status' || $action === 'organ_donation_status') {
            $table = $action === 'blood_donation_status' ? 'blood_donations' : 'organ_donations';
            if (site_modules_table_exists($conn, $table)) {
                $id = (int) ($_POST['id'] ?? 0);
                $status = trim((string) ($_POST['admin_status'] ?? 'reviewed'));
                $allowed = ['new', 'reviewed', 'approved', 'completed', 'rejected'];
                if (!in_array($status, $allowed, true)) {
                    $status = 'reviewed';
                }
                $notes = trim((string) ($_POST['admin_notes'] ?? ''));
                if ($id > 0) {
                    $stmt = mysqli_prepare($conn, "UPDATE `{$table}` SET admin_status = ?, admin_notes = ?, reviewed_at = NOW() WHERE id = ? LIMIT 1");
                    if ($stmt) {
                        mysqli_stmt_bind_param($stmt, 'ssi', $status, $notes, $id);
                        mysqli_stmt_execute($stmt);
                        mysqli_stmt_close($stmt);
                        $_SESSION['success'] = 'Donation request status updated.';
                    }
                }
            }
            site_modules_redirect($panelUrl, $targetSection, $panelType);
        }

        if ($action === 'service_create' && site_modules_table_exists($conn, 'services')) {
            $title = trim((string) ($_POST['title'] ?? ''));
            $description = trim((string) ($_POST['description'] ?? ''));
            $iconClass = trim((string) ($_POST['icon_class'] ?? 'fas fa-spa'));
            $link = trim((string) ($_POST['link'] ?? site_modules_slugify($title)));
            if ($title !== '' && $description !== '') {
                $stmt = mysqli_prepare($conn, "INSERT INTO services (title, description, icon_class, link) VALUES (?, ?, ?, ?)");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, 'ssss', $title, $description, $iconClass, $link);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                    $_SESSION['success'] = 'Hospital service added.';
                }
            }
            site_modules_redirect($panelUrl, $targetSection, $panelType);
        }

        if ($action === 'service_delete' && site_modules_table_exists($conn, 'services')) {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id > 0) {
                $stmt = mysqli_prepare($conn, "DELETE FROM services WHERE id = ? LIMIT 1");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, 'i', $id);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                    $_SESSION['success'] = 'Service removed.';
                }
            }
            site_modules_redirect($panelUrl, $targetSection, $panelType);
        }

        if ($action === 'about_update' && site_modules_table_exists($conn, 'about_us')) {
            $id = (int) ($_POST['id'] ?? 0);
            $title = trim((string) ($_POST['title'] ?? ''));
            $content = trim((string) ($_POST['content'] ?? ''));
            if ($id > 0 && $content !== '') {
                $stmt = mysqli_prepare($conn, "UPDATE about_us SET title = ?, content = ? WHERE id = ? LIMIT 1");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, 'ssi', $title, $content, $id);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                    $_SESSION['success'] = 'Hospital content updated.';
                }
            }
            site_modules_redirect($panelUrl, $targetSection, $panelType);
        }

        if ($action === 'testimonial_create' && site_modules_table_exists($conn, 'testimonials')) {
            $name = trim((string) ($_POST['name'] ?? ''));
            $title = trim((string) ($_POST['title'] ?? ''));
            $image = trim((string) ($_POST['image'] ?? 'patient1.jpg'));
            $videoUrl = trim((string) ($_POST['video_url'] ?? 'patient1.mp4'));
            if ($name !== '' && $title !== '') {
                $stmt = mysqli_prepare($conn, "INSERT INTO testimonials (name, title, image, video_url) VALUES (?, ?, ?, ?)");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, 'ssss', $name, $title, $image, $videoUrl);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                    $_SESSION['success'] = 'Testimonial added.';
                }
            }
            site_modules_redirect($panelUrl, $targetSection, $panelType);
        }

        if ($action === 'testimonial_delete' && site_modules_table_exists($conn, 'testimonials')) {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id > 0) {
                $stmt = mysqli_prepare($conn, "DELETE FROM testimonials WHERE id = ? LIMIT 1");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, 'i', $id);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                    $_SESSION['success'] = 'Testimonial removed.';
                }
            }
            site_modules_redirect($panelUrl, $targetSection, $panelType);
        }

        if ($action === 'settings_update' && site_modules_table_exists($conn, 'site_settings')) {
            $settings = $_POST['settings'] ?? [];
            if (is_array($settings)) {
                $stmt = mysqli_prepare($conn, "UPDATE site_settings SET setting_value = ? WHERE setting_key = ? LIMIT 1");
                if ($stmt) {
                    foreach ($settings as $key => $value) {
                        $k = (string) $key;
                        $v = trim((string) $value);
                        mysqli_stmt_bind_param($stmt, 'ss', $v, $k);
                        mysqli_stmt_execute($stmt);
                    }
                    mysqli_stmt_close($stmt);
                    $_SESSION['success'] = 'Website settings saved.';
                }
            }
            site_modules_redirect($panelUrl, $targetSection, $panelType);
        }
    }
}

if (!function_exists('site_modules_render_assets')) {
    function site_modules_render_assets(): string
    {
        static $rendered = false;
        if ($rendered) {
            return '';
        }
        $rendered = true;
        return '<style>
.sm-workspace{display:grid;gap:22px;font-variant-numeric:tabular-nums}
.sm-feature-panel{background:#fff;border:1px solid #e2e8f0;border-radius:20px;padding:24px;display:grid;gap:18px;box-shadow:0 8px 24px rgba(15,23,42,.04)}
.sm-feature-head{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap}
.sm-kicker{margin:0 0 4px;font-size:11.5px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:#0f6b5b}
.sm-feature-head h2{margin:0;font-size:21px;font-weight:600;color:#0f172a}
.sm-feature-head p{margin:4px 0 0;font-size:13.5px;color:#64748b}
.sm-feature-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.sm-feature-card{display:flex;align-items:center;gap:16px;min-height:92px;width:100%;min-width:0;padding:18px;border-radius:20px;border:1px solid rgba(199,154,50,.18);background:linear-gradient(180deg,#fffdfa 0%,#fff8ee 100%);color:#2c2417;font:inherit;font-size:16px;font-weight:700;cursor:pointer;text-align:left;transition:transform .22s ease,border-color .22s ease,box-shadow .22s ease}
.sm-feature-card:hover,.sm-feature-card.is-active{transform:translateY(-3px);border-color:rgba(199,154,50,.48);box-shadow:0 18px 32px rgba(79,57,18,.11)}
.sm-feature-card:focus-visible{outline:3px solid rgba(143,104,32,.34);outline-offset:3px}
.sm-feature-card.primary{background:linear-gradient(135deg,rgba(214,181,95,.22),rgba(255,250,238,.98))}
.sm-feature-card.danger{background:linear-gradient(135deg,rgba(239,68,68,.1),rgba(255,250,238,.98))}
.sm-feature-icon{width:50px;height:50px;border-radius:16px;background:linear-gradient(135deg,#0ea5e9,#0284c7);color:#fff;display:inline-flex;align-items:center;justify-content:center;font-size:19px;flex:0 0 50px;box-shadow:0 10px 22px rgba(79,57,18,.16)}
.sm-feature-card.primary .sm-feature-icon{background:linear-gradient(135deg,#16a34a,#15803d);box-shadow:0 10px 22px rgba(22,163,74,.26)}
.sm-feature-card.danger .sm-feature-icon{background:linear-gradient(135deg,#ef4444,#dc2626);box-shadow:0 10px 22px rgba(239,68,68,.22)}
.sm-feature-card:not(.primary):not(.danger):nth-child(2) .sm-feature-icon{background:linear-gradient(135deg,#f59e0b,#d97706);box-shadow:0 10px 22px rgba(245,158,11,.24)}
.sm-feature-card.is-active:not(.primary):not(.danger) .sm-feature-icon{background:linear-gradient(135deg,#14b8a6,#0f766e);box-shadow:0 10px 22px rgba(20,184,166,.22)}
@media(max-width:1180px){.sm-feature-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:560px){.sm-feature-grid{grid-template-columns:1fr}.sm-feature-card{min-height:84px;padding:15px;gap:13px}}
@media(prefers-reduced-motion:reduce){.sm-feature-card{transition:none}}
.sm-card{background:#fff;border:1px solid #e2e8f0;border-radius:20px;padding:24px;display:grid;gap:18px;align-content:start;box-shadow:0 8px 24px rgba(15,23,42,.04)}
.sm-card-head{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding-bottom:14px;border-bottom:1px solid #f1f5f9}
.sm-card h3{margin:0;font-size:17px;font-weight:600;color:#0f172a;display:flex;align-items:center;gap:10px}
.sm-card h3 i{color:#0f6b5b;font-size:15px}
.sm-form{display:grid;gap:14px}
.sm-form-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px}
.sm-field{display:grid;gap:6px}
.sm-field label{font-size:12.5px;font-weight:600;color:#334155}
.sm-field label small{font-weight:500;color:#64748b}
.sm-field input,.sm-field select,.sm-field textarea{width:100%;min-height:42px;padding:9px 12px;border:1px solid #cbd5e1;border-radius:10px;font:inherit;font-size:13.5px;background:#fff;color:#0f172a;transition:border-color .15s ease,box-shadow .15s ease}
.sm-field input:focus,.sm-field select:focus,.sm-field textarea:focus{outline:none;border-color:#0f6b5b;box-shadow:0 0 0 3px rgba(15,107,91,.14)}
.sm-field textarea{min-height:96px;resize:vertical;line-height:1.5}
.sm-search-bar{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
.sm-search-bar input{flex:1;min-width:220px;min-height:42px;padding:9px 14px;border:1px solid #cbd5e1;border-radius:10px;font:inherit;font-size:13.5px}
.sm-table-wrap{overflow-x:auto;border:1px solid #e2e8f0;border-radius:14px;background:#fff}
.sm-table{width:100%;border-collapse:collapse;font-size:13.5px}
.sm-table th,.sm-table td{padding:13px 16px;text-align:left;border-bottom:1px solid #f1f5f9;vertical-align:middle}
.sm-table th{background:#f8fafc;color:#475569;font-size:12px;font-weight:600;letter-spacing:.03em;border-bottom:1px solid #e2e8f0}
.sm-table tbody tr:hover{background:#f8fafc}
.sm-table tr:last-child td{border-bottom:0}
.sm-table td small{color:#64748b;font-size:12px;line-height:1.4;display:inline-block;margin-top:2px}
.sm-badge{display:inline-flex;align-items:center;gap:6px;padding:5px 11px;border-radius:999px;font-size:12px;font-weight:600;background:#e2e8f0;color:#334155;white-space:nowrap}
.sm-badge.is-success{background:#dcfce7;color:#166534}
.sm-badge.is-warning{background:#fef3c7;color:#92400e}
.sm-badge.is-danger{background:#fee2e2;color:#991b1b}
.sm-actions{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.sm-actions select{min-height:34px;padding:5px 10px;border:1px solid #cbd5e1;border-radius:8px;font:inherit;font-size:12.5px;background:#fff;color:#0f172a}
.sm-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:40px;padding:9px 16px;border-radius:10px;border:0;font:inherit;font-size:13.5px;font-weight:600;cursor:pointer;background:#0f6b5b;color:#fff;text-decoration:none;transition:background .15s ease}
.sm-btn:hover{background:#0c574a}
.sm-btn.secondary{background:#f1f5f9;color:#1e293b;border:1px solid #e2e8f0}
.sm-btn.secondary:hover{background:#e2e8f0}
.sm-btn.danger{background:#dc2626;color:#fff}
.sm-btn.danger:hover{background:#b91c1c}
.sm-btn.sm{min-height:32px;padding:6px 11px;font-size:12px;border-radius:8px}
</style>
<script>
(function(){
    if (window.__smFeatureInit) return;
    window.__smFeatureInit = true;
    document.addEventListener("click", function(e){
        var btn = e.target.closest("[data-sm-feature]");
        if (btn) {
            var ws = btn.closest(".sm-workspace");
            if (!ws) return;
            var target = btn.getAttribute("data-sm-feature");
            ws.querySelectorAll("[data-sm-feature]").forEach(function(b){ b.classList.toggle("is-active", b === btn); });
            ws.querySelectorAll("[data-sm-panel]").forEach(function(p){
                var show = p.getAttribute("data-sm-panel") === target;
                p.hidden = !show;
                p.style.display = show ? "grid" : "none";
            });
            return;
        }
        var editBtn = e.target.closest("[data-sm-edit-row]");
        if (editBtn) {
            var ws = editBtn.closest(".sm-workspace");
            if (!ws) return;
            var data = JSON.parse(editBtn.getAttribute("data-sm-edit-row") || "{}");
            var editTab = ws.querySelector("[data-sm-feature=\"edit\"]");
            if (editTab) editTab.click();
            var form = ws.querySelector("[data-sm-edit-form]");
            if (form) {
                Object.keys(data).forEach(function(k){
                    var el = form.querySelector("[name=\"" + k + "\"]");
                    if (el) el.value = data[k] == null ? "" : String(data[k]);
                });
                form.scrollIntoView({ behavior: "smooth", block: "nearest" });
            }
        }
    });
    document.addEventListener("input", function(e){
        var inp = e.target.closest("[data-sm-search]");
        if (!inp) return;
        var ws = inp.closest(".sm-workspace");
        if (!ws) return;
        var q = inp.value.trim().toLowerCase();
        ws.querySelectorAll("[data-sm-search-item]").forEach(function(row){
            row.style.display = q === "" || row.textContent.toLowerCase().indexOf(q) !== -1 ? "" : "none";
        });
    });
    document.addEventListener("change", function(e){
        var sel = e.target.closest("[data-sm-edit-form] select[name=\"id\"]");
        if (!sel) return;
        var form = sel.closest("[data-sm-edit-form]");
        var opt = sel.options[sel.selectedIndex];
        var raw = opt ? opt.getAttribute("data-sm-option-data") : "";
        var data = raw ? JSON.parse(raw) : null;
        form.querySelectorAll("input[name], select[name], textarea[name]").forEach(function(el){
            var name = el.getAttribute("name");
            if (!name || name === "id" || name === "panel_action" || name === "csrf_token" || name === "requested_section" || el.type === "file") return;
            if (!data) {
                el.value = "";
            } else if (Object.prototype.hasOwnProperty.call(data, name)) {
                el.value = data[name] == null ? "" : String(data[name]);
            }
        });
    });
})();
</script>';
    }
}

if (!function_exists('site_modules_render_section')) {
    function site_modules_render_section(mysqli $conn, string $sectionId, string $panelUrl, string $csrfToken, string $panelType = 'admin'): string
    {
        ob_start();
        echo site_modules_render_assets();
        $escapedUrl = htmlspecialchars($panelUrl, ENT_QUOTES, 'UTF-8');
        $escapedCsrf = htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8');

        if ($sectionId === 'blog'):
            $posts = site_modules_table_exists($conn, 'blog_posts')
                ? site_modules_fetch_all($conn, "SELECT * FROM blog_posts ORDER BY id DESC")
                : [];
            ?>
            <div class="sm-workspace" data-sm-section="blog">
                <section class="sm-feature-panel">
                    <div class="sm-feature-head">
                        <div>
                            <p class="sm-kicker">Main features</p>
                            <h2>Blog Management</h2>
                            <p>Add, edit, publish, search, or remove articles shown on the AyurVedam home page.</p>
                        </div>
                        <span class="sm-badge is-success"><?= count($posts) ?> Posts</span>
                    </div>
                    <div class="sm-feature-grid">
                        <button type="button" class="sm-feature-card primary" data-sm-feature="add"><span class="sm-feature-icon"><i class="fa-solid fa-plus"></i></span><span>Add Blog</span></button>
                        <button type="button" class="sm-feature-card" data-sm-feature="edit"><span class="sm-feature-icon"><i class="fa-solid fa-pen-to-square"></i></span><span>Edit Blog</span></button>
                        <button type="button" class="sm-feature-card danger" data-sm-feature="remove"><span class="sm-feature-icon"><i class="fa-solid fa-trash-can"></i></span><span>Remove Blog</span></button>
                        <button type="button" class="sm-feature-card is-active" data-sm-feature="view"><span class="sm-feature-icon"><i class="fa-solid fa-list"></i></span><span>View Blogs</span></button>
                    </div>
                </section>

                <div class="sm-card" data-sm-panel="add" hidden style="display:none">
                    <div class="sm-card-head"><h3><i class="fa-solid fa-plus"></i> Add New Blog Post</h3></div>
                    <form method="post" action="<?= $escapedUrl ?>" enctype="multipart/form-data" class="sm-form">
                        <input type="hidden" name="panel_action" value="blog_create">
                        <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>">
                        <input type="hidden" name="requested_section" value="blog">
                        <div class="sm-field"><label>Title</label><input type="text" name="title" placeholder="e.g. Morning Dinacharya Routine" required></div>
                        <div class="sm-form-row">
                            <div class="sm-field"><label>Upload Image <small>(optional)</small></label><input type="file" name="image_file" accept="image/*"></div>
                            <div class="sm-field"><label>Or Existing Image Filename</label><input type="text" name="image" value="eat-well.png" list="sm-blog-images"></div>
                            <div class="sm-field"><label>Badge Label</label><input type="text" name="image_label" value="Ayurveda Tip"></div>
                            <div class="sm-field"><label>Status</label><select name="status"><option value="published">Published</option><option value="draft">Draft</option></select></div>
                        </div>
                        <div class="sm-field"><label>Short Excerpt <small>(optional)</small></label><input type="text" name="excerpt" placeholder="One-line summary..."></div>
                        <div class="sm-field"><label>Content</label><textarea name="content" placeholder="Write article summary or body..." required></textarea></div>
                        <div><button type="submit" class="sm-btn"><i class="fa-solid fa-plus"></i> Publish Blog</button></div>
                    </form>
                </div>

                <div class="sm-card" data-sm-panel="edit" hidden style="display:none">
                    <div class="sm-card-head"><h3><i class="fa-solid fa-pen-to-square"></i> Edit Blog Post</h3></div>
                    <form method="post" action="<?= $escapedUrl ?>" enctype="multipart/form-data" class="sm-form" data-sm-edit-form>
                        <input type="hidden" name="panel_action" value="blog_update">
                        <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>">
                        <input type="hidden" name="requested_section" value="blog">
                        <div class="sm-field">
                            <label>Select Blog Post <small>(fields auto-fill on selection)</small></label>
                            <select name="id" required>
                                <option value="">-- Select Blog Post --</option>
                                <?php foreach ($posts as $p):
                                    $optPayload = htmlspecialchars(json_encode([
                                        'id' => (int) $p['id'],
                                        'title' => (string) $p['title'],
                                        'image' => (string) ($p['image'] ?? ''),
                                        'image_label' => (string) ($p['image_label'] ?? ''),
                                        'excerpt' => (string) ($p['excerpt'] ?? ''),
                                        'status' => (string) ($p['status'] ?? 'published'),
                                        'content' => (string) ($p['content'] ?? ''),
                                    ]), ENT_QUOTES, 'UTF-8');
                                ?>
                                    <option value="<?= (int) $p['id'] ?>" data-sm-option-data="<?= $optPayload ?>">#<?= (int) $p['id'] ?> &mdash; <?= htmlspecialchars((string) $p['title'], ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="sm-field"><label>Title</label><input type="text" name="title" required></div>
                        <div class="sm-form-row">
                            <div class="sm-field"><label>Replace Image <small>(optional)</small></label><input type="file" name="image_file" accept="image/*"></div>
                            <div class="sm-field"><label>Image Filename</label><input type="text" name="image" list="sm-blog-images"></div>
                            <div class="sm-field"><label>Badge Label</label><input type="text" name="image_label"></div>
                            <div class="sm-field"><label>Status</label><select name="status"><option value="published">Published</option><option value="draft">Draft</option></select></div>
                        </div>
                        <div class="sm-field"><label>Short Excerpt</label><input type="text" name="excerpt"></div>
                        <div class="sm-field"><label>Content</label><textarea name="content" required></textarea></div>
                        <div><button type="submit" class="sm-btn"><i class="fa-solid fa-floppy-disk"></i> Save Changes</button></div>
                    </form>
                    <datalist id="sm-blog-images">
                        <option value="eat-well.png">
                        <option value="exercise-daily.png">
                        <option value="sleep-enough.png">
                        <option value="keep-active.png">
                        <option value="maintain-weight.png">
                        <option value="stay-hydrated.png">
                    </datalist>
                </div>

                <div class="sm-card" data-sm-panel="remove" hidden style="display:none">
                    <div class="sm-card-head"><h3><i class="fa-solid fa-trash-can"></i> Remove Blog Post</h3></div>
                    <div class="sm-table-wrap">
                        <table class="sm-table">
                            <thead><tr><th>Title</th><th>Status</th><th>Remove</th></tr></thead>
                            <tbody>
                            <?php if ($posts): foreach ($posts as $post): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars((string) $post['title'], ENT_QUOTES, 'UTF-8') ?></strong><br><small><?= htmlspecialchars((string) ($post['image_label'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small></td>
                                    <td><span class="sm-badge <?= ($post['status'] ?? '') === 'published' ? 'is-success' : 'is-warning' ?>"><?= htmlspecialchars(ucfirst((string) ($post['status'] ?? 'published')), ENT_QUOTES, 'UTF-8') ?></span></td>
                                    <td>
                                        <form method="post" action="<?= $escapedUrl ?>" onsubmit="return confirm('Remove this blog post?');">
                                            <input type="hidden" name="panel_action" value="blog_delete">
                                            <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>">
                                            <input type="hidden" name="requested_section" value="blog">
                                            <input type="hidden" name="id" value="<?= (int) $post['id'] ?>">
                                            <button type="submit" class="sm-btn danger sm"><i class="fa-solid fa-trash"></i> Remove</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="3">No blog posts found.</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="sm-card" data-sm-panel="view">
                    <div class="sm-card-head">
                        <h3><i class="fa-solid fa-newspaper"></i> All Blog Posts</h3>
                        <div class="sm-search-bar"><input type="search" placeholder="Search blogs..." data-sm-search></div>
                    </div>
                    <div class="sm-table-wrap">
                        <table class="sm-table">
                            <thead><tr><th>Title &amp; Label</th><th>Status</th><th>Actions</th></tr></thead>
                            <tbody>
                            <?php if ($posts): foreach ($posts as $post):
                                $editPayload = htmlspecialchars(json_encode([
                                    'id' => (int) $post['id'],
                                    'title' => (string) $post['title'],
                                    'image' => (string) ($post['image'] ?? ''),
                                    'image_label' => (string) ($post['image_label'] ?? ''),
                                    'excerpt' => (string) ($post['excerpt'] ?? ''),
                                    'status' => (string) ($post['status'] ?? 'published'),
                                    'content' => (string) ($post['content'] ?? ''),
                                ]), ENT_QUOTES, 'UTF-8');
                                $thumbSrc = htmlspecialchars('assets/images/blog/' . ltrim((string) ($post['image'] ?? 'eat-well.png'), '/'), ENT_QUOTES, 'UTF-8');
                            ?>
                                <tr data-sm-search-item>
                                    <td>
                                        <div style="display:flex;align-items:center;gap:12px">
                                            <img src="<?= $thumbSrc ?>" alt="" style="width:48px;height:48px;object-fit:cover;border-radius:10px;border:1px solid #e2e8f0;flex-shrink:0" onerror="this.style.display='none'">
                                            <div>
                                                <strong><?= htmlspecialchars((string) $post['title'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                                                <small><?= htmlspecialchars((string) ($post['image_label'] ?? ''), ENT_QUOTES, 'UTF-8') ?> &middot; <?= htmlspecialchars((string) ($post['image'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td><span class="sm-badge <?= ($post['status'] ?? '') === 'published' ? 'is-success' : 'is-warning' ?>"><?= htmlspecialchars(ucfirst((string) ($post['status'] ?? 'published')), ENT_QUOTES, 'UTF-8') ?></span></td>
                                    <td>
                                        <div class="sm-actions">
                                            <button type="button" class="sm-btn secondary sm" data-sm-edit-row="<?= $editPayload ?>"><i class="fa-solid fa-pen"></i> Edit</button>
                                            <form method="post" action="<?= $escapedUrl ?>">
                                                <input type="hidden" name="panel_action" value="blog_toggle_status">
                                                <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>">
                                                <input type="hidden" name="requested_section" value="blog">
                                                <input type="hidden" name="id" value="<?= (int) $post['id'] ?>">
                                                <input type="hidden" name="next_status" value="<?= ($post['status'] ?? '') === 'published' ? 'draft' : 'published' ?>">
                                                <button type="submit" class="sm-btn secondary sm"><?= ($post['status'] ?? '') === 'published' ? 'Set Draft' : 'Publish' ?></button>
                                            </form>
                                            <form method="post" action="<?= $escapedUrl ?>" onsubmit="return confirm('Remove this blog post?');">
                                                <input type="hidden" name="panel_action" value="blog_delete">
                                                <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>">
                                                <input type="hidden" name="requested_section" value="blog">
                                                <input type="hidden" name="id" value="<?= (int) $post['id'] ?>">
                                                <button type="submit" class="sm-btn danger sm">Remove</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="3">No blog posts found.</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php
        elseif ($sectionId === 'wellness'):
            $treatments = site_modules_table_exists($conn, 'treatments')
                ? site_modules_fetch_all($conn, "SELECT * FROM treatments ORDER BY CASE WHEN department = 'Mental Wellness' THEN 0 ELSE 1 END, id DESC")
                : [];
            $deptOptions = ['Mental Wellness', 'Ayurveda', 'Naturopathy', 'Panchakarma', 'Physiotherapy', 'Cardiology', 'Orthopedics', 'Neurology', 'Pediatrics'];
            ?>
            <div class="sm-workspace" data-sm-section="wellness">
                <section class="sm-feature-panel">
                    <div class="sm-feature-head">
                        <div>
                            <p class="sm-kicker">Main features</p>
                            <h2>Wellness &amp; Treatment Programs</h2>
                            <p>Add, edit, search, or remove Mental Wellness and department treatment programs.</p>
                        </div>
                        <span class="sm-badge is-success"><?= count($treatments) ?> Programs</span>
                    </div>
                    <div class="sm-feature-grid">
                        <button type="button" class="sm-feature-card primary" data-sm-feature="add"><span class="sm-feature-icon"><i class="fa-solid fa-plus"></i></span><span>Add Program</span></button>
                        <button type="button" class="sm-feature-card" data-sm-feature="edit"><span class="sm-feature-icon"><i class="fa-solid fa-pen-to-square"></i></span><span>Edit Program</span></button>
                        <button type="button" class="sm-feature-card danger" data-sm-feature="remove"><span class="sm-feature-icon"><i class="fa-solid fa-trash-can"></i></span><span>Remove Program</span></button>
                        <button type="button" class="sm-feature-card is-active" data-sm-feature="view"><span class="sm-feature-icon"><i class="fa-solid fa-spa"></i></span><span>View Programs</span></button>
                    </div>
                </section>

                <div class="sm-card" data-sm-panel="add" hidden style="display:none">
                    <div class="sm-card-head"><h3><i class="fa-solid fa-plus"></i> Add Wellness / Treatment Program</h3></div>
                    <form method="post" action="<?= $escapedUrl ?>" class="sm-form">
                        <input type="hidden" name="panel_action" value="wellness_create">
                        <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>">
                        <input type="hidden" name="requested_section" value="wellness">
                        <div class="sm-form-row">
                            <div class="sm-field"><label>Department</label><select name="department"><?php foreach ($deptOptions as $opt): ?><option value="<?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
                            <div class="sm-field"><label>Image Filename</label><input type="text" name="image_path" value="wellness.jpg"></div>
                        </div>
                        <div class="sm-field"><label>Program Title</label><input type="text" name="title" placeholder="e.g. Guided Pranayama &amp; Stress Relief" required></div>
                        <div class="sm-field"><label>Description</label><textarea name="description" placeholder="Describe the wellness program..." required></textarea></div>
                        <div><button type="submit" class="sm-btn"><i class="fa-solid fa-plus"></i> Add Program</button></div>
                    </form>
                </div>

                <div class="sm-card" data-sm-panel="edit" hidden style="display:none">
                    <div class="sm-card-head"><h3><i class="fa-solid fa-pen-to-square"></i> Edit Wellness Program</h3></div>
                    <form method="post" action="<?= $escapedUrl ?>" class="sm-form" data-sm-edit-form>
                        <input type="hidden" name="panel_action" value="wellness_update">
                        <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>">
                        <input type="hidden" name="requested_section" value="wellness">
                        <div class="sm-field">
                            <label>Select Program <small>(fields auto-fill on selection)</small></label>
                            <select name="id" required>
                                <option value="">-- Select Program --</option>
                                <?php foreach ($treatments as $item):
                                    $optPayload = htmlspecialchars(json_encode([
                                        'id' => (int) $item['id'],
                                        'department' => (string) ($item['department'] ?? 'Mental Wellness'),
                                        'title' => (string) ($item['title'] ?? ''),
                                        'description' => (string) ($item['description'] ?? ''),
                                        'image_path' => (string) ($item['image_path'] ?? ''),
                                    ]), ENT_QUOTES, 'UTF-8');
                                ?>
                                    <option value="<?= (int) $item['id'] ?>" data-sm-option-data="<?= $optPayload ?>">#<?= (int) $item['id'] ?> &mdash; <?= htmlspecialchars((string) ($item['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="sm-form-row">
                            <div class="sm-field"><label>Department</label><select name="department"><?php foreach ($deptOptions as $opt): ?><option value="<?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
                            <div class="sm-field"><label>Image Filename</label><input type="text" name="image_path"></div>
                        </div>
                        <div class="sm-field"><label>Program Title</label><input type="text" name="title" required></div>
                        <div class="sm-field"><label>Description</label><textarea name="description" required></textarea></div>
                        <div><button type="submit" class="sm-btn"><i class="fa-solid fa-floppy-disk"></i> Save Program</button></div>
                    </form>
                </div>

                <div class="sm-card" data-sm-panel="remove" hidden style="display:none">
                    <div class="sm-card-head"><h3><i class="fa-solid fa-trash-can"></i> Remove Wellness Program</h3></div>
                    <div class="sm-table-wrap">
                        <table class="sm-table">
                            <thead><tr><th>Program</th><th>Department</th><th>Remove</th></tr></thead>
                            <tbody>
                            <?php if ($treatments): foreach ($treatments as $item): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars((string) ($item['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><span class="sm-badge <?= ($item['department'] ?? '') === 'Mental Wellness' ? 'is-success' : '' ?>"><?= htmlspecialchars((string) ($item['department'] ?? 'General'), ENT_QUOTES, 'UTF-8') ?></span></td>
                                    <td>
                                        <form method="post" action="<?= $escapedUrl ?>" onsubmit="return confirm('Remove this program?');">
                                            <input type="hidden" name="panel_action" value="wellness_delete">
                                            <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>">
                                            <input type="hidden" name="requested_section" value="wellness">
                                            <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                            <button type="submit" class="sm-btn danger sm"><i class="fa-solid fa-trash"></i> Remove</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="3">No wellness programs found.</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="sm-card" data-sm-panel="view">
                    <div class="sm-card-head">
                        <h3><i class="fa-solid fa-spa"></i> All Wellness &amp; Treatment Programs</h3>
                        <div class="sm-search-bar"><input type="search" placeholder="Search programs..." data-sm-search></div>
                    </div>
                    <div class="sm-table-wrap">
                        <table class="sm-table">
                            <thead><tr><th>Program</th><th>Department</th><th>Actions</th></tr></thead>
                            <tbody>
                            <?php if ($treatments): foreach ($treatments as $item):
                                $editPayload = htmlspecialchars(json_encode([
                                    'id' => (int) $item['id'],
                                    'department' => (string) ($item['department'] ?? 'Mental Wellness'),
                                    'title' => (string) ($item['title'] ?? ''),
                                    'description' => (string) ($item['description'] ?? ''),
                                    'image_path' => (string) ($item['image_path'] ?? ''),
                                ]), ENT_QUOTES, 'UTF-8');
                            ?>
                                <tr data-sm-search-item>
                                    <td><strong><?= htmlspecialchars((string) ($item['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong><br><small><?= htmlspecialchars(mb_strimwidth((string) ($item['description'] ?? ''), 0, 95, '...'), ENT_QUOTES, 'UTF-8') ?></small></td>
                                    <td><span class="sm-badge <?= ($item['department'] ?? '') === 'Mental Wellness' ? 'is-success' : '' ?>"><?= htmlspecialchars((string) ($item['department'] ?? 'General'), ENT_QUOTES, 'UTF-8') ?></span></td>
                                    <td>
                                        <div class="sm-actions">
                                            <button type="button" class="sm-btn secondary sm" data-sm-edit-row="<?= $editPayload ?>"><i class="fa-solid fa-pen"></i> Edit</button>
                                            <form method="post" action="<?= $escapedUrl ?>" onsubmit="return confirm('Remove this program?');">
                                                <input type="hidden" name="panel_action" value="wellness_delete">
                                                <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>">
                                                <input type="hidden" name="requested_section" value="wellness">
                                                <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                                <button type="submit" class="sm-btn danger sm">Remove</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="3">No wellness programs found.</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php
        elseif ($sectionId === 'departments'):
            $departments = site_modules_table_exists($conn, 'departments')
                ? site_modules_fetch_all($conn, "SELECT * FROM departments ORDER BY status DESC, id ASC")
                : [];
            ?>
            <div class="sm-workspace" data-sm-section="departments">
                <section class="sm-feature-panel">
                    <div class="sm-feature-head">
                        <div>
                            <p class="sm-kicker">Main features</p>
                            <h2>Departments Directory</h2>
                            <p>Manage medical and Ayurvedic departments across the hospital portal.</p>
                        </div>
                        <span class="sm-badge is-success"><?= count($departments) ?> Departments</span>
                    </div>
                    <div class="sm-feature-grid">
                        <?php if ($panelType === 'admin'): ?>
                            <button type="button" class="sm-feature-card primary" data-sm-feature="add"><span class="sm-feature-icon"><i class="fa-solid fa-plus"></i></span><span>Add Department</span></button>
                            <button type="button" class="sm-feature-card" data-sm-feature="edit"><span class="sm-feature-icon"><i class="fa-solid fa-pen-to-square"></i></span><span>Edit Department</span></button>
                            <button type="button" class="sm-feature-card danger" data-sm-feature="remove"><span class="sm-feature-icon"><i class="fa-solid fa-trash-can"></i></span><span>Remove Department</span></button>
                        <?php endif; ?>
                        <button type="button" class="sm-feature-card is-active" data-sm-feature="view"><span class="sm-feature-icon"><i class="fa-solid fa-hospital"></i></span><span>View Departments</span></button>
                    </div>
                </section>

                <?php if ($panelType === 'admin'): ?>
                <div class="sm-card" data-sm-panel="add" hidden style="display:none">
                    <div class="sm-card-head"><h3><i class="fa-solid fa-plus"></i> Add Department</h3></div>
                    <form method="post" action="<?= $escapedUrl ?>" class="sm-form">
                        <input type="hidden" name="panel_action" value="department_create">
                        <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>">
                        <input type="hidden" name="requested_section" value="departments">
                        <div class="sm-field"><label>Department Name</label><input type="text" name="name" placeholder="e.g. Panchakarma" required></div>
                        <div class="sm-form-row">
                            <div class="sm-field"><label>Slug / Link</label><input type="text" name="link" placeholder="panchakarma"></div>
                            <div class="sm-field"><label>Placement</label><select name="type"><option value="top">Top</option><option value="more">More</option></select></div>
                        </div>
                        <div class="sm-field"><label>Description</label><textarea name="description" placeholder="Department overview..."></textarea></div>
                        <div><button type="submit" class="sm-btn"><i class="fa-solid fa-plus"></i> Add Department</button></div>
                    </form>
                </div>

                <div class="sm-card" data-sm-panel="edit" hidden style="display:none">
                    <div class="sm-card-head"><h3><i class="fa-solid fa-pen-to-square"></i> Edit Department</h3></div>
                    <form method="post" action="<?= $escapedUrl ?>" class="sm-form" data-sm-edit-form>
                        <input type="hidden" name="panel_action" value="department_update">
                        <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>">
                        <input type="hidden" name="requested_section" value="departments">
                        <div class="sm-field">
                            <label>Select Department <small>(fields auto-fill on selection)</small></label>
                            <select name="id" required>
                                <option value="">-- Select Department --</option>
                                <?php foreach ($departments as $d):
                                    $optPayload = htmlspecialchars(json_encode([
                                        'id' => (int) $d['id'],
                                        'name' => (string) $d['name'],
                                        'link' => (string) ($d['link'] ?? ''),
                                        'type' => (string) ($d['type'] ?? 'more'),
                                        'status' => (int) ($d['status'] ?? 1),
                                        'description' => (string) ($d['description'] ?? ''),
                                    ]), ENT_QUOTES, 'UTF-8');
                                ?>
                                    <option value="<?= (int) $d['id'] ?>" data-sm-option-data="<?= $optPayload ?>">#<?= (int) $d['id'] ?> &mdash; <?= htmlspecialchars((string) $d['name'], ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="sm-field"><label>Department Name</label><input type="text" name="name" required></div>
                        <div class="sm-form-row">
                            <div class="sm-field"><label>Slug / Link</label><input type="text" name="link"></div>
                            <div class="sm-field"><label>Placement</label><select name="type"><option value="top">Top</option><option value="more">More</option></select></div>
                            <div class="sm-field"><label>Status</label><select name="status"><option value="1">Active</option><option value="0">Inactive</option></select></div>
                        </div>
                        <div class="sm-field"><label>Description</label><textarea name="description"></textarea></div>
                        <div><button type="submit" class="sm-btn"><i class="fa-solid fa-floppy-disk"></i> Save Department</button></div>
                    </form>
                </div>

                <div class="sm-card" data-sm-panel="remove" hidden style="display:none">
                    <div class="sm-card-head"><h3><i class="fa-solid fa-trash-can"></i> Remove Department</h3></div>
                    <div class="sm-table-wrap">
                        <table class="sm-table">
                            <thead><tr><th>Name</th><th>Status</th><th>Remove</th></tr></thead>
                            <tbody>
                            <?php foreach ($departments as $dept): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars((string) $dept['name'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><span class="sm-badge <?= (int) ($dept['status'] ?? 0) === 1 ? 'is-success' : 'is-warning' ?>"><?= (int) ($dept['status'] ?? 0) === 1 ? 'Active' : 'Inactive' ?></span></td>
                                    <td>
                                        <form method="post" action="<?= $escapedUrl ?>" onsubmit="return confirm('Remove this department?');">
                                            <input type="hidden" name="panel_action" value="department_delete">
                                            <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>">
                                            <input type="hidden" name="requested_section" value="departments">
                                            <input type="hidden" name="id" value="<?= (int) $dept['id'] ?>">
                                            <button type="submit" class="sm-btn danger sm"><i class="fa-solid fa-trash"></i> Remove</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endif; ?>

                <div class="sm-card" data-sm-panel="view">
                    <div class="sm-card-head">
                        <h3><i class="fa-solid fa-hospital"></i> All Departments</h3>
                        <div class="sm-search-bar"><input type="search" placeholder="Search departments..." data-sm-search></div>
                    </div>
                    <div class="sm-table-wrap">
                        <table class="sm-table">
                            <thead><tr><th>Name</th><th>Type</th><th>Status</th><th>Actions</th></tr></thead>
                            <tbody>
                            <?php if ($departments): foreach ($departments as $dept):
                                $editPayload = htmlspecialchars(json_encode([
                                    'id' => (int) $dept['id'],
                                    'name' => (string) $dept['name'],
                                    'link' => (string) ($dept['link'] ?? ''),
                                    'type' => (string) ($dept['type'] ?? 'more'),
                                    'status' => (int) ($dept['status'] ?? 1),
                                    'description' => (string) ($dept['description'] ?? ''),
                                ]), ENT_QUOTES, 'UTF-8');
                            ?>
                                <tr data-sm-search-item>
                                    <td><strong><?= htmlspecialchars((string) $dept['name'], ENT_QUOTES, 'UTF-8') ?></strong><br><small><?= htmlspecialchars((string) ($dept['link'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small></td>
                                    <td><?= htmlspecialchars(ucfirst((string) ($dept['type'] ?? 'more')), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><span class="sm-badge <?= (int) ($dept['status'] ?? 0) === 1 ? 'is-success' : 'is-warning' ?>"><?= (int) ($dept['status'] ?? 0) === 1 ? 'Active' : 'Inactive' ?></span></td>
                                    <td>
                                        <div class="sm-actions">
                                            <?php if ($panelType === 'admin'): ?>
                                                <button type="button" class="sm-btn secondary sm" data-sm-edit-row="<?= $editPayload ?>"><i class="fa-solid fa-pen"></i> Edit</button>
                                            <?php endif; ?>
                                            <form method="post" action="<?= $escapedUrl ?>">
                                                <input type="hidden" name="panel_action" value="department_toggle_status">
                                                <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>">
                                                <input type="hidden" name="requested_section" value="departments">
                                                <input type="hidden" name="id" value="<?= (int) $dept['id'] ?>">
                                                <input type="hidden" name="next_status" value="<?= (int) ($dept['status'] ?? 0) === 1 ? 0 : 1 ?>">
                                                <button type="submit" class="sm-btn secondary sm"><?= (int) ($dept['status'] ?? 0) === 1 ? 'Deactivate' : 'Activate' ?></button>
                                            </form>
                                            <?php if ($panelType === 'admin'): ?>
                                            <form method="post" action="<?= $escapedUrl ?>" onsubmit="return confirm('Remove this department?');">
                                                <input type="hidden" name="panel_action" value="department_delete">
                                                <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>">
                                                <input type="hidden" name="requested_section" value="departments">
                                                <input type="hidden" name="id" value="<?= (int) $dept['id'] ?>">
                                                <button type="submit" class="sm-btn danger sm">Remove</button>
                                            </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="4">No departments found.</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php
        elseif ($sectionId === 'donation'):
            $bloodRows = site_modules_table_exists($conn, 'blood_donations')
                ? site_modules_fetch_all($conn, "SELECT id, donor_id, full_name, blood_group, mobile, preferred_date, donation_center, admin_status, admin_notes, created_at FROM blood_donations ORDER BY id DESC LIMIT 30")
                : [];
            $organRows = site_modules_table_exists($conn, 'organ_donations')
                ? site_modules_fetch_all($conn, "SELECT id, registration_id, full_name, blood_group, mobile, organs, donation_type, admin_status, admin_notes, created_at FROM organ_donations ORDER BY id DESC LIMIT 30")
                : [];
            $statuses = ['new', 'reviewed', 'approved', 'completed', 'rejected'];
            ?>
            <div class="sm-workspace" data-sm-section="donation">
                <section class="sm-feature-panel">
                    <div class="sm-feature-head">
                        <div>
                            <p class="sm-kicker">Main features</p>
                            <h2>Blood &amp; Organ Donation Desk</h2>
                            <p>Review donor registrations and update verification status.</p>
                        </div>
                        <div class="sm-actions">
                            <span class="sm-badge is-success"><?= count($bloodRows) ?> Blood</span>
                            <span class="sm-badge is-warning"><?= count($organRows) ?> Organ</span>
                        </div>
                    </div>
                    <div class="sm-feature-grid">
                        <button type="button" class="sm-feature-card is-active" data-sm-feature="blood"><span class="sm-feature-icon"><i class="fa-solid fa-droplet"></i></span><span>Blood Donations</span></button>
                        <button type="button" class="sm-feature-card" data-sm-feature="organ"><span class="sm-feature-icon"><i class="fa-solid fa-heart-pulse"></i></span><span>Organ Pledges</span></button>
                    </div>
                </section>

                <div class="sm-card" data-sm-panel="blood">
                    <div class="sm-card-head">
                        <h3><i class="fa-solid fa-droplet"></i> Blood Donation Requests</h3>
                        <div class="sm-search-bar"><input type="search" placeholder="Search blood donors..." data-sm-search></div>
                    </div>
                    <div class="sm-table-wrap">
                        <table class="sm-table">
                            <thead><tr><th>Donor</th><th>Group &amp; Contact</th><th>Schedule</th><th>Status &amp; Update</th></tr></thead>
                            <tbody>
                            <?php if ($bloodRows): foreach ($bloodRows as $row): ?>
                                <tr data-sm-search-item>
                                    <td><strong><?= htmlspecialchars((string) ($row['full_name'] ?? 'Donor'), ENT_QUOTES, 'UTF-8') ?></strong><br><small><?= htmlspecialchars((string) ($row['donor_id'] ?? '#' . $row['id']), ENT_QUOTES, 'UTF-8') ?></small></td>
                                    <td><span class="sm-badge is-danger"><?= htmlspecialchars((string) ($row['blood_group'] ?? 'N/A'), ENT_QUOTES, 'UTF-8') ?></span><br><small><?= htmlspecialchars((string) ($row['mobile'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small></td>
                                    <td><?= htmlspecialchars((string) ($row['preferred_date'] ?? 'Flexible'), ENT_QUOTES, 'UTF-8') ?><br><small><?= htmlspecialchars((string) ($row['donation_center'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small></td>
                                    <td>
                                        <form method="post" action="<?= $escapedUrl ?>" class="sm-actions">
                                            <input type="hidden" name="panel_action" value="blood_donation_status">
                                            <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>">
                                            <input type="hidden" name="requested_section" value="donation">
                                            <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                            <select name="admin_status"><?php foreach ($statuses as $st): ?><option value="<?= $st ?>" <?= strtolower((string) ($row['admin_status'] ?? 'new')) === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option><?php endforeach; ?></select>
                                            <button type="submit" class="sm-btn sm">Save</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="4">No blood donation requests yet.</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="sm-card" data-sm-panel="organ" hidden style="display:none">
                    <div class="sm-card-head">
                        <h3><i class="fa-solid fa-heart-pulse"></i> Organ Donation Pledges</h3>
                        <div class="sm-search-bar"><input type="search" placeholder="Search organ pledges..." data-sm-search></div>
                    </div>
                    <div class="sm-table-wrap">
                        <table class="sm-table">
                            <thead><tr><th>Donor</th><th>Organs &amp; Type</th><th>Contact</th><th>Status &amp; Update</th></tr></thead>
                            <tbody>
                            <?php if ($organRows): foreach ($organRows as $row): ?>
                                <tr data-sm-search-item>
                                    <td><strong><?= htmlspecialchars((string) ($row['full_name'] ?? 'Donor'), ENT_QUOTES, 'UTF-8') ?></strong><br><small><?= htmlspecialchars((string) ($row['registration_id'] ?? '#' . $row['id']), ENT_QUOTES, 'UTF-8') ?></small></td>
                                    <td><?= htmlspecialchars((string) ($row['organs'] ?? 'Not specified'), ENT_QUOTES, 'UTF-8') ?><br><small><?= htmlspecialchars((string) ($row['donation_type'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small></td>
                                    <td><?= htmlspecialchars((string) ($row['mobile'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <form method="post" action="<?= $escapedUrl ?>" class="sm-actions">
                                            <input type="hidden" name="panel_action" value="organ_donation_status">
                                            <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>">
                                            <input type="hidden" name="requested_section" value="donation">
                                            <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                            <select name="admin_status"><?php foreach ($statuses as $st): ?><option value="<?= $st ?>" <?= strtolower((string) ($row['admin_status'] ?? 'new')) === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option><?php endforeach; ?></select>
                                            <button type="submit" class="sm-btn sm">Save</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="4">No organ donation pledges yet.</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php
        elseif ($sectionId === 'hospital'):
            $services = site_modules_table_exists($conn, 'services') ? site_modules_fetch_all($conn, "SELECT * FROM services ORDER BY id ASC") : [];
            $aboutRows = site_modules_table_exists($conn, 'about_us') ? site_modules_fetch_all($conn, "SELECT * FROM about_us ORDER BY id ASC") : [];
            $testimonials = site_modules_table_exists($conn, 'testimonials') ? site_modules_fetch_all($conn, "SELECT * FROM testimonials ORDER BY id DESC") : [];
            ?>
            <div class="sm-workspace" data-sm-section="hospital">
                <section class="sm-feature-panel">
                    <div class="sm-feature-head">
                        <div>
                            <p class="sm-kicker">Main features</p>
                            <h2>Hospital Website Content</h2>
                            <p>Manage services, mission &amp; vision statements, and patient testimonials.</p>
                        </div>
                        <span class="sm-badge is-success"><?= count($services) ?> Services</span>
                    </div>
                    <div class="sm-feature-grid">
                        <button type="button" class="sm-feature-card primary" data-sm-feature="add-service"><span class="sm-feature-icon"><i class="fa-solid fa-plus"></i></span><span>Add Service</span></button>
                        <button type="button" class="sm-feature-card is-active" data-sm-feature="services"><span class="sm-feature-icon"><i class="fa-solid fa-stethoscope"></i></span><span>View Services</span></button>
                        <button type="button" class="sm-feature-card" data-sm-feature="about"><span class="sm-feature-icon"><i class="fa-solid fa-building"></i></span><span>Edit About Us</span></button>
                        <button type="button" class="sm-feature-card" data-sm-feature="testimonials"><span class="sm-feature-icon"><i class="fa-solid fa-comment-medical"></i></span><span>Testimonials</span></button>
                    </div>
                </section>

                <div class="sm-card" data-sm-panel="add-service" hidden style="display:none">
                    <div class="sm-card-head"><h3><i class="fa-solid fa-plus"></i> Add Hospital Service</h3></div>
                    <form method="post" action="<?= $escapedUrl ?>" class="sm-form">
                        <input type="hidden" name="panel_action" value="service_create">
                        <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>">
                        <input type="hidden" name="requested_section" value="hospital">
                        <div class="sm-form-row">
                            <div class="sm-field"><label>Service Title</label><input type="text" name="title" required></div>
                            <div class="sm-field"><label>Icon Class</label><input type="text" name="icon_class" value="fas fa-spa"></div>
                        </div>
                        <div class="sm-field"><label>Description</label><textarea name="description" required></textarea></div>
                        <div><button type="submit" class="sm-btn"><i class="fa-solid fa-plus"></i> Add Service</button></div>
                    </form>
                </div>

                <div class="sm-card" data-sm-panel="services">
                    <div class="sm-card-head"><h3><i class="fa-solid fa-stethoscope"></i> Hospital Services</h3></div>
                    <div class="sm-table-wrap">
                        <table class="sm-table">
                            <thead><tr><th>Service</th><th>Remove</th></tr></thead>
                            <tbody>
                            <?php foreach ($services as $srv): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars((string) $srv['title'], ENT_QUOTES, 'UTF-8') ?></strong><br><small><?= htmlspecialchars((string) $srv['description'], ENT_QUOTES, 'UTF-8') ?></small></td>
                                    <td>
                                        <form method="post" action="<?= $escapedUrl ?>" onsubmit="return confirm('Remove this service?');">
                                            <input type="hidden" name="panel_action" value="service_delete">
                                            <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>">
                                            <input type="hidden" name="requested_section" value="hospital">
                                            <input type="hidden" name="id" value="<?= (int) $srv['id'] ?>">
                                            <button type="submit" class="sm-btn danger sm">Remove</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="sm-card" data-sm-panel="about" hidden style="display:none">
                    <div class="sm-card-head"><h3><i class="fa-solid fa-building"></i> Edit About Us &amp; Mission</h3></div>
                    <?php foreach ($aboutRows as $about): ?>
                        <form method="post" action="<?= $escapedUrl ?>" class="sm-form" style="padding-bottom:14px;border-bottom:1px solid #f1f5f9">
                            <input type="hidden" name="panel_action" value="about_update">
                            <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>">
                            <input type="hidden" name="requested_section" value="hospital">
                            <input type="hidden" name="id" value="<?= (int) $about['id'] ?>">
                            <div class="sm-field"><label><?= htmlspecialchars(ucfirst((string) ($about['section'] ?? 'section')), ENT_QUOTES, 'UTF-8') ?> Title</label><input type="text" name="title" value="<?= htmlspecialchars((string) ($about['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"></div>
                            <div class="sm-field"><textarea name="content" required><?= htmlspecialchars((string) ($about['content'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea></div>
                            <div><button type="submit" class="sm-btn secondary sm">Update</button></div>
                        </form>
                    <?php endforeach; ?>
                </div>

                <div class="sm-card" data-sm-panel="testimonials" hidden style="display:none">
                    <div class="sm-card-head"><h3><i class="fa-solid fa-comment-medical"></i> Patient Testimonials</h3></div>
                    <form method="post" action="<?= $escapedUrl ?>" class="sm-form">
                        <input type="hidden" name="panel_action" value="testimonial_create">
                        <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>">
                        <input type="hidden" name="requested_section" value="hospital">
                        <div class="sm-form-row">
                            <div class="sm-field"><label>Patient Name</label><input type="text" name="name" required></div>
                            <div class="sm-field"><label>Condition / Title</label><input type="text" name="title" required></div>
                        </div>
                        <div><button type="submit" class="sm-btn"><i class="fa-solid fa-plus"></i> Add Testimonial</button></div>
                    </form>
                    <div class="sm-table-wrap">
                        <table class="sm-table">
                            <thead><tr><th>Testimonial</th><th>Remove</th></tr></thead>
                            <tbody>
                            <?php foreach ($testimonials as $t): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars((string) ($t['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong> &mdash; <?= htmlspecialchars((string) ($t['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <form method="post" action="<?= $escapedUrl ?>" onsubmit="return confirm('Remove testimonial?');">
                                            <input type="hidden" name="panel_action" value="testimonial_delete">
                                            <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>">
                                            <input type="hidden" name="requested_section" value="hospital">
                                            <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                                            <button type="submit" class="sm-btn danger sm">Remove</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php
        elseif ($sectionId === 'settings'):
            $settings = site_modules_table_exists($conn, 'site_settings')
                ? site_modules_fetch_all($conn, "SELECT * FROM site_settings ORDER BY setting_group ASC, id ASC")
                : [];
            ?>
            <div class="sm-workspace" data-sm-section="settings">
                <section class="sm-feature-panel">
                    <div class="sm-feature-head">
                        <div>
                            <p class="sm-kicker">Main features</p>
                            <h2>Website Settings</h2>
                            <p>Configure hospital contact details, branding, social links, and maintenance mode.</p>
                        </div>
                        <span class="sm-badge is-success"><?= count($settings) ?> Settings</span>
                    </div>
                </section>

                <div class="sm-card">
                    <div class="sm-card-head"><h3><i class="fa-solid fa-gears"></i> General &amp; Contact Configuration</h3></div>
                    <form method="post" action="<?= $escapedUrl ?>" class="sm-form">
                        <input type="hidden" name="panel_action" value="settings_update">
                        <input type="hidden" name="csrf_token" value="<?= $escapedCsrf ?>">
                        <input type="hidden" name="requested_section" value="settings">
                        <div class="sm-form-row">
                            <?php foreach ($settings as $setting): ?>
                                <?php $key = (string) $setting['setting_key']; ?>
                                <div class="sm-field">
                                    <label><?= htmlspecialchars((string) ($setting['setting_label'] ?: $key), ENT_QUOTES, 'UTF-8') ?> <small>(<?= htmlspecialchars((string) $setting['setting_group'], ENT_QUOTES, 'UTF-8') ?>)</small></label>
                                    <?php if ($key === 'maintenance_mode'): ?>
                                        <select name="settings[<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>]">
                                            <option value="off" <?= strtolower((string) $setting['setting_value']) === 'off' ? 'selected' : '' ?>>Off</option>
                                            <option value="on" <?= strtolower((string) $setting['setting_value']) === 'on' ? 'selected' : '' ?>>On</option>
                                        </select>
                                    <?php else: ?>
                                        <input type="text" name="settings[<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>]" value="<?= htmlspecialchars((string) ($setting['setting_value'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="sm-actions">
                            <button type="submit" class="sm-btn"><i class="fa-solid fa-floppy-disk"></i> Save Settings</button>
                        </div>
                    </form>
                </div>
            </div>
            <?php
        endif;

        return (string) ob_get_clean();
    }
}
