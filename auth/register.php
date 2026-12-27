<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/captcha.php';

function register_app_root(): string
{
    $documentRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
    $projectRoot = str_replace('\\', '/', realpath(dirname(__DIR__)) ?: dirname(__DIR__));

    if ($documentRoot !== '' && $projectRoot !== '' && stripos($projectRoot, $documentRoot) === 0) {
        $relativePath = trim(substr($projectRoot, strlen($documentRoot)), '/');
        return $relativePath === '' ? '' : '/' . $relativePath;
    }

    return '';
}

function register_url(string $path): string
{
    return register_app_root() . $path;
}

function redirectToRegister(): void
{
    header('Location: ' . register_url('/register'));
    exit;
}

function redirectToLogin(): void
{
    $_SESSION['login_mode'] = 'id';
    header('Location: ' . register_url('/login'));
    exit;
}

function patientColumnExists(mysqli $conn, string $columnName): bool
{
    $safeColumn = mysqli_real_escape_string($conn, $columnName);
    $result = mysqli_query($conn, "SHOW COLUMNS FROM patients LIKE '{$safeColumn}'");
    if (!$result) {
        return false;
    }
    $exists = mysqli_num_rows($result) > 0;
    mysqli_free_result($result);
    return $exists;
}

function register_store_old_input(array $input): void
{
    unset(
        $input['password'],
        $input['confirm_password'],
        $input['captcha_answer']
    );
    $_SESSION['register_old'] = $input;
}

function register_old(string $key, string $default = ''): string
{
    return htmlspecialchars((string) ($_SESSION['register_old'][$key] ?? $default), ENT_QUOTES, 'UTF-8');
}

function register_is_checked(string $key): bool
{
    return !empty($_SESSION['register_old'][$key]);
}

function register_clear_old_input(): void
{
    unset($_SESSION['register_old']);
}

function register_store_errors(array $errors): void
{
    $_SESSION['register_errors'] = $errors;
}

function register_get_error(string $field): string
{
    return htmlspecialchars($_SESSION['register_errors'][$field] ?? '', ENT_QUOTES, 'UTF-8');
}

function register_has_error(string $field): bool
{
    return !empty($_SESSION['register_errors'][$field]);
}

