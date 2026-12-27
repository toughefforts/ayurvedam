<?php

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    header('Location: admin_panel');
    exit;
}

function patient_management_table_exists(mysqli $conn, string $tableName): bool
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

function patient_management_status_class(?string $status): string
{
    $value = strtolower(trim((string) $status));

    if ($value === 'approved') {
        return 'success';
    }

    if ($value === 'pending' || $value === '') {
        return 'warning';
    }

    if ($value === 'rejected') {
        return 'danger';
    }

    return 'secondary';
}

function patient_management_format_date(?string $value, string $fallback = 'Not available'): string
{
    if (!$value) {
        return $fallback;
    }

    $timestamp = strtotime($value);
    return $timestamp ? date('d M Y', $timestamp) : $fallback;
}

function patient_management_fetch_summary(mysqli $conn): array
{
    $summary = [
        'total' => 0,
        'approved' => 0,
        'pending' => 0,
        'rejected' => 0,
        'new_this_month' => 0,
    ];

    if (!patient_management_table_exists($conn, 'patients')) {
        return $summary;
    }

    $queries = [
        'total' => "SELECT COUNT(*) FROM patients",
        'approved' => "SELECT COUNT(*) FROM patients WHERE LOWER(COALESCE(approval_status, '')) = 'approved'",
        'pending' => "SELECT COUNT(*) FROM patients WHERE LOWER(COALESCE(approval_status, '')) = 'pending'",
        'rejected' => "SELECT COUNT(*) FROM patients WHERE LOWER(COALESCE(approval_status, '')) = 'rejected'",
        'new_this_month' => "SELECT COUNT(*) FROM patients WHERE created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')",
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

function patient_management_fetch_rows(mysqli $conn, int $limit = 8): array
{
    if (!patient_management_table_exists($conn, 'patients')) {
        return [];
    }

    $limit = max(1, $limit);
    $sql = "SELECT id, ayur_id, name, city, state, phone, email, blood_group, approval_status, created_at
            FROM patients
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

function patient_management_fetch_rows_by_status(mysqli $conn, string $status, int $limit = 8): array
{
    if (!patient_management_table_exists($conn, 'patients')) {
        return [];
    }

    $limit = max(1, $limit);
    $safeStatus = mysqli_real_escape_string($conn, strtolower(trim($status)));
    $sql = "SELECT id, ayur_id, name, city, state, phone, email, blood_group, approval_status, created_at
            FROM patients
            WHERE LOWER(COALESCE(approval_status, '')) = '{$safeStatus}'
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

function patient_management_build_context(mysqli $conn): array
{
    return [
        'table_exists' => patient_management_table_exists($conn, 'patients'),
        'summary' => patient_management_fetch_summary($conn),
        'current_search_term' => trim((string) ($_SESSION['admin_panel_patient_search_term'] ?? '')),

        // abhi live rows hide rakhi gayi hain
        'rows' => [],
        'approved_rows' => [],
        'pending_rows' => [],
        'rejected_rows' => [],
    ];
}

function patient_management_render_status_rows(array $rows, string $emptyTitle, string $emptyCopy): string
{
    ob_start();
    ?>
    <?php if ($rows): ?>
        <div class="patient-table-wrap">
            <table class="patient-table patient-status-table">
                <thead>
                    <tr>
                        <th>Ayur ID</th>
                        <th>Name</th>
                        <th>Contact</th>
                        <th>Location</th>
                        <th>Status</th>
                        <th>Registered</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <?php $location = trim(((string) ($row['city'] ?? '')) . ', ' . ((string) ($row['state'] ?? '')), ', '); ?>
                        <tr>
                            <td data-label="Ayur ID">
                                <span class="patient-id-chip"><?= htmlspecialchars((string) ($row['ayur_id'] ?? 'Pending ID'), ENT_QUOTES, 'UTF-8') ?></span>
                            </td>
                            <td data-label="Name">
                                <div class="patient-primary-cell">
                                    <strong><?= htmlspecialchars((string) ($row['name'] ?? 'Unknown patient'), ENT_QUOTES, 'UTF-8') ?></strong>
                                    <span><?= htmlspecialchars((string) ($row['email'] ?? 'Email not available'), ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                            </td>
                            <td data-label="Contact">
                                <div class="patient-secondary-cell">
                                    <strong><?= htmlspecialchars((string) ($row['phone'] ?? 'Not available'), ENT_QUOTES, 'UTF-8') ?></strong>
                                    <span><?= htmlspecialchars((string) ($row['blood_group'] ?? 'NA'), ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                            </td>
                            <td data-label="Location"><?= htmlspecialchars($location !== '' ? $location : 'Location not available', ENT_QUOTES, 'UTF-8') ?></td>
                            <td data-label="Status">
                                <span class="status-badge <?= htmlspecialchars(patient_management_status_class((string) ($row['approval_status'] ?? 'pending')), ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars(ucfirst((string) ($row['approval_status'] ?? 'pending')), ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </td>
                            <td data-label="Registered"><?= htmlspecialchars(patient_management_format_date((string) ($row['created_at'] ?? null)), ENT_QUOTES, 'UTF-8') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="patient-empty-state">
            <i class="fa-solid fa-users" aria-hidden="true"></i>
            <h4><?= htmlspecialchars($emptyTitle, ENT_QUOTES, 'UTF-8') ?></h4>
            <p><?= htmlspecialchars($emptyCopy, ENT_QUOTES, 'UTF-8') ?></p>
        </div>
    <?php endif; ?>
    <?php

    return (string) ob_get_clean();
}

function patient_management_render(array $context): string
{
    $tableExists = (bool) ($context['table_exists'] ?? false);
    $summary = $context['summary'] ?? [];
    $approvedRows = $context['approved_rows'] ?? [];
    $pendingRows = $context['pending_rows'] ?? [];
    $rejectedRows = $context['rejected_rows'] ?? [];
    $currentSearchTerm = trim((string) ($context['current_search_term'] ?? ''));
    $searchFormTarget = trim((string) ($GLOBALS['panelUrl'] ?? ''));
    $adminCsrfToken = trim((string) ($GLOBALS['csrfToken'] ?? ($_SESSION['admin_csrf'] ?? '')));

    if ($searchFormTarget === '' && function_exists('admin_url')) {
        $searchFormTarget = admin_url('/admin_panel');
    }

    if ($searchFormTarget === '') {
        $searchFormTarget = $_SERVER['PHP_SELF'] ?? 'admin_panel';
    }

    $totalPatients = (int) ($summary['total'] ?? 0);
    $approvedPatients = (int) ($summary['approved'] ?? 0);
    $pendingPatients = (int) ($summary['pending'] ?? 0);
    $rejectedPatients = (int) ($summary['rejected'] ?? 0);
    $newThisMonth = (int) ($summary['new_this_month'] ?? 0);

    ob_start();
    ?>
    <div class="patient-management-shell" data-patient-management>
        <section class="patient-feature-panel" aria-labelledby="patient-feature-title">
            <div class="patient-panel-head">
                <div>
                    <p class="admin-kicker">Main features</p>
                    <h3 id="patient-feature-title">Patient Features</h3>
                </div>
            </div>

            <form
                class="patient-search-bar patient-search-bar-top"
                method="POST"
                action="<?= htmlspecialchars($searchFormTarget, ENT_QUOTES, 'UTF-8') ?>"
                data-patient-top-search-form
                autocomplete="off"
            >
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input
                    type="search"
                    placeholder="Search by Ayur ID, name, city, phone, or email"
                    aria-label="Search patient records"
                    name="patient_search_term"
                    value="<?= htmlspecialchars($currentSearchTerm, ENT_QUOTES, 'UTF-8') ?>"
                    data-patient-search-input
                >
                <?php if ($adminCsrfToken !== ''): ?>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($adminCsrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <?php endif; ?>
                <button class="admin-btn primary patient-search-trigger" type="submit" name="panel_action" value="patient_search">Search</button>
            </form>

            <div class="patient-feature-grid" aria-label="Patient management features">
                <button class="patient-feature-card primary" type="button" data-patient-planned-action="Add Patient">
                    <span class="patient-feature-icon"><i class="fa-solid fa-user-plus" aria-hidden="true"></i></span>
                    <span class="patient-feature-title">Add Patient</span>
                </button>

                <button class="patient-feature-card danger" type="button" data-patient-planned-action="Delete Patient">
                    <span class="patient-feature-icon"><i class="fa-solid fa-user-xmark" aria-hidden="true"></i></span>
                    <span class="patient-feature-title">Delete Patient</span>
                </button>

                <button class="patient-feature-card" type="button" data-patient-planned-action="Edit Patient">
                    <span class="patient-feature-icon"><i class="fa-solid fa-user-pen" aria-hidden="true"></i></span>
                    <span class="patient-feature-title">Edit Patient</span>
                </button>

                <button class="patient-feature-card" type="button" data-patient-planned-action="View Patient">
                    <span class="patient-feature-icon"><i class="fa-solid fa-id-card" aria-hidden="true"></i></span>
                    <span class="patient-feature-title">View Patient</span>
                </button>

                <button class="patient-feature-card" type="button" data-patient-planned-action="Search Patient">
                    <span class="patient-feature-icon"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></span>
                    <span class="patient-feature-title">Search Patient</span>
                </button>

                <button class="patient-feature-card" type="button" data-patient-planned-action="Patient Analytics">
                    <span class="patient-feature-icon"><i class="fa-solid fa-chart-column" aria-hidden="true"></i></span>
                    <span class="patient-feature-title">Patient Analytics</span>
                </button>

                <button class="patient-feature-card" type="button" data-patient-planned-action="Pending Patients">
                    <span class="patient-feature-icon"><i class="fa-solid fa-user-clock" aria-hidden="true"></i></span>
                    <span class="patient-feature-title">Pending Patients</span>
                </button>

                <button class="patient-feature-card" type="button" data-patient-planned-action="Rejected Patients">
                    <span class="patient-feature-icon"><i class="fa-solid fa-user-slash" aria-hidden="true"></i></span>
                    <span class="patient-feature-title">Rejected Patients</span>
                </button>

                <button class="patient-feature-card" type="button" data-patient-planned-action="Approved Patients">
                    <span class="patient-feature-icon"><i class="fa-solid fa-user-check" aria-hidden="true"></i></span>
                    <span class="patient-feature-title">Approved Patients</span>
                </button>
            </div>
        </section>

        <section class="patient-feature-workspace" data-patient-workspace hidden>
            <section class="patient-table-panel" data-feature-panel="add-patient" hidden>
                <div class="patient-panel-head">
                    <div>
                        <p class="admin-kicker">Add Patient</p>
                        <h3>Add Patient Workspace</h3>
                    </div>
                </div>

                <div class="patient-form-container">
                    <?php
                    $addPatientFile = __DIR__ . '/add_patients.php';

                    if (file_exists($addPatientFile)) {
                        include $addPatientFile;
                    } else {
                        ?>
                        <div class="patient-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>add_patients.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="patient-table-panel" data-feature-panel="delete-patient" hidden>
                <div class="patient-panel-head">
                    <div>
                        <p class="admin-kicker">Delete Patient</p>
                        <h3>Delete Patient Workspace</h3>
                    </div>
                </div>
                <div class="patient-form-container">
                    <?php
                    $deletePatientFile = __DIR__ . '/delete_patients.php';

                    if (file_exists($deletePatientFile)) {
                        include $deletePatientFile;
                    } else {
                        ?>
                        <div class="patient-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>delete_patients.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                    </div>
            </section>

            <section class="patient-table-panel" data-feature-panel="edit-patient" hidden>
                <div class="patient-panel-head">
                    <div>
                        <p class="admin-kicker">Edit Patient</p>
                        <h3>Edit Patient Workspace</h3>
                    </div>
                </div>
                <div class="patient-form-container">
                    <?php
                    $editPatientFile = __DIR__ . '/edit_patients.php';

                    if (file_exists($editPatientFile)) {
                        include $editPatientFile;
                    } else {
                        ?>
                        <div class="patient-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>edit_patients.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="patient-table-panel" data-feature-panel="patient-analytics" hidden>
                <div class="patient-panel-head">
                    <div>
                        <p class="admin-kicker">Patient Analytics</p>
                        <h3>Analytics Overview</h3>
                    </div>
                </div>

                <div class="patient-form-container">
                    <?php
                    $patientAnalyticsFile = __DIR__ . '/patient_analytics.php';

                    if (file_exists($patientAnalyticsFile)) {
                        include $patientAnalyticsFile;
                    } else {
                        ?>
                        <div class="patient-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>patient_analytics.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="patient-table-panel" data-feature-panel="pending-patients" hidden>
                <div class="patient-panel-head">
                    <div>
                        <p class="admin-kicker">Pending Patients</p>
                        <h3>Pending Patient Workspace</h3>
                    </div>
                    <div class="patient-table-meta">
                        <span>Placeholder mode active.</span>
                    </div>
                </div>

                <div class="patient-form-container">
                    <?php
                    $pendingPatientsFile = __DIR__ . '/pending_patients.php';

                    if (file_exists($pendingPatientsFile)) {
                        include $pendingPatientsFile;
                    } else {
                        ?>
                        <div class="patient-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>pending_patients.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="patient-table-panel" data-feature-panel="rejected-patients" hidden>
                <div class="patient-panel-head">
                    <div>
                        <p class="admin-kicker">Rejected Patients</p>
                        <h3>Rejected Patient Workspace</h3>
                    </div>
                    <div class="patient-table-meta">
                        <span>Placeholder mode active.</span>
                    </div>
                </div>

                <div class="patient-form-container">
                    <?php
                    $rejectedPatientsFile = __DIR__ . '/rejected_patients.php';

                    if (file_exists($rejectedPatientsFile)) {
                        include $rejectedPatientsFile;
                    } else {
                        ?>
                        <div class="patient-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>rejected_patients.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="patient-table-panel" data-feature-panel="approved-patients" hidden>
                <div class="patient-panel-head">
                    <div>
                        <p class="admin-kicker">Approved Patients</p>
                        <h3>Approved Patient Workspace</h3>
                    </div>
                    <div class="patient-table-meta">
                        <span>Placeholder mode active.</span>
                    </div>
                </div>

                <div class="patient-form-container">
                    <?php
                    $approvedPatientsFile = __DIR__ . '/approved_patients.php';

                    if (file_exists($approvedPatientsFile)) {
                        include $approvedPatientsFile;
                    } else {
                        ?>
                        <div class="patient-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>approved_patients.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="patient-table-panel" data-feature-panel="view-patient" id="patient-view-panel" aria-labelledby="view-patient-title" hidden>
                <div class="patient-panel-head">
                    <div>
                        <p class="admin-kicker">View Patient</p>
                        <h3 id="view-patient-title">View Patient Workspace</h3>
                    </div>
                    <div class="patient-table-meta">
                        <span><?= $tableExists ? 'Preview panel is currently in placeholder mode.' : 'Patient table not available yet.' ?></span>
                    </div>
                </div>

                <div class="patient-form-container">
                    <?php
                    $viewPatientFile = __DIR__ . '/view_patients.php';

                    if (file_exists($viewPatientFile)) {
                        include $viewPatientFile;
                    } else {
                        ?>
                        <div class="patient-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>view_patients.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="patient-table-panel" data-feature-panel="search-patient" hidden>
                <div class="patient-panel-head">
                    <div>
                        <p class="admin-kicker">Search Patient</p>
                        <h3>Search Patient Workspace</h3>
                    </div>
                </div>
                <div class="patient-form-container">
                    <?php
                    $searchPatientFile = __DIR__ . '/search_patients.php';

                    if (file_exists($searchPatientFile)) {
                        include $searchPatientFile;
                    } else {
                        ?>
                        <div class="patient-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>search_patients.php file not found.</p>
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
