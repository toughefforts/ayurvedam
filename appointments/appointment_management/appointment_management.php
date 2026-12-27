<?php

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    header('Location: admin_panel');
    exit;
}

function appointment_management_table_exists(mysqli $conn, string $tableName): bool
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

function appointment_management_status_class(?string $status): string
{
    $value = strtolower(trim((string) $status));

    if ($value === 'confirmed' || $value === 'approved') {
        return 'success';
    }

    if ($value === 'pending' || $value === '') {
        return 'warning';
    }

    if ($value === 'cancelled' || $value === 'rejected') {
        return 'danger';
    }

    return 'secondary';
}

function appointment_management_format_date(?string $value, string $fallback = 'Not available'): string
{
    if (!$value) {
        return $fallback;
    }

    $timestamp = strtotime($value);
    return $timestamp ? date('d M Y', $timestamp) : $fallback;
}

function appointment_management_format_time(?string $value, string $fallback = 'Not available'): string
{
    if (!$value) {
        return $fallback;
    }

    $timestamp = strtotime($value);
    return $timestamp ? date('h:i A', $timestamp) : $fallback;
}

function appointment_management_fetch_summary(mysqli $conn): array
{
    $summary = [
        'total' => 0,
        'pending' => 0,
        'confirmed' => 0,
        'cancelled' => 0,
        'new_this_month' => 0,
    ];

    if (!appointment_management_table_exists($conn, 'appointments')) {
        return $summary;
    }

    $queries = [
        'total' => "SELECT COUNT(*) FROM appointments",
        'pending' => "SELECT COUNT(*) FROM appointments WHERE LOWER(COALESCE(status, '')) = 'pending'",
        'confirmed' => "SELECT COUNT(*) FROM appointments WHERE LOWER(COALESCE(status, '')) = 'confirmed'",
        'cancelled' => "SELECT COUNT(*) FROM appointments WHERE LOWER(COALESCE(status, '')) = 'cancelled'",
        'new_this_month' => "SELECT COUNT(*) FROM appointments WHERE created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')",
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

function appointment_management_fetch_rows(mysqli $conn, int $limit = 8): array
{
    if (!appointment_management_table_exists($conn, 'appointments')) {
        return [];
    }

    $limit = max(1, $limit);

    $sql = "SELECT 
                id,
                appointment_token,
                patient_id,
                name,
                email,
                phone,
                department,
                doctor,
                date,
                time,
                visit_type,
                symptoms,
                notes,
                status,
                created_at,
                updated_at,
                document_path,
                document_type,
                document_name,
                document_id
            FROM appointments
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

function appointment_management_fetch_rows_by_status(mysqli $conn, string $status, int $limit = 8): array
{
    if (!appointment_management_table_exists($conn, 'appointments')) {
        return [];
    }

    $limit = max(1, $limit);
    $safeStatus = mysqli_real_escape_string($conn, strtolower(trim($status)));

    $sql = "SELECT 
                id,
                appointment_token,
                patient_id,
                name,
                email,
                phone,
                department,
                doctor,
                date,
                time,
                visit_type,
                symptoms,
                notes,
                status,
                created_at,
                updated_at,
                document_path,
                document_type,
                document_name,
                document_id
            FROM appointments
            WHERE LOWER(COALESCE(status, '')) = '{$safeStatus}'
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

function appointment_management_build_context(mysqli $conn): array
{
    return [
        'table_exists' => appointment_management_table_exists($conn, 'appointments'),
        'summary' => appointment_management_fetch_summary($conn),
        'current_search_term' => trim((string) ($_SESSION['admin_panel_appointment_search_term'] ?? '')),

        // Agar live rows chahiye to niche wali lines uncomment kar sakte ho
        'rows' => [],
        'pending_rows' => [],
        'confirmed_rows' => [],
        'cancelled_rows' => [],
    ];
}

function appointment_management_render_status_rows(array $rows, string $emptyTitle, string $emptyCopy): string
{
    ob_start();
    ?>
    <?php if ($rows): ?>
        <div class="appointment-table-wrap">
            <table class="appointment-table appointment-status-table">
                <thead>
                    <tr>
                        <th>Token</th>
                        <th>Patient</th>
                        <th>Doctor / Dept</th>
                        <th>Contact</th>
                        <th>Visit</th>
                        <th>Date & Time</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td data-label="Token">
                                <span class="appointment-id-chip">
                                    <?= htmlspecialchars((string) ($row['appointment_token'] ?? 'Pending Token'), ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </td>

                            <td data-label="Patient">
                                <div class="appointment-primary-cell">
                                    <strong><?= htmlspecialchars((string) ($row['name'] ?? 'Unknown patient'), ENT_QUOTES, 'UTF-8') ?></strong>
                                    <span>
                                        <?= htmlspecialchars((string) (($row['patient_id'] ?? '') !== '' ? $row['patient_id'] : 'Patient ID not available'), ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                </div>
                            </td>

                            <td data-label="Doctor / Dept">
                                <div class="appointment-secondary-cell">
                                    <strong><?= htmlspecialchars((string) ($row['doctor'] ?? 'Doctor not assigned'), ENT_QUOTES, 'UTF-8') ?></strong>
                                    <span><?= htmlspecialchars((string) ($row['department'] ?? 'Department not available'), ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                            </td>

                            <td data-label="Contact">
                                <div class="appointment-secondary-cell">
                                    <strong><?= htmlspecialchars((string) ($row['phone'] ?? 'Phone not available'), ENT_QUOTES, 'UTF-8') ?></strong>
                                    <span><?= htmlspecialchars((string) ($row['email'] ?? 'Email not available'), ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                            </td>

                            <td data-label="Visit">
                                <div class="appointment-secondary-cell">
                                    <strong><?= htmlspecialchars((string) ($row['visit_type'] ?? 'Visit type not available'), ENT_QUOTES, 'UTF-8') ?></strong>
                                    <span><?= htmlspecialchars((string) ($row['document_type'] ?? 'No document type'), ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                            </td>

                            <td data-label="Date & Time">
                                <div class="appointment-secondary-cell">
                                    <strong><?= htmlspecialchars(appointment_management_format_date((string) ($row['date'] ?? null)), ENT_QUOTES, 'UTF-8') ?></strong>
                                    <span><?= htmlspecialchars(appointment_management_format_time((string) ($row['time'] ?? null)), ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                            </td>

                            <td data-label="Status">
                                <span class="status-badge <?= htmlspecialchars(appointment_management_status_class((string) ($row['status'] ?? 'pending')), ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars(ucfirst((string) ($row['status'] ?? 'pending')), ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="appointment-empty-state">
            <i class="fa-solid fa-calendar-xmark" aria-hidden="true"></i>
            <h4><?= htmlspecialchars($emptyTitle, ENT_QUOTES, 'UTF-8') ?></h4>
            <p><?= htmlspecialchars($emptyCopy, ENT_QUOTES, 'UTF-8') ?></p>
        </div>
    <?php endif; ?>
    <?php

    return (string) ob_get_clean();
}

function appointment_management_render(array $context): string
{
    $tableExists = (bool) ($context['table_exists'] ?? false);
    $summary = $context['summary'] ?? [];
    $pendingRows = $context['pending_rows'] ?? [];
    $confirmedRows = $context['confirmed_rows'] ?? [];
    $cancelledRows = $context['cancelled_rows'] ?? [];
    $currentSearchTerm = trim((string) ($context['current_search_term'] ?? ''));
    $searchFormTarget = trim((string) ($GLOBALS['panelUrl'] ?? ''));
    $adminCsrfToken = trim((string) ($GLOBALS['csrfToken'] ?? ($_SESSION['admin_csrf'] ?? '')));

    if ($searchFormTarget === '' && function_exists('admin_url')) {
        $searchFormTarget = admin_url('/admin_panel');
    }

    if ($searchFormTarget === '') {
        $searchFormTarget = $_SERVER['PHP_SELF'] ?? 'admin_panel';
    }

    $totalAppointments = (int) ($summary['total'] ?? 0);
    $pendingAppointments = (int) ($summary['pending'] ?? 0);
    $confirmedAppointments = (int) ($summary['confirmed'] ?? 0);
    $cancelledAppointments = (int) ($summary['cancelled'] ?? 0);
    $newThisMonth = (int) ($summary['new_this_month'] ?? 0);

    ob_start();
    ?>
    <div class="appointment-management-shell" data-appointment-management>
        <section class="appointment-feature-panel" aria-labelledby="appointment-feature-title">
            <div class="appointment-panel-head">
                <div>
                    <p class="admin-kicker">Main features</p>
                    <h3 id="appointment-feature-title">Appointment Features</h3>
                </div>
            </div>

            <form
                class="appointment-search-bar appointment-search-bar-top"
                method="POST"
                action="<?= htmlspecialchars($searchFormTarget, ENT_QUOTES, 'UTF-8') ?>"
                data-appointment-top-search-form
                autocomplete="off"
            >
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="hidden" name="requested_section" value="appointments">
                <input type="hidden" name="requested_appointment_feature" value="search-appointment">
                <input
                    type="search"
                    placeholder="Search by token, patient ID, name, doctor, phone, or email"
                    aria-label="Search appointment records"
                    name="appointment_search_term"
                    value="<?= htmlspecialchars($currentSearchTerm, ENT_QUOTES, 'UTF-8') ?>"
                    data-appointment-search-input
                >
                <?php if ($adminCsrfToken !== ''): ?>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($adminCsrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <?php endif; ?>
                <button class="admin-btn primary appointment-search-trigger" type="submit" name="panel_action" value="appointment_search">Search</button>
            </form>

            <!-- FEATURES PEHLE -->
            <div class="appointment-feature-grid" aria-label="Appointment management features">
                <button class="appointment-feature-card primary" type="button" data-appointment-planned-action="Add Appointment">
                    <span class="appointment-feature-icon"><i class="fa-solid fa-calendar-plus" aria-hidden="true"></i></span>
                    <span class="appointment-feature-title">Add Appointment</span>
                </button>

                <button class="appointment-feature-card danger" type="button" data-appointment-planned-action="Delete Appointment">
                    <span class="appointment-feature-icon"><i class="fa-solid fa-calendar-xmark" aria-hidden="true"></i></span>
                    <span class="appointment-feature-title">Delete Appointment</span>
                </button>

                <button class="appointment-feature-card" type="button" data-appointment-planned-action="View Appointment">
                    <span class="appointment-feature-icon"><i class="fa-solid fa-calendar-days" aria-hidden="true"></i></span>
                    <span class="appointment-feature-title">View Appointment</span>
                </button>

                <button class="appointment-feature-card" type="button" data-appointment-planned-action="Search Appointment">
                    <span class="appointment-feature-icon"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></span>
                    <span class="appointment-feature-title">Search Appointment</span>
                </button>

                <button class="appointment-feature-card" type="button" data-appointment-planned-action="Appointment Analytics">
                    <span class="appointment-feature-icon"><i class="fa-solid fa-chart-column" aria-hidden="true"></i></span>
                    <span class="appointment-feature-title">Appointment Analytics</span>
                </button>

                <button class="appointment-feature-card" type="button" data-appointment-planned-action="Pending Appointments">
                    <span class="appointment-feature-icon"><i class="fa-solid fa-hourglass-half" aria-hidden="true"></i></span>
                    <span class="appointment-feature-title">Pending Appointments</span>
                </button>

                <button class="appointment-feature-card" type="button" data-appointment-planned-action="Confirmed Appointments">
                    <span class="appointment-feature-icon"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></span>
                    <span class="appointment-feature-title">Confirmed Appointments</span>
                </button>

                <button class="appointment-feature-card" type="button" data-appointment-planned-action="Cancelled Appointments">
                    <span class="appointment-feature-icon"><i class="fa-solid fa-ban" aria-hidden="true"></i></span>
                    <span class="appointment-feature-title">Cancelled Appointments</span>
                </button>
            </div>

            <!-- TOTAL/COUNT NICHE -->
            <div class="appointment-stats-grid" aria-label="Appointment summary">
                <div class="appointment-stat-card">
                    <span class="appointment-stat-label">Total</span>
                    <strong class="appointment-stat-value"><?= htmlspecialchars((string) $totalAppointments, ENT_QUOTES, 'UTF-8') ?></strong>
                </div>

                <div class="appointment-stat-card warning">
                    <span class="appointment-stat-label">Pending</span>
                    <strong class="appointment-stat-value"><?= htmlspecialchars((string) $pendingAppointments, ENT_QUOTES, 'UTF-8') ?></strong>
                </div>

                <div class="appointment-stat-card success">
                    <span class="appointment-stat-label">Confirmed</span>
                    <strong class="appointment-stat-value"><?= htmlspecialchars((string) $confirmedAppointments, ENT_QUOTES, 'UTF-8') ?></strong>
                </div>

                <div class="appointment-stat-card danger">
                    <span class="appointment-stat-label">Cancelled</span>
                    <strong class="appointment-stat-value"><?= htmlspecialchars((string) $cancelledAppointments, ENT_QUOTES, 'UTF-8') ?></strong>
                </div>

                <div class="appointment-stat-card secondary">
                    <span class="appointment-stat-label">New This Month</span>
                    <strong class="appointment-stat-value"><?= htmlspecialchars((string) $newThisMonth, ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
            </div>
        </section>

        <section class="appointment-feature-workspace" data-appointment-workspace hidden>
            <section class="appointment-table-panel" data-feature-panel="add-appointment" hidden>
                <div class="appointment-panel-head">
                    <div>
                        <p class="admin-kicker">Add Appointment</p>
                        <h3>Add Appointment Workspace</h3>
                    </div>
                </div>

                <div class="appointment-form-container">
                    <?php
                    $addAppointmentFile = __DIR__ . '/add_appointments.php';

                    if (file_exists($addAppointmentFile)) {
                        include $addAppointmentFile;
                    } else {
                        ?>
                        <div class="appointment-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>add_appointments.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="appointment-table-panel" data-feature-panel="delete-appointment" hidden>
                <div class="appointment-panel-head">
                    <div>
                        <p class="admin-kicker">Delete Appointment</p>
                        <h3>Delete Appointment Workspace</h3>
                    </div>
                </div>

                <div class="appointment-form-container">
                    <?php
                    $deleteAppointmentFile = __DIR__ . '/delete_appointment.php';

                    if (file_exists($deleteAppointmentFile)) {
                        include $deleteAppointmentFile;
                    } else {
                        ?>
                        <div class="appointment-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>delete_appointment.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="appointment-table-panel" data-feature-panel="appointment-analytics" hidden>
                <div class="appointment-panel-head">
                    <div>
                        <p class="admin-kicker">Appointment Analytics</p>
                        <h3>Analytics Overview</h3>
                    </div>
                </div>

                <div class="appointment-form-container">
                    <?php
                    $appointmentAnalyticsFile = __DIR__ . '/appointment_analytics.php';

                    if (file_exists($appointmentAnalyticsFile)) {
                        include $appointmentAnalyticsFile;
                    } else {
                        ?>
                        <div class="appointment-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>appointment_analytics.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="appointment-table-panel" data-feature-panel="pending-appointments" hidden>
                <div class="appointment-panel-head">
                    <div>
                        <p class="admin-kicker">Pending Appointments</p>
                        <h3>Pending Appointment Workspace</h3>
                    </div>
                    <div class="appointment-table-meta">
                        <span><?= $tableExists ? 'Pending appointments preview available.' : 'Appointments table not available yet.' ?></span>
                    </div>
                </div>

                <div class="appointment-form-container">
                    <?php
                    $pendingAppointmentsFile = __DIR__ . '/pending_appointments.php';

                    if (file_exists($pendingAppointmentsFile)) {
                        include $pendingAppointmentsFile;
                    } else {
                        echo appointment_management_render_status_rows(
                            $pendingRows,
                            'No pending appointments',
                            'Pending appointments will appear here once available.'
                        );
                    }
                    ?>
                </div>
            </section>

            <section class="appointment-table-panel" data-feature-panel="confirmed-appointments" hidden>
                <div class="appointment-panel-head">
                    <div>
                        <p class="admin-kicker">Confirmed Appointments</p>
                        <h3>Confirmed Appointment Workspace</h3>
                    </div>
                    <div class="appointment-table-meta">
                        <span><?= $tableExists ? 'Confirmed appointments preview available.' : 'Appointments table not available yet.' ?></span>
                    </div>
                </div>

                <div class="appointment-form-container">
                    <?php
                    $confirmedAppointmentsFile = __DIR__ . '/confirmed_appointments.php';

                    if (file_exists($confirmedAppointmentsFile)) {
                        include $confirmedAppointmentsFile;
                    } else {
                        echo appointment_management_render_status_rows(
                            $confirmedRows,
                            'No confirmed appointments',
                            'Confirmed appointments will appear here once available.'
                        );
                    }
                    ?>
                </div>
            </section>

            <section class="appointment-table-panel" data-feature-panel="cancelled-appointments" hidden>
                <div class="appointment-panel-head">
                    <div>
                        <p class="admin-kicker">Cancelled Appointments</p>
                        <h3>Cancelled Appointment Workspace</h3>
                    </div>
                    <div class="appointment-table-meta">
                        <span><?= $tableExists ? 'Cancelled appointments preview available.' : 'Appointments table not available yet.' ?></span>
                    </div>
                </div>

                <div class="appointment-form-container">
                    <?php
                    $cancelledAppointmentsFile = __DIR__ . '/cancelled_appointments.php';

                    if (file_exists($cancelledAppointmentsFile)) {
                        include $cancelledAppointmentsFile;
                    } else {
                        echo appointment_management_render_status_rows(
                            $cancelledRows,
                            'No cancelled appointments',
                            'Cancelled appointments will appear here once available.'
                        );
                    }
                    ?>
                </div>
            </section>

            <section class="appointment-table-panel" data-feature-panel="view-appointment" id="appointment-view-panel" aria-labelledby="view-appointment-title" hidden>
                <div class="appointment-panel-head">
                    <div>
                        <p class="admin-kicker">View Appointment</p>
                        <h3 id="view-appointment-title">View Appointment Workspace</h3>
                    </div>
                    <div class="appointment-table-meta">
                        <span><?= $tableExists ? 'Preview panel is currently in placeholder mode.' : 'Appointments table not available yet.' ?></span>
                    </div>
                </div>

                <div class="appointment-form-container">
                    <?php
                    $viewAppointmentFile = __DIR__ . '/view_appointments.php';

                    if (file_exists($viewAppointmentFile)) {
                        include $viewAppointmentFile;
                    } else {
                        ?>
                        <div class="appointment-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>view_appointments.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="appointment-table-panel" data-feature-panel="search-appointment" hidden>
                <div class="appointment-panel-head">
                    <div>
                        <p class="admin-kicker">Search Appointment</p>
                        <h3>Search Appointment Workspace</h3>
                    </div>
                </div>

                <div class="appointment-form-container">
                    <?php
                    $searchAppointmentFile = __DIR__ . '/search_appointments.php';

                    if (file_exists($searchAppointmentFile)) {
                        include $searchAppointmentFile;
                    } else {
                        ?>
                        <div class="appointment-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>search_appointments.php file not found.</p>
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