function register_clear_errors(): void
{
    unset($_SESSION['register_errors']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf_token'] ?? '', 'patient_auth')) {
        http_response_code(403);
        exit('Your registration form expired. Reload the page and try again.');
    }

    register_store_old_input($_POST);
    $errors = [];

    if (!isset($_POST['terms'])) {
        $errors['terms'] = 'You must accept Terms & Conditions.';
    }

    if (!isset($_FILES['identity_file']) || $_FILES['identity_file']['error'] !== UPLOAD_ERR_OK) {
        $errors['identity_file'] = 'Identity proof is mandatory.';
    } elseif ((int) $_FILES['identity_file']['size'] <= 0 || (int) $_FILES['identity_file']['size'] > 2 * 1024 * 1024) {
        $errors['identity_file'] = 'File must be less than 2MB.';
    } else {
        $allowedTypes = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'pdf' => 'application/pdf',
        ];
        $identityExtension = strtolower(pathinfo((string) $_FILES['identity_file']['name'], PATHINFO_EXTENSION));
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo && is_uploaded_file((string) $_FILES['identity_file']['tmp_name'])
            ? finfo_file($finfo, $_FILES['identity_file']['tmp_name'])
            : false;
        if ($finfo) {
            finfo_close($finfo);
        }

        $expectedMime = $allowedTypes[$identityExtension] ?? '';
        if ($expectedMime === '' || $mime !== $expectedMime) {
            $errors['identity_file'] = 'Only JPG, PNG or PDF allowed.';
        }
    }

    $first = trim($_POST['first_name'] ?? '');
    $middle = trim($_POST['middle_name'] ?? '');
    $last = trim($_POST['last_name'] ?? '');
    $name = trim($first . ' ' . $middle . ' ' . $last);

    if ($first === '') {
        $errors['first_name'] = 'First name is required.';
    } elseif (!preg_match('/^[A-Za-z\s]+$/', $first)) {
        $errors['first_name'] = 'First name should contain only letters.';
    }

    if ($last === '') {
        $errors['last_name'] = 'Last name is required.';
    } elseif (!preg_match('/^[A-Za-z\s]+$/', $last)) {
        $errors['last_name'] = 'Last name should contain only letters.';
    }

    $nationalityInput = trim($_POST['nationality'] ?? '');
    $nationality = $nationalityInput === 'Other'
        ? trim($_POST['other_nationality'] ?? '')
        : $nationalityInput;

    if ($nationality === '') {
        $errors['nationality'] = 'Nationality is required.';
    } elseif ($nationalityInput === 'Other' && trim($_POST['other_nationality'] ?? '') === '') {
        $errors['other_nationality'] = 'Please specify your nationality.';
    }

    $gender = trim($_POST['gender'] ?? '');
    if ($gender === '') {
        $errors['gender'] = 'Gender is required.';
    }

    $dob = trim($_POST['dob'] ?? '');
    if ($dob === '') {
        $errors['dob'] = 'Date of birth is required.';
    } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob) || strtotime($dob) === false || strtotime($dob) > time()) {
        $errors['dob'] = 'Please enter a valid date of birth.';
    }

    $countryCode = trim($_POST['country_code'] ?? '+91');
    $phoneNumber = preg_replace('/\D+/', '', trim($_POST['phone'] ?? ''));
    $phone = $countryCode . $phoneNumber;

    if ($phoneNumber === '') {
        $errors['phone'] = 'Mobile number is required.';
    } elseif (strlen($phoneNumber) < 7 || strlen($phoneNumber) > 15) {
        $errors['phone'] = 'Please enter a valid mobile number (7-15 digits).';
    }

    $email = trim($_POST['email'] ?? '');
    if ($email === '') {
        $errors['email'] = 'Email address is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    }

    $address = trim($_POST['address'] ?? '');
    if ($address === '') {
        $errors['address'] = 'Full address is required.';
    }

    $city = trim($_POST['city'] ?? '');
    if ($city === '') {
        $errors['city'] = 'City is required.';
    }

    $state = trim($_POST['state'] ?? '');
    if ($state === '') {
        $errors['state'] = 'State is required.';
    }

    $pincode = trim($_POST['pincode'] ?? '');
    if ($pincode === '') {
        $errors['pincode'] = 'PIN code is required.';
    } elseif (!preg_match('/^\d{6}$/', $pincode)) {
        $errors['pincode'] = 'PIN code must be 6 digits.';
    }

    $blood = trim($_POST['blood_group'] ?? '');
    if ($blood === '') {
        $errors['blood_group'] = 'Blood group is required.';
    }

    $marital = trim($_POST['marital_status'] ?? '');
    $occupation = trim($_POST['occupation'] ?? '');

    $emergency = preg_replace('/\D+/', '', trim($_POST['emergency_contact'] ?? ''));
    if ($emergency === '') {
        $errors['emergency_contact'] = 'Emergency contact is required.';
    } elseif (strlen($emergency) < 7 || strlen($emergency) > 15) {
        $errors['emergency_contact'] = 'Please enter a valid emergency contact number (7-15 digits).';
    }

    $identityType = trim($_POST['identity_type'] ?? '');
    if ($identityType === '') {
        $errors['identity_type'] = 'Identity proof type is required.';
    }

    $identityNumber = trim($_POST['identity_number'] ?? '');
    if ($identityNumber === '') {
        $errors['identity_number'] = 'Identity number is required.';
    } elseif (!preg_match('/^[A-Za-z0-9\-\/]{4,30}$/', $identityNumber)) {
        $errors['identity_number'] = 'Please enter a valid identity number (4-30 characters, letters, numbers, hyphen, forward slash only).';
    }

    $pass = trim($_POST['password'] ?? '');
    if ($pass === '') {
        $errors['password'] = 'Password is required.';
    } elseif (
        strlen($pass) < 8 ||
        !preg_match('/[A-Z]/', $pass) ||
        !preg_match('/[a-z]/', $pass) ||
        !preg_match('/\d/', $pass)
    ) {
        $errors['password'] = 'Password must be 8+ chars with uppercase, lowercase and number.';
    }

    $confirm = trim($_POST['confirm_password'] ?? '');
    if ($confirm === '') {
        $errors['confirm_password'] = 'Please confirm your password.';
    } elseif ($pass !== $confirm) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }

    $captcha = trim($_POST['captcha_answer'] ?? '');
    if ($captcha === '') {
        $errors['captcha'] = 'Captcha answer is required.';
    } elseif (!isset($_SESSION['captcha_answer']) || (int) $captcha !== (int) $_SESSION['captcha_answer']) {
        $errors['captcha'] = 'Invalid captcha answer.';
    }

    if (!empty($errors)) {
        register_store_errors($errors);
        redirectToRegister();
    }

    try {
        $check = mysqli_prepare($conn, 'SELECT id FROM patients WHERE email = ? OR phone = ?');
        if (!$check) {
            throw new RuntimeException('Prepare failed');
        }
        mysqli_stmt_bind_param($check, 'ss', $email, $phone);
        mysqli_stmt_execute($check);
        mysqli_stmt_store_result($check);
        if (mysqli_stmt_num_rows($check) > 0) {
            mysqli_stmt_close($check);
            $_SESSION['error'] = 'Email or Mobile already registered.';
            redirectToRegister();
        }
        mysqli_stmt_close($check);

        $uploadDir = __DIR__ . '/../uploads/identity_proofs/';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
            $_SESSION['error'] = 'Unable to prepare upload folder. Please try again.';
            redirectToRegister();
        }

        $extension = strtolower(pathinfo((string) $_FILES['identity_file']['name'], PATHINFO_EXTENSION));
        $fileName = 'ID_' . bin2hex(random_bytes(16)) . '.' . $extension;
        if (!move_uploaded_file($_FILES['identity_file']['tmp_name'], $uploadDir . $fileName)) {
            $_SESSION['error'] = 'Unable to upload identity proof. Please try again.';
            redirectToRegister();
        }

        $nextIdResult = mysqli_query($conn, "SELECT COALESCE(MAX(CAST(SUBSTRING(LOWER(ayur_id), 5) AS UNSIGNED)), 0) + 1 AS next_id FROM patients WHERE LOWER(ayur_id) REGEXP '^ayur[0-9]+$'");
        if (!$nextIdResult) {
            throw new RuntimeException('Next ID query failed');
        }
        $nextIdRow = mysqli_fetch_assoc($nextIdResult);
        mysqli_free_result($nextIdResult);
        $nextNumber = !empty($nextIdRow['next_id']) ? (int) $nextIdRow['next_id'] : 1;
        $ayurID = 'ayur' . $nextNumber;
        $hashedPassword = password_hash($pass, PASSWORD_DEFAULT);

        $statusColumn = null;
        foreach (['approval_status', 'status', 'is_approved'] as $candidateColumn) {
            if (patientColumnExists($conn, $candidateColumn)) {
                $statusColumn = $candidateColumn;
                break;
            }
        }

        $insertColumns = "ayur_id, name, nationality, gender, dob, phone, email, address, city, state, pincode,
            blood_group, marital_status, occupation, emergency_contact,
            identity_type, identity_number, identity_file, password, created_at";
        $insertValues = "?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW()";
        $paramTypes = 'sssssssssssssssssss';
        $params = [
            $ayurID,
            $name,
            $nationality,
            $gender,
            $dob,
            $phone,
            $email,
            $address,
            $city,
            $state,
            $pincode,
            $blood,
            $marital,
            $occupation,
            $emergency,
            $identityType,
            $identityNumber,
            $fileName,
            $hashedPassword,
        ];

        if ($statusColumn === 'approval_status') {
            $insertColumns .= ', approval_status';
            $insertValues .= ', ?';
            $paramTypes .= 's';
            $params[] = 'pending';
        } elseif ($statusColumn === 'status') {
            $insertColumns .= ', status';
            $insertValues .= ', ?';
            $paramTypes .= 'i';
            $params[] = 0;
        } elseif ($statusColumn === 'is_approved') {
            $insertColumns .= ', is_approved';
            $insertValues .= ', ?';
            $paramTypes .= 'i';
            $params[] = 0;
        }

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO patients ({$insertColumns}) VALUES ({$insertValues})"
        );
        if (!$stmt) {
            throw new RuntimeException('Insert prepare failed');
        }

        mysqli_stmt_bind_param($stmt, $paramTypes, ...$params);
        if (!mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            throw new RuntimeException('Insert execute failed');
        }
        mysqli_stmt_close($stmt);

        unset($_SESSION['captcha_answer'], $_SESSION['captcha_question']);
        register_clear_old_input();
        register_clear_errors();
        $_SESSION['success'] = 'Registration details sent successfully. Please wait for reception approval.';
        redirectToLogin();
    } catch (Throwable $e) {
        $_SESSION['error'] = 'Registration failed. Please try again.';
        redirectToRegister();
    }
}

