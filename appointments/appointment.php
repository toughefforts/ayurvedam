<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';

/*
|--------------------------------------------------------------------------
| IMPORTANT
|--------------------------------------------------------------------------
| Agar ye page patient side se open ho raha hai to admin_auth.php ki jagah
| patient auth file use karo.
|
| Example:
| require_once __DIR__ . '/../includes/patient_auth.php';
|
| फिलहाल main line comment me de raha hoon.
*/
require_once __DIR__ . '/../includes/admin_auth.php';

date_default_timezone_set('Asia/Kolkata');

mysqli_report(MYSQLI_REPORT_OFF);

admin_ensure_appointment_schema($conn);

$isPatientLoggedIn = !empty($_SESSION['patient_id']);
$appointmentUrl    = admin_url('/appointment');
$loginUrl          = admin_url('/login');
$dashboardUrl      = admin_url('/patient_dashboard');
$homeUrl           = admin_url('/index');
$backUrl           = $isPatientLoggedIn ? $dashboardUrl : $homeUrl;
$logoUrl           = admin_url('/assets/images/AyurVedamGreen.png');
$cssUrl            = admin_url('/assets/css/appointment/appointment.css');

if (empty($_SESSION['appointment_csrf'])) {
    $_SESSION['appointment_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = (string) $_SESSION['appointment_csrf'];

$documentTypes = [
    'Aadhaar Card',
    'PAN Card',
    'ABHA Card',
    'Health Insurance Card',
    'Previous Prescription',
    'Medical Report',
    'Lab Test Report',
    'X-Ray Report',
    'MRI Report',
    'Discharge Summary',
    'Other'
];

function appointment_old(string $key, string $default = ''): string
{
    return htmlspecialchars((string) ($_SESSION['appointment_old'][$key] ?? $default), ENT_QUOTES, 'UTF-8');
}

function appointment_table_columns(mysqli $conn, string $table): array
{
    $table = trim($table);

    if ($table === '') {
        return [];
    }

    $safeTable = mysqli_real_escape_string($conn, $table);
    $result = mysqli_query($conn, "SHOW COLUMNS FROM `{$safeTable}`");

    if (!$result) {
        return [];
    }

    $columns = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $field = trim((string) ($row['Field'] ?? ''));
        if ($field !== '') {
            $columns[] = $field;
        }
    }

    mysqli_free_result($result);

    return $columns;
}

function appointment_fetch_departments(mysqli $conn): array
{
    $departments = [];

    $sql = "SELECT name
            FROM departments
            WHERE status = 1
            ORDER BY name ASC";

    $result = mysqli_query($conn, $sql);

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $name = trim((string) ($row['name'] ?? ''));
            if ($name !== '') {
                $departments[] = $name;
            }
        }
        mysqli_free_result($result);
    }

    return $departments;
}

function appointment_fetch_doctor_directory(mysqli $conn): array
{
    $doctorDirectory = [];

    $sql = "SELECT name, department
            FROM doctors
            WHERE status = 'active'
              AND department IS NOT NULL
              AND name IS NOT NULL
            ORDER BY department ASC, name ASC";

    $result = mysqli_query($conn, $sql);

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $department = trim((string) ($row['department'] ?? ''));
            $doctorName = trim((string) ($row['name'] ?? ''));

            if ($department === '' || $doctorName === '') {
                continue;
            }

            if (!isset($doctorDirectory[$department])) {
                $doctorDirectory[$department] = [];
            }

            $doctorDirectory[$department][] = $doctorName;
        }
        mysqli_free_result($result);
    }

    foreach ($doctorDirectory as $department => $doctors) {
        $uniqueDoctors = array_values(array_unique($doctors));
        sort($uniqueDoctors, SORT_NATURAL | SORT_FLAG_CASE);
        $doctorDirectory[$department] = $uniqueDoctors;
    }

    ksort($doctorDirectory, SORT_NATURAL | SORT_FLAG_CASE);

    return $doctorDirectory;
}

function appointment_prefill_patient(mysqli $conn): array
{
    if (empty($_SESSION['patient_id'])) {
        return [];
    }

    $stmt = mysqli_prepare(
        $conn,
        "SELECT ayur_id, name, email, phone
         FROM patients
         WHERE LOWER(TRIM(ayur_id)) = LOWER(TRIM(?))
         LIMIT 1"
    );

    if (!$stmt) {
        return [];
    }

    $patientId = (string) $_SESSION['patient_id'];
    mysqli_stmt_bind_param($stmt, 's', $patientId);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $patient = $result ? mysqli_fetch_assoc($result) : null;

    mysqli_stmt_close($stmt);

    return $patient ?: [];
}

