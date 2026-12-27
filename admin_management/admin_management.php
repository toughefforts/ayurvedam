<?php

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    header('Location: admin_panel');
    exit;
}

function admin_management_table_exists(mysqli $conn, string $tableName): bool
{
    if (function_exists('admin_table_exists')) {
        return admin_table_exists($conn, $tableName);
    }

    $safe = mysqli_real_escape_string($conn, $tableName);
    $result = mysqli_query($conn, "SHOW TABLES LIKE '{$safe}'");
    if (!$result) {
        return false;
    }

    $exists = mysqli_num_rows($result) > 0;
    mysqli_free_result($result);

    return $exists;
}

function admin_management_status_class($isActive): string
{
    return ((int) $isActive === 1) ? 'success' : 'danger';
}

function admin_management_status_label($isActive): string
{
    return ((int) $isActive === 1) ? 'Active' : 'Inactive';
}

function admin_management_format_date(?string $value, string $fallback = 'Not available'): string
{
    if (!$value || $value === '0000-00-00 00:00:00') {
        return $fallback;
    }

    $timestamp = strtotime($value);
    return $timestamp ? date('d M Y, h:i A', $timestamp) : $fallback;
}

function admin_management_fetch_summary(mysqli $conn): array
{
    $summary = [
        'total' => 0,
        'active' => 0,
        'recent_logins' => 0,
        'new_this_month' => 0,
    ];

    if (!admin_management_table_exists($conn, 'admin_users')) {
        return $summary;
    }

    $queries = [
        'total' => "SELECT COUNT(*) FROM admin_users",
        'active' => "SELECT COUNT(*) FROM admin_users WHERE is_active = 1",
        'recent_logins' => "SELECT COUNT(*) FROM admin_users WHERE last_login_at IS NOT NULL",
        'new_this_month' => "SELECT COUNT(*) FROM admin_users WHERE created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')",
    ];

    foreach ($queries as $key => $sql) {
        $result = mysqli_query($conn, $sql);
        if ($result) {
            $row = mysqli_fetch_row($result);
            $summary[$key] = (int) ($row[0] ?? 0);
            mysqli_free_result($result);
        }
    }

    return $summary;
}

function admin_management_fetch_rows(mysqli $conn, int $limit = 8): array
{
    if (!admin_management_table_exists($conn, 'admin_users')) {
        return [];
    }

    $limit = max(1, $limit);
    $sql = "SELECT id, username, name, email, phone, role, is_active, last_login_at, created_at, updated_at
            FROM admin_users
            ORDER BY created_at DESC
            LIMIT {$limit}";

    $result = mysqli_query($conn, $sql);
    if (!$result) {
        return [];
    }

    $rows = mysqli_fetch_all($result, MYSQLI_ASSOC);
    mysqli_free_result($result);

    return $rows;
}

function admin_management_fetch_rows_by_active(mysqli $conn, int $isActive, int $limit = 8): array
{
    if (!admin_management_table_exists($conn, 'admin_users')) {
        return [];
    }

    $limit = max(1, $limit);
    $isActive = $isActive === 1 ? 1 : 0;

    $sql = "SELECT id, username, name, email, phone, role, is_active, last_login_at, created_at, updated_at
            FROM admin_users
            WHERE is_active = {$isActive}
            ORDER BY created_at DESC
            LIMIT {$limit}";

    $result = mysqli_query($conn, $sql);
    if (!$result) {
        return [];
    }

    $rows = mysqli_fetch_all($result, MYSQLI_ASSOC);
    mysqli_free_result($result);

    return $rows;
}

function admin_management_build_context(mysqli $conn): array
{
    return [
        'table_exists' => admin_management_table_exists($conn, 'admin_users'),
        'summary' => admin_management_fetch_summary($conn),
        'current_search_term' => trim((string) ($_SESSION['admin_panel_admin_search_term'] ?? '')),

        // placeholder mode
        'rows' => [],
        'active_rows' => [],
    ];
}

