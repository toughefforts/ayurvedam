<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isEmbeddedView = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__;

if (!$isEmbeddedView) {
    // Standalone access - include required files
    require_once __DIR__ . '/../../config/db.php';
    require_once __DIR__ . '/../../includes/admin_auth.php';
    
    // Check if admin is logged in for standalone access
    if (!function_exists('admin_is_logged_in') || !admin_is_logged_in()) {
        header('Location: ../auth/login.php');
        exit;
    }
}

// Make database connection available
global $conn;

if (!function_exists('add_reports_table_exists')) {
    function add_reports_table_exists(mysqli $conn, string $tableName): bool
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

if (!function_exists('add_reports_h')) {
    function add_reports_h(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('add_reports_old')) {
    function add_reports_old(string $key, string $default = ''): string
    {
        return trim((string) ($_POST[$key] ?? $default));
    }
}

if (!function_exists('add_reports_generate_report_id')) {
    function add_reports_generate_report_id(mysqli $conn): string
    {
        $prefix = 'RPT' . date('Ymd');

        if (!add_reports_table_exists($conn, 'reports')) {
            return $prefix . rand(1000, 9999);
        }

        $safePrefix = mysqli_real_escape_string($conn, $prefix);
        $sql = "SELECT report_id
                FROM reports
                WHERE report_id LIKE '{$safePrefix}%'
                ORDER BY id DESC
                LIMIT 1";
        $result = mysqli_query($conn, $sql);

        if ($result && mysqli_num_rows($result) > 0) {
            $row = mysqli_fetch_assoc($result);
            mysqli_free_result($result);

            $lastId = (string) ($row['report_id'] ?? '');
            if (preg_match('/(\d{4})$/', $lastId, $matches)) {
                $next = ((int) $matches[1]) + 1;
                return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
            }
        } elseif ($result) {
            mysqli_free_result($result);
        }

        return $prefix . '0001';
    }
}

if (!function_exists('add_reports_fetch_patients')) {
    function add_reports_fetch_patients(mysqli $conn, int $limit = 200): array
    {
        if (!add_reports_table_exists($conn, 'patients')) {
            return [];
        }

        $limit = max(1, $limit);
        $sql = "SELECT id, ayur_id, name, phone
                FROM patients
                ORDER BY name ASC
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

if (!function_exists('add_reports_fetch_recent_reports')) {
    function add_reports_fetch_recent_reports(mysqli $conn, int $limit = 5): array
    {
        if (!add_reports_table_exists($conn, 'reports')) {
            return [];
        }

        $limit = max(1, $limit);
        $sql = "SELECT id, report_id, patient_name, report_type, doctor_name, report_status, created_at
                FROM reports
                ORDER BY id DESC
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

$addReportErrors = [];
$addReportSuccess = '';
$addReportGeneratedId = '';
$addReportPatients = [];
$addReportRecent = [];
$reportsTableExists = add_reports_table_exists($conn, 'reports');
$patientsTableExists = add_reports_table_exists($conn, 'patients');

if ($reportsTableExists) {
    $addReportGeneratedId = add_reports_generate_report_id($conn);
    $addReportRecent = add_reports_fetch_recent_reports($conn, 5);
}

if ($patientsTableExists) {
    $addReportPatients = add_reports_fetch_patients($conn, 300);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['panel_action'] ?? '') === 'add_report_submit') {
    $csrfToken = (string) ($_POST['csrf_token'] ?? '');
    $sessionCsrf = (string) ($GLOBALS['csrfToken'] ?? ($_SESSION['admin_csrf'] ?? ''));

    if ($sessionCsrf !== '' && !hash_equals($sessionCsrf, $csrfToken)) {
        $addReportErrors[] = 'Invalid request token. Please refresh the page and try again.';
    }

    if (!$reportsTableExists) {
        $addReportErrors[] = 'Reports table not found in database.';
    }

    $reportId = trim((string) ($_POST['report_id'] ?? ''));
    $patientId = trim((string) ($_POST['patient_id'] ?? ''));
    $patientName = trim((string) ($_POST['patient_name'] ?? ''));
    $reportType = trim((string) ($_POST['report_type'] ?? ''));
    $doctorName = trim((string) ($_POST['doctor_name'] ?? ''));
    $reportStatus = trim((string) ($_POST['report_status'] ?? 'pending'));
    $reportDate = trim((string) ($_POST['report_date'] ?? ''));
    $deliveryDate = trim((string) ($_POST['delivery_date'] ?? ''));
    $remarks = trim((string) ($_POST['remarks'] ?? ''));

    if ($reportId === '') {
        $reportId = add_reports_generate_report_id($conn);
    }

    if ($patientName === '') {
        $addReportErrors[] = 'Patient name is required.';
    }

    if ($reportType === '') {
        $addReportErrors[] = 'Report type is required.';
    }

    if ($doctorName === '') {
        $addReportErrors[] = 'Doctor name is required.';
    }

    if ($reportDate === '') {
        $addReportErrors[] = 'Report date is required.';
    }

    $allowedStatuses = ['pending', 'in_review', 'processing', 'completed', 'rejected', 'delivered'];
    if (!in_array($reportStatus, $allowedStatuses, true)) {
        $reportStatus = 'pending';
    }

    if (!$addReportErrors) {
        $checkSql = "SELECT id FROM reports WHERE report_id = ? LIMIT 1";
        $checkStmt = mysqli_prepare($conn, $checkSql);

        if ($checkStmt) {
            mysqli_stmt_bind_param($checkStmt, 's', $reportId);
            mysqli_stmt_execute($checkStmt);
            mysqli_stmt_store_result($checkStmt);

            if (mysqli_stmt_num_rows($checkStmt) > 0) {
                $addReportErrors[] = 'This Report ID already exists. Please use a different Report ID.';
            }

            mysqli_stmt_close($checkStmt);
        } else {
            $addReportErrors[] = 'Unable to validate Report ID right now.';
        }
    }

    if (!$addReportErrors) {
        $createdAt = date('Y-m-d H:i:s');
        $updatedAt = $createdAt;

        $insertSql = "INSERT INTO reports (
                        report_id,
                        patient_id,
                        patient_name,
                        report_type,
                        doctor_name,
                        report_status,
                        report_date,
                        delivery_date,
                        remarks,
                        created_at,
                        updated_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

        $insertStmt = mysqli_prepare($conn, $insertSql);

        if ($insertStmt) {
            $patientIdInt = ($patientId !== '' && ctype_digit($patientId)) ? (int) $patientId : 0;
            $deliveryDateValue = $deliveryDate !== '' ? $deliveryDate : null;
            $remarksValue = $remarks !== '' ? $remarks : null;

            mysqli_stmt_bind_param(
                $insertStmt,
                'sisssssssss',
                $reportId,
                $patientIdInt,
                $patientName,
                $reportType,
                $doctorName,
                $reportStatus,
                $reportDate,
                $deliveryDateValue,
                $remarksValue,
                $createdAt,
                $updatedAt
            );

            if (mysqli_stmt_execute($insertStmt)) {
                $addReportSuccess = 'Report added successfully with Report ID: ' . $reportId;

                $_POST = [];
                $addReportGeneratedId = add_reports_generate_report_id($conn);
                $addReportRecent = add_reports_fetch_recent_reports($conn, 5);
            } else {
                $addReportErrors[] = 'Failed to add report. Please check your database columns and try again.';
            }

            mysqli_stmt_close($insertStmt);
        } else {
            $addReportErrors[] = 'Unable to prepare insert query for reports table.';
        }
    }
}

if (!$isEmbeddedView): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Report - Ayurvedam Admin</title>
    <link rel="stylesheet" href="../../assets/css/admin/report_management.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>
<body class="admin-body">
<div class="admin-container">
    <div class="admin-header">
        <div class="admin-header-content">
            <h1><i class="fa-solid fa-file-circle-plus"></i> Add Report</h1>
            <p>Create new medical reports for patients</p>
        </div>
    </div>
    <div class="admin-content">
<?php endif; ?>

<div class="report-form-shell" data-add-report-form>
    <div class="report-panel-head">
        <div>
            <p class="admin-kicker">Create Report</p>
            <h3>Add New Report</h3>
        </div>
        <div class="report-table-meta">
            <span><?= $reportsTableExists ? 'Reports table connected.' : 'Reports table missing.' ?></span>
        </div>
    </div>

    <?php if ($addReportSuccess !== ''): ?>
        <div class="report-alert success" id="add-report-success-alert" role="alert">
            <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
            <span><?= add_reports_h($addReportSuccess) ?></span>
        </div>
    <?php endif; ?>

    <?php if ($addReportErrors): ?>
        <div class="report-alert danger" id="add-report-error-alert" role="alert">
            <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
            <div>
                <strong>Please fix the following:</strong>
                <ul class="report-error-list">
                    <?php foreach ($addReportErrors as $error): ?>
                        <li><?= add_reports_h($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!$reportsTableExists): ?>
        <div class="report-placeholder-box danger">
            <h4>Reports Table Missing</h4>
            <p>The <code>reports</code> table was not found in your database. Please create the table first.</p>
        </div>
    <?php else: ?>
        <form method="POST" action="<?= add_reports_h($_SERVER['REQUEST_URI'] ?? 'admin_panel') ?>" class="report-entry-form" autocomplete="off">
            <?php if (!empty($GLOBALS['csrfToken']) || !empty($_SESSION['admin_csrf'])): ?>
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= add_reports_h((string) ($GLOBALS['csrfToken'] ?? ($_SESSION['admin_csrf'] ?? ''))) ?>"
                >
            <?php endif; ?>

            <input type="hidden" name="panel_action" value="add_report_submit">

            <div class="report-form-grid">
                <div class="report-form-group">
                    <label for="report_id">Report ID</label>
                    <input
                        type="text"
                        id="report_id"
                        name="report_id"
                        value="<?= add_reports_h(add_reports_old('report_id', $addReportGeneratedId)) ?>"
                        placeholder="Auto generated Report ID"
                    >
                </div>

                <div class="report-form-group">
                    <label for="patient_id">Patient</label>
                    <select id="patient_id" name="patient_id" data-patient-selector>
                        <option value="">Select patient</option>
                        <?php foreach ($addReportPatients as $patient): ?>
                            <?php
                            $optionValue = (string) ($patient['id'] ?? '');
                            $selected = add_reports_old('patient_id') === $optionValue ? 'selected' : '';
                            $patientLabel = trim((string) ($patient['name'] ?? 'Unknown'));
                            $patientAyurId = trim((string) ($patient['ayur_id'] ?? ''));
                            $patientPhone = trim((string) ($patient['phone'] ?? ''));
                            ?>
                            <option
                                value="<?= add_reports_h($optionValue) ?>"
                                data-patient-name="<?= add_reports_h($patientLabel) ?>"
                                <?= $selected ?>
                            >
                                <?= add_reports_h($patientLabel . ($patientAyurId !== '' ? ' (' . $patientAyurId . ')' : '') . ($patientPhone !== '' ? ' - ' . $patientPhone : '')) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!$patientsTableExists): ?>
                        <small class="report-help-text">Patients table not found. You can still type patient name manually below.</small>
                    <?php endif; ?>
                </div>

                <div class="report-form-group">
                    <label for="patient_name">Patient Name</label>
                    <input
                        type="text"
                        id="patient_name"
                        name="patient_name"
                        value="<?= add_reports_h(add_reports_old('patient_name')) ?>"
                        placeholder="Enter patient name"
                        required
                    >
                </div>

                <div class="report-form-group">
                    <label for="report_type">Report Type</label>
                    <select id="report_type" name="report_type" required>
                        <option value="">Select report type</option>
                        <?php
                        $reportTypes = [
                            'Blood Test',
                            'Urine Test',
                            'X-Ray',
                            'MRI',
                            'CT Scan',
                            'Ultrasound',
                            'ECG',
                            'Pathology',
                            'Prescription Review',
                            'General Report',
                        ];
                        $oldReportType = add_reports_old('report_type');
                        foreach ($reportTypes as $type):
                        ?>
                            <option value="<?= add_reports_h($type) ?>" <?= $oldReportType === $type ? 'selected' : '' ?>>
                                <?= add_reports_h($type) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="report-form-group">
                    <label for="doctor_name">Doctor Name</label>
                    <input
                        type="text"
                        id="doctor_name"
                        name="doctor_name"
                        value="<?= add_reports_h(add_reports_old('doctor_name')) ?>"
                        placeholder="Enter doctor name"
                        required
                    >
                </div>

                <div class="report-form-group">
                    <label for="report_status">Status</label>
                    <?php $oldStatus = add_reports_old('report_status', 'pending'); ?>
                    <select id="report_status" name="report_status">
                        <option value="pending" <?= $oldStatus === 'pending' ? 'selected' : '' ?>>Pending</option>
                        <option value="in_review" <?= $oldStatus === 'in_review' ? 'selected' : '' ?>>In Review</option>
                        <option value="processing" <?= $oldStatus === 'processing' ? 'selected' : '' ?>>Processing</option>
                        <option value="completed" <?= $oldStatus === 'completed' ? 'selected' : '' ?>>Completed</option>
                        <option value="delivered" <?= $oldStatus === 'delivered' ? 'selected' : '' ?>>Delivered</option>
                        <option value="rejected" <?= $oldStatus === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                    </select>
                </div>

                <div class="report-form-group">
                    <label for="report_date">Report Date</label>
                    <input
                        type="date"
                        id="report_date"
                        name="report_date"
                        value="<?= add_reports_h(add_reports_old('report_date', date('Y-m-d'))) ?>"
                        required
                    >
                </div>

                <div class="report-form-group">
                    <label for="delivery_date">Delivery Date</label>
                    <input
                        type="date"
                        id="delivery_date"
                        name="delivery_date"
                        value="<?= add_reports_h(add_reports_old('delivery_date')) ?>"
                    >
                </div>

                <div class="report-form-group report-form-group-full">
                    <label for="remarks">Remarks</label>
                    <textarea
                        id="remarks"
                        name="remarks"
                        rows="4"
                        placeholder="Write report summary, remarks, notes, or findings here..."
                    ><?= add_reports_h(add_reports_old('remarks')) ?></textarea>
                </div>
            </div>

            <div class="report-form-actions">
                <button type="submit" class="admin-btn primary">
                    <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
                    <span>Save Report</span>
                </button>
                <button type="reset" class="admin-btn">
                    <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
                    <span>Reset</span>
                </button>
            </div>
        </form>
    <?php endif; ?>

    <div class="report-recent-box">
        <div class="report-panel-head">
            <div>
                <p class="admin-kicker">Recent entries</p>
                <h4>Latest Reports</h4>
            </div>
        </div>

        <?php if ($addReportRecent): ?>
            <div class="report-table-wrap">
                <table class="report-table">
                    <thead>
                        <tr>
                            <th>Report ID</th>
                            <th>Patient</th>
                            <th>Type</th>
                            <th>Doctor</th>
                            <th>Status</th>
                            <th>Created</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($addReportRecent as $recent): ?>
                            <tr>
                                <td><?= add_reports_h((string) ($recent['report_id'] ?? '')) ?></td>
                                <td><?= add_reports_h((string) ($recent['patient_name'] ?? '')) ?></td>
                                <td><?= add_reports_h((string) ($recent['report_type'] ?? '')) ?></td>
                                <td><?= add_reports_h((string) ($recent['doctor_name'] ?? '')) ?></td>
                                <td>
                                    <span class="status-badge <?= add_reports_h(function_exists('report_management_status_class') ? report_management_status_class((string) ($recent['report_status'] ?? 'pending')) : 'secondary') ?>">
                                        <?= add_reports_h(ucwords(str_replace('_', ' ', (string) ($recent['report_status'] ?? 'pending')))) ?>
                                    </span>
                                </td>
                                <td><?= add_reports_h((string) (!empty($recent['created_at']) ? date('d M Y', strtotime((string) $recent['created_at'])) : 'Not available')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="report-placeholder-box">
                <h4>No Reports Yet</h4>
                <p>Recently added reports will appear here.</p>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var patientSelect = document.querySelector('[data-patient-selector]');
    var patientNameInput = document.getElementById('patient_name');
    var reportForm = document.querySelector('.report-entry-form');
    var resetButton = document.querySelector('button[type="reset"]');
    var successAlert = document.getElementById('add-report-success-alert');
    var errorAlert = document.getElementById('add-report-error-alert');
    
    // Show success message without scrolling and don't auto-hide
    if (successAlert && successAlert.style.display !== 'none') {
        // Just show the message, no scrolling, no auto-hide
        successAlert.style.display = 'block';
        successAlert.style.opacity = '1';
        successAlert.style.transition = 'opacity 0.3s ease-in';
        
        // Clear success message when user starts interacting with form
        var clearSuccessMessage = function() {
            if (successAlert) {
                successAlert.style.display = 'none';
            }
        };
        
        // Clear on any input change
        var inputs = reportForm ? reportForm.querySelectorAll('input, select, textarea') : [];
        inputs.forEach(function(input) {
            if (input.type !== 'hidden') {
                input.addEventListener('input', clearSuccessMessage);
                input.addEventListener('change', clearSuccessMessage);
            }
        });
        
        // Clear on reset button click
        if (resetButton) {
            resetButton.addEventListener('click', clearSuccessMessage);
        }
        
        // Reset form after showing success message for 3 seconds
        setTimeout(function() {
            if (reportForm) {
                reportForm.reset();
                // Trigger patient selector change event to clear patient name
                if (patientSelect) {
                    patientSelect.selectedIndex = 0;
                    var event = new Event('change', { bubbles: true });
                    patientSelect.dispatchEvent(event);
                }
                // Clear report status back to pending
                var statusSelect = document.getElementById('report_status');
                if (statusSelect) {
                    statusSelect.value = 'pending';
                }
            }
        }, 3000);
    }
    
    if (errorAlert) {
        // Just show error message, no scrolling
        errorAlert.style.display = 'block';
        errorAlert.style.opacity = '1';
        errorAlert.style.transition = 'opacity 0.3s ease-in';
    }

    if (patientSelect && patientNameInput) {
        patientSelect.addEventListener('change', function () {
            var selectedOption = patientSelect.options[patientSelect.selectedIndex];
            var patientName = selectedOption ? (selectedOption.getAttribute('data-patient-name') || '') : '';

            if (patientName !== '') {
                patientNameInput.value = patientName;
            }
        });
    }

    // Form reset functionality
    if (resetButton && reportForm) {
        resetButton.addEventListener('click', function(e) {
            e.preventDefault();
            
            // Use form's native reset method
            reportForm.reset();
            
            // Clear all form fields manually for extra assurance
            var inputs = reportForm.querySelectorAll('input, select, textarea');
            inputs.forEach(function(input) {
                if (input.type === 'reset' || input.type === 'submit' || input.type === 'hidden') {
                    return;
                }
                
                if (input.tagName.toLowerCase() === 'select') {
                    input.selectedIndex = 0;
                } else if (input.type === 'date') {
                    input.value = '';
                } else if (input.tagName.toLowerCase() === 'textarea') {
                    input.value = '';
                } else {
                    input.value = '';
                }
                
                // Trigger change event for patient selector
                if (input.hasAttribute('data-patient-selector')) {
                    var event = new Event('change', { bubbles: true });
                    input.dispatchEvent(event);
                }
            });
            
            // Set default values
            var reportDate = document.getElementById('report_date');
            if (reportDate) {
                var today = new Date();
                var yyyy = today.getFullYear();
                var mm = String(today.getMonth() + 1).padStart(2, '0');
                var dd = String(today.getDate()).padStart(2, '0');
                reportDate.value = yyyy + '-' + mm + '-' + dd;
            }
            
            var statusSelect = document.getElementById('report_status');
            if (statusSelect) {
                statusSelect.value = 'pending';
            }
            
            // Clear any success messages
            if (successAlert) {
                successAlert.style.display = 'block';
                successAlert.style.opacity = '1';
                successAlert.style.transition = 'none';
            }
            
            // Clear any error messages
            if (errorAlert) {
                errorAlert.style.display = 'none';
            }
            
            // Focus first input
            setTimeout(function() {
                var firstInput = reportForm.querySelector('input:not([type="hidden"])');
                if (firstInput) {
                    firstInput.focus();
                }
            }, 100);
        });
    }
});
</script>

<?php if (!$isEmbeddedView): ?>
</div>
</div>

<!-- Navigation -->
<div class="report-nav-footer">
    <a href="../admin_panel.php" class="report-nav-btn">
        <i class="fa-solid fa-arrow-left"></i>
        Back to Admin Panel
    </a>
    <a href="report_management.php" class="report-nav-btn">
        <i class="fa-solid fa-file-lines"></i>
        Report Management
    </a>
</div>

</body>
</html>
<?php endif; ?>
