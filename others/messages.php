<?php

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    header('Location: admin_panel');
    exit;
}

require_once __DIR__ . '/../includes/mailer.php';

if (!function_exists('messages_table_exists')) {
    function messages_table_exists(mysqli $conn, string $tableName): bool
    {
        if (function_exists('admin_table_exists')) {
            return admin_table_exists($conn, $tableName);
        }

        if (function_exists('reception_table_exists')) {
            return reception_table_exists($conn, $tableName);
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

if (!function_exists('messages_column_exists')) {
    function messages_column_exists(mysqli $conn, string $tableName, string $columnName): bool
    {
        $safeTable = mysqli_real_escape_string($conn, $tableName);
        $safeColumn = mysqli_real_escape_string($conn, $columnName);
        $result = mysqli_query($conn, "SHOW COLUMNS FROM `{$safeTable}` LIKE '{$safeColumn}'");

        if (!$result) {
            return false;
        }

        $exists = mysqli_num_rows($result) > 0;
        mysqli_free_result($result);

        return $exists;
    }
}

if (!function_exists('messages_panel_scope')) {
    function messages_panel_scope(): string
    {
        if (defined('PANEL_TYPE') && PANEL_TYPE === 'reception') {
            return 'reception_panel';
        }

        return 'admin_panel';
    }
}

if (!function_exists('messages_panel_label')) {
    function messages_panel_label(): string
    {
        return messages_panel_scope() === 'reception_panel' ? 'Reception' : 'Admin';
    }
}

if (!function_exists('messages_session_key')) {
    function messages_session_key(string $suffix): string
    {
        $normalized = preg_replace('/[^a-z0-9_]+/i', '_', trim($suffix)) ?? 'value';
        $normalized = trim($normalized, '_');

        return messages_panel_scope() . '_' . ($normalized !== '' ? strtolower($normalized) : 'value');
    }
}

if (!function_exists('messages_selected_inquiry_session_key')) {
    function messages_selected_inquiry_session_key(): string
    {
        return messages_session_key('selected_inquiry_id');
    }
}

if (!function_exists('messages_search_term_session_key')) {
    function messages_search_term_session_key(): string
    {
        return messages_session_key('message_search_term');
    }
}

if (!function_exists('messages_status_filter_session_key')) {
    function messages_status_filter_session_key(): string
    {
        return messages_session_key('message_status_filter');
    }
}

if (!function_exists('messages_workspace_reveal_session_key')) {
    function messages_workspace_reveal_session_key(): string
    {
        return messages_session_key('message_workspace_reveal_once');
    }
}

if (!function_exists('messages_mark_workspace_reveal')) {
    function messages_mark_workspace_reveal(): void
    {
        $_SESSION[messages_workspace_reveal_session_key()] = '1';
    }
}

if (!function_exists('messages_consume_workspace_reveal')) {
    function messages_consume_workspace_reveal(): bool
    {
        $sessionKey = messages_workspace_reveal_session_key();
        $shouldReveal = !empty($_SESSION[$sessionKey]);
        unset($_SESSION[$sessionKey]);

        return $shouldReveal;
    }
}

if (!function_exists('messages_normalize_filter')) {
    function messages_normalize_filter(?string $filter): string
    {
        $normalized = strtolower(trim((string) $filter));
        if ($normalized === '') {
            return '';
        }

        $allowed = ['all', 'open', 'new', 'pending', 'replied', 'closed', 'today'];

        return in_array($normalized, $allowed, true) ? $normalized : '';
    }
}

if (!function_exists('messages_filter_label')) {
    function messages_filter_label(?string $filter): string
    {
        $normalized = messages_normalize_filter($filter);
        $labels = [
            '' => 'Choose a Message View',
            'all' => 'All Messages',
            'open' => 'Open Inbox',
            'new' => 'New Messages',
            'pending' => 'Pending Follow-up',
            'replied' => 'Replied Messages',
            'closed' => 'Closed Messages',
            'today' => 'Today\'s Messages',
        ];

        return $labels[$normalized] ?? $labels['all'];
    }
}

if (!function_exists('messages_set_panel_state')) {
    function messages_set_panel_state(?int $selectedInquiryId = null): void
    {
        $_SESSION[messages_session_key('initial_section')] = 'messages';
        unset($_SESSION[messages_session_key('initial_feature')]);
        messages_mark_workspace_reveal();

        if ($selectedInquiryId !== null && $selectedInquiryId > 0) {
            $_SESSION[messages_selected_inquiry_session_key()] = $selectedInquiryId;
            return;
        }

        unset($_SESSION[messages_selected_inquiry_session_key()]);
    }
}

if (!function_exists('messages_clear_panel_state')) {
    function messages_clear_panel_state(): void
    {
        unset($_SESSION[messages_selected_inquiry_session_key()]);
        messages_set_panel_state(null);
    }
}

if (!function_exists('messages_normalize_status')) {
    function messages_normalize_status(?string $status, ?string $reply = null, ?string $repliedAt = null): string
    {
        $normalized = strtolower(trim((string) $status));
        $hasReply = trim((string) $reply) !== '' || trim((string) $repliedAt) !== '';

        if ($normalized === '' || $normalized === 'open') {
            $normalized = 'new';
        }

        if (in_array($normalized, ['new', 'pending'], true) && $hasReply) {
            return 'replied';
        }

        if (in_array($normalized, ['resolved', 'closed', 'done'], true)) {
            return 'closed';
        }

        if ($normalized === 'replied') {
            return 'replied';
        }

        return in_array($normalized, ['new', 'pending', 'closed'], true) ? $normalized : ($hasReply ? 'replied' : 'new');
    }
}

if (!function_exists('messages_status_class')) {
    function messages_status_class(?string $status, ?string $reply = null, ?string $repliedAt = null): string
    {
        $normalized = messages_normalize_status($status, $reply, $repliedAt);

        if ($normalized === 'replied') {
            return 'success';
        }

        if ($normalized === 'pending' || $normalized === 'new') {
            return 'warning';
        }

        if ($normalized === 'closed') {
            return 'secondary';
        }

        return 'secondary';
    }
}

if (!function_exists('messages_status_label')) {
    function messages_status_label(?string $status, ?string $reply = null, ?string $repliedAt = null): string
    {
        return ucwords(str_replace('_', ' ', messages_normalize_status($status, $reply, $repliedAt)));
    }
}

if (!function_exists('messages_format_datetime')) {
    function messages_format_datetime(?string $value, string $fallback = 'Not available'): string
    {
        if (!$value) {
            return $fallback;
        }

        $timestamp = strtotime($value);
        return $timestamp ? date('d M Y, h:i A', $timestamp) : $fallback;
    }
}

if (!function_exists('messages_excerpt')) {
    function messages_excerpt(?string $value, int $length = 110, string $fallback = 'No details shared yet.'): string
    {
        $text = trim((string) $value);
        if ($text === '') {
            return $fallback;
        }

        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            return mb_strlen($text) > $length
                ? rtrim(mb_substr($text, 0, $length - 1)) . '...'
                : $text;
        }

        return strlen($text) > $length
            ? rtrim(substr($text, 0, $length - 1)) . '...'
            : $text;
    }
}

if (!function_exists('messages_escape_like')) {
    function messages_escape_like(mysqli $conn, string $value): string
    {
        $escaped = addcslashes($value, '%_\\');

        return mysqli_real_escape_string($conn, $escaped);
    }
}

if (!function_exists('messages_open_condition_sql')) {
    function messages_open_condition_sql(): string
    {
        return "(LOWER(COALESCE(status, 'new')) IN ('new', 'pending') AND TRIM(COALESCE(reply, '')) = '' AND replied_at IS NULL)";
    }
}

if (!function_exists('messages_new_condition_sql')) {
    function messages_new_condition_sql(): string
    {
        return "(LOWER(COALESCE(status, 'new')) IN ('new', 'open') AND TRIM(COALESCE(reply, '')) = '' AND replied_at IS NULL)";
    }
}

if (!function_exists('messages_pending_condition_sql')) {
    function messages_pending_condition_sql(): string
    {
        return "(LOWER(COALESCE(status, '')) = 'pending' AND TRIM(COALESCE(reply, '')) = '' AND replied_at IS NULL)";
    }
}

if (!function_exists('messages_replied_condition_sql')) {
    function messages_replied_condition_sql(): string
    {
        return "(TRIM(COALESCE(reply, '')) <> '' OR replied_at IS NOT NULL OR LOWER(COALESCE(status, '')) = 'replied')";
    }
}

if (!function_exists('messages_closed_condition_sql')) {
    function messages_closed_condition_sql(): string
    {
        return "(LOWER(COALESCE(status, '')) IN ('resolved', 'closed', 'done'))";
    }
}

if (!function_exists('messages_filter_condition_sql')) {
    function messages_filter_condition_sql(string $filter): string
    {
        $normalized = messages_normalize_filter($filter);

        if ($normalized === 'open') {
            return messages_open_condition_sql();
        }

        if ($normalized === 'new') {
            return messages_new_condition_sql();
        }

        if ($normalized === 'pending') {
            return messages_pending_condition_sql();
        }

        if ($normalized === 'replied') {
            return messages_replied_condition_sql();
        }

        if ($normalized === 'closed') {
            return messages_closed_condition_sql();
        }

        if ($normalized === 'today') {
            return "DATE(COALESCE(created_at, updated_at)) = CURDATE()";
        }

        return '';
    }
}

if (!function_exists('messages_ensure_schema')) {
    function messages_ensure_schema(mysqli $conn): void
    {
        $createSql = "CREATE TABLE IF NOT EXISTS `inquiries` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `name` VARCHAR(100) DEFAULT NULL,
            `email` VARCHAR(100) DEFAULT NULL,
            `phone` VARCHAR(20) DEFAULT NULL,
            `subject` VARCHAR(150) DEFAULT NULL,
            `message` TEXT DEFAULT NULL,
            `reply` TEXT DEFAULT NULL,
            `status` VARCHAR(20) NOT NULL DEFAULT 'new',
            `replied_at` DATETIME DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_inquiries_status` (`status`),
            KEY `idx_inquiries_email` (`email`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

        mysqli_query($conn, $createSql);

        if (!messages_table_exists($conn, 'inquiries')) {
            return;
        }

        $columnStatements = [
            'phone' => "ALTER TABLE `inquiries` ADD COLUMN `phone` VARCHAR(20) DEFAULT NULL AFTER `email`",
            'subject' => "ALTER TABLE `inquiries` ADD COLUMN `subject` VARCHAR(150) DEFAULT NULL AFTER `phone`",
            'reply' => "ALTER TABLE `inquiries` ADD COLUMN `reply` TEXT DEFAULT NULL AFTER `message`",
            'status' => "ALTER TABLE `inquiries` ADD COLUMN `status` VARCHAR(20) NOT NULL DEFAULT 'new' AFTER `reply`",
            'replied_at' => "ALTER TABLE `inquiries` ADD COLUMN `replied_at` DATETIME DEFAULT NULL AFTER `status`",
            'created_at' => "ALTER TABLE `inquiries` ADD COLUMN `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER `replied_at`",
            'updated_at' => "ALTER TABLE `inquiries` ADD COLUMN `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`",
        ];

        foreach ($columnStatements as $column => $statement) {
            if (!messages_column_exists($conn, 'inquiries', $column)) {
                mysqli_query($conn, $statement);
            }
        }
    }
}

if (!function_exists('messages_fetch_summary')) {
    function messages_fetch_summary(mysqli $conn): array
    {
        $summary = [
            'total' => 0,
            'open' => 0,
            'new' => 0,
            'pending' => 0,
            'replied' => 0,
            'closed' => 0,
            'today' => 0,
        ];

        messages_ensure_schema($conn);
        if (!messages_table_exists($conn, 'inquiries')) {
            return $summary;
        }

        $queries = [
            'total' => "SELECT COUNT(*) FROM inquiries",
            'open' => "SELECT COUNT(*) FROM inquiries WHERE " . messages_open_condition_sql(),
            'new' => "SELECT COUNT(*) FROM inquiries WHERE " . messages_new_condition_sql(),
            'pending' => "SELECT COUNT(*) FROM inquiries WHERE " . messages_pending_condition_sql(),
            'replied' => "SELECT COUNT(*) FROM inquiries WHERE " . messages_replied_condition_sql(),
            'closed' => "SELECT COUNT(*) FROM inquiries WHERE " . messages_closed_condition_sql(),
            'today' => "SELECT COUNT(*) FROM inquiries WHERE DATE(COALESCE(created_at, updated_at)) = CURDATE()",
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

if (!function_exists('messages_fetch_rows')) {
    function messages_fetch_rows(mysqli $conn, int $limit = 50, string $searchTerm = '', string $statusFilter = 'all'): array
    {
        messages_ensure_schema($conn);
        if (!messages_table_exists($conn, 'inquiries')) {
            return [];
        }

        $limit = max(1, $limit);
        $conditions = [];

        $searchTerm = trim($searchTerm);
        if ($searchTerm !== '') {
            $safeSearch = messages_escape_like($conn, $searchTerm);
            $conditions[] = "(
                COALESCE(name, '') LIKE '%{$safeSearch}%' ESCAPE '\\'
                OR COALESCE(email, '') LIKE '%{$safeSearch}%' ESCAPE '\\'
                OR COALESCE(phone, '') LIKE '%{$safeSearch}%' ESCAPE '\\'
                OR COALESCE(subject, '') LIKE '%{$safeSearch}%' ESCAPE '\\'
                OR COALESCE(message, '') LIKE '%{$safeSearch}%' ESCAPE '\\'
            )";
        }

        $filterCondition = messages_filter_condition_sql($statusFilter);
        if ($filterCondition !== '') {
            $conditions[] = $filterCondition;
        }

        $whereClause = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
        $openCondition = messages_open_condition_sql();
        $repliedCondition = messages_replied_condition_sql();

        $sql = "SELECT id, name, email, phone, subject, message, reply, status, replied_at, created_at, updated_at
                FROM inquiries{$whereClause}
                ORDER BY
                    CASE
                        WHEN {$openCondition} THEN 0
                        WHEN {$repliedCondition} THEN 1
                        ELSE 2
                    END,
                    COALESCE(created_at, updated_at) DESC,
                    id DESC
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

if (!function_exists('messages_fetch_by_id')) {
    function messages_fetch_by_id(mysqli $conn, int $inquiryId): ?array
    {
        messages_ensure_schema($conn);
        if (!messages_table_exists($conn, 'inquiries') || $inquiryId <= 0) {
            return null;
        }

        $stmt = mysqli_prepare(
            $conn,
            "SELECT id, name, email, phone, subject, message, reply, status, replied_at, created_at, updated_at
             FROM inquiries
             WHERE id = ?
             LIMIT 1"
        );

        if (!$stmt) {
            return null;
        }

        mysqli_stmt_bind_param($stmt, 'i', $inquiryId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $row = $result ? mysqli_fetch_assoc($result) : null;
        mysqli_stmt_close($stmt);

        return $row ?: null;
    }
}

if (!function_exists('messages_send_reply_email')) {
    function messages_send_reply_email(array $inquiry, string $replyMessage): bool
    {
        $email = trim((string) ($inquiry['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $name = trim((string) ($inquiry['name'] ?? ''));
        $recipientName = $name !== '' ? $name : 'Valued Visitor';
        $subject = trim((string) ($inquiry['subject'] ?? ''));
        $emailSubject = $subject !== '' ? 'Re: ' . $subject : 'Reply from AyurVedam';
        $panelLabel = messages_panel_label();
        $signatureName = messages_panel_scope() === 'reception_panel'
            ? trim((string) ($_SESSION['reception_name'] ?? 'AyurVedam Reception'))
            : trim((string) ($_SESSION['admin_name'] ?? 'AyurVedam Admin'));
        $signatureName = $signatureName !== '' ? $signatureName : ('AyurVedam ' . $panelLabel);
        $originalMessage = trim((string) ($inquiry['message'] ?? ''));

        $plainBody = "Dear {$recipientName},\n\n{$replyMessage}\n\nOriginal Inquiry:\n{$originalMessage}\n\nRegards,\n{$signatureName}\nAyurVedam {$panelLabel}";

        $htmlBody = '
            <div style="font-family:Poppins,Arial,sans-serif;background:#f4f8f6;padding:24px;color:#17332d;">
                <div style="max-width:620px;margin:0 auto;background:#ffffff;border-radius:18px;padding:32px;border:1px solid #e4efeb;">
                    <p style="margin:0 0 8px;color:#0f6b5b;font-size:12px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;">AyurVedam Inquiry Support</p>
                    <h2 style="margin:0 0 14px;font-size:28px;color:#17332d;">Reply to your inquiry</h2>
                    <p style="margin:0 0 16px;line-height:1.7;">Dear ' . htmlspecialchars($recipientName, ENT_QUOTES, 'UTF-8') . ',</p>
                    <div style="margin:0 0 18px;padding:18px 20px;border-radius:16px;background:#f8fbfa;border:1px solid #dcebe6;line-height:1.8;">'
                        . nl2br(htmlspecialchars($replyMessage, ENT_QUOTES, 'UTF-8')) .
                    '</div>
                    <div style="margin:0 0 18px;padding:18px 20px;border-radius:16px;background:#fff7ed;border:1px solid #fed7aa;">
                        <span style="display:block;font-size:12px;letter-spacing:0.08em;text-transform:uppercase;color:#9a3412;">Original inquiry</span>
                        <p style="margin:10px 0 0;line-height:1.7;color:#7c2d12;">' . nl2br(htmlspecialchars($originalMessage !== '' ? $originalMessage : 'No original message available.', ENT_QUOTES, 'UTF-8')) . '</p>
                    </div>
                    <p style="margin:0;line-height:1.7;">Regards,<br><strong>' . htmlspecialchars($signatureName, ENT_QUOTES, 'UTF-8') . '</strong><br>AyurVedam ' . htmlspecialchars($panelLabel, ENT_QUOTES, 'UTF-8') . '</p>
                </div>
            </div>';

        return send_ayurvedam_mail($email, $recipientName, $emailSubject, $htmlBody, $plainBody);
    }
}

if (!function_exists('messages_handle_action')) {
    function messages_handle_action(mysqli $conn, string $action, string $panelUrl): bool
    {
        if (!in_array($action, ['message_search', 'message_search_clear', 'message_filter', 'message_select', 'message_clear', 'message_reply'], true)) {
            return false;
        }

        messages_ensure_schema($conn);

        if ($action === 'message_search') {
            $_SESSION[messages_search_term_session_key()] = trim((string) ($_POST['message_search_term'] ?? ''));
            $selectedId = (int) ($_POST['inquiry_id'] ?? 0);
            messages_set_panel_state($selectedId > 0 ? $selectedId : null);
            header('Location: ' . $panelUrl);
            exit;
        }

        if ($action === 'message_search_clear') {
            unset($_SESSION[messages_search_term_session_key()]);
            messages_set_panel_state();
            header('Location: ' . $panelUrl);
            exit;
        }

        if ($action === 'message_filter') {
            $statusFilter = messages_normalize_filter((string) ($_POST['message_status_filter'] ?? ''));

            if ($statusFilter === '') {
                unset($_SESSION[messages_status_filter_session_key()]);
            } else {
                $_SESSION[messages_status_filter_session_key()] = $statusFilter;
            }

            messages_set_panel_state();
            header('Location: ' . $panelUrl);
            exit;
        }

        if ($action === 'message_select') {
            $inquiryId = (int) ($_POST['inquiry_id'] ?? 0);
            messages_set_panel_state($inquiryId > 0 ? $inquiryId : null);
            header('Location: ' . $panelUrl);
            exit;
        }

        if ($action === 'message_clear') {
            messages_clear_panel_state();
            header('Location: ' . $panelUrl);
            exit;
        }

        $inquiryId = (int) ($_POST['inquiry_id'] ?? 0);
        $replyMessage = trim((string) ($_POST['reply_message'] ?? ''));
        $nextStatus = trim((string) ($_POST['next_status'] ?? 'replied'));
        $nextStatus = in_array(strtolower($nextStatus), ['replied', 'closed', 'pending', 'new'], true) ? strtolower($nextStatus) : 'replied';
        $selectedInquiry = messages_fetch_by_id($conn, $inquiryId);

        if (!$selectedInquiry) {
            $_SESSION['error'] = 'Selected inquiry could not be found.';
            messages_set_panel_state();
            header('Location: ' . $panelUrl);
            exit;
        }

        if ($replyMessage === '') {
            $_SESSION['error'] = 'Please enter a reply before sending it.';
            messages_set_panel_state($inquiryId);
            header('Location: ' . $panelUrl);
            exit;
        }

        $replyTimestamp = date('Y-m-d H:i:s');
        $storedStatus = $nextStatus === 'new' ? 'pending' : $nextStatus;
        $updateStmt = mysqli_prepare(
            $conn,
            "UPDATE inquiries
             SET reply = ?, status = ?, replied_at = ?
             WHERE id = ?
             LIMIT 1"
        );

        if (!$updateStmt) {
            $_SESSION['error'] = 'Inquiry reply could not be saved right now.';
            messages_set_panel_state($inquiryId);
            header('Location: ' . $panelUrl);
            exit;
        }

        mysqli_stmt_bind_param($updateStmt, 'sssi', $replyMessage, $storedStatus, $replyTimestamp, $inquiryId);
        $updated = mysqli_stmt_execute($updateStmt);
        mysqli_stmt_close($updateStmt);

        if (!$updated) {
            $_SESSION['error'] = 'Inquiry reply could not be saved right now.';
            messages_set_panel_state($inquiryId);
            header('Location: ' . $panelUrl);
            exit;
        }

        $emailSent = messages_send_reply_email($selectedInquiry, $replyMessage);
        $_SESSION['success'] = $emailSent
            ? 'Inquiry reply saved and email sent successfully.'
            : 'Inquiry reply saved successfully. Email could not be sent.';

        messages_set_panel_state($inquiryId);
        header('Location: ' . $panelUrl);
        exit;
    }
}

if (!function_exists('messages_build_context')) {
    function messages_build_context(mysqli $conn): array
    {
        messages_ensure_schema($conn);

        $searchTerm = trim((string) ($_SESSION[messages_search_term_session_key()] ?? ''));
        $statusFilter = messages_normalize_filter((string) ($_SESSION[messages_status_filter_session_key()] ?? ''));
        $storedSelectedInquiryId = (int) ($_SESSION[messages_selected_inquiry_session_key()] ?? 0);
        $hasWorkspaceState = $statusFilter !== '' || $searchTerm !== '' || $storedSelectedInquiryId > 0;
        $showWorkspace = $hasWorkspaceState && messages_consume_workspace_reveal();
        $selectedInquiryId = $showWorkspace ? $storedSelectedInquiryId : 0;
        $rows = $showWorkspace ? messages_fetch_rows($conn, 60, $searchTerm, $statusFilter !== '' ? $statusFilter : 'all') : [];
        $selectedInquiry = $showWorkspace && $selectedInquiryId > 0 ? messages_fetch_by_id($conn, $selectedInquiryId) : null;
        $visibleIds = array_map(
            static function (array $row): int {
                return (int) ($row['id'] ?? 0);
            },
            $rows
        );

        if ($selectedInquiry && !in_array($selectedInquiryId, $visibleIds, true)) {
            $selectedInquiry = null;
            $selectedInquiryId = 0;
        }

        return [
            'table_exists' => messages_table_exists($conn, 'inquiries'),
            'summary' => messages_fetch_summary($conn),
            'rows' => $rows,
            'search_term' => $searchTerm,
            'status_filter' => $statusFilter,
            'selected_inquiry' => $selectedInquiry,
            'selected_inquiry_id' => $selectedInquiryId,
            'panel_label' => messages_panel_label(),
            'show_workspace' => $showWorkspace,
        ];
    }
}

if (!function_exists('messages_render')) {
    function messages_render(array $context): string
    {
        $tableExists = (bool) ($context['table_exists'] ?? false);
        $summary = $context['summary'] ?? [];
        $rows = $context['rows'] ?? [];
        $searchTerm = trim((string) ($context['search_term'] ?? ''));
        $statusFilter = messages_normalize_filter((string) ($context['status_filter'] ?? ''));
        $selectedInquiry = $context['selected_inquiry'] ?? null;
        $selectedInquiryId = (int) ($context['selected_inquiry_id'] ?? 0);
        $panelLabel = trim((string) ($context['panel_label'] ?? messages_panel_label()));
        $showWorkspace = (bool) ($context['show_workspace'] ?? false);
        $panelUrl = trim((string) ($GLOBALS['panelUrl'] ?? ''));
        $csrfToken = trim((string) ($GLOBALS['csrfToken'] ?? ($_SESSION['admin_csrf'] ?? ($_SESSION['reception_csrf'] ?? ''))));

        if ($panelUrl === '') {
            $panelUrl = $_SERVER['PHP_SELF'] ?? 'admin_panel';
        }

        $total = (int) ($summary['total'] ?? 0);
        $open = (int) ($summary['open'] ?? 0);
        $new = (int) ($summary['new'] ?? 0);
        $pending = (int) ($summary['pending'] ?? 0);
        $replied = (int) ($summary['replied'] ?? 0);
        $closed = (int) ($summary['closed'] ?? 0);
        $today = (int) ($summary['today'] ?? 0);
        $activeFilterLabel = messages_filter_label($statusFilter);
        $selectedStatus = messages_status_label(
            (string) ($selectedInquiry['status'] ?? ''),
            (string) ($selectedInquiry['reply'] ?? ''),
            (string) ($selectedInquiry['replied_at'] ?? '')
        );
        $selectedStatusClass = messages_status_class(
            (string) ($selectedInquiry['status'] ?? ''),
            (string) ($selectedInquiry['reply'] ?? ''),
            (string) ($selectedInquiry['replied_at'] ?? '')
        );
        $filterCards = [
            ['key' => 'all', 'title' => 'All Messages', 'count' => $total, 'copy' => 'Complete inquiry inbox', 'icon' => 'fa-inbox', 'tone' => 'all'],
            ['key' => 'open', 'title' => 'Open Inbox', 'count' => $open, 'copy' => 'Fresh messages needing action', 'icon' => 'fa-envelope-open-text', 'tone' => 'open'],
            ['key' => 'pending', 'title' => 'Pending', 'count' => $pending, 'copy' => 'Waiting for follow-up', 'icon' => 'fa-hourglass-half', 'tone' => 'pending'],
            ['key' => 'replied', 'title' => 'Replied', 'count' => $replied, 'copy' => 'Already answered from panel', 'icon' => 'fa-reply', 'tone' => 'replied'],
            ['key' => 'closed', 'title' => 'Closed', 'count' => $closed, 'copy' => 'Resolved conversations', 'icon' => 'fa-circle-check', 'tone' => 'closed'],
            ['key' => 'today', 'title' => 'Today', 'count' => $today, 'copy' => 'Received during the day', 'icon' => 'fa-calendar-day', 'tone' => 'today'],
        ];
        $summaryCards = [
            ['title' => 'Total Inquiries', 'count' => $total, 'copy' => 'All contact form submissions', 'icon' => 'fa-layer-group', 'tone' => 'all'],
            ['title' => 'New', 'count' => $new, 'copy' => 'Fresh messages not touched yet', 'icon' => 'fa-envelope', 'tone' => 'new'],
            ['title' => 'Pending', 'count' => $pending, 'copy' => 'Still waiting for follow-up', 'icon' => 'fa-hourglass-half', 'tone' => 'pending'],
            ['title' => 'Replied', 'count' => $replied, 'copy' => 'Already answered from panel', 'icon' => 'fa-reply', 'tone' => 'replied'],
            ['title' => 'Closed', 'count' => $closed, 'copy' => 'Conversation resolved', 'icon' => 'fa-circle-check', 'tone' => 'closed'],
            ['title' => 'Today', 'count' => $today, 'copy' => 'Fresh inquiries received today', 'icon' => 'fa-calendar-day', 'tone' => 'today'],
        ];

        ob_start();
        ?>
        <div class="messages-shell" data-messages-management>
            <?php if (!$tableExists): ?>
                <div class="messages-empty-state danger">
                    <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                    <h4>Inquiry Table Missing</h4>
                    <p><code>inquiries</code> table abhi available nahi hai. Schema create karne ke baad page refresh karo.</p>
                </div>
            <?php else: ?>
                <section class="messages-feature-panel" aria-labelledby="messages-feature-title">
                    <div class="messages-panel-head">
                        <div>
                            <p class="admin-kicker"><?= htmlspecialchars($panelLabel . ' Inbox', ENT_QUOTES, 'UTF-8') ?></p>
                            <h3 id="messages-feature-title">Inquiry Messages</h3>
                            <p class="messages-panel-copy">Contact inquiries ko yahin review karo, status ke hisaab se filter karo, aur isi workspace se direct reply bhejo.</p>
                        </div>
                    </div>

                    <div class="messages-toolbar">
                        <form class="messages-search-form" method="POST" action="<?= htmlspecialchars($panelUrl, ENT_QUOTES, 'UTF-8') ?>" autocomplete="off">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="requested_section" value="messages">
                            <input type="hidden" name="panel_action" value="message_search">
                            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                            <input
                                type="search"
                                name="message_search_term"
                                value="<?= htmlspecialchars($searchTerm, ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="Search by name, email, phone, subject or inquiry"
                            >
                            <button class="admin-btn primary" type="submit">Search</button>
                        </form>

                        <div class="messages-toolbar-actions">
                            <?php if ($searchTerm !== ''): ?>
                                <form method="POST" action="<?= htmlspecialchars($panelUrl, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="requested_section" value="messages">
                                    <input type="hidden" name="panel_action" value="message_search_clear">
                                    <button class="admin-btn light" type="submit">Clear Search</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="messages-feature-grid" aria-label="Message filters">
                        <?php foreach ($filterCards as $filterCard): ?>
                            <?php $isActiveFilter = $statusFilter === $filterCard['key']; ?>
                            <form class="messages-feature-form" method="POST" action="<?= htmlspecialchars($panelUrl, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="requested_section" value="messages">
                                <input type="hidden" name="panel_action" value="message_filter">
                                <input type="hidden" name="message_status_filter" value="<?= htmlspecialchars($filterCard['key'], ENT_QUOTES, 'UTF-8') ?>">
                                <button class="messages-feature-card tone-<?= htmlspecialchars($filterCard['tone'], ENT_QUOTES, 'UTF-8') ?><?= $isActiveFilter ? ' is-active' : '' ?>" type="submit">
                                    <span class="messages-feature-icon"><i class="fa-solid <?= htmlspecialchars($filterCard['icon'], ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i></span>
                                    <span class="messages-feature-copy">
                                        <span class="messages-feature-title"><?= htmlspecialchars($filterCard['title'], ENT_QUOTES, 'UTF-8') ?></span>
                                        <small><?= htmlspecialchars($filterCard['copy'], ENT_QUOTES, 'UTF-8') ?></small>
                                    </span>
                                    <strong class="messages-feature-count"><?= htmlspecialchars((string) $filterCard['count'], ENT_QUOTES, 'UTF-8') ?></strong>
                                </button>
                            </form>
                        <?php endforeach; ?>
                    </div>

                    <div class="messages-summary-head">
                        <h4 id="messages-summary-title">Inquiry Overview</h4>
                    </div>

                    <div class="messages-summary-grid" aria-labelledby="messages-summary-title">
                        <?php foreach ($summaryCards as $summaryCard): ?>
                            <article class="messages-summary-card tone-<?= htmlspecialchars($summaryCard['tone'], ENT_QUOTES, 'UTF-8') ?>">
                                <span class="messages-summary-icon">
                                    <i class="fa-solid <?= htmlspecialchars($summaryCard['icon'], ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                </span>
                                <div class="messages-summary-copy">
                                    <span class="messages-summary-label"><?= htmlspecialchars($summaryCard['title'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <small><?= htmlspecialchars($summaryCard['copy'], ENT_QUOTES, 'UTF-8') ?></small>
                                </div>
                                <strong><?= htmlspecialchars((string) $summaryCard['count'], ENT_QUOTES, 'UTF-8') ?></strong>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>

                <?php if ($showWorkspace): ?>
                    <div class="messages-workspace" id="messages-workspace">
                        <section class="messages-list-card">
                            <div class="messages-list-head">
                                <div>
                                    <h4><?= htmlspecialchars($activeFilterLabel, ENT_QUOTES, 'UTF-8') ?></h4>
                                    <p class="messages-list-copy">Selected filter aur search ke hisaab se inbox yahin render ho raha hai.</p>
                                </div>
                                <span><?= count($rows) ?> records</span>
                            </div>

                            <?php if ($rows): ?>
                                <div class="messages-inquiry-list">
                                    <?php foreach ($rows as $row): ?>
                                        <?php
                                        $rowId = (int) ($row['id'] ?? 0);
                                        $rowStatus = messages_status_label((string) ($row['status'] ?? ''), (string) ($row['reply'] ?? ''), (string) ($row['replied_at'] ?? ''));
                                        $rowStatusClass = messages_status_class((string) ($row['status'] ?? ''), (string) ($row['reply'] ?? ''), (string) ($row['replied_at'] ?? ''));
                                        $isSelected = $selectedInquiryId > 0 && $rowId === $selectedInquiryId;
                                        $subject = trim((string) ($row['subject'] ?? '')) !== '' ? (string) $row['subject'] : 'General Inquiry';
                                        $senderName = trim((string) ($row['name'] ?? '')) !== '' ? (string) $row['name'] : 'Visitor';
                                        $senderEmail = trim((string) ($row['email'] ?? '')) !== '' ? (string) $row['email'] : 'Email not available';
                                        $senderPhone = trim((string) ($row['phone'] ?? ''));
                                        ?>
                                        <article class="messages-inquiry-item<?= $isSelected ? ' is-selected' : '' ?>">
                                            <div class="messages-inquiry-main">
                                                <div class="messages-inquiry-topline">
                                                    <span class="patient-id-chip">#<?= htmlspecialchars((string) $rowId, ENT_QUOTES, 'UTF-8') ?></span>
                                                    <span class="status-badge <?= htmlspecialchars($rowStatusClass, ENT_QUOTES, 'UTF-8') ?>">
                                                        <?= htmlspecialchars($rowStatus, ENT_QUOTES, 'UTF-8') ?>
                                                    </span>
                                                    <span class="messages-inquiry-time">
                                                        <i class="fa-regular fa-clock" aria-hidden="true"></i>
                                                        <?= htmlspecialchars(messages_format_datetime((string) ($row['created_at'] ?? null)), ENT_QUOTES, 'UTF-8') ?>
                                                    </span>
                                                </div>

                                                <div class="messages-inquiry-grid">
                                                    <div class="messages-inquiry-person">
                                                        <strong><?= htmlspecialchars($senderName, ENT_QUOTES, 'UTF-8') ?></strong>
                                                        <span><?= htmlspecialchars($senderEmail, ENT_QUOTES, 'UTF-8') ?></span>
                                                        <?php if ($senderPhone !== ''): ?>
                                                            <small><?= htmlspecialchars($senderPhone, ENT_QUOTES, 'UTF-8') ?></small>
                                                        <?php endif; ?>
                                                    </div>

                                                    <div class="messages-inquiry-copy">
                                                        <strong><?= htmlspecialchars($subject, ENT_QUOTES, 'UTF-8') ?></strong>
                                                        <p><?= htmlspecialchars(messages_excerpt((string) ($row['message'] ?? ''), 160), ENT_QUOTES, 'UTF-8') ?></p>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="messages-inquiry-side">
                                                <form method="POST" action="<?= htmlspecialchars($panelUrl, ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="requested_section" value="messages">
                                                    <input type="hidden" name="panel_action" value="message_select">
                                                    <input type="hidden" name="inquiry_id" value="<?= htmlspecialchars((string) $rowId, ENT_QUOTES, 'UTF-8') ?>">
                                                    <button class="admin-btn <?= $isSelected ? 'light' : 'primary' ?>" type="submit">
                                                        <?= $isSelected ? 'Opened' : 'Open Inquiry' ?>
                                                    </button>
                                                </form>
                                            </div>
                                        </article>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="messages-empty-state">
                                    <i class="fa-solid fa-envelope-open-text" aria-hidden="true"></i>
                                    <h4>No inquiries found</h4>
                                    <p>
                                        <?php if ($searchTerm !== ''): ?>
                                            Search aur <?= htmlspecialchars(strtolower($activeFilterLabel), ENT_QUOTES, 'UTF-8') ?> filter ke liye koi inquiry match nahi mili.
                                        <?php elseif ($statusFilter !== ''): ?>
                                            <?= htmlspecialchars($activeFilterLabel, ENT_QUOTES, 'UTF-8') ?> bucket abhi empty hai.
                                        <?php else: ?>
                                            Abhi tak koi inquiry receive nahi hui hai.
                                        <?php endif; ?>
                                    </p>
                                </div>
                            <?php endif; ?>
                        </section>

                        <section class="messages-detail-card" id="messages-reply-panel">
                            <?php if ($selectedInquiry): ?>
                                <div class="messages-detail-head">
                                    <div>
                                        <p class="admin-kicker">Selected inquiry</p>
                                        <h4><?= htmlspecialchars((string) (($selectedInquiry['subject'] ?? '') !== '' ? $selectedInquiry['subject'] : 'General Inquiry'), ENT_QUOTES, 'UTF-8') ?></h4>
                                        <div class="messages-detail-meta">
                                            <span class="patient-id-chip">#<?= htmlspecialchars((string) $selectedInquiryId, ENT_QUOTES, 'UTF-8') ?></span>
                                            <small><?= htmlspecialchars(messages_format_datetime((string) ($selectedInquiry['updated_at'] ?? ($selectedInquiry['created_at'] ?? null))), ENT_QUOTES, 'UTF-8') ?></small>
                                        </div>
                                    </div>
                                    <span class="status-badge <?= htmlspecialchars($selectedStatusClass, ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars($selectedStatus, ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                </div>

                                <div class="messages-meta-grid">
                                    <article><span>Sender</span><strong><?= htmlspecialchars((string) ($selectedInquiry['name'] ?? 'Visitor'), ENT_QUOTES, 'UTF-8') ?></strong></article>
                                    <article><span>Email</span><strong><?= htmlspecialchars((string) ($selectedInquiry['email'] ?? 'Not shared'), ENT_QUOTES, 'UTF-8') ?></strong></article>
                                    <article><span>Phone</span><strong><?= htmlspecialchars((string) (($selectedInquiry['phone'] ?? '') !== '' ? $selectedInquiry['phone'] : 'Not shared'), ENT_QUOTES, 'UTF-8') ?></strong></article>
                                    <article><span>Received</span><strong><?= htmlspecialchars(messages_format_datetime((string) ($selectedInquiry['created_at'] ?? null)), ENT_QUOTES, 'UTF-8') ?></strong></article>
                                </div>

                                <div class="messages-body-block">
                                    <span>Inquiry message</span>
                                    <p><?= nl2br(htmlspecialchars((string) ($selectedInquiry['message'] ?? 'No message available'), ENT_QUOTES, 'UTF-8')) ?></p>
                                </div>

                                <?php if (trim((string) ($selectedInquiry['reply'] ?? '')) !== ''): ?>
                                    <div class="messages-body-block reply">
                                        <span>Current reply</span>
                                        <p><?= nl2br(htmlspecialchars((string) $selectedInquiry['reply'], ENT_QUOTES, 'UTF-8')) ?></p>
                                        <small>Last replied at <?= htmlspecialchars(messages_format_datetime((string) ($selectedInquiry['replied_at'] ?? null)), ENT_QUOTES, 'UTF-8') ?></small>
                                    </div>
                                <?php endif; ?>

                                <form class="messages-reply-form" method="POST" action="<?= htmlspecialchars($panelUrl, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="requested_section" value="messages">
                                    <input type="hidden" name="panel_action" value="message_reply">
                                    <input type="hidden" name="inquiry_id" value="<?= htmlspecialchars((string) $selectedInquiryId, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="next_status" value="replied">
                                    <label for="reply_message_<?= htmlspecialchars((string) $selectedInquiryId, ENT_QUOTES, 'UTF-8') ?>">Reply message</label>
                                    <textarea id="reply_message_<?= htmlspecialchars((string) $selectedInquiryId, ENT_QUOTES, 'UTF-8') ?>" name="reply_message" rows="8" required><?= htmlspecialchars((string) ($selectedInquiry['reply'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
                                    <div class="messages-actions">
                                        <button class="admin-btn primary" type="submit"><?= trim((string) ($selectedInquiry['reply'] ?? '')) !== '' ? 'Update Reply' : 'Send Reply' ?></button>
                                    </div>
                                </form>

                                <form method="POST" action="<?= htmlspecialchars($panelUrl, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="requested_section" value="messages">
                                    <input type="hidden" name="panel_action" value="message_clear">
                                    <button class="admin-btn light" type="submit">Close Inquiry</button>
                                </form>
                            <?php else: ?>
                                <div class="messages-empty-state">
                                    <i class="fa-solid fa-reply" aria-hidden="true"></i>
                                    <h4>Select an inquiry</h4>
                                    <p>Inbox list se koi inquiry open karo, phir yahin se uska full message dekh kar reply bhejo.</p>
                                </div>
                            <?php endif; ?>
                        </section>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <script>
        (function() {
            const scrollStorageKey = 'messages_scroll_target';
            const root = document.querySelector('[data-messages-management]');
            const saveScrollTarget = function(targetId) {
                if (!targetId) {
                    return;
                }

                try {
                    window.sessionStorage.setItem(scrollStorageKey, targetId);
                } catch (error) {
                    // Ignore storage failures and keep form submission working.
                }
            };
            const clearScrollTarget = function() {
                try {
                    window.sessionStorage.removeItem(scrollStorageKey);
                } catch (error) {
                    // Ignore storage failures.
                }
            };
            const getScrollTarget = function() {
                try {
                    return String(window.sessionStorage.getItem(scrollStorageKey) || '').trim();
                } catch (error) {
                    return '';
                }
            };
            const scrollToPendingTarget = function(attempt) {
                const targetId = getScrollTarget();
                if (!targetId) {
                    return;
                }

                const target = document.getElementById(targetId);
                if (!target) {
                    clearScrollTarget();
                    return;
                }

                if (typeof window.scrollAdminElementIntoView === 'function') {
                    window.scrollAdminElementIntoView(target);
                    clearScrollTarget();
                    return;
                }

                if ((attempt || 0) >= 8) {
                    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    clearScrollTarget();
                    return;
                }

                window.setTimeout(function() {
                    scrollToPendingTarget((attempt || 0) + 1);
                }, 90);
            };
            const bindFeatureFormScroll = function(scope) {
                if (!scope) {
                    return;
                }

                scope.querySelectorAll('.messages-feature-form').forEach(function(form) {
                    if (form.dataset.scrollBound === 'true') {
                        return;
                    }

                    form.dataset.scrollBound = 'true';
                    form.addEventListener('submit', function() {
                        const filterInput = form.querySelector('input[name="message_status_filter"]');
                        const filterValue = String(filterInput ? filterInput.value : '').trim().toLowerCase();
                        saveScrollTarget(filterValue === 'all' ? 'messages-summary-title' : 'messages-workspace');
                    });
                });
            };
            const bootMessagesScroll = function() {
                bindFeatureFormScroll(root);
                window.setTimeout(function() {
                    scrollToPendingTarget(0);
                }, 120);
            };

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', bootMessagesScroll, { once: true });
            } else {
                bootMessagesScroll();
            }
        })();
        </script>

        <?php if ($selectedInquiry): ?>
            <script>
            (function() {
                const focusReplyPanel = function() {
                    const replyPanel = document.getElementById('messages-reply-panel');
                    if (!replyPanel) {
                        return;
                    }

                    window.setTimeout(function() {
                        if (typeof window.scrollAdminElementIntoView === 'function') {
                            window.scrollAdminElementIntoView(replyPanel);
                        }
                    }, 120);
                };

                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', focusReplyPanel, { once: true });
                } else {
                    focusReplyPanel();
                }
            })();
            </script>
        <?php endif; ?>
        <?php

        return (string) ob_get_clean();
    }
}