function admin_management_render_status_rows(array $rows, string $emptyTitle, string $emptyCopy): string
{
    ob_start();
    ?>
    <?php if ($rows): ?>
        <div class="admin-table-wrap">
            <table class="admin-table admin-status-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Username</th>
                        <th>Admin</th>
                        <th>Contact</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Last Login</th>
                        <th>Created</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td data-label="ID">
                                <span class="admin-id-chip">#<?= htmlspecialchars((string) ($row['id'] ?? '0'), ENT_QUOTES, 'UTF-8') ?></span>
                            </td>

                            <td data-label="Username">
                                <strong><?= htmlspecialchars((string) ($row['username'] ?? 'N/A'), ENT_QUOTES, 'UTF-8') ?></strong>
                            </td>

                            <td data-label="Admin">
                                <div class="admin-primary-cell">
                                    <strong><?= htmlspecialchars((string) ($row['name'] ?? 'Unknown admin'), ENT_QUOTES, 'UTF-8') ?></strong>
                                    <span><?= htmlspecialchars((string) ($row['email'] ?? 'Email not available'), ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                            </td>

                            <td data-label="Contact">
                                <?= htmlspecialchars((string) ($row['phone'] ?? 'Not available'), ENT_QUOTES, 'UTF-8') ?>
                            </td>

                            <td data-label="Role">
                                <span class="role-badge">
                                    <?= htmlspecialchars((string) ($row['role'] ?? 'No role'), ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </td>

                            <td data-label="Status">
                                <span class="status-badge <?= htmlspecialchars(admin_management_status_class($row['is_active'] ?? 0), ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars(admin_management_status_label($row['is_active'] ?? 0), ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </td>

                            <td data-label="Last Login">
                                <?= htmlspecialchars(admin_management_format_date((string) ($row['last_login_at'] ?? null), 'Never logged in'), ENT_QUOTES, 'UTF-8') ?>
                            </td>

                            <td data-label="Created">
                                <?= htmlspecialchars(admin_management_format_date((string) ($row['created_at'] ?? null)), ENT_QUOTES, 'UTF-8') ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="admin-empty-state">
            <i class="fa-solid fa-user-shield" aria-hidden="true"></i>
            <h4><?= htmlspecialchars($emptyTitle, ENT_QUOTES, 'UTF-8') ?></h4>
            <p><?= htmlspecialchars($emptyCopy, ENT_QUOTES, 'UTF-8') ?></p>
        </div>
    <?php endif; ?>
    <?php

    return (string) ob_get_clean();
}

function admin_management_render(array $context): string
{
    $tableExists = (bool) ($context['table_exists'] ?? false);
    $summary = $context['summary'] ?? [];
    $activeRows = $context['active_rows'] ?? [];
    $currentSearchTerm = trim((string) ($context['current_search_term'] ?? ''));
    $searchFormTarget = trim((string) ($GLOBALS['panelUrl'] ?? ''));
    $adminCsrfToken = trim((string) ($GLOBALS['csrfToken'] ?? ($_SESSION['admin_csrf'] ?? '')));

    if ($searchFormTarget === '' && function_exists('admin_url')) {
        $searchFormTarget = admin_url('/admin_panel');
    }

    if ($searchFormTarget === '') {
        $searchFormTarget = $_SERVER['PHP_SELF'] ?? 'admin_panel';
    }

    $totalAdmins = (int) ($summary['total'] ?? 0);
    $activeAdmins = (int) ($summary['active'] ?? 0);
    $recentLogins = (int) ($summary['recent_logins'] ?? 0);
    $newThisMonth = (int) ($summary['new_this_month'] ?? 0);

    ob_start();
    ?>
    <div class="admin-management-shell" data-admin-management>
        <section class="admin-feature-panel" aria-labelledby="admin-feature-title">
            <div class="admin-panel-head">
                <div>
                    <p class="admin-kicker">Main features</p>
                    <h3 id="admin-feature-title">Admin Management</h3>
                </div>
            </div>

            <form
                class="admin-search-bar admin-search-bar-top"
                method="POST"
                action="<?= htmlspecialchars($searchFormTarget, ENT_QUOTES, 'UTF-8') ?>"
                data-admin-top-search-form
                autocomplete="off"
            >
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input
                    type="search"
                    placeholder="Search by username, name, email, phone, or role"
                    aria-label="Search admin records"
                    name="admin_search_term"
                    value="<?= htmlspecialchars($currentSearchTerm, ENT_QUOTES, 'UTF-8') ?>"
                    data-admin-search-input
                >
                <input type="hidden" name="panel_action" value="admin_search">
                <?php if ($adminCsrfToken !== ''): ?>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($adminCsrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <?php endif; ?>
                <button class="admin-btn primary admin-search-trigger" type="submit">Search</button>
            </form>

            <div class="admin-feature-grid" aria-label="Admin management features">
                <button class="admin-feature-card primary" type="button" data-admin-planned-action="Add Admin">
                    <span class="admin-feature-icon"><i class="fa-solid fa-user-plus" aria-hidden="true"></i></span>
                    <span class="admin-feature-title">Add Admin</span>
                </button>

                <button class="admin-feature-card danger" type="button" data-admin-planned-action="Delete Admin">
                    <span class="admin-feature-icon"><i class="fa-solid fa-user-xmark" aria-hidden="true"></i></span>
                    <span class="admin-feature-title">Delete Admin</span>
                </button>

                <button class="admin-feature-card" type="button" data-admin-planned-action="Edit Admin">
                    <span class="admin-feature-icon"><i class="fa-solid fa-user-pen" aria-hidden="true"></i></span>
                    <span class="admin-feature-title">Edit Admin</span>
                </button>

                <button class="admin-feature-card" type="button" data-admin-planned-action="View Admin">
                    <span class="admin-feature-icon"><i class="fa-solid fa-id-card" aria-hidden="true"></i></span>
                    <span class="admin-feature-title">View Admin</span>
                </button>

                <button class="admin-feature-card" type="button" data-admin-planned-action="Search Admin">
                    <span class="admin-feature-icon"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></span>
                    <span class="admin-feature-title">Search Admin</span>
                </button>

                <button class="admin-feature-card" type="button" data-admin-planned-action="Active Admins">
                    <span class="admin-feature-icon"><i class="fa-solid fa-user-check" aria-hidden="true"></i></span>
                    <span class="admin-feature-title">Active Admins</span>
                </button>
            </div>

            <div class="admin-summary-grid">
                <div class="admin-summary-card">
                    <h4>Total Admins</h4>
                    <strong><?= htmlspecialchars((string) $totalAdmins, ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
                <div class="admin-summary-card">
                    <h4>Active</h4>
                    <strong><?= htmlspecialchars((string) $activeAdmins, ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
                <div class="admin-summary-card">
                    <h4>Logged In</h4>
                    <strong><?= htmlspecialchars((string) $recentLogins, ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
                <div class="admin-summary-card">
                    <h4>New This Month</h4>
                    <strong><?= htmlspecialchars((string) $newThisMonth, ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
            </div>
        </section>

        <section class="admin-feature-workspace" data-admin-workspace hidden>
            <section class="admin-table-panel" data-feature-panel="add-admin" hidden>
                <div class="admin-panel-head">
                    <div>
                        <p class="admin-kicker">Add Admin</p>
                        <h3>Add Admin Workspace</h3>
                    </div>
                </div>

                <div class="admin-form-container">
                    <?php
                    $addAdminFile = __DIR__ . '/add_admin.php';

                    if (file_exists($addAdminFile)) {
                        include $addAdminFile;
                    } else {
                        ?>
                        <div class="admin-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>add_admin.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="admin-table-panel" data-feature-panel="delete-admin" hidden>
                <div class="admin-panel-head">
                    <div>
                        <p class="admin-kicker">Delete Admin</p>
                        <h3>Delete Admin Workspace</h3>
                    </div>
                </div>

                <div class="admin-form-container">
                    <?php
                    $deleteAdminFile = __DIR__ . '/delete_admins.php';

                    if (file_exists($deleteAdminFile)) {
                        include $deleteAdminFile;
                    } else {
                        ?>
                        <div class="admin-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>delete_admins.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="admin-table-panel" data-feature-panel="edit-admin" hidden>
                <div class="admin-panel-head">
                    <div>
                        <p class="admin-kicker">Edit Admin</p>
                        <h3>Edit Admin Workspace</h3>
                    </div>
                </div>

                <div class="admin-form-container">
                    <?php
                    $editAdminFile = __DIR__ . '/edit_admins.php';

                    if (file_exists($editAdminFile)) {
                        include $editAdminFile;
                    } else {
                        ?>
                        <div class="admin-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>edit_admins.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="admin-table-panel" data-feature-panel="active-admins" hidden>
                <div class="admin-panel-head">
                    <div>
                        <p class="admin-kicker">Active Admins</p>
                        <h3>Active Admin Workspace</h3>
                    </div>
                    <div class="admin-table-meta">
                        <span><?= $tableExists ? 'Active admins preview.' : 'Admin table not available yet.' ?></span>
                    </div>
                </div>

                <div class="admin-form-container">
                    <?php
                    $activeAdminsFile = __DIR__ . '/active_admins.php';

                    if (file_exists($activeAdminsFile)) {
                        include $activeAdminsFile;
                    } else {
                        echo admin_management_render_status_rows(
                            $activeRows,
                            'No active admins found',
                            'Jab active admin records available honge to yahan show honge.'
                        );
                    }
                    ?>
                </div>
            </section>

            <section class="admin-table-panel" data-feature-panel="view-admin" id="admin-view-panel" aria-labelledby="view-admin-title" hidden>
                <div class="admin-panel-head">
                    <div>
                        <p class="admin-kicker">View Admin</p>
                        <h3 id="view-admin-title">View Admin Workspace</h3>
                    </div>
                    <div class="admin-table-meta">
                        <span><?= $tableExists ? 'Preview panel is currently ready for admin records.' : 'Admin table not available yet.' ?></span>
                    </div>
                </div>

                <div class="admin-form-container">
                    <?php
                    $viewAdminFile = __DIR__ . '/view_admins.php';

                    if (file_exists($viewAdminFile)) {
                        include $viewAdminFile;
                    } else {
                        ?>
                        <div class="admin-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>view_admins.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="admin-table-panel" data-feature-panel="search-admin" hidden>
                <div class="admin-panel-head">
                    <div>
                        <p class="admin-kicker">Search Admin</p>
                        <h3>Search Admin Workspace</h3>
                    </div>
                </div>

                <div class="admin-form-container">
                    <?php
                    $searchAdminFile = __DIR__ . '/search_admins.php';

                    if (file_exists($searchAdminFile)) {
                        include $searchAdminFile;
                    } else {
                        ?>
                        <div class="admin-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>search_admins.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>
        </section>
    </div>
    <?php

    return (string) ob_get_clean();
}
