<?php

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    header('Location: admin_panel');
    exit;
}

require_once __DIR__ . '/image_helpers.php';

function doctor_management_table_exists(mysqli $conn, string $tableName): bool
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

function doctor_management_status_class(?string $status): string
{
    $value = strtolower(trim((string) $status));

    if ($value === 'active') {
        return 'success';
    }

    if ($value === 'inactive') {
        return 'danger';
    }

    return 'secondary';
}

function doctor_management_format_date(?string $value, string $fallback = 'Not available'): string
{
    if (!$value || $value === '0000-00-00 00:00:00') {
        return $fallback;
    }

    $timestamp = strtotime($value);
    return $timestamp ? date('d M Y', $timestamp) : $fallback;
}

function doctor_management_fetch_summary(mysqli $conn): array
{
    $summary = [
        'total' => 0,
        'active' => 0,
        'inactive' => 0,
        'new_this_month' => 0,
    ];

    if (!doctor_management_table_exists($conn, 'doctors')) {
        return $summary;
    }

    $queries = [
        'total' => "SELECT COUNT(*) FROM doctors",
        'active' => "SELECT COUNT(*) FROM doctors WHERE LOWER(COALESCE(status, '')) = 'active'",
        'inactive' => "SELECT COUNT(*) FROM doctors WHERE LOWER(COALESCE(status, '')) = 'inactive'",
        'new_this_month' => "SELECT COUNT(*) FROM doctors WHERE created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')",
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

function doctor_management_fetch_rows(mysqli $conn, int $limit = 8): array
{
    if (!doctor_management_table_exists($conn, 'doctors')) {
        return [];
    }

    $limit = max(1, $limit);
    $sql = "SELECT id, name, qualification, specialty, experience, availability, department, image_path, status, created_at
            FROM doctors
            ORDER BY created_at DESC, id DESC
            LIMIT {$limit}";

    $result = mysqli_query($conn, $sql);
    if (!$result) {
        return [];
    }

    $rows = mysqli_fetch_all($result, MYSQLI_ASSOC);
    mysqli_free_result($result);

    return $rows;
}

function doctor_management_build_context(mysqli $conn): array
{
    return [
        'table_exists' => doctor_management_table_exists($conn, 'doctors'),
        'summary' => doctor_management_fetch_summary($conn),
        'current_search_term' => trim((string) ($_SESSION['admin_panel_doctor_search_term'] ?? '')),

        // placeholder mode
        'rows' => [],
    ];
}

function doctor_management_render_status_rows(array $rows, string $emptyTitle, string $emptyCopy): string
{
    ob_start();
    ?>
    <?php if ($rows): ?>
        <div class="doctor-table-wrap">
            <table class="doctor-table doctor-status-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Photo</th>
                        <th>Doctor</th>
                        <th>Qualification</th>
                        <th>Specialty</th>
                        <th>Department</th>
                        <th>Availability</th>
                        <th>Status</th>
                        <th>Created</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <?php $doctorImageUrl = dm_build_image_url((string) ($row['image_path'] ?? '')); ?>
                        <tr>
                            <td data-label="ID">
                                <span class="doctor-id-chip">#<?= htmlspecialchars((string) ($row['id'] ?? '0'), ENT_QUOTES, 'UTF-8') ?></span>
                            </td>

                            <td data-label="Photo">
                                <?php if ($doctorImageUrl !== ''): ?>
                                    <img
                                        src="<?= htmlspecialchars($doctorImageUrl, ENT_QUOTES, 'UTF-8') ?>"
                                        alt="<?= htmlspecialchars((string) ($row['name'] ?? 'Doctor'), ENT_QUOTES, 'UTF-8') ?>"
                                        class="doctor-inline-photo"
                                        loading="lazy"
                                    >
                                <?php else: ?>
                                    <span class="doctor-inline-photo doctor-inline-photo--empty">
                                        <i class="fa-solid fa-user-doctor" aria-hidden="true"></i>
                                    </span>
                                <?php endif; ?>
                            </td>

                            <td data-label="Doctor">
                                <div class="doctor-primary-cell">
                                    <strong><?= htmlspecialchars((string) ($row['name'] ?? 'Unknown doctor'), ENT_QUOTES, 'UTF-8') ?></strong>
                                    <span><?= htmlspecialchars((string) ($row['experience'] ?? 'Experience not available'), ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                            </td>

                            <td data-label="Qualification">
                                <?= htmlspecialchars((string) ($row['qualification'] ?? 'Not available'), ENT_QUOTES, 'UTF-8') ?>
                            </td>

                            <td data-label="Specialty">
                                <div class="doctor-secondary-cell">
                                    <strong><?= htmlspecialchars((string) ($row['specialty'] ?? 'Not available'), ENT_QUOTES, 'UTF-8') ?></strong>
                                    <span><?= htmlspecialchars((string) ($row['department'] ?? 'Department not available'), ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                            </td>

                            <td data-label="Department">
                                <?= htmlspecialchars((string) ($row['department'] ?? 'Not available'), ENT_QUOTES, 'UTF-8') ?>
                            </td>

                            <td data-label="Availability">
                                <?= htmlspecialchars((string) ($row['availability'] ?? 'Not available'), ENT_QUOTES, 'UTF-8') ?>
                            </td>

                            <td data-label="Status">
                                <span class="status-badge <?= htmlspecialchars(doctor_management_status_class((string) ($row['status'] ?? 'inactive')), ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars(ucfirst((string) ($row['status'] ?? 'inactive')), ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </td>

                            <td data-label="Created">
                                <?= htmlspecialchars(doctor_management_format_date((string) ($row['created_at'] ?? null)), ENT_QUOTES, 'UTF-8') ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="doctor-empty-state">
            <i class="fa-solid fa-user-doctor" aria-hidden="true"></i>
            <h4><?= htmlspecialchars($emptyTitle, ENT_QUOTES, 'UTF-8') ?></h4>
            <p><?= htmlspecialchars($emptyCopy, ENT_QUOTES, 'UTF-8') ?></p>
        </div>
    <?php endif; ?>
    <?php

    return (string) ob_get_clean();
}

function doctor_management_render(array $context): string
{
    $tableExists = (bool) ($context['table_exists'] ?? false);
    $summary = $context['summary'] ?? [];
    $currentSearchTerm = trim((string) ($context['current_search_term'] ?? ''));
    $searchFormTarget = trim((string) ($GLOBALS['panelUrl'] ?? ''));
    $adminCsrfToken = trim((string) ($GLOBALS['csrfToken'] ?? ($_SESSION['admin_csrf'] ?? '')));
    $initialFeature = strtolower(trim((string) ($GLOBALS['doctorManagementInitialFeature'] ?? '')));
    $initialFeature = preg_replace('/\s+/', '-', $initialFeature) ?? '';
    $allowedInitialFeatures = ['add-doctor', 'delete-doctor', 'edit-doctor', 'view-doctor', 'search-doctor', 'doctor-analytics'];
    if (!in_array($initialFeature, $allowedInitialFeatures, true)) {
        $initialFeature = '';
    }
    $workspaceVisible = $initialFeature !== '';

    if ($searchFormTarget === '' && function_exists('admin_url')) {
        $searchFormTarget = admin_url('/admin_panel');
    }

    if ($searchFormTarget === '') {
        $searchFormTarget = $_SERVER['PHP_SELF'] ?? 'admin_panel';
    }

    $totalDoctors = (int) ($summary['total'] ?? 0);
    $activeDoctors = (int) ($summary['active'] ?? 0);
    $inactiveDoctors = (int) ($summary['inactive'] ?? 0);
    $newThisMonth = (int) ($summary['new_this_month'] ?? 0);

    ob_start();
    ?>
    <div class="doctor-management-shell" data-doctor-management>
        <section class="doctor-feature-panel" aria-labelledby="doctor-feature-title">
            <div class="doctor-panel-head">
                <div>
                    <p class="admin-kicker">Main features</p>
                    <h3 id="doctor-feature-title">Doctor Features</h3>
                </div>
            </div>

            <form
                class="doctor-search-bar doctor-search-bar-top"
                method="POST"
                action="<?= htmlspecialchars($searchFormTarget, ENT_QUOTES, 'UTF-8') ?>"
                data-doctor-top-search-form
                autocomplete="off"
            >
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input
                    type="search"
                    placeholder="Search by name, specialty, qualification, department, or availability"
                    aria-label="Search doctor records"
                    name="doctor_search_term"
                    value="<?= htmlspecialchars($currentSearchTerm, ENT_QUOTES, 'UTF-8') ?>"
                    data-doctor-search-input
                >
                <input type="hidden" name="panel_action" value="doctor_search">
                <?php if ($adminCsrfToken !== ''): ?>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($adminCsrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <?php endif; ?>
                <button class="admin-btn primary doctor-search-trigger" type="submit">Search</button>
            </form>

            <div class="doctor-feature-grid" aria-label="Doctor management features">
                <button class="doctor-feature-card primary<?= $initialFeature === 'add-doctor' ? ' is-active' : '' ?>" type="button" data-doctor-planned-action="Add Doctor">
                    <span class="doctor-feature-icon"><i class="fa-solid fa-user-plus" aria-hidden="true"></i></span>
                    <span class="doctor-feature-title">Add Doctor</span>
                </button>

                <button class="doctor-feature-card danger<?= $initialFeature === 'delete-doctor' ? ' is-active' : '' ?>" type="button" data-doctor-planned-action="Delete Doctor">
                    <span class="doctor-feature-icon"><i class="fa-solid fa-user-xmark" aria-hidden="true"></i></span>
                    <span class="doctor-feature-title">Delete Doctor</span>
                </button>

                <button class="doctor-feature-card<?= $initialFeature === 'edit-doctor' ? ' is-active' : '' ?>" type="button" data-doctor-planned-action="Edit Doctor">
                    <span class="doctor-feature-icon"><i class="fa-solid fa-user-pen" aria-hidden="true"></i></span>
                    <span class="doctor-feature-title">Edit Doctor</span>
                </button>

                <button class="doctor-feature-card<?= $initialFeature === 'view-doctor' ? ' is-active' : '' ?>" type="button" data-doctor-planned-action="View Doctor">
                    <span class="doctor-feature-icon"><i class="fa-solid fa-id-card" aria-hidden="true"></i></span>
                    <span class="doctor-feature-title">View Doctor</span>
                </button>

                <button class="doctor-feature-card<?= $initialFeature === 'search-doctor' ? ' is-active' : '' ?>" type="button" data-doctor-planned-action="Search Doctor">
                    <span class="doctor-feature-icon"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></span>
                    <span class="doctor-feature-title">Search Doctor</span>
                </button>

                <button class="doctor-feature-card<?= $initialFeature === 'doctor-analytics' ? ' is-active' : '' ?>" type="button" data-doctor-planned-action="Doctor Analytics">
                    <span class="doctor-feature-icon"><i class="fa-solid fa-chart-column" aria-hidden="true"></i></span>
                    <span class="doctor-feature-title">Doctor Analytics</span>
                </button>
            </div>

            <div class="doctor-summary-grid">
                <div class="doctor-summary-card">
                    <h4>Total Doctors</h4>
                    <strong><?= htmlspecialchars((string) $totalDoctors, ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
                <div class="doctor-summary-card">
                    <h4>Active</h4>
                    <strong><?= htmlspecialchars((string) $activeDoctors, ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
                <div class="doctor-summary-card">
                    <h4>Inactive</h4>
                    <strong><?= htmlspecialchars((string) $inactiveDoctors, ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
                <div class="doctor-summary-card">
                    <h4>New This Month</h4>
                    <strong><?= htmlspecialchars((string) $newThisMonth, ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
            </div>
        </section>

        <section class="doctor-feature-workspace" data-doctor-workspace <?= $workspaceVisible ? '' : 'hidden' ?>>
            <section class="doctor-table-panel" data-feature-panel="add-doctor" <?= $initialFeature === 'add-doctor' ? '' : 'hidden' ?>>
                <div class="doctor-panel-head">
                    <div>
                        <p class="admin-kicker">Add Doctor</p>
                        <h3>Add Doctor Workspace</h3>
                    </div>
                </div>

                <div class="doctor-form-container">
                    <?php
                    $addDoctorFile = __DIR__ . '/add_doctors.php';

                    if (file_exists($addDoctorFile)) {
                        include $addDoctorFile;
                    } else {
                        ?>
                        <div class="doctor-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>add_doctors.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="doctor-table-panel" data-feature-panel="delete-doctor" <?= $initialFeature === 'delete-doctor' ? '' : 'hidden' ?>>
                <div class="doctor-panel-head">
                    <div>
                        <p class="admin-kicker">Delete Doctor</p>
                        <h3>Delete Doctor Workspace</h3>
                    </div>
                </div>

                <div class="doctor-form-container">
                    <?php
                    $deleteDoctorFile = __DIR__ . '/delete_doctors.php';

                    if (file_exists($deleteDoctorFile)) {
                        include $deleteDoctorFile;
                    } else {
                        ?>
                        <div class="doctor-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>delete_doctors.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="doctor-table-panel" data-feature-panel="edit-doctor" <?= $initialFeature === 'edit-doctor' ? '' : 'hidden' ?>>
                <div class="doctor-panel-head">
                    <div>
                        <p class="admin-kicker">Edit Doctor</p>
                        <h3>Edit Doctor Workspace</h3>
                    </div>
                </div>

                <div class="doctor-form-container">
                    <?php
                    $editDoctorFile = __DIR__ . '/edit_doctors.php';

                    if (file_exists($editDoctorFile)) {
                        include $editDoctorFile;
                    } else {
                        ?>
                        <div class="doctor-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>edit_doctors.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="doctor-table-panel" data-feature-panel="doctor-analytics" <?= $initialFeature === 'doctor-analytics' ? '' : 'hidden' ?>>
                <div class="doctor-panel-head">
                    <div>
                        <p class="admin-kicker">Doctor Analytics</p>
                        <h3>Analytics Overview</h3>
                    </div>
                </div>

                <div class="doctor-form-container">
                    <?php
                    $doctorAnalyticsFile = __DIR__ . '/doctor_analytics.php';

                    if (file_exists($doctorAnalyticsFile)) {
                        include $doctorAnalyticsFile;
                    } else {
                        ?>
                        <div class="doctor-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>doctor_analytics.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="doctor-table-panel" data-feature-panel="view-doctor" id="doctor-view-panel" aria-labelledby="view-doctor-title" <?= $initialFeature === 'view-doctor' ? '' : 'hidden' ?>>
                <div class="doctor-panel-head">
                    <div>
                        <p class="admin-kicker">View Doctor</p>
                        <h3 id="view-doctor-title">View Doctor Workspace</h3>
                    </div>
                    <div class="doctor-table-meta">
                        <span><?= $tableExists ? 'Preview panel is currently ready for doctor records.' : 'Doctor table not available yet.' ?></span>
                    </div>
                </div>

                <div class="doctor-form-container">
                    <?php
                    $viewDoctorFile = __DIR__ . '/view_doctors.php';

                    if (file_exists($viewDoctorFile)) {
                        include $viewDoctorFile;
                    } else {
                        ?>
                        <div class="doctor-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>view_doctors.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="doctor-table-panel" data-feature-panel="search-doctor" <?= $initialFeature === 'search-doctor' ? '' : 'hidden' ?>>
                <div class="doctor-panel-head">
                    <div>
                        <p class="admin-kicker">Search Doctor</p>
                        <h3>Search Doctor Workspace</h3>
                    </div>
                </div>

                <div class="doctor-form-container">
                    <?php
                    $searchDoctorFile = __DIR__ . '/search_doctors.php';

                    if (file_exists($searchDoctorFile)) {
                        include $searchDoctorFile;
                    } else {
                        ?>
                        <div class="doctor-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>search_doctors.php file not found.</p>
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