$selectedNationality = $_SESSION['register_old']['nationality'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Patient Registration | AyurVedam Hospital</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="description" content="Create your AyurVedam patient account to access appointments, records and secure healthcare services.">
<meta name="keywords" content="AyurVedam registration, patient signup, hospital registration, healthcare account, identity verification">
<meta name="robots" content="index,follow">
<meta name="author" content="AyurVedam">
<link rel="canonical" href="<?= htmlspecialchars(register_url('/register'), ENT_QUOTES, 'UTF-8') ?>">
<meta property="og:type" content="website">
<meta property="og:title" content="Patient Registration | AyurVedam Hospital">
<meta property="og:description" content="Register as a patient on AyurVedam for trusted and secure healthcare services.">
<meta property="og:url" content="<?= htmlspecialchars(register_url('/register'), ENT_QUOTES, 'UTF-8') ?>">
<meta property="og:site_name" content="AyurVedam">
<meta name="twitter:card" content="summary">
<meta name="twitter:title" content="Patient Registration | AyurVedam Hospital">
<meta name="twitter:description" content="Complete your patient registration on AyurVedam with secure identity verification.">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="<?= htmlspecialchars(register_url('/assets/css/auth.css'), ENT_QUOTES, 'UTF-8') ?>">
<script>
// Real-time validation functions
function validateField(fieldName, value) {
    const errorElement = document.querySelector(`[data-error="${fieldName}"]`);
    const inputElement = document.querySelector(`[name="${fieldName}"]`);
    
    if (!errorElement || !inputElement) return;
    
    let errorMessage = '';
    
    switch(fieldName) {
        case 'first_name':
        case 'last_name':
            if (value.trim() === '') {
                errorMessage = 'This field is required.';
            } else if (!/^[A-Za-z\s]+$/.test(value)) {
                errorMessage = 'Should contain only letters.';
            }
            break;
            
        case 'email':
            if (value.trim() === '') {
                errorMessage = 'Email address is required.';
            } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
                errorMessage = 'Please enter a valid email address.';
            }
            break;
            
        case 'phone':
        case 'emergency_contact':
            const cleanPhone = value.replace(/\D/g, '');
            if (value.trim() === '') {
                errorMessage = 'Mobile number is required.';
            } else if (cleanPhone.length < 7 || cleanPhone.length > 15) {
                errorMessage = 'Please enter a valid mobile number (7-15 digits).';
            }
            break;
            
        case 'pincode':
            if (value.trim() === '') {
                errorMessage = 'PIN code is required.';
            } else if (!/^\d{6}$/.test(value)) {
                errorMessage = 'PIN code must be 6 digits.';
            }
            break;
            
        case 'password':
            if (value.trim() === '') {
                errorMessage = 'Password is required.';
            } else if (value.length < 8) {
                errorMessage = 'Password must be at least 8 characters.';
            } else if (!/[A-Z]/.test(value) || !/[a-z]/.test(value) || !/\d/.test(value)) {
                errorMessage = 'Password must contain uppercase, lowercase and number.';
            }
            break;
            
        case 'confirm_password':
            const password = document.querySelector('[name="password"]').value;
            if (value.trim() === '') {
                errorMessage = 'Please confirm your password.';
            } else if (value !== password) {
                errorMessage = 'Passwords do not match.';
            }
            break;
            
        case 'identity_number':
            if (value.trim() === '') {
                errorMessage = 'Identity number is required.';
            } else if (!/^[A-Za-z0-9\-\/]{4,30}$/.test(value)) {
                errorMessage = 'Invalid format (4-30 chars, letters, numbers, hyphen, slash only).';
            }
            break;
            
        case 'dob':
            if (value.trim() === '') {
                errorMessage = 'Date of birth is required.';
            } else if (!/^\d{4}-\d{2}-\d{2}$/.test(value) || isNaN(Date.parse(value))) {
                errorMessage = 'Please enter a valid date.';
            } else if (new Date(value) > new Date()) {
                errorMessage = 'Date of birth cannot be in the future.';
            }
            break;
    }
    
    // Update error display
    if (errorMessage) {
        errorElement.textContent = errorMessage;
        errorElement.style.display = 'flex';
        inputElement.classList.add('error');
    } else {
        errorElement.textContent = '';
        errorElement.style.display = 'none';
        inputElement.classList.remove('error');
    }
}

