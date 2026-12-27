<?php

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    header('Location: admin_panel');
    exit;
}

function report_management_table_exists(mysqli $conn, string $tableName): bool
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

function report_management_status_class(?string $status): string
{
    $value = strtolower(trim((string) $status));

    if (in_array($value, ['completed', 'generated', 'approved', 'delivered'], true)) {
        return 'success';
    }

    if (in_array($value, ['pending', 'in review', 'in_review', 'processing', 'draft', ''], true)) {
        return 'warning';
    }

    if (in_array($value, ['rejected', 'cancelled', 'failed'], true)) {
        return 'danger';
    }

    return 'secondary';
}

function report_management_format_date(?string $value, string $fallback = 'Not available'): string
{
    if (!$value) {
        return $fallback;
    }

    $timestamp = strtotime($value);
    return $timestamp ? date('d M Y', $timestamp) : $fallback;
}

function report_management_fetch_summary(mysqli $conn): array
{
    $summary = [
        'total' => 0,
        'completed' => 0,
        'pending' => 0,
        'rejected' => 0,
        'new_this_month' => 0,
    ];

    if (!report_management_table_exists($conn, 'reports')) {
        return $summary;
    }

    $queries = [
        'total' => "SELECT COUNT(*) FROM reports",
        'completed' => "SELECT COUNT(*) FROM reports WHERE LOWER(COALESCE(report_status, '')) IN ('completed', 'generated', 'approved', 'delivered')",
        'pending' => "SELECT COUNT(*) FROM reports WHERE LOWER(COALESCE(report_status, '')) IN ('pending', 'in review', 'in_review', 'processing', 'draft')",
        'rejected' => "SELECT COUNT(*) FROM reports WHERE LOWER(COALESCE(report_status, '')) IN ('rejected', 'cancelled', 'failed')",
        'new_this_month' => "SELECT COUNT(*) FROM reports WHERE created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')",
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

function report_management_fetch_rows(mysqli $conn, int $limit = 8): array
{
    if (!report_management_table_exists($conn, 'reports')) {
        return [];
    }

    $limit = max(1, $limit);
    $sql = "SELECT id, report_id, patient_name, report_type, doctor_name, report_status, created_at, updated_at
            FROM reports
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

function report_management_fetch_rows_by_status(mysqli $conn, string $status, int $limit = 8): array
{
    if (!report_management_table_exists($conn, 'reports')) {
        return [];
    }

    $limit = max(1, $limit);
    $safeStatus = mysqli_real_escape_string($conn, strtolower(trim($status)));

    $sql = "SELECT id, report_id, patient_name, report_type, doctor_name, report_status, created_at, updated_at
            FROM reports
            WHERE LOWER(COALESCE(report_status, '')) = '{$safeStatus}'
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

function report_management_build_context(mysqli $conn): array
{
    // Detect which panel is calling this function
    $isReceptionPanel = false;
    if (
        (isset($_SERVER['HTTP_REFERER']) && strpos($_SERVER['HTTP_REFERER'], 'reception_panel') !== false) ||
        (isset($_SESSION['reception_panel_initial_section'])) ||
        (strpos($_SERVER['SCRIPT_NAME'] ?? '', 'reception_panel') !== false)
    ) {
        $isReceptionPanel = true;
    }
    
    $sessionPrefix = $isReceptionPanel ? 'reception_panel' : 'admin_panel';
    
    return [
        'table_exists' => report_management_table_exists($conn, 'reports'),
        'summary' => report_management_fetch_summary($conn),
        'current_search_term' => trim((string) ($_SESSION[$sessionPrefix . '_report_search_term'] ?? '')),
        'initial_feature' => trim((string) ($GLOBALS['reportManagementInitialFeature'] ?? ($_SESSION[$sessionPrefix . '_initial_feature'] ?? ''))),

        'rows' => [],
        'completed_rows' => [],
        'pending_rows' => [],
        'rejected_rows' => [],
    ];
}

function report_management_render_status_rows(array $rows, string $emptyTitle, string $emptyCopy): string
{
    ob_start();
    ?>
    <?php if ($rows): ?>
        <div class="report-table-wrap">
            <table class="report-table report-status-table">
                <thead>
                    <tr>
                        <th>Report ID</th>
                        <th>Patient Name</th>
                        <th>Report Type</th>
                        <th>Doctor</th>
                        <th>Status</th>
                        <th>Created</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td data-label="Report ID">
                                <span class="report-id-chip"><?= htmlspecialchars((string) ($row['report_id'] ?? 'Pending ID'), ENT_QUOTES, 'UTF-8') ?></span>
                            </td>
                            <td data-label="Patient Name">
                                <div class="report-primary-cell">
                                    <strong><?= htmlspecialchars((string) ($row['patient_name'] ?? 'Unknown patient'), ENT_QUOTES, 'UTF-8') ?></strong>
                                    <span><?= htmlspecialchars((string) ($row['report_type'] ?? 'Type not available'), ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                            </td>
                            <td data-label="Report Type"><?= htmlspecialchars((string) ($row['report_type'] ?? 'Not available'), ENT_QUOTES, 'UTF-8') ?></td>
                            <td data-label="Doctor"><?= htmlspecialchars((string) ($row['doctor_name'] ?? 'Not assigned'), ENT_QUOTES, 'UTF-8') ?></td>
                            <td data-label="Status">
                                <span class="status-badge <?= htmlspecialchars(report_management_status_class((string) ($row['report_status'] ?? 'pending')), ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars(ucwords(str_replace('_', ' ', (string) ($row['report_status'] ?? 'pending'))), ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </td>
                            <td data-label="Created"><?= htmlspecialchars(report_management_format_date((string) ($row['created_at'] ?? null)), ENT_QUOTES, 'UTF-8') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="report-empty-state">
            <i class="fa-solid fa-file-medical" aria-hidden="true"></i>
            <h4><?= htmlspecialchars($emptyTitle, ENT_QUOTES, 'UTF-8') ?></h4>
            <p><?= htmlspecialchars($emptyCopy, ENT_QUOTES, 'UTF-8') ?></p>
        </div>
    <?php endif; ?>
    <?php

    return (string) ob_get_clean();
}

function report_management_render(array $context): string
{
    $tableExists = (bool) ($context['table_exists'] ?? false);
    $summary = $context['summary'] ?? [];
    $completedRows = $context['completed_rows'] ?? [];
    $pendingRows = $context['pending_rows'] ?? [];
    $rejectedRows = $context['rejected_rows'] ?? [];
    $currentSearchTerm = trim((string) ($context['current_search_term'] ?? ''));
    $initialFeature = trim((string) ($context['initial_feature'] ?? ''));
    $searchFormTarget = trim((string) ($GLOBALS['panelUrl'] ?? ''));
    $adminCsrfToken = trim((string) ($GLOBALS['csrfToken'] ?? ($_SESSION['admin_csrf'] ?? '')));

    if ($searchFormTarget === '' && function_exists('admin_url')) {
        $searchFormTarget = admin_url('/admin_panel');
    }

    if ($searchFormTarget === '') {
        $searchFormTarget = $_SERVER['PHP_SELF'] ?? 'admin_panel';
    }

    $totalReports = (int) ($summary['total'] ?? 0);
    $completedReports = (int) ($summary['completed'] ?? 0);
    $pendingReports = (int) ($summary['pending'] ?? 0);
    $rejectedReports = (int) ($summary['rejected'] ?? 0);
    $newThisMonth = (int) ($summary['new_this_month'] ?? 0);

    ob_start();
    ?>
    <div class="report-management-shell" data-report-management>
        <section class="report-feature-panel" aria-labelledby="report-feature-title">
            <div class="report-panel-head">
                <div>
                    <p class="admin-kicker">Main features</p>
                    <h3 id="report-feature-title">Report Features</h3>
                </div>
            </div>

            <form
                class="report-search-bar report-search-bar-top"
                method="POST"
                action="<?= htmlspecialchars($searchFormTarget, ENT_QUOTES, 'UTF-8') ?>"
                data-report-top-search-form
                autocomplete="off"
            >
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input
                    type="search"
                    placeholder="Search by Report ID, patient name, report type, doctor, or status"
                    aria-label="Search report records"
                    name="report_search_term"
                    value="<?= htmlspecialchars($currentSearchTerm, ENT_QUOTES, 'UTF-8') ?>"
                    data-report-search-input
                >
                <?php if ($adminCsrfToken !== ''): ?>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($adminCsrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <?php endif; ?>
                <button class="admin-btn primary report-search-trigger" type="submit" name="panel_action" value="report_search">Search</button>
            </form>

            <div class="report-feature-grid" aria-label="Report management features">
                <button class="report-feature-card primary" type="button" data-report-planned-action="Add Report">
                    <span class="report-feature-icon"><i class="fa-solid fa-file-circle-plus" aria-hidden="true"></i></span>
                    <span class="report-feature-title">Add Report</span>
                </button>

                <button class="report-feature-card danger" type="button" data-report-planned-action="Delete Report">
                    <span class="report-feature-icon"><i class="fa-solid fa-file-circle-xmark" aria-hidden="true"></i></span>
                    <span class="report-feature-title">Delete Report</span>
                </button>

                <button class="report-feature-card info" type="button" data-report-planned-action="Edit Report">
                    <span class="report-feature-icon"><i class="fa-solid fa-file-pen" aria-hidden="true"></i></span>
                    <span class="report-feature-title">Edit Report</span>
                </button>

                <button class="report-feature-card" type="button" data-report-planned-action="View Report">
                    <span class="report-feature-icon"><i class="fa-solid fa-file-lines" aria-hidden="true"></i></span>
                    <span class="report-feature-title">View Report</span>
                </button>

                <button class="report-feature-card" type="button" data-report-planned-action="Search Report">
                    <span class="report-feature-icon"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></span>
                    <span class="report-feature-title">Search Report</span>
                </button>

                <button class="report-feature-card info" type="button" data-report-planned-action="Report Analytics">
                    <span class="report-feature-icon"><i class="fa-solid fa-chart-column" aria-hidden="true"></i></span>
                    <span class="report-feature-title">Report Analytics</span>
                </button>

                <button class="report-feature-card warning" type="button" data-report-planned-action="Pending Reports">
                    <span class="report-feature-icon"><i class="fa-solid fa-file-circle-exclamation" aria-hidden="true"></i></span>
                    <span class="report-feature-title">Pending Reports</span>
                </button>

                <button class="report-feature-card danger" type="button" data-report-planned-action="Rejected Reports">
                    <span class="report-feature-icon"><i class="fa-solid fa-file-excel" aria-hidden="true"></i></span>
                    <span class="report-feature-title">Rejected Reports</span>
                </button>

                <button class="report-feature-card success" type="button" data-report-planned-action="Completed Reports">
                    <span class="report-feature-icon"><i class="fa-solid fa-file-circle-check" aria-hidden="true"></i></span>
                    <span class="report-feature-title">Completed Reports</span>
                </button>

                <button class="report-feature-card success" type="button" data-report-planned-action="Download Report">
                    <span class="report-feature-icon"><i class="fa-solid fa-download" aria-hidden="true"></i></span>
                    <span class="report-feature-title">Download Report</span>
                </button>
            </div>

            <div class="report-summary-head">
                <h4 id="report-summary-title">Report Overview</h4>
            </div>

            <div class="report-summary-strip" aria-labelledby="report-summary-title">
                <div class="report-summary-card">
                    <span class="report-summary-label">Total Reports</span>
                    <strong><?= htmlspecialchars((string) $totalReports, ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
                <div class="report-summary-card success">
                    <span class="report-summary-label">Completed</span>
                    <strong><?= htmlspecialchars((string) $completedReports, ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
                <div class="report-summary-card warning">
                    <span class="report-summary-label">Pending</span>
                    <strong><?= htmlspecialchars((string) $pendingReports, ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
                <div class="report-summary-card danger">
                    <span class="report-summary-label">Rejected</span>
                    <strong><?= htmlspecialchars((string) $rejectedReports, ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
                <div class="report-summary-card info">
                    <span class="report-summary-label">New This Month</span>
                    <strong><?= htmlspecialchars((string) $newThisMonth, ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
            </div>
        </section>

        <section class="report-feature-workspace" data-report-workspace<?= $initialFeature === '' ? ' hidden' : '' ?>>
            <section class="report-table-panel" data-feature-panel="add-report" hidden>
                <div class="report-panel-head">
                    <div>
                        <p class="admin-kicker">Add Report</p>
                        <h3>Add Report Workspace</h3>
                    </div>
                </div>

                <div class="report-form-container">
                    <?php
                    $addReportFile = __DIR__ . '/add_reports.php';

                    if (file_exists($addReportFile)) {
                        include $addReportFile;
                    } else {
                        ?>
                        <div class="report-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>add_reports.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="report-table-panel" data-feature-panel="delete-report" hidden>
                <div class="report-panel-head">
                    <div>
                        <p class="admin-kicker">Delete Report</p>
                        <h3>Delete Report Workspace</h3>
                    </div>
                </div>

                <div class="report-form-container">
                    <?php
                    $deleteReportFile = __DIR__ . '/delete_reports.php';

                    if (file_exists($deleteReportFile)) {
                        include $deleteReportFile;
                    } else {
                        ?>
                        <div class="report-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>delete_reports.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="report-table-panel" data-feature-panel="edit-report" hidden>
                <div class="report-panel-head">
                    <div>
                        <p class="admin-kicker">Edit Report</p>
                        <h3>Edit Report Workspace</h3>
                    </div>
                </div>

                <div class="report-form-container">
                    <?php
                    $editReportFile = __DIR__ . '/edit_reports.php';

                    if (file_exists($editReportFile)) {
                        include $editReportFile;
                    } else {
                        ?>
                        <div class="report-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>edit_reports.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="report-table-panel" data-feature-panel="report-analytics" hidden>
                <div class="report-panel-head">
                    <div>
                        <p class="admin-kicker">Report Analytics</p>
                        <h3>Analytics Overview</h3>
                    </div>
                </div>

                <div class="report-form-container">
                    <?php
                    $reportAnalyticsFile = __DIR__ . '/report_analytics.php';

                    if (file_exists($reportAnalyticsFile)) {
                        include $reportAnalyticsFile;
                    } else {
                        ?>
                        <div class="report-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>report_analytics.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="report-table-panel" data-feature-panel="pending-reports" hidden>
                <div class="report-panel-head">
                    <div>
                        <p class="admin-kicker">Pending Reports</p>
                        <h3>Pending Report Workspace</h3>
                    </div>
                    <div class="report-table-meta">
                        <span>Placeholder mode active.</span>
                    </div>
                </div>

                <div class="report-form-container">
                    <?php
                    $pendingReportsFile = __DIR__ . '/pending_reports.php';

                    if (file_exists($pendingReportsFile)) {
                        include $pendingReportsFile;
                    } else {
                        ?>
                        <div class="report-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>pending_reports.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="report-table-panel" data-feature-panel="rejected-reports" hidden>
                <div class="report-panel-head">
                    <div>
                        <p class="admin-kicker">Rejected Reports</p>
                        <h3>Rejected Report Workspace</h3>
                    </div>
                    <div class="report-table-meta">
                        <span>Placeholder mode active.</span>
                    </div>
                </div>

                <div class="report-form-container">
                    <?php
                    $rejectedReportsFile = __DIR__ . '/rejected_reports.php';

                    if (file_exists($rejectedReportsFile)) {
                        include $rejectedReportsFile;
                    } else {
                        ?>
                        <div class="report-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>rejected_reports.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="report-table-panel" data-feature-panel="completed-reports" hidden>
                <div class="report-panel-head">
                    <div>
                        <p class="admin-kicker">Completed Reports</p>
                        <h3>Completed Report Workspace</h3>
                    </div>
                    <div class="report-table-meta">
                        <span>Placeholder mode active.</span>
                    </div>
                </div>

                <div class="report-form-container">
                    <?php
                    $completedReportsFile = __DIR__ . '/completed_reports.php';

                    if (file_exists($completedReportsFile)) {
                        include $completedReportsFile;
                    } else {
                        ?>
                        <div class="report-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>completed_reports.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="report-table-panel" data-feature-panel="download-report" hidden>
                <div class="report-panel-head">
                    <div>
                        <p class="admin-kicker">Download Report</p>
                        <h3>Download Report Workspace</h3>
                    </div>
                </div>

                <div class="report-form-container">
                    <?php
                    $downloadReportFile = __DIR__ . '/download_reports.php';

                    if (file_exists($downloadReportFile)) {
                        include $downloadReportFile;
                    } else {
                        ?>
                        <div class="report-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>download_reports.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="report-table-panel" data-feature-panel="view-report" id="report-view-panel" aria-labelledby="view-report-title" hidden>
                <div class="report-panel-head">
                    <div>
                        <p class="admin-kicker">View Report</p>
                        <h3 id="view-report-title">View Report Workspace</h3>
                    </div>
                    <div class="report-table-meta">
                        <span><?= $tableExists ? 'Preview panel is currently in placeholder mode.' : 'Report table not available yet.' ?></span>
                    </div>
                </div>

                <div class="report-form-container">
                    <?php
                    $viewReportFile = __DIR__ . '/view_reports.php';

                    if (file_exists($viewReportFile)) {
                        include $viewReportFile;
                    } else {
                        ?>
                        <div class="report-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>view_reports.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>

            <section class="report-table-panel" data-feature-panel="search-report" hidden>
                <div class="report-panel-head">
                    <div>
                        <p class="admin-kicker">Search Report</p>
                        <h3>Search Report Workspace</h3>
                    </div>
                </div>

                <div class="report-form-container">
                    <?php
                    $searchReportFile = __DIR__ . '/search_reports.php';

                    if (file_exists($searchReportFile)) {
                        include $searchReportFile;
                    } else {
                        ?>
                        <div class="report-placeholder-box danger">
                            <h4>File Missing</h4>
                            <p>search_reports.php file not found.</p>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </section>
        </section>
    </div>

    <script>
        (function() {
            const reportShell = document.querySelector('[data-report-management]');
            if (!reportShell) return;

            const featureButtons = reportShell.querySelectorAll('[data-report-planned-action]');
            const workspace = reportShell.querySelector('[data-report-workspace]');
            const initialFeature = String(<?= json_encode($initialFeature) ?> || window.reportManagementInitialFeature || '')
                .trim()
                .toLowerCase();
            const setActiveFeature = (featureName) => {
                const activeKey = String(featureName || '').trim().toLowerCase();
                featureButtons.forEach((button) => {
                    const buttonKey = String(button.getAttribute('data-report-planned-action') || '')
                        .trim()
                        .toLowerCase()
                        .replace(/\s+/g, '-');
                    button.classList.toggle('is-active', buttonKey === activeKey);
                });
            };
            const getFeatureScrollTarget = (targetPanel, featureName, options = {}) => {
                if (!targetPanel) {
                    return null;
                }

                const normalizedFeatureName = String(featureName || '').trim().toLowerCase();
                const preferSelectedForm = options.preferSelectedForm === true;

                if (normalizedFeatureName === 'edit-report') {
                    if (preferSelectedForm) {
                        const selectedTarget = targetPanel.querySelector('[data-edit-report-scroll-target="selected-form"]');
                        if (selectedTarget && !selectedTarget.hidden) {
                            return selectedTarget;
                        }
                    }

                    return targetPanel.querySelector('[data-edit-report-scroll-target="search"]') || targetPanel;
                }

                return targetPanel.querySelector('[data-report-panel-scroll-target="primary"]') || targetPanel;
            };
            const scrollFeatureIntoView = (targetPanel, featureName, options = {}) => {
                const scrollTarget = getFeatureScrollTarget(targetPanel, featureName, options);
                if (!scrollTarget) {
                    return;
                }

                setTimeout(() => {
                    scrollTarget.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }, 120);
            };
            const syncReportFeature = (featureName) => {
                const normalizedFeatureName = String(featureName || '').trim().toLowerCase();
                if (!normalizedFeatureName) {
                    return;
                }

                if (typeof window.syncReceptionPanelFeature === 'function') {
                    window.syncReceptionPanelFeature('reports', normalizedFeatureName);
                }
            };

            // Show initial feature if set
            if (initialFeature) {
                const featureName = initialFeature;
                setActiveFeature(featureName);
                
                // Hide all panels
                const allPanels = reportShell.querySelectorAll('[data-feature-panel]');
                allPanels.forEach(panel => {
                    panel.hidden = true;
                });
                
                // Show workspace
                if (workspace) {
                    workspace.hidden = false;
                }
                
                // Show the specific panel
                const targetPanel = reportShell.querySelector('[data-feature-panel="' + featureName + '"]');
                if (targetPanel) {
                    targetPanel.hidden = false;
                    syncReportFeature(featureName);
                    scrollFeatureIntoView(targetPanel, featureName, { preferSelectedForm: true });
                }
            }

            featureButtons.forEach(button => {
                button.addEventListener('click', function(e) {
                    e.preventDefault();
                    
                    const actionText = this.getAttribute('data-report-planned-action');
                    if (!actionText) return;
                    
                    // Convert "Add Report" to "add-report"
                    const featureName = actionText
                        .toLowerCase()
                        .replace(/\s+/g, '-');
                    setActiveFeature(featureName);
                    
                    // Hide all panels
                    const allPanels = reportShell.querySelectorAll('[data-feature-panel]');
                    allPanels.forEach(panel => {
                        panel.hidden = true;
                    });
                    
                    // Show workspace
                    if (workspace) {
                        workspace.hidden = false;
                    }
                    
                    // Show the specific panel
                    const targetPanel = reportShell.querySelector('[data-feature-panel="' + featureName + '"]');
                    if (targetPanel) {
                        targetPanel.hidden = false;
                        syncReportFeature(featureName);

                        if (featureName === 'edit-report') {
                            const selectedFormBlock = targetPanel.querySelector('[data-edit-report-selected-block]');
                            if (selectedFormBlock) {
                                selectedFormBlock.hidden = true;
                            }
                        }

                        scrollFeatureIntoView(targetPanel, featureName, { preferSelectedForm: false });
                    }
                });
            });
        })();
    </script>
    <?php

    return (string) ob_get_clean();
}