function appointment_generate_token(mysqli $conn): string
{
    do {
        $token = 'APT-' . strtoupper(bin2hex(random_bytes(4))) . '-' . date('dm');

        $stmt = mysqli_prepare(
            $conn,
            "SELECT id
             FROM appointments
             WHERE appointment_token = ?
             LIMIT 1"
        );

        if (!$stmt) {
            return $token;
        }

        mysqli_stmt_bind_param($stmt, 's', $token);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $exists = $result ? mysqli_fetch_assoc($result) : null;
        mysqli_stmt_close($stmt);

    } while ($exists);

    return $token;
}

$departments     = appointment_fetch_departments($conn);
$doctorDirectory = appointment_fetch_doctor_directory($conn);
$patientProfile  = appointment_prefill_patient($conn);

if (empty($departments)) {
    $departments = array_keys($doctorDirectory);
}

if (empty($departments)) {
    $_SESSION['error'] = 'No departments found in database. Please add departments first.';
}

$defaultDepartment  = $departments[0] ?? '';
$selectedDepartment = $_SESSION['appointment_old']['department'] ?? $defaultDepartment;
$selectedDepartment = in_array($selectedDepartment, $departments, true) ? $selectedDepartment : $defaultDepartment;

$selectedDoctor = $_SESSION['appointment_old']['doctor'] ?? ($doctorDirectory[$selectedDepartment][0] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $_SESSION['appointment_old'] = $_POST;

    if (!hash_equals($csrfToken, (string) ($_POST['csrf_token'] ?? ''))) {
        $_SESSION['error'] = 'Invalid appointment session. Please try again.';
        header('Location: ' . $appointmentUrl);
        exit;
    }

    $patientId     = trim((string) ($patientProfile['ayur_id'] ?? ($_SESSION['patient_id'] ?? '')));
    $name          = trim((string) ($_POST['name'] ?? ''));
    $email         = trim((string) ($_POST['email'] ?? ''));
    $phone         = preg_replace('/\D+/', '', (string) ($_POST['phone'] ?? ''));
    $department    = trim((string) ($_POST['department'] ?? ''));
    $doctor        = trim((string) ($_POST['doctor'] ?? ''));
    $date          = trim((string) ($_POST['date'] ?? ''));
    $time          = trim((string) ($_POST['time'] ?? ''));
    $visitType     = trim((string) ($_POST['visit_type'] ?? 'OPD'));
    $symptoms      = trim((string) ($_POST['symptoms'] ?? ''));
    $notes         = trim((string) ($_POST['notes'] ?? ''));
    $documentType  = trim((string) ($_POST['document_type'] ?? ''));
    $documentName  = trim((string) ($_POST['document_name'] ?? ''));
    $documentId    = trim((string) ($_POST['document_id'] ?? ''));
    $status        = 'pending';
    $documentPath  = null;

    if ($name === '') {
        $_SESSION['error'] = 'Full name is required.';
        header('Location: ' . $appointmentUrl);
        exit;
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $_SESSION['error'] = 'Please enter a valid email address.';
        header('Location: ' . $appointmentUrl);
        exit;
    }

    if (strlen($phone) < 10) {
        $_SESSION['error'] = 'Please enter a valid mobile number.';
        header('Location: ' . $appointmentUrl);
        exit;
    }

    if (!in_array($department, $departments, true)) {
        $_SESSION['error'] = 'Please select a valid department.';
        header('Location: ' . $appointmentUrl);
        exit;
    }

    if (!isset($doctorDirectory[$department]) || !in_array($doctor, $doctorDirectory[$department], true)) {
        $_SESSION['error'] = 'Please select a valid doctor.';
        header('Location: ' . $appointmentUrl);
        exit;
    }

    if ($documentType !== '' && !in_array($documentType, $documentTypes, true)) {
        $_SESSION['error'] = 'Please select a valid document type.';
        header('Location: ' . $appointmentUrl);
        exit;
    }

    $selectedDateTime = strtotime($date . ' ' . $time);

    if ($selectedDateTime === false) {
        $_SESSION['error'] = 'Please select a valid date and time.';
        header('Location: ' . $appointmentUrl);
        exit;
    }

    if ($selectedDateTime < time() + 7200) {
        $_SESSION['error'] = 'Please choose an appointment slot at least 2 hours from now.';
        header('Location: ' . $appointmentUrl);
        exit;
    }

    $conflict = mysqli_prepare(
        $conn,
        "SELECT id
         FROM appointments
         WHERE doctor = ?
           AND date = ?
           AND time = ?
           AND status IN ('pending', 'confirmed')
         LIMIT 1"
    );

    if ($conflict) {
        mysqli_stmt_bind_param($conflict, 'sss', $doctor, $date, $time);
        mysqli_stmt_execute($conflict);

        $result = mysqli_stmt_get_result($conflict);
        $existing = $result ? mysqli_fetch_assoc($result) : null;
        mysqli_stmt_close($conflict);

        if ($existing) {
            $_SESSION['error'] = 'This doctor is already booked for the selected slot.';
            header('Location: ' . $appointmentUrl);
            exit;
        }
    }

    if (isset($_FILES['document']) && ($_FILES['document']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        if (($_FILES['document']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $_SESSION['error'] = 'Document upload failed. Please try again.';
            header('Location: ' . $appointmentUrl);
            exit;
        }

        $mimeByExtension = [
            'pdf' => ['application/pdf', 'application/x-pdf'],
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'doc' => ['application/msword'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        ];

        $originalName = $_FILES['document']['name'] ?? '';
        $tmpName      = $_FILES['document']['tmp_name'] ?? '';
        $fileSize     = (int) ($_FILES['document']['size'] ?? 0);
        $extension    = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if (!isset($mimeByExtension[$extension])) {
            $_SESSION['error'] = 'Only PDF, JPG, JPEG, PNG, DOC, and DOCX files are allowed.';
            header('Location: ' . $appointmentUrl);
            exit;
        }

        if ($fileSize <= 0 || $fileSize > 5 * 1024 * 1024) {
            $_SESSION['error'] = 'Document size must be less than 5MB.';
            header('Location: ' . $appointmentUrl);
            exit;
        }

        if (!is_uploaded_file($tmpName)) {
            $_SESSION['error'] = 'Invalid uploaded file.';
            header('Location: ' . $appointmentUrl);
            exit;
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = $finfo ? finfo_file($finfo, $tmpName) : '';
        if ($finfo) {
            finfo_close($finfo);
        }

        if (!is_string($mimeType) || !in_array($mimeType, $mimeByExtension[$extension], true)) {
            $_SESSION['error'] = 'Invalid document type uploaded.';
            header('Location: ' . $appointmentUrl);
            exit;
        }

        $uploadDir = dirname(__DIR__) . '/uploads/appointment_documents/';
        if (!is_dir($uploadDir)) {
            if (!mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
                $_SESSION['error'] = 'Upload folder could not be created.';
                header('Location: ' . $appointmentUrl);
                exit;
            }
        }

        $safeFileName = 'doc_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
        $destination  = $uploadDir . $safeFileName;

        if (!move_uploaded_file($tmpName, $destination)) {
            $_SESSION['error'] = 'Document could not be uploaded.';
            header('Location: ' . $appointmentUrl);
            exit;
        }

        $documentPath = 'uploads/appointment_documents/' . $safeFileName;
    }

    $token = appointment_generate_token($conn);
    $availableColumns = array_flip(appointment_table_columns($conn, 'appointments'));

    $columns = [
        'appointment_token' => $token,
        'name'              => $name,
        'email'             => $email,
        'phone'             => $phone,
        'department'        => $department,
        'doctor'            => $doctor,
        'date'              => $date,
        'time'              => $time,
        'visit_type'        => $visitType,
        'symptoms'          => $symptoms,
        'notes'             => $notes,
        'status'            => $status,
        'document_path'     => $documentPath,
        'document_type'     => $documentType,
        'document_name'     => $documentName,
        'document_id'       => $documentId,
    ];

    $columns = array_filter(
        $columns,
        static fn ($value, $column): bool => isset($availableColumns[$column]),
        ARRAY_FILTER_USE_BOTH
    );

    if ($patientId !== '' && isset($availableColumns['patient_id'])) {
        $columns['patient_id'] = $patientId;
    }

    if ($patientId !== '' && isset($availableColumns['ayur_id'])) {
        $columns['ayur_id'] = $patientId;
    }

    if (empty($columns)) {
        $_SESSION['error'] = 'Appointment table is not ready yet. Please contact support.';
        header('Location: ' . $appointmentUrl);
        exit;
    }

    $fieldNames   = array_keys($columns);
    $placeholders = implode(', ', array_fill(0, count($fieldNames), '?'));
    $escapedCols  = '`' . implode('`, `', $fieldNames) . '`';
    $types        = str_repeat('s', count($fieldNames));
    $values       = array_values($columns);

    $sql = "INSERT INTO appointments ({$escapedCols}) VALUES ({$placeholders})";
    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        $_SESSION['error'] = 'Appointment could not be booked right now. SQL Prepare Error: ' . mysqli_error($conn);
        header('Location: ' . $appointmentUrl);
        exit;
    }

    mysqli_stmt_bind_param($stmt, $types, ...$values);
    $saved = mysqli_stmt_execute($stmt);

    if (!$saved) {
        $stmtError = mysqli_stmt_error($stmt);
        mysqli_stmt_close($stmt);

        $_SESSION['error'] = 'Appointment could not be saved. DB Error: ' . $stmtError;
        header('Location: ' . $appointmentUrl);
        exit;
    }

    mysqli_stmt_close($stmt);

    unset($_SESSION['appointment_old']);
    $_SESSION['success'] = 'Appointment booked successfully. Token: ' . $token;

    header('Location: ' . $appointmentUrl);
    exit;
}

$today = date('Y-m-d');

$prefillName  = $patientProfile['name']  ?? ($_SESSION['appointment_old']['name'] ?? '');
$prefillEmail = $patientProfile['email'] ?? ($_SESSION['appointment_old']['email'] ?? '');
$prefillPhone = $patientProfile['phone'] ?? ($_SESSION['appointment_old']['phone'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book Appointment | AyurVedam</title>
    <meta name="description" content="Book an AyurVedam appointment online.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= htmlspecialchars($cssUrl, ENT_QUOTES, 'UTF-8') ?>">
</head>
<body>
<div class="page-wrap">
    <div class="container">
        <header class="topbar">
            <div class="brand">
                <div class="brand-logo">
                    <img src="<?= htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="AyurVedam logo">
                </div>
                <div class="brand-text">AyurVedam</div>
            </div>

            <div class="top-actions">
                <a class="btn btn-light"
                   href="<?= htmlspecialchars($backUrl, ENT_QUOTES, 'UTF-8') ?>"
                   onclick="if (window.history.length > 1) { history.back(); return false; }">
                    Back
                </a>
                <?php if (!$isPatientLoggedIn): ?>
                    <a class="btn btn-light" href="<?= htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8') ?>">Patient Login</a>
                <?php endif; ?>
                <?php if ($isPatientLoggedIn): ?>
                    <a class="btn btn-primary" href="<?= htmlspecialchars($dashboardUrl, ENT_QUOTES, 'UTF-8') ?>">Patient Dashboard</a>
                <?php endif; ?>
            </div>
        </header>

        <main class="form-shell">
            <section class="form-card">
                <div class="form-card-bar"></div>

                <div class="form-card-body">
                    <div class="form-header">
                        <h1>Book Appointment</h1>
                        <p>Fill in the details below to schedule your appointment.</p>
                    </div>

                    <?php flash_message(); ?>

                    <form method="post" class="appointment-form" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

                        <div class="form-grid">
                            <div class="field">
                                <label for="name">Full Name</label>
                                <input id="name" type="text" name="name" value="<?= htmlspecialchars((string) $prefillName, ENT_QUOTES, 'UTF-8') ?>" required>
                            </div>

                            <div class="field">
                                <label for="email">Email Address</label>
                                <input id="email" type="email" name="email" value="<?= htmlspecialchars((string) $prefillEmail, ENT_QUOTES, 'UTF-8') ?>" required>
                            </div>

                            <div class="field">
                                <label for="phone">Mobile Number</label>
                                <input id="phone" type="text" name="phone" value="<?= htmlspecialchars((string) $prefillPhone, ENT_QUOTES, 'UTF-8') ?>" required>
                            </div>

                            <div class="field">
                                <label for="departmentSelect">Department</label>
                                <div class="select-wrap">
                                    <select name="department" id="departmentSelect" required>
                                        <?php if (!empty($departments)): ?>
                                            <?php foreach ($departments as $department): ?>
                                                <option value="<?= htmlspecialchars($department, ENT_QUOTES, 'UTF-8') ?>" <?= $selectedDepartment === $department ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($department, ENT_QUOTES, 'UTF-8') ?>
                                                </option>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <option value="">No department found</option>
                                        <?php endif; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="field">
                                <label for="doctorSelect">Consulting Doctor</label>
                                <div class="select-wrap">
                                    <select name="doctor" id="doctorSelect" required></select>
                                </div>
                            </div>

                            <div class="field">
                                <label for="visit_type">Visit Type</label>
                                <div class="select-wrap">
                                    <select name="visit_type" id="visit_type" required>
                                        <?php foreach (['OPD', 'Follow-up', 'Therapy', 'Consultation'] as $visitType): ?>
                                            <option value="<?= htmlspecialchars($visitType, ENT_QUOTES, 'UTF-8') ?>" <?= appointment_old('visit_type', 'OPD') === $visitType ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($visitType, ENT_QUOTES, 'UTF-8') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="field">
                                <label for="date">Preferred Date</label>
                                <input id="date" type="date" name="date" min="<?= htmlspecialchars($today, ENT_QUOTES, 'UTF-8') ?>" value="<?= appointment_old('date') ?>" required>
                            </div>

                            <div class="field">
                                <label for="time">Preferred Time</label>
                                <input id="time" type="time" name="time" value="<?= appointment_old('time', '10:00') ?>" required>
                            </div>

                            <div class="field">
                                <label for="document_type">Which Document</label>
                                <div class="select-wrap">
                                    <select name="document_type" id="document_type">
                                        <option value="">Select document type</option>
                                        <?php foreach ($documentTypes as $type): ?>
                                            <option value="<?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?>" <?= appointment_old('document_type') === $type ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="field">
                                <label for="document_name">Document Name</label>
                                <input id="document_name" type="text" name="document_name" placeholder="e.g. Aadhaar Card, Blood Report" value="<?= appointment_old('document_name') ?>">
                            </div>

                            <div class="field">
                                <label for="document_id">Document ID / Number</label>
                                <input id="document_id" type="text" name="document_id" placeholder="e.g. 1234-5678-9012" value="<?= appointment_old('document_id') ?>">
                            </div>

                            <div class="field full-width">
                                <label for="document">Upload Document File</label>
                                <input id="document" type="file" name="document" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx">
                                <small>Allowed: PDF, JPG, JPEG, PNG, DOC, DOCX (Max: 5MB)</small>
                            </div>

                            <div class="field full-width">
                                <label for="symptoms">Symptoms / Reason for Visit</label>
                                <textarea id="symptoms" name="symptoms" placeholder="Mention symptoms or reason for visit"><?= appointment_old('symptoms') ?></textarea>
                            </div>

                            <div class="field full-width">
                                <label for="notes">Additional Notes</label>
                                <textarea id="notes" name="notes" placeholder="Any previous reports, urgency note, or doctor instruction"><?= appointment_old('notes') ?></textarea>
                            </div>
                        </div>

                        <div class="form-footer" style="display:flex; gap:10px; flex-wrap:wrap;">
                            <a class="btn btn-light"
                               href="<?= htmlspecialchars($backUrl, ENT_QUOTES, 'UTF-8') ?>"
                               onclick="if (window.history.length > 1) { history.back(); return false; }">
                                Back
                            </a>
                            <button type="submit" class="btn btn-primary btn-submit">Book Appointment</button>
                        </div>
                    </form>
                </div>
            </section>
        </main>
    </div>
</div>

<script>
const doctorDirectory = <?= json_encode($doctorDirectory, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
const departmentSelect = document.getElementById('departmentSelect');
const doctorSelect = document.getElementById('doctorSelect');
const selectedDoctor = <?= json_encode($selectedDoctor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

function renderDoctors() {
    const department = departmentSelect.value;
    const doctors = doctorDirectory[department] || [];
    const previous = doctorSelect.dataset.selected || selectedDoctor;

    doctorSelect.innerHTML = '';

    if (!doctors.length) {
        const option = document.createElement('option');
        option.value = '';
        option.textContent = 'No doctors available';
        doctorSelect.appendChild(option);
        return;
    }

    doctors.forEach((doctor, index) => {
        const option = document.createElement('option');
        option.value = doctor;
        option.textContent = doctor;

        if (doctor === previous || (!previous && index === 0)) {
            option.selected = true;
        }

        doctorSelect.appendChild(option);
    });

    if (!doctorSelect.value && doctors.length) {
        doctorSelect.value = doctors[0];
    }
}

doctorSelect.dataset.selected = selectedDoctor;
departmentSelect.addEventListener('change', function () {
    doctorSelect.dataset.selected = '';
    renderDoctors();
});
renderDoctors();
</script>
</body>
</html>