function toggleNationality(value) {
    const otherNationality = document.getElementById('otherNationality');
    if (!otherNationality) {
        return;
    }
    otherNationality.style.display = value === 'Other' ? 'block' : 'none';
}

function updateFileName(input) {
    const fileName = document.getElementById('fileName');
    if (!fileName) {
        return;
    }
    fileName.textContent = input.files && input.files.length ? input.files[0].name : 'No file selected';
}

function openPolicy(type) {
    const container = document.getElementById('policyContainer');
    const text = document.getElementById('policyText');

    if (!container || !text) {
        return;
    }

    if (type === 'terms') {
        text.innerHTML = `
            <h3>Terms & Conditions</h3>
            <p>By registering on AyurVedam, you agree to provide accurate and complete information.</p>
            <p><strong>Account Responsibility:</strong> You are responsible for maintaining the confidentiality of your credentials.</p>
            <p><strong>Medical Disclaimer:</strong> This platform supports care coordination and does not replace professional medical advice.</p>
            <p><strong>Identity Verification:</strong> A valid government-issued identity document is mandatory for patient registration.</p>
            <p><strong>Approvals:</strong> New registrations are reviewed by the reception team before patient ID activation.</p>
            <p><strong>Governing Law:</strong> Services are subject to applicable laws of India.</p>
        `;
    } else {
        text.innerHTML = `
            <h3>Privacy Policy</h3>
            <p>We collect personal information solely for registration, identity verification, appointments, and patient care coordination.</p>
            <p><strong>Data Usage:</strong> Contact details and identity records are used only for hospital operations and secure patient identification.</p>
            <p><strong>Data Protection:</strong> We use reasonable safeguards to protect your information against unauthorized access.</p>
            <p><strong>No Selling of Data:</strong> AyurVedam does not sell or trade your personal data.</p>
            <p><strong>User Rights:</strong> You may request corrections to inaccurate information through the hospital support desk.</p>
        `;
    }

    container.style.display = 'flex';
}

