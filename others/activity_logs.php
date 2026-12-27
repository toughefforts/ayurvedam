<?php

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    header('Location: admin_panel');
    exit;
}

/*
|--------------------------------------------------------------------------
| Activity Logs Helpers
|--------------------------------------------------------------------------
*/

if (!function_exists('activity_logs_table_exists')) {
    function activity_logs_table_exists(mysqli $conn, string $tableName): bool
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
}

if (!function_exists('activity_logs_format_datetime')) {
    function activity_logs_format_datetime(?string $value, string $fallback = 'Not available'): string
    {
        if (!$value) {
            return $fallback;
        }

        $timestamp = strtotime($value);
        return $timestamp ? date('d M Y, h:i A', $timestamp) : $fallback;
    }
}

if (!function_exists('activity_logs_format_date')) {
    function activity_logs_format_date(?string $value, string $fallback = 'Not available'): string
    {
        if (!$value) {
            return $fallback;
        }

        $timestamp = strtotime($value);
        return $timestamp ? date('d M Y', $timestamp) : $fallback;
    }
}

if (!function_exists('activity_logs_status_class')) {
    function activity_logs_status_class(?string $status): string
    {
        $value = strtolower(trim((string) $status));

        if ($value === 'success') {
            return 'success';
        }

        if ($value === 'failed' || $value === 'failure') {
            return 'danger';
        }

        if ($value === 'pending') {
            return 'warning';
        }

        return 'secondary';
    }
}

if (!function_exists('activity_logs_user_type_class')) {
    function activity_logs_user_type_class(?string $userType): string
    {
        $value = strtolower(trim((string) $userType));

        if ($value === 'admin') {
            return 'info';
        }

        if ($value === 'reception') {
            return 'warning';
        }

        return 'secondary';
    }
}

if (!function_exists('activity_logs_pretty_text')) {
    function activity_logs_pretty_text(?string $value, string $fallback = 'Unknown'): string
    {
        $text = trim((string) $value);

        if ($text === '') {
            return $fallback;
        }

        return ucwords(str_replace(['_', '-'], ' ', $text));
    }
}

if (!function_exists('activity_logs_normalize_user_type')) {
    function activity_logs_normalize_user_type(?string $userType): string
    {
        return strtolower(trim((string) $userType));
    }
}

if (!function_exists('activity_logs_where_clause')) {
    function activity_logs_where_clause(array $conditions): string
    {
        $filtered = [];

        foreach ($conditions as $condition) {
            $condition = trim((string) $condition);

            if ($condition !== '') {
                $filtered[] = $condition;
            }
        }

        return $filtered ? ' WHERE ' . implode(' AND ', $filtered) : '';
    }
}

if (!function_exists('activity_logs_user_type_conditions')) {
    function activity_logs_user_type_conditions(mysqli $conn, ?string $userType): array
    {
        $normalizedUserType = activity_logs_normalize_user_type($userType);

        if ($normalizedUserType === '') {
            return [];
        }

        $safeUserType = mysqli_real_escape_string($conn, $normalizedUserType);

        return ["LOWER(TRIM(COALESCE(user_type, ''))) = '{$safeUserType}'"];
    }
}