function closePolicy() {
    const container = document.getElementById('policyContainer');
    if (container) {
        container.style.display = 'none';
    }
}

document.addEventListener('DOMContentLoaded', function () {
    const nationality = document.querySelector('select[name="nationality"]');
    if (nationality) {
        toggleNationality(nationality.value);
    }
    
    // Add real-time validation listeners
    const fieldsToValidate = [
        'first_name', 'last_name', 'email', 'phone', 'emergency_contact', 
        'pincode', 'password', 'confirm_password', 'identity_number', 'dob'
    ];
    
    fieldsToValidate.forEach(fieldName => {
        const field = document.querySelector(`[name="${fieldName}"]`);
        if (field) {
            // Add error message container if it doesn't exist
            let errorContainer = field.parentNode.querySelector(`[data-error="${fieldName}"]`);
            if (!errorContainer) {
                errorContainer = document.createElement('div');
                errorContainer.setAttribute('data-error', fieldName);
                errorContainer.className = 'field-error';
                errorContainer.style.display = 'none';
                field.parentNode.appendChild(errorContainer);
            }
            
            // Add validation listeners
            field.addEventListener('input', () => validateField(fieldName, field.value));
            field.addEventListener('blur', () => validateField(fieldName, field.value));
        }
    });
    
    // Special validation for confirm password when password changes
    const passwordField = document.querySelector('[name="password"]');
    const confirmField = document.querySelector('[name="confirm_password"]');
    if (passwordField && confirmField) {
        passwordField.addEventListener('input', () => {
            validateField('password', passwordField.value);
            if (confirmField.value) {
                validateField('confirm_password', confirmField.value);
            }
        });
    }
});
</script>
</head>
<body>
<div class="auth-shell auth-shell-register">
    <section class="auth-panel">
        <div class="auth-card auth-card-register">
            <div class="auth-topbar auth-topbar-register">
                <a class="auth-back" href="<?= htmlspecialchars(register_url('/login'), ENT_QUOTES, 'UTF-8') ?>" aria-label="Back to login">
                    <i class="fa-solid fa-arrow-left"></i>
                </a>
                <div class="auth-brand auth-brand-title">
                    <h2 class="auth-title-top">Patient Registration</h2>
                </div>
            </div>

            <p class="auth-subtitle auth-subtitle-register">Create your AyurVedam patient account with verified identity details. Your request is reviewed by the reception team before the patient ID is activated.</p>
            <div class="register-inline-note">
                <strong>Before you continue</strong>
                <span>Use a valid email address, active mobile number, and a government-issued identity document. Reception approval is required before first login.</span>
            </div>

            <div class="auth-stage">
                <strong>Registration flow</strong>
                <div class="auth-stage-list">
                    <div class="auth-stage-item active">1. Submit your details</div>
                    <div class="auth-stage-item">2. Reception reviews the request</div>
                    <div class="auth-stage-item">3. Approved patients receive their Ayur ID by email</div>
                </div>
            </div>

            <?php flash_message(); ?>

            <form class="auth-form auth-form-register" method="post" enctype="multipart/form-data" autocomplete="on">
                <?= csrf_field('patient_auth') ?>
                <section class="register-section">
                    <div class="register-section-head">
                        <h3>Identity and profile</h3>
                        <p>Enter the patient details exactly as they appear on the identity proof.</p>
                    </div>

                    <div class="field-group">
                        <label class="auth-label" for="nationality">Nationality <span class="required">*</span></label>
                        <select id="nationality" name="nationality" onchange="toggleNationality(this.value)" class="<?= register_has_error('nationality') ? 'error' : '' ?>" required>
                            <option value="">Select Nationality</option>
                            <option value="Indian" <?= $selectedNationality === 'Indian' ? 'selected' : '' ?>>Indian</option>
                            <option value="Other" <?= $selectedNationality === 'Other' ? 'selected' : '' ?>>Outside India</option>
                        </select>
                        <?php if (register_has_error('nationality')): ?>
                            <div class="field-error"><?= register_get_error('nationality') ?></div>
                        <?php endif; ?>
                        <input id="otherNationality" class="auth-input register-other-nationality <?= register_has_error('other_nationality') ? 'error' : '' ?>" type="text" name="other_nationality" value="<?= register_old('other_nationality') ?>" placeholder="Enter your nationality">
                        <?php if (register_has_error('other_nationality')): ?>
                            <div class="field-error"><?= register_get_error('other_nationality') ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="field-group">
                        <label class="auth-label">Full Name <span class="required">*</span></label>
                        <div class="register-grid register-grid-3">
                            <div>
                                <input class="auth-input <?= register_has_error('first_name') ? 'error' : '' ?>" type="text" name="first_name" value="<?= register_old('first_name') ?>" placeholder="First Name" required>
                                <?php if (register_has_error('first_name')): ?>
                                    <div class="field-error"><?= register_get_error('first_name') ?></div>
                                <?php endif; ?>
                            </div>
                            <div>
                                <input class="auth-input" type="text" name="middle_name" value="<?= register_old('middle_name') ?>" placeholder="Middle Name (Optional)">
                            </div>
                            <div>
                                <input class="auth-input <?= register_has_error('last_name') ? 'error' : '' ?>" type="text" name="last_name" value="<?= register_old('last_name') ?>" placeholder="Last Name" required>
                                <?php if (register_has_error('last_name')): ?>
                                    <div class="field-error"><?= register_get_error('last_name') ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="register-grid register-grid-2">
                        <div class="field-group">
                            <label class="auth-label" for="dob">Date of Birth <span class="required">*</span></label>
                            <input class="auth-input <?= register_has_error('dob') ? 'error' : '' ?>" id="dob" type="date" name="dob" value="<?= register_old('dob') ?>" required>
                            <?php if (register_has_error('dob')): ?>
                                <div class="field-error"><?= register_get_error('dob') ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="field-group">
                            <label class="auth-label" for="gender">Gender <span class="required">*</span></label>
                            <select id="gender" name="gender" class="<?= register_has_error('gender') ? 'error' : '' ?>" required>
                                <option value="">Select</option>
                                <option value="Male" <?= register_old('gender') === 'Male' ? 'selected' : '' ?>>Male</option>
                                <option value="Female" <?= register_old('gender') === 'Female' ? 'selected' : '' ?>>Female</option>
                                <option value="Other" <?= register_old('gender') === 'Other' ? 'selected' : '' ?>>Other</option>
                            </select>
                            <?php if (register_has_error('gender')): ?>
                                <div class="field-error"><?= register_get_error('gender') ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </section>

                <section class="register-section">
                    <div class="register-section-head">
                        <h3>Contact information</h3>
                        <p>This information is used for verification, updates, and emergency communication.</p>
                    </div>

                    <div class="register-grid register-grid-2">
                        <div class="field-group">
                            <label class="auth-label">Mobile Number <span class="required">*</span></label>
                            <div class="mobile-group">
                                <select name="country_code">
                                    <option value="+91" <?= register_old('country_code', '+91') === '+91' ? 'selected' : '' ?>>+91</option>
                                    <option value="+1" <?= register_old('country_code') === '+1' ? 'selected' : '' ?>>+1</option>
                                    <option value="+44" <?= register_old('country_code') === '+44' ? 'selected' : '' ?>>+44</option>
                                </select>
                                <input class="auth-input <?= register_has_error('phone') ? 'error' : '' ?>" type="text" name="phone" value="<?= register_old('phone') ?>" placeholder="Enter mobile number" maxlength="15" required>
                            </div>
                            <?php if (register_has_error('phone')): ?>
                                <div class="field-error"><?= register_get_error('phone') ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="field-group">
                            <label class="auth-label" for="email">Email Address <span class="required">*</span></label>
                            <input class="auth-input <?= register_has_error('email') ? 'error' : '' ?>" id="email" type="email" name="email" value="<?= register_old('email') ?>" placeholder="example@domain.com" required>
                            <?php if (register_has_error('email')): ?>
                                <div class="field-error"><?= register_get_error('email') ?></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="register-grid register-grid-2">
                        <div class="field-group">
                            <label class="auth-label" for="emergency_contact">Emergency Contact <span class="required">*</span></label>
                            <input class="auth-input <?= register_has_error('emergency_contact') ? 'error' : '' ?>" id="emergency_contact" type="text" name="emergency_contact" value="<?= register_old('emergency_contact') ?>" placeholder="Emergency mobile number" maxlength="15" required>
                            <?php if (register_has_error('emergency_contact')): ?>
                                <div class="field-error"><?= register_get_error('emergency_contact') ?></div>
                            <?php endif; ?>
                        </div>
                        <div>
                            <label class="auth-label" for="marital_status">Marital Status</label>
                            <select id="marital_status" name="marital_status">
                                <option value="">Select</option>
                                <option value="Single" <?= register_old('marital_status') === 'Single' ? 'selected' : '' ?>>Single</option>
                                <option value="Married" <?= register_old('marital_status') === 'Married' ? 'selected' : '' ?>>Married</option>
                                <option value="Widowed" <?= register_old('marital_status') === 'Widowed' ? 'selected' : '' ?>>Widowed</option>
                            </select>
                        </div>
                    </div>

                    <div class="field-group">
                        <label class="auth-label" for="occupation">Occupation</label>
                        <input class="auth-input" id="occupation" type="text" name="occupation" value="<?= register_old('occupation') ?>" placeholder="Your occupation">
                    </div>

                    <div class="field-group">
                        <label class="auth-label" for="address">Full Address <span class="required">*</span></label>
                        <textarea id="address" name="address" rows="4" placeholder="House/Flat, Street, Landmark" class="<?= register_has_error('address') ? 'error' : '' ?>" required><?= register_old('address') ?></textarea>
                        <?php if (register_has_error('address')): ?>
                            <div class="field-error"><?= register_get_error('address') ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="register-grid register-grid-3">
                        <div class="field-group">
                            <input class="auth-input <?= register_has_error('city') ? 'error' : '' ?>" type="text" name="city" value="<?= register_old('city') ?>" placeholder="City" required>
                            <?php if (register_has_error('city')): ?>
                                <div class="field-error"><?= register_get_error('city') ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="field-group">
                            <input class="auth-input <?= register_has_error('state') ? 'error' : '' ?>" type="text" name="state" value="<?= register_old('state') ?>" placeholder="State" required>
                            <?php if (register_has_error('state')): ?>
                                <div class="field-error"><?= register_get_error('state') ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="field-group">
                            <input class="auth-input <?= register_has_error('pincode') ? 'error' : '' ?>" type="text" name="pincode" value="<?= register_old('pincode') ?>" placeholder="PIN Code" maxlength="10" required>
                            <?php if (register_has_error('pincode')): ?>
                                <div class="field-error"><?= register_get_error('pincode') ?></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="field-group">
                        <label class="auth-label" for="blood_group">Blood Group <span class="required">*</span></label>
                        <select id="blood_group" name="blood_group" class="<?= register_has_error('blood_group') ? 'error' : '' ?>" required>
                            <option value="">Select</option>
                            <?php foreach (['A+', 'B+', 'O+', 'AB+', 'A-', 'B-', 'O-', 'AB-', 'Not Known'] as $group): ?>
                                <option value="<?= htmlspecialchars($group, ENT_QUOTES, 'UTF-8') ?>" <?= register_old('blood_group') === $group ? 'selected' : '' ?>><?= htmlspecialchars($group, ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (register_has_error('blood_group')): ?>
                            <div class="field-error"><?= register_get_error('blood_group') ?></div>
                        <?php endif; ?>
                    </div>
                </section>

                <section class="register-section">
                    <div class="register-section-head">
                        <h3>Verification and security</h3>
                        <p>Upload a valid identity proof and create a secure password for your account.</p>
                    </div>

                    <div class="register-grid register-grid-2">
                        <div class="field-group">
                            <label class="auth-label" for="identity_type">Identity Proof Type <span class="required">*</span></label>
                            <select id="identity_type" name="identity_type" class="<?= register_has_error('identity_type') ? 'error' : '' ?>" required>
                                <option value="">Select ID</option>
                                <?php foreach (['Aadhaar Card', 'PAN Card', 'Voter ID', 'Passport', 'Driving License'] as $proof): ?>
                                    <option value="<?= htmlspecialchars($proof, ENT_QUOTES, 'UTF-8') ?>" <?= register_old('identity_type') === $proof ? 'selected' : '' ?>><?= htmlspecialchars($proof, ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (register_has_error('identity_type')): ?>
                                <div class="field-error"><?= register_get_error('identity_type') ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="field-group">
                            <label class="auth-label" for="identity_number">Identity Number <span class="required">*</span></label>
                            <input class="auth-input <?= register_has_error('identity_number') ? 'error' : '' ?>" id="identity_number" type="text" name="identity_number" value="<?= register_old('identity_number') ?>" placeholder="Enter ID number" required>
                            <?php if (register_has_error('identity_number')): ?>
                                <div class="field-error"><?= register_get_error('identity_number') ?></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="field-group">
                        <div class="file-upload register-file-upload <?= register_has_error('identity_file') ? 'error' : '' ?>">
                            <div class="file-upload-copy">
                                <strong>Upload identity document</strong>
                                <span>Accepted formats: JPG, PNG, PDF. Maximum size: 2MB.</span>
                            </div>
                            <label for="identity_file">Choose File</label>
                            <span id="fileName" class="file-name">No file selected</span>
                        </div>
                        <input type="file" id="identity_file" name="identity_file" accept=".jpg,.jpeg,.png,.pdf" onchange="updateFileName(this)" required>
                        <?php if (register_has_error('identity_file')): ?>
                            <div class="field-error"><?= register_get_error('identity_file') ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="register-grid register-grid-2">
                        <div class="field-group">
                            <label class="auth-label" for="password">Password <span class="required">*</span></label>
                            <input class="auth-input <?= register_has_error('password') ? 'error' : '' ?>" id="password" type="password" name="password" placeholder="Min 8 chars, uppercase, lowercase, number" required>
                            <?php if (register_has_error('password')): ?>
                                <div class="field-error"><?= register_get_error('password') ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="field-group">
                            <label class="auth-label" for="confirm_password">Confirm Password <span class="required">*</span></label>
                            <input class="auth-input <?= register_has_error('confirm_password') ? 'error' : '' ?>" id="confirm_password" type="password" name="confirm_password" placeholder="Re-enter your password" required>
                            <?php if (register_has_error('confirm_password')): ?>
                                <div class="field-error"><?= register_get_error('confirm_password') ?></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="field-group">
                        <div class="captcha-box"><?= htmlspecialchars((string) ($_SESSION['captcha_question'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                        <input class="auth-input <?= register_has_error('captcha') ? 'error' : '' ?>" type="text" name="captcha_answer" placeholder="Enter captcha answer" required>
                        <?php if (register_has_error('captcha')): ?>
                            <div class="field-error"><?= register_get_error('captcha') ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="field-group">
                        <div class="terms-box register-terms-box <?= register_has_error('terms') ? 'error' : '' ?>">
                            <label class="terms-label">
                                <input type="checkbox" name="terms" <?= register_is_checked('terms') ? 'checked' : '' ?> required>
                                <span>I agree to the <a href="javascript:void(0)" onclick="openPolicy('terms')" class="policy-link">Terms &amp; Conditions</a> and <a href="javascript:void(0)" onclick="openPolicy('privacy')" class="policy-link">Privacy Policy</a>.</span>
                            </label>
                        </div>
                        <?php if (register_has_error('terms')): ?>
                            <div class="field-error"><?= register_get_error('terms') ?></div>
                        <?php endif; ?>
                    </div>

                    <button class="auth-button" type="submit">Submit Registration Request</button>
                </section>
            </form>

            <div class="auth-links auth-links-register">
                <span>Already have an account? <a href="<?= htmlspecialchars(register_url('/login'), ENT_QUOTES, 'UTF-8') ?>">Login</a></span>
                <span>Approval updates will be sent to your registered email address.</span>
            </div>
        </div>
    </section>

</div>

<div id="policyContainer" class="policy-container">
    <div class="policy-content">
        <button class="close-btn" type="button" onclick="closePolicy()" aria-label="Close policy modal">&times;</button>
        <div id="policyText"></div>
    </div>
</div>
</body>
</html>