if (!function_exists('activity_logs_fetch_summary')) {
    function activity_logs_fetch_summary(mysqli $conn, ?string $userType = null): array
    {
        $summary = [
            'total_logs' => 0,
            'today_logs' => 0,
            'success_logs' => 0,
            'failed_logs' => 0,
            'unique_users' => 0,
        ];

        if (!activity_logs_table_exists($conn, 'login_logs')) {
            return $summary;
        }

        $baseConditions = activity_logs_user_type_conditions($conn, $userType);

        $queries = [
            'total_logs'   => "SELECT COUNT(*) FROM login_logs" . activity_logs_where_clause($baseConditions),
            'today_logs'   => "SELECT COUNT(*) FROM login_logs" . activity_logs_where_clause(array_merge($baseConditions, ["DATE(created_at) = CURDATE()"])),
            'success_logs' => "SELECT COUNT(*) FROM login_logs" . activity_logs_where_clause(array_merge($baseConditions, ["LOWER(status) = 'success'"])),
            'failed_logs'  => "SELECT COUNT(*) FROM login_logs" . activity_logs_where_clause(array_merge($baseConditions, ["LOWER(status) = 'failed'"])),
            'unique_users' => "SELECT COUNT(DISTINCT username) FROM login_logs" . activity_logs_where_clause(array_merge($baseConditions, ["TRIM(COALESCE(username, '')) <> ''"])),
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
}

if (!function_exists('activity_logs_fetch_rows')) {
    function activity_logs_fetch_rows(mysqli $conn, int $limit = 50, ?string $userType = null): array
    {
        if (!activity_logs_table_exists($conn, 'login_logs')) {
            return [];
        }

        $limit = max(1, $limit);
        $conditions = activity_logs_user_type_conditions($conn, $userType);

        $sql = "SELECT id, user_type, user_id, username, ip_address, status, note, created_at
                FROM login_logs" . activity_logs_where_clause($conditions) . "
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
}

if (!function_exists('activity_logs_render')) {
    function activity_logs_render(array $summary, array $rows, bool $tableExists, array $options = []): string
    {
        $panelLabel = trim((string) ($options['panel_label'] ?? ''));
        $requestedUserType = activity_logs_normalize_user_type((string) ($options['user_type'] ?? ''));

        if ($panelLabel === '' && $requestedUserType !== '') {
            $panelLabel = activity_logs_pretty_text($requestedUserType, 'System');
        }

        $hasScopedLabel = $panelLabel !== '' && strtolower($panelLabel) !== 'system';
        $panelLabelLower = $hasScopedLabel ? strtolower($panelLabel) : 'system';
        $title = $hasScopedLabel ? ($panelLabel . ' Activity Logs') : 'Login Activity Logs';
        $kicker = $hasScopedLabel ? ($panelLabel . ' Monitoring') : 'System Monitoring';
        $metaText = $tableExists
            ? ($hasScopedLabel ? ('Live ' . $panelLabelLower . ' log data from login_logs table') : 'Live data from login_logs table')
            : 'login_logs table not found';
        $totalLogsText = $hasScopedLabel ? ('All ' . $panelLabelLower . ' login activity records') : 'All login activity records';
        $todayLogsText = $hasScopedLabel ? ("Today's " . $panelLabelLower . ' login attempts') : "Today's login attempts";
        $successLogsText = $hasScopedLabel ? ('Successful ' . $panelLabelLower . ' logins') : 'Successful logins';
        $failedLogsText = $hasScopedLabel ? ('Failed ' . $panelLabelLower . ' login attempts') : 'Failed login attempts';
        $uniqueUsersText = $hasScopedLabel ? ('Unique usernames in ' . $panelLabelLower . ' logs') : 'Unique usernames in logs';
        $emptyTitle = $hasScopedLabel ? ('No ' . $panelLabel . ' Logs Found') : 'No Login Logs Found';
        $emptyBody = $hasScopedLabel
            ? ('login_logs table available hai, lekin abhi koi ' . $panelLabelLower . ' records nahi mile.')
            : 'login_logs table available hai, lekin abhi koi records nahi mile.';

        ob_start();
        ?>
        <div class="activity-logs-shell">
            <div class="patient-panel-head">
                <div>
                    <p class="admin-kicker"><?= htmlspecialchars($kicker, ENT_QUOTES, 'UTF-8') ?></p>
                    <h3><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h3>
                </div>
                <div class="patient-table-meta">
                    <span><?= htmlspecialchars($metaText, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            </div>

            <?php if ($tableExists): ?>
                <div class="activity-summary-grid">
                    <div class="activity-summary-card">
                        <span class="activity-summary-label">Total Logs</span>
                        <strong><?= (int) ($summary['total_logs'] ?? 0) ?></strong>
                        <small><?= htmlspecialchars($totalLogsText, ENT_QUOTES, 'UTF-8') ?></small>
                    </div>

                    <div class="activity-summary-card">
                        <span class="activity-summary-label">Today Logs</span>
                        <strong><?= (int) ($summary['today_logs'] ?? 0) ?></strong>
                        <small><?= htmlspecialchars($todayLogsText, ENT_QUOTES, 'UTF-8') ?></small>
                    </div>

                    <div class="activity-summary-card">
                        <span class="activity-summary-label">Success Logs</span>
                        <strong><?= (int) ($summary['success_logs'] ?? 0) ?></strong>
                        <small><?= htmlspecialchars($successLogsText, ENT_QUOTES, 'UTF-8') ?></small>
                    </div>

                    <div class="activity-summary-card">
                        <span class="activity-summary-label">Failed Logs</span>
                        <strong><?= (int) ($summary['failed_logs'] ?? 0) ?></strong>
                        <small><?= htmlspecialchars($failedLogsText, ENT_QUOTES, 'UTF-8') ?></small>
                    </div>

                    <div class="activity-summary-card">
                        <span class="activity-summary-label">Unique Users</span>
                        <strong><?= (int) ($summary['unique_users'] ?? 0) ?></strong>
                        <small><?= htmlspecialchars($uniqueUsersText, ENT_QUOTES, 'UTF-8') ?></small>
                    </div>
                </div>

                <?php if ($rows): ?>
                    <div class="patient-table-wrap">
                        <table class="patient-table activity-log-table">
                            <thead>
                                <tr>
                                    <th>#ID</th>
                                    <th>User</th>
                                    <th>User Type</th>
                                    <th>Status</th>
                                    <th>Created At</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($rows as $row): ?>
                                    <tr>
                                        <td data-label="ID">
                                            <span class="patient-id-chip">
                                                #<?= htmlspecialchars((string) ($row['id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                            </span>
                                        </td>

                                        <td data-label="User">
                                            <div class="patient-primary-cell">
                                                <strong><?= htmlspecialchars((string) ($row['username'] ?? 'Unknown User'), ENT_QUOTES, 'UTF-8') ?></strong>
                                                <span>
                                                    <?= htmlspecialchars(
                                                        ($row['user_id'] ?? null) !== null ? ('User ID: ' . (string) $row['user_id']) : 'User ID: N/A',
                                                        ENT_QUOTES,
                                                        'UTF-8'
                                                    ) ?>
                                                </span>
                                            </div>
                                        </td>

                                        <td data-label="User Type">
                                            <span class="status-badge <?= htmlspecialchars(activity_logs_user_type_class((string) ($row['user_type'] ?? '')), ENT_QUOTES, 'UTF-8') ?>">
                                                <?= htmlspecialchars(activity_logs_pretty_text((string) ($row['user_type'] ?? ''), 'Unknown Type'), ENT_QUOTES, 'UTF-8') ?>
                                            </span>
                                        </td>

                                        <td data-label="Status">
                                            <span class="status-badge <?= htmlspecialchars(activity_logs_status_class((string) ($row['status'] ?? '')), ENT_QUOTES, 'UTF-8') ?>">
                                                <?= htmlspecialchars(activity_logs_pretty_text((string) ($row['status'] ?? ''), 'Unknown Status'), ENT_QUOTES, 'UTF-8') ?>
                                            </span>
                                        </td>

                                        <td data-label="Created At">
                                            <?= htmlspecialchars(activity_logs_format_datetime((string) ($row['created_at'] ?? null)), ENT_QUOTES, 'UTF-8') ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="patient-empty-state">
                        <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>
                        <h4><?= htmlspecialchars($emptyTitle, ENT_QUOTES, 'UTF-8') ?></h4>
                        <p><?= htmlspecialchars($emptyBody, ENT_QUOTES, 'UTF-8') ?></p>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <div class="patient-placeholder-box danger">
                    <h4>Table Missing</h4>
                    <p><code>login_logs</code> table database me nahi mili. Pehle SQL import karo, phir page refresh karo.</p>
                </div>
            <?php endif; ?>
        </div>

        <?php
        return (string) ob_get_clean();
    }
}

/*
|--------------------------------------------------------------------------
| Run Section
|--------------------------------------------------------------------------
*/

if (($activityLogsAutoRender ?? true) === true) {
    $activityLogsTableExists = false;
    $activityLogsSummary = [
        'total_logs' => 0,
        'today_logs' => 0,
        'success_logs' => 0,
        'failed_logs' => 0,
        'unique_users' => 0,
    ];
    $activityLogsRows = [];
    $activityLogsRequestedUserType = trim((string) ($activityLogsFilterUserType ?? ''));
    $activityLogsRequestedPanelLabel = trim((string) ($activityLogsPanelLabel ?? ''));
    $activityLogsRenderOptions = [];

    if ($activityLogsRequestedUserType !== '') {
        $activityLogsRenderOptions['user_type'] = $activityLogsRequestedUserType;
    }

    if ($activityLogsRequestedPanelLabel !== '') {
        $activityLogsRenderOptions['panel_label'] = $activityLogsRequestedPanelLabel;
    }

    if (isset($conn) && $conn instanceof mysqli) {
        $activityLogsTableExists = activity_logs_table_exists($conn, 'login_logs');
        $activityLogsSummary = activity_logs_fetch_summary($conn, $activityLogsRequestedUserType !== '' ? $activityLogsRequestedUserType : null);
        $activityLogsRows = activity_logs_fetch_rows($conn, 50, $activityLogsRequestedUserType !== '' ? $activityLogsRequestedUserType : null);
    }
    ?>

    <div class="patient-form-container">
        <?= activity_logs_render($activityLogsSummary, $activityLogsRows, $activityLogsTableExists, $activityLogsRenderOptions) ?>
    </div>
    <?php
}
