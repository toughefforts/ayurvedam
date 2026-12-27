<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/csrf.php';

$success = '';
$error = '';
$csrfToken = csrf_token('public_forms');

const ORGAN_MIN_AGE = 18;
const ORGAN_MAX_AGE = 65;
const BLOOD_MIN_AGE = 18;
const BLOOD_MAX_AGE = 65;

function clean(string $value): string
{
    return htmlspecialchars(trim($value), ENT_QUOTES, 'UTF-8');
}

function post(string $key, string $default = ''): string
{
    return isset($_POST[$key]) ? clean((string) $_POST[$key]) : $default;
}

function generateID(string $prefix): string
{
    return $prefix . strtoupper(uniqid());
}

function calculateAge(string $dob): int
{
    if ($dob === '') {
        return 0;
    }

    try {
        return date_diff(date_create($dob), date_create('today'))->y;
    } catch (Throwable $e) {
        return 0;
    }
}

function isValidIndianMobile(string $mobile): bool
{
    $digits = preg_replace('/\D+/', '', $mobile);
    if ($digits === null) {
        return false;
    }

    return (bool) preg_match('/^[6-9]\d{9}$/', $digits);
}

function calculateBmi(string $heightCm, string $weightKg): ?float
{
    $height = (float) $heightCm;
    $weight = (float) $weightKg;

    if ($height <= 0 || $weight <= 0) {
        return null;
    }

    $meters = $height / 100;
    if ($meters <= 0) {
        return null;
    }

    return round($weight / ($meters * $meters), 2);
}

function ensureUploadDir(string $dir): bool
{
    if (is_dir($dir)) {
        return true;
    }

    return mkdir($dir, 0775, true);
}

function saveUpload(string $field, string $uploadDir): string
{
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
        return '';
    }

    $file = $_FILES[$field];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return '';
    }

    $tmpName = (string) ($file['tmp_name'] ?? '');
    $original = (string) ($file['name'] ?? '');
    if ($tmpName === '' || $original === '' || !is_uploaded_file($tmpName)) {
        return '';
    }

    if ((int) ($file['size'] ?? 0) <= 0 || (int) $file['size'] > 5 * 1024 * 1024) {
        return '';
    }

    $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    $allowedTypes = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'pdf' => 'application/pdf',
    ];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? finfo_file($finfo, $tmpName) : false;
    if ($finfo) {
        finfo_close($finfo);
    }

    if (!isset($allowedTypes[$extension]) || $mime !== $allowedTypes[$extension] || ($field === 'photo' && $extension === 'pdf')) {
        return '';
    }

    $targetName = 'donation_' . bin2hex(random_bytes(16)) . '.' . $extension;
    $targetPath = rtrim($uploadDir, '/\\') . DIRECTORY_SEPARATOR . $targetName;

    if (!move_uploaded_file($tmpName, $targetPath)) {
        return '';
    }

    return 'assets/uploads/' . $targetName;
}

function bindAndExecute(mysqli_stmt $stmt, array $params): bool
{
    $types = '';
    foreach ($params as $param) {
        if (is_int($param)) {
            $types .= 'i';
        } elseif (is_float($param)) {
            $types .= 'd';
        } else {
            $types .= 's';
        }
    }

    $refs = [];
    foreach ($params as $key => $value) {
        $refs[$key] = $value;
    }

    $bindArgs = [$types];
    foreach ($refs as $key => &$value) {
        $bindArgs[] = &$value;
    }

    call_user_func_array([$stmt, 'bind_param'], $bindArgs);

    return $stmt->execute();
}

function makePlaceholders(int $count): string
{
    if ($count <= 0) {
        return '';
    }

    return implode(',', array_fill(0, $count, '?'));
}

$organTermsFile = __DIR__ . '/terms_organ.php';
$bloodTermsFile = __DIR__ . '/terms_blood.php';
$organTermsHtml = file_exists($organTermsFile)
    ? (string) file_get_contents($organTermsFile)
    : '<p>Organ terms are currently unavailable.</p>';
$bloodTermsHtml = file_exists($bloodTermsFile)
    ? (string) file_get_contents($bloodTermsFile)
    : '<p>Blood terms are currently unavailable.</p>';
$requestedType = strtolower((string) ($_GET['type'] ?? ''));
$initialTab = in_array($requestedType, ['organ', 'blood'], true) ? $requestedType : 'organ';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf_token'] ?? '', 'public_forms')) {
        http_response_code(403);
        exit('Your donation form expired. Reload the page and try again.');
    }

    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $uploadDir = __DIR__ . '/../assets/uploads';
    $initialTab = post('form_type') === 'blood' ? 'blood' : 'organ';

    if (!ensureUploadDir($uploadDir)) {
        $error = 'Upload directory is not writable.';
    } elseif (post('form_type') === 'organ') {
        if (!isset($_POST['organ_terms_read'])) {
            $error = 'Please read and accept organ donation terms and conditions.';
        }

        if ($error === '') {
            $registration_id = generateID('ORG-');
            $age = calculateAge(post('dob'));
            $bmi = calculateBmi(post('height'), post('weight'));
            $organs = isset($_POST['organs']) && is_array($_POST['organs'])
                ? implode(',', array_map('clean', $_POST['organs']))
                : '';
            $mobile = post('mobile');
            $altMobile = post('alt_mobile');
            $nomineeContact = post('nominee_contact');

            if ($age < ORGAN_MIN_AGE || $age > ORGAN_MAX_AGE) {
                $error = 'Organ donor age must be between ' . ORGAN_MIN_AGE . ' and ' . ORGAN_MAX_AGE . ' years.';
            } elseif (!isValidIndianMobile($mobile)) {
                $error = 'Please enter a valid 10-digit mobile number.';
            } elseif ($altMobile !== '' && !isValidIndianMobile($altMobile)) {
                $error = 'Please enter a valid alternate mobile number.';
            } elseif ($nomineeContact !== '' && !isValidIndianMobile($nomineeContact)) {
                $error = 'Please enter a valid nominee contact number.';
            }

            $id_proof = '';
            $photo = '';
            if ($error === '') {
                $id_proof = saveUpload('id_proof', $uploadDir);
                $photo = saveUpload('photo', $uploadDir);
            }

            $params = [
                $registration_id,
                post('full_name'), post('parent_name'), post('dob'), $age, post('gender'), post('marital_status'), post('nationality'),
                post('govt_id'), $id_proof, $photo, $mobile, $altMobile, post('email'), post('occupation'), post('education'),
                post('permanent_address'), post('current_address'), post('city'), post('district'), post('state'), post('pincode'), post('country'),
                post('height'), post('weight'), $bmi ?? '', post('blood_group'), post('smoker'), post('alcohol'),
                isset($_POST['diabetes']) ? 'Yes' : 'No',
                isset($_POST['hypertension']) ? 'Yes' : 'No',
                isset($_POST['cancer']) ? 'Yes' : 'No',
                isset($_POST['hiv']) ? 'Yes' : 'No',
                isset($_POST['hepatitis']) ? 'Yes' : 'No',
                isset($_POST['tuberculosis']) ? 'Yes' : 'No',
                isset($_POST['heart_disease']) ? 'Yes' : 'No',
                isset($_POST['kidney_disease']) ? 'Yes' : 'No',
                post('genetic_disorder'), post('infectious_disease'), post('transplant_history'), post('surgeries'), post('medications'), post('allergies'), post('physician'), post('hospital'),
                $organs, post('donation_type'), post('nominee_name'), post('nominee_relation'), $nomineeContact, post('nominee_address'),
                post('witness1'), post('witness2'), isset($_POST['consent']) ? 1 : 0, isset($_POST['legal_understanding']) ? 1 : 0, post('signature'), post('place'), $ip,
            ];

            $sql = "INSERT INTO organ_donations
(registration_id,full_name,parent_name,dob,age,gender,marital_status,nationality,
govt_id,id_proof,photo,mobile,alt_mobile,email,occupation,education,
permanent_address,current_address,city,district,state,pincode,country,
height,weight,bmi,blood_group,smoker,alcohol,
diabetes,hypertension,cancer,hiv,hepatitis,tuberculosis,heart_disease,kidney_disease,
genetic_disorder,infectious_disease,transplant_history,surgeries,medications,allergies,physician,hospital,
organs,donation_type,nominee_name,nominee_relation,nominee_contact,nominee_address,
witness1,witness2,consent,legal_understanding,signature,place,ip_address)
VALUES (" . makePlaceholders(count($params)) . ")";

            $stmt = $conn->prepare($sql);

            if (!$stmt) {
                $error = 'Database prepare failed for organ form.';
            } else {
                if (bindAndExecute($stmt, $params)) {
                    $success = 'Your details are submitted successfully. Registration ID: ' . $registration_id;
                } else {
                    $error = 'Database Error while saving organ form.';
                }

                $stmt->close();
            }
        }
    } elseif (post('form_type') === 'blood') {
        if (!isset($_POST['blood_terms_read'])) {
            $error = 'Please read and accept blood donation terms and conditions.';
        }

        if ($error === '') {
            $donor_id = generateID('BLD-');
            $age = calculateAge(post('b_dob'));
            $bmi = calculateBmi(post('b_height'), post('b_weight'));
            $bloodMobile = post('b_mobile');
            $emergencyContact = post('emergency_contact');

            if ($age < BLOOD_MIN_AGE || $age > BLOOD_MAX_AGE) {
                $error = 'Blood donor age must be between ' . BLOOD_MIN_AGE . ' and ' . BLOOD_MAX_AGE . ' years.';
            } elseif (!isValidIndianMobile($bloodMobile)) {
                $error = 'Please enter a valid 10-digit mobile number.';
            } elseif ($emergencyContact !== '' && !isValidIndianMobile($emergencyContact)) {
                $error = 'Please enter a valid emergency contact number.';
            }

            if ($error === '') {
                $params = [
                    $donor_id, post('b_full_name'), post('b_dob'), $age, post('b_gender'), post('b_blood_group'), post('b_weight'), post('b_height'), $bmi ?? '', $bloodMobile, post('b_email'), post('b_occupation'), post('b_address'),
                    post('last_donation'), post('medication'), post('tattoo'), post('vaccination_date'), post('travel'), post('malaria'), post('jaundice'), post('hiv_risk'), post('pregnancy'), post('surgery'), post('covid'),
                    post('hemoglobin'), post('blood_pressure'), post('pulse'), post('temperature'),
                    post('donor_type'), post('donation_component'), post('preferred_date'), post('preferred_time'), post('donation_center'), post('emergency_available'),
                    post('emergency_name'), post('emergency_relation'), $emergencyContact,
                    isset($_POST['b_consent']) ? 1 : 0, isset($_POST['testing_agree']) ? 1 : 0, post('b_signature'),
                ];

                $sql = "INSERT INTO blood_donations
(donor_id,full_name,dob,age,gender,blood_group,weight,height,bmi,mobile,email,occupation,address,
last_donation,medication,tattoo,vaccination_date,travel,malaria,jaundice,hiv_risk,pregnancy,surgery,covid,
hemoglobin,blood_pressure,pulse,temperature,
donor_type,donation_component,preferred_date,preferred_time,donation_center,emergency_available,
emergency_name,emergency_relation,emergency_contact,
consent,testing_agree,signature)
VALUES (" . makePlaceholders(count($params)) . ")";

                $stmt = $conn->prepare($sql);

                if (!$stmt) {
                    $error = 'Database prepare failed for blood form.';
                } else {
                    if (bindAndExecute($stmt, $params)) {
                        $success = 'Your details are submitted successfully. Donor ID: ' . $donor_id;
                    } else {
                        $error = 'Database Error while saving blood form.';
                    }

                    $stmt->close();
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
     <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <title>Donation Form</title>
    <style>
:root{
    --bg1:#f8fbff;
    --bg2:#e7f0ff;
    --bg3:#dfe9ff;
    --surface:#ffffff;
    --surface-alt:#f8fbff;
    --text:#1f2937;
    --muted:#6b7280;
    --line:#dbe4f0;
    --brand:#c62828;
    --brand-2:#e53935;
    --ok-bg:#e6f9f0;
    --ok-text:#0f5132;
    --ok-line:#badbcc;
    --err-bg:#fdecea;
    --err-text:#842029;
    --err-line:#f5c2c7;
    --danger:#dc2626;
    --blue:#1565c0;
    --blue-2:#0d47a1;
    --ring:0 0 0 4px rgba(198,40,40,.12);
    --shadow-sm:0 8px 20px rgba(15,23,42,.08);
    --shadow-md:0 18px 42px rgba(15,23,42,.12);
    --shadow-lg:0 24px 60px rgba(15,23,42,.28);
}
* { margin:0; padding:0; box-sizing:border-box; font-family:'Poppins',sans-serif; }
html { scroll-behavior:smooth; }
body {
    background:
        radial-gradient(1200px 500px at 15% -10%, rgba(255,255,255,.9), transparent 60%),
        linear-gradient(145deg,var(--bg1),var(--bg2) 60%,var(--bg3));
    padding:30px;
    color:var(--text);
    line-height:1.45;
}
.wrapper {
    max-width:1280px;
    margin:auto;
    background:var(--surface);
    padding:42px;
    border-radius:22px;
    box-shadow:var(--shadow-md);
    border:1px solid rgba(219,228,240,.8);
}
.top-bar{
    display:flex;
    align-items:center;
    justify-content:flex-start;
    margin-bottom:8px;
}
.back-btn{
    width:44px;
    height:44px;
    border:1px solid #cfdcee;
    border-radius:999px;
    background:linear-gradient(145deg,#ffffff,#eef4ff);
    color:#1e3a5f;
    line-height:1;
    cursor:pointer;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    box-shadow:0 8px 20px rgba(21, 56, 94, 0.14);
    transition:transform .2s ease, box-shadow .2s ease, background .2s ease, color .2s ease;
}
.back-icon{
    font-style:normal;
    font-weight:800;
    font-size:26px;
    line-height:1;
}
.back-btn:hover{
    background:linear-gradient(145deg,#f7fbff,#e3eeff);
    color:#0f2f52;
    transform:translateY(-2px);
    box-shadow:0 12px 24px rgba(21, 56, 94, 0.2);
}
.back-btn:active{
    transform:translateY(0);
    box-shadow:0 6px 14px rgba(21, 56, 94, 0.16);
}
.back-btn:focus-visible{
    outline:none;
    box-shadow:0 0 0 4px rgba(59,130,246,.2), 0 10px 22px rgba(21,56,94,.16);
}
h2 {
    text-align:center;
    font-size:clamp(1.7rem, 1.3rem + 1.5vw, 2.2rem);
    font-weight:700;
    margin-bottom:10px;
    color:#0f172a;
    letter-spacing:.2px;
}
p { margin-bottom:15px; font-size:14px; }
.required { color:var(--danger); font-weight:700; }
.asterisk{ color:var(--danger); font-weight:700; }
.tabs {
    display:flex;
    gap:12px;
    margin:20px 0 30px;
    background:#f2f6fd;
    border:1px solid #d8e1f0;
    border-radius:14px;
    padding:8px;
}
.tabs button {
    flex:1;
    padding:13px 16px;
    border:none;
    border-radius:10px;
    font-weight:600;
    font-size:15px;
    cursor:pointer;
    background:transparent;
    color:#374151;
    transition:all .2s ease;
}
.tabs button:hover { background:#e7eef8; transform:translateY(-1px); }
.tabs button.active {
    background:linear-gradient(135deg,var(--brand),var(--brand-2));
    color:#fff;
    box-shadow:0 8px 18px rgba(198,40,40,0.28);
}
form { animation:fadeIn 0.4s ease-in-out; }
.hidden { display:none; }
@keyframes fadeIn { from{opacity:0;transform:translateY(10px);} to{opacity:1;transform:translateY(0);} }
.section {
    margin-bottom:24px;
    padding:24px;
    background:linear-gradient(180deg,#fbfdff,var(--surface-alt));
    border-radius:16px;
    border:1px solid var(--line);
    box-shadow:var(--shadow-sm);
}
.section h3 {
    margin-bottom:18px;
    font-size:18px;
    font-weight:700;
    color:var(--brand);
    border-left:4px solid var(--brand);
    padding-left:12px;
}
.section h4 { margin:15px 0 10px; font-size:15px; font-weight:600; color:#334155; }
.row { display:flex; gap:16px; margin-bottom:16px; }
.row input, .row select, .row textarea { flex:1; }
input, select, textarea {
    width:100%;
    padding:12px 14px;
    border-radius:12px;
    border:1px solid #c7d3e4;
    font-size:14px;
    background:#fff;
    color:#0f172a;
    transition:border-color .2s ease, box-shadow .2s ease, background-color .2s ease;
}
textarea { min-height:110px; resize:vertical; }
input::placeholder, textarea::placeholder { color:#9ca3af; }
input:hover, select:hover, textarea:hover { border-color:#9fb4d3; }
input:focus, select:focus, textarea:focus { outline:none; border-color:var(--brand); box-shadow:var(--ring); }
input[type="file"] { padding:10px; background:#f8fafc; cursor:pointer; border-style:dashed; }
.checkbox-group { display:flex; flex-wrap:wrap; gap:18px; margin-top:10px; }
.checkbox-group label, .section label {
    display:flex;
    align-items:center;
    gap:8px;
    font-size:14px;
    cursor:pointer;
    color:#0f172a;
}
input[type="checkbox"], input[type="radio"] { width:auto; accent-color:var(--brand); cursor:pointer; }
.section label input { margin-right:6px; }
.submit-btn {
    display:inline-block;
    background:linear-gradient(135deg,var(--brand),var(--brand-2));
    color:#fff;
    padding:13px 28px;
    border:none;
    border-radius:999px;
    font-size:15px;
    font-weight:700;
    letter-spacing:.2px;
    cursor:pointer;
    transition:transform .2s ease, box-shadow .2s ease, filter .2s ease;
    box-shadow:0 10px 24px rgba(229,57,53,0.28);
}
.submit-btn:hover { transform:translateY(-2px); box-shadow:0 14px 28px rgba(229,57,53,0.38); filter:saturate(1.05); }
.submit-btn:active { transform:translateY(0); }
.alert { padding:14px 20px; border-radius:10px; border:1px solid transparent; margin-bottom:20px; font-size:14px; font-weight:500; }
.alert-success { background:var(--ok-bg); color:var(--ok-text); border-color:var(--ok-line); }
.alert-error { background:var(--err-bg); color:var(--err-text); border-color:var(--err-line); }
input[readonly] { background:#f1f5f9; cursor:not-allowed; }
small { font-size:12px; color:#6b7280; }
.terms-link{
    color:var(--blue);
    text-decoration:none;
    font-weight:600;
    display:inline-block;
    margin:8px 0 12px;
    border-bottom:2px solid rgba(21,101,192,.2);
    padding-bottom:2px;
    transition:all .2s ease;
}
.terms-link:hover{
    color:var(--blue-2);
    border-bottom-color:rgba(13,71,161,.5);
}
.terms-modal{
    position:fixed;
    inset:0;
    background:rgba(15,23,42,.5);
    backdrop-filter: blur(2px);
    display:none;
    align-items:flex-start;
    justify-content:center;
    z-index:9999;
    padding:20px 14px;
}
.terms-modal.show{
    display:flex;
    animation:fadeIn .2s ease;
}
.terms-dialog{
    width:min(980px,100%);
    max-height:90vh;
    overflow:auto;
    background:#fff;
    border-radius:18px;
    border:1px solid #dbe4f0;
    box-shadow:var(--shadow-lg);
    transform:translateY(12px) scale(.98);
    opacity:.98;
    animation:termsPop .22s ease forwards;
}
@keyframes termsPop{
    to{
        transform:translateY(0) scale(1);
        opacity:1;
    }
}
.terms-head{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    padding:16px 18px;
    border-bottom:1px solid #e2e8f0;
    position:sticky;
    top:0;
    background:linear-gradient(180deg,#ffffff,#f5f9ff);
    z-index:1;
}
.terms-head h3{
    margin:0;
    font-size:20px;
    color:#0f172a;
    letter-spacing:.2px;
}
.terms-close{
    border:1px solid #cfd8e3;
    background:#eef2f7;
    color:#0f172a;
    border-radius:10px;
    padding:8px 14px;
    cursor:pointer;
    font-weight:600;
    transition:all .2s ease;
}
.terms-close:hover{
    background:#dde6f2;
    transform:translateY(-1px);
}
.terms-body{
    padding:18px;
    color:#334155;
    line-height:1.7;
    font-size:15px;
    background:linear-gradient(180deg,#fff,#fbfdff);
}
.terms-body ul{
    margin:10px 0 0 18px;
}
.terms-body li{
    margin-bottom:10px;
    padding-left:2px;
}
.terms-body p{
    margin:0;
    color:#334155;
}
.terms-dialog::-webkit-scrollbar{
    width:10px;
}
.terms-dialog::-webkit-scrollbar-track{
    background:#eef3fa;
    border-radius:999px;
}
.terms-dialog::-webkit-scrollbar-thumb{
    background:#c5d2e6;
    border-radius:999px;
}
.terms-dialog::-webkit-scrollbar-thumb:hover{
    background:#9db2d2;
}
@media(max-width:1024px){
    body{ padding:20px; }
    .wrapper{ padding:28px; }
}
@media(max-width:768px){
    .row{ flex-direction:column; }
    .tabs{ flex-direction:column; }
    .tabs button{ border-radius:10px; }
    .terms-head h3{ font-size:18px; }
    .terms-dialog{ border-radius:14px; }
    .section{ padding:18px; }
}
    </style>
</head>
<body>
<div class="wrapper">
    <div class="top-bar">
        <button type="button" class="back-btn" id="backBtn" aria-label="Go Back"><i class="fa-solid fa-left-long back-icon" aria-hidden="true"></i></button>
    </div>
    <h2>Donation Registration Form</h2>
    <p><span class="required">*</span> Compulsory Fields</p>

    <?php if ($success): ?>
        <div class="alert alert-success" role="alert"><?= $success ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-error" role="alert"><?= $error ?></div>
    <?php endif; ?>

    <div class="tabs">
        <button type="button" id="organBtn" class="active">Organ Donation</button>
        <button type="button" id="bloodBtn">Blood Donation</button>
    </div>

    <form id="organForm" method="POST" enctype="multipart/form-data">
        <?= csrf_field('public_forms') ?>
        <?= csrf_field('public_forms') ?>
        <input type="hidden" name="form_type" value="organ">

        <div class="section">
            <h3>1. Personal Identification</h3>
            <div class="row">
                <input type="text" name="full_name" placeholder="Full Name (as per Govt ID) *" required>
                <input type="text" name="parent_name" placeholder="Father's / Mother's Name *" required>
            </div>
            <div class="row">
                <input type="date" name="dob" id="dob" required>
                <input type="text" id="age" placeholder="Age (Auto)" readonly>
            </div>
            <div class="row">
                <select name="gender" required>
                    <option value="">Gender *</option>
                    <option>Male</option>
                    <option>Female</option>
                    <option>Other</option>
                </select>
                <select name="marital_status">
                    <option>Single</option>
                    <option>Married</option>
                    <option>Divorced</option>
                    <option>Widowed</option>
                </select>
            </div>
            <div class="row">
                <input type="text" name="nationality" placeholder="Nationality *" required>
                <input type="text" name="govt_id" placeholder="Aadhaar / Passport / DL *" required>
            </div>
            <div class="row">
                <input type="file" name="id_proof" required>
                <input type="file" name="photo" required>
            </div>
            <div class="row">
                <input type="tel" name="mobile" placeholder="Mobile No *" pattern="[6-9][0-9]{9}" maxlength="10" inputmode="numeric" required>
                <input type="tel" name="alt_mobile" placeholder="Alternate Contact" pattern="[6-9][0-9]{9}" maxlength="10" inputmode="numeric">
            </div>
            <div class="row">
                <input type="email" name="email" placeholder="Email Address *" required>
                <input type="text" name="occupation" placeholder="Occupation">
            </div>
            <input type="text" name="education" placeholder="Education Qualification">
        </div>

        <div class="section">
            <h3>2. Address Details</h3>
            <textarea name="permanent_address" id="permanentAddress" placeholder="Permanent Address *" required></textarea>
            <label><input type="checkbox" id="sameAddress"> Current Address same as Permanent</label>
            <textarea name="current_address" id="currentAddress" placeholder="Current Address"></textarea>
            <div class="row">
                <input type="text" name="city" placeholder="City *" required>
                <input type="text" name="district" placeholder="District *" required>
            </div>
            <div class="row">
                <input type="text" name="state" placeholder="State *" required>
                <input type="text" name="pincode" placeholder="PIN Code *" required>
            </div>
            <input type="text" name="country" placeholder="Country *" required>
        </div>

        <div class="section">
            <h3>3. Medical History and Health Screening</h3>
            <div class="row">
                <input type="number" name="height" id="height" placeholder="Height (cm) *" required>
                <input type="number" name="weight" id="weight" placeholder="Weight (kg) *" required>
            </div>
            <div class="row">
                <select name="blood_group" required>
                    <option value="">Blood Group *</option>
                    <option>A+</option><option>A-</option>
                    <option>B+</option><option>B-</option>
                    <option>O+</option><option>O-</option>
                    <option>AB+</option><option>AB-</option>
                </select>
                <input type="text" id="bmi" placeholder="BMI (Auto)" readonly>
            </div>
            <div class="row">
                <label>Do you smoke?</label>
                <label><input type="radio" name="smoker" value="Yes"> Yes</label>
                <label><input type="radio" name="smoker" value="No"> No</label>
            </div>
            <div class="row">
                <label>Do you consume alcohol?</label>
                <label><input type="radio" name="alcohol" value="Yes"> Yes</label>
                <label><input type="radio" name="alcohol" value="No"> No</label>
            </div>
            <h4>History Of:</h4>
            <div class="checkbox-group">
                <label><input type="checkbox" name="diabetes" value="Yes"> Diabetes</label>
                <label><input type="checkbox" name="hypertension" value="Yes"> Hypertension</label>
                <label><input type="checkbox" name="cancer" value="Yes"> Cancer</label>
                <label><input type="checkbox" name="hiv" value="Yes"> HIV/AIDS</label>
                <label><input type="checkbox" name="hepatitis" value="Yes"> Hepatitis B/C</label>
                <label><input type="checkbox" name="tuberculosis" value="Yes"> Tuberculosis</label>
                <label><input type="checkbox" name="heart_disease" value="Yes"> Heart Disease</label>
                <label><input type="checkbox" name="kidney_disease" value="Yes"> Kidney Disease</label>
            </div>
            <textarea name="genetic_disorder" placeholder="Any genetic disorders?"></textarea>
            <textarea name="infectious_disease" placeholder="Any infectious disease?"></textarea>
            <textarea name="transplant_history" placeholder="Past organ transplant history?"></textarea>
            <textarea name="surgeries" placeholder="Major surgeries (Specify)"></textarea>
            <textarea name="medications" placeholder="Current medications"></textarea>
            <textarea name="allergies" placeholder="Allergies"></textarea>
            <div class="row">
                <input type="text" name="physician" placeholder="Physician Name">
                <input type="text" name="hospital" placeholder="Hospital Name">
            </div>
        </div>

        <div class="section">
            <h3>4. Organ Donation Preferences</h3>
            <select name="donation_type" id="donationType" required>
                <option value="">Select Donation Type *</option>
                <option value="Living">Living Donation (Relative Only)</option>
                <option value="After Death">After Death</option>
            </select>
            <div class="checkbox-group" id="organList"></div>
        </div>

        <div class="section">
            <h3>5. Legal and Nominee Details</h3>
            <div class="row">
                <input type="text" name="nominee_name" placeholder="Nominee Full Name *" required>
                <input type="text" name="nominee_relation" placeholder="Relationship *" required>
            </div>
            <div class="row">
                <input type="tel" name="nominee_contact" placeholder="Nominee Contact *" pattern="[6-9][0-9]{9}" maxlength="10" inputmode="numeric" required>
                <textarea name="nominee_address" placeholder="Nominee Address"></textarea>
            </div>
            <div class="row">
                <input type="text" name="witness1" placeholder="Witness 1 Name and Signature">
                <input type="text" name="witness2" placeholder="Witness 2 Name and Signature">
            </div>
        </div>

        <div class="section">
            <h3>6. Consent and Legal Declaration</h3>
            <label><input type="checkbox" name="consent" required> I voluntarily agree to donate my organs <span class="asterisk">*</span></label><br>
            <label><input type="checkbox" name="legal_understanding" required> I understand medical and legal implications <span class="asterisk">*</span></label>
            <br><br>
            <a href="#" class="terms-link js-terms-link" data-type="organ">Read full Terms and Conditions (Organ Donation)</a>
            <label><input type="checkbox" name="organ_terms_read" required> I have read all organ donation terms and conditions <span class="asterisk">*</span></label>
            <textarea name="signature" placeholder="Digital Signature (Type Full Name) *" required></textarea>
            <div class="row">
                <input type="date" name="consent_date">
                <input type="text" name="place" placeholder="Place *" required>
            </div>
            <button class="submit-btn" type="submit">Complete Organ Donor Registration</button>
        </div>
    </form>

    <form id="bloodForm" class="hidden" method="POST">
        <?= csrf_field('public_forms') ?>
        <?= csrf_field('public_forms') ?>
        <input type="hidden" name="form_type" value="blood">

        <div class="section">
            <h3>Blood Donor Details</h3>
            <div class="row">
                <input type="text" name="b_full_name" placeholder="Full Name *" required>
                <input type="date" name="b_dob" id="b_dob" required>
            </div>
            <div class="row">
                <input type="text" id="b_age" placeholder="Age (Auto)" readonly>
                <select name="b_gender" required>
                    <option value="">Gender *</option>
                    <option>Male</option>
                    <option>Female</option>
                    <option>Other</option>
                </select>
            </div>
            <div class="row">
                <select name="b_blood_group" required>
                    <option value="">Blood Group *</option>
                    <option>A+</option><option>A-</option>
                    <option>B+</option><option>B-</option>
                    <option>O+</option><option>O-</option>
                    <option>AB+</option><option>AB-</option>
                </select>
                <input type="number" name="b_weight" id="b_weight" placeholder="Weight (kg) *" required>
            </div>
            <div class="row">
                <input type="number" name="b_height" id="b_height" placeholder="Height (cm) *" required>
                <input type="text" id="b_bmi" placeholder="BMI (Auto)" readonly>
            </div>
            <div class="row">
                <input type="tel" name="b_mobile" placeholder="Mobile No *" pattern="[6-9][0-9]{9}" maxlength="10" inputmode="numeric" required>
                <input type="email" name="b_email" placeholder="Email *" required>
            </div>
            <div class="row">
                <input type="text" name="b_occupation" placeholder="Occupation">
                <textarea name="b_address" placeholder="Address"></textarea>
            </div>
        </div>

        <div class="section">
            <h3>Health Screening</h3>
            <div class="row">
                <input type="date" name="last_donation" placeholder="Last Donation Date">
                <input type="text" name="medication" placeholder="Any Medication">
            </div>
            <div class="row">
                <input type="text" name="tattoo" placeholder="Recent Tattoo/Piercing (Yes/No)">
                <input type="date" name="vaccination_date" placeholder="Recent Vaccination Date">
            </div>
            <div class="row">
                <input type="text" name="travel" placeholder="Recent Travel History">
                <input type="text" name="malaria" placeholder="Malaria History (Yes/No)">
            </div>
            <div class="row">
                <input type="text" name="jaundice" placeholder="Jaundice History (Yes/No)">
                <input type="text" name="hiv_risk" placeholder="HIV Risk (Yes/No)">
            </div>
            <div class="row">
                <input type="text" name="pregnancy" placeholder="Pregnancy Status">
                <input type="text" name="surgery" placeholder="Recent Surgery">
            </div>
            <div class="row">
                <input type="text" name="covid" placeholder="Recent COVID Infection">
                <input type="text" name="hemoglobin" placeholder="Hemoglobin">
            </div>
            <div class="row">
                <input type="text" name="blood_pressure" placeholder="Blood Pressure">
                <input type="text" name="pulse" placeholder="Pulse">
            </div>
            <input type="text" name="temperature" placeholder="Temperature">
        </div>

        <div class="section">
            <h3>Donation Preferences</h3>
            <div class="row">
                <select name="donor_type">
                    <option value="">Donor Type</option>
                    <option value="Voluntary">Voluntary</option>
                    <option value="Replacement">Replacement</option>
                </select>
                <select name="donation_component">
                    <option value="">Donation Component</option>
                    <option value="Whole Blood">Whole Blood</option>
                    <option value="Platelets">Platelets</option>
                    <option value="Plasma">Plasma</option>
                </select>
            </div>
            <div class="row">
                <input type="date" name="preferred_date">
                <input type="time" name="preferred_time">
            </div>
            <div class="row">
                <input type="text" name="donation_center" placeholder="Preferred Donation Center">
                <input type="text" name="emergency_available" placeholder="Available for Emergency (Yes/No)">
            </div>
            <div class="row">
                <input type="text" name="emergency_name" placeholder="Emergency Contact Name">
                <input type="text" name="emergency_relation" placeholder="Emergency Contact Relation">
            </div>
            <input type="tel" name="emergency_contact" placeholder="Emergency Contact Number" pattern="[6-9][0-9]{9}" maxlength="10" inputmode="numeric">
        </div>

        <div class="section">
            <h3>Consent</h3>
            <label><input type="checkbox" name="b_consent" required> I consent to blood donation <span class="asterisk">*</span></label><br>
            <label><input type="checkbox" name="testing_agree" required> I agree for mandatory blood testing <span class="asterisk">*</span></label>
            <br><br>
            <a href="#" class="terms-link js-terms-link" data-type="blood">Read full Terms and Conditions (Blood Donation)</a>
            <label><input type="checkbox" name="blood_terms_read" required> I have read all blood donation terms and conditions <span class="asterisk">*</span></label>
            <textarea name="b_signature" placeholder="Digital Signature (Type Full Name) *" required></textarea>
            <button class="submit-btn" type="submit">Complete Blood Donation Registration</button>
        </div>
    </form>
</div>

<div id="termsModal" class="terms-modal" aria-hidden="true">
    <div class="terms-dialog">
        <div class="terms-head">
            <h3 id="termsTitle">Terms and Conditions</h3>
            <button type="button" class="terms-close" id="termsCloseBtn">Close</button>
        </div>
        <div class="terms-body" id="termsBody">Loading terms...</div>
    </div>
</div>
<template id="organTermsTemplate"><?= $organTermsHtml ?></template>
<template id="bloodTermsTemplate"><?= $bloodTermsHtml ?></template>

<script>
(function() {
    const organBtn = document.getElementById('organBtn');
    const bloodBtn = document.getElementById('bloodBtn');
    const organForm = document.getElementById('organForm');
    const bloodForm = document.getElementById('bloodForm');

    function showForm(type) {
        if (type === 'blood') {
            organForm.classList.add('hidden');
            bloodForm.classList.remove('hidden');
            bloodBtn.classList.add('active');
            organBtn.classList.remove('active');
        } else {
            bloodForm.classList.add('hidden');
            organForm.classList.remove('hidden');
            organBtn.classList.add('active');
            bloodBtn.classList.remove('active');
        }
    }

    organBtn.addEventListener('click', function() { showForm('organ'); });
    bloodBtn.addEventListener('click', function() { showForm('blood'); });
    const initialTab = <?= json_encode($initialTab) ?>;
    showForm(initialTab);
    if (window.history && window.history.replaceState) {
        window.history.replaceState({}, '', 'donation_form');
    }

    const backBtn = document.getElementById('backBtn');
    if (backBtn) {
        backBtn.addEventListener('click', function() {
            if (window.history.length > 1) {
                window.history.back();
                return;
            }
            window.location.href = 'become_a_donor';
        });
    }

    const dob = document.getElementById('dob');
    const age = document.getElementById('age');
    const bDob = document.getElementById('b_dob');
    const bAge = document.getElementById('b_age');
    const ORGAN_MIN_AGE = 18;
    const ORGAN_MAX_AGE = 65;
    const BLOOD_MIN_AGE = 18;
    const BLOOD_MAX_AGE = 65;

    function getAgeFromInput(input) {
        if (!input || !input.value) {
            return null;
        }

        const birth = new Date(input.value);
        const today = new Date();
        let years = today.getFullYear() - birth.getFullYear();
        const monthDiff = today.getMonth() - birth.getMonth();

        if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birth.getDate())) {
            years -= 1;
        }

        return years >= 0 ? years : null;
    }

    function setAge(input, output) {
        const years = getAgeFromInput(input);
        output.value = years === null ? '' : years;
    }

    function setDobBounds(input, minAge, maxAge) {
        if (!input) {
            return;
        }

        const today = new Date();
        const minDob = new Date(today.getFullYear() - maxAge, today.getMonth(), today.getDate());
        const maxDob = new Date(today.getFullYear() - minAge, today.getMonth(), today.getDate());
        input.min = minDob.toISOString().split('T')[0];
        input.max = maxDob.toISOString().split('T')[0];
    }

    function validateAgeRange(input, minAge, maxAge, typeLabel) {
        const years = getAgeFromInput(input);
        if (years === null || years < minAge || years > maxAge) {
            alert(typeLabel + ' age must be between ' + minAge + ' and ' + maxAge + ' years.');
            if (input) {
                input.focus();
            }
            return false;
        }

        return true;
    }

    if (dob) {
        setDobBounds(dob, ORGAN_MIN_AGE, ORGAN_MAX_AGE);
        dob.addEventListener('change', function() { setAge(dob, age); });
        setAge(dob, age);
    }

    if (bDob) {
        setDobBounds(bDob, BLOOD_MIN_AGE, BLOOD_MAX_AGE);
        bDob.addEventListener('change', function() { setAge(bDob, bAge); });
        setAge(bDob, bAge);
    }

    if (organForm) {
        organForm.addEventListener('submit', function(e) {
            if (!validateAgeRange(dob, ORGAN_MIN_AGE, ORGAN_MAX_AGE, 'Organ donor')) {
                e.preventDefault();
            }
        });
    }

    if (bloodForm) {
        bloodForm.addEventListener('submit', function(e) {
            if (!validateAgeRange(bDob, BLOOD_MIN_AGE, BLOOD_MAX_AGE, 'Blood donor')) {
                e.preventDefault();
            }
        });
    }

    const height = document.getElementById('height');
    const weight = document.getElementById('weight');
    const bmi = document.getElementById('bmi');
    const bHeight = document.getElementById('b_height');
    const bWeight = document.getElementById('b_weight');
    const bBmi = document.getElementById('b_bmi');

    function setBmi(heightInput, weightInput, output) {
        const h = parseFloat(heightInput.value);
        const w = parseFloat(weightInput.value);

        if (!h || !w || h <= 0 || w <= 0) {
            output.value = '';
            return;
        }

        const m = h / 100;
        output.value = (w / (m * m)).toFixed(2);
    }

    if (height && weight) {
        [height, weight].forEach(function(el) {
            el.addEventListener('input', function() { setBmi(height, weight, bmi); });
        });
    }

    if (bHeight && bWeight) {
        [bHeight, bWeight].forEach(function(el) {
            el.addEventListener('input', function() { setBmi(bHeight, bWeight, bBmi); });
        });
    }

    const donationType = document.getElementById('donationType');
    const organList = document.getElementById('organList');

    const organOptions = {
        'Living': ['Kidney', 'Liver (Partial)'],
        'After Death': ['Heart', 'Lungs', 'Liver', 'Kidneys', 'Pancreas', 'Intestine', 'Cornea', 'Skin', 'Bone Marrow']
    };

    function renderOrgans() {
        const type = donationType.value;
        organList.innerHTML = '';

        (organOptions[type] || []).forEach(function(organ) {
            const label = document.createElement('label');
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.name = 'organs[]';
            checkbox.value = organ;
            label.appendChild(checkbox);
            label.appendChild(document.createTextNode(' ' + organ));
            organList.appendChild(label);
        });
    }

    if (donationType) {
        donationType.addEventListener('change', renderOrgans);
    }

    const sameAddress = document.getElementById('sameAddress');
    const permanentAddress = document.getElementById('permanentAddress');
    const currentAddress = document.getElementById('currentAddress');

    if (sameAddress && permanentAddress && currentAddress) {
        sameAddress.addEventListener('change', function() {
            if (sameAddress.checked) {
                currentAddress.value = permanentAddress.value;
            }
        });
    }

    const termsModal = document.getElementById('termsModal');
    const termsBody = document.getElementById('termsBody');
    const termsTitle = document.getElementById('termsTitle');
    const termsCloseBtn = document.getElementById('termsCloseBtn');
    const termsLinks = document.querySelectorAll('.js-terms-link');
    const organTermsTemplate = document.getElementById('organTermsTemplate');
    const bloodTermsTemplate = document.getElementById('bloodTermsTemplate');
    const termsTemplates = {
        organ: organTermsTemplate ? organTermsTemplate.innerHTML : '<p>Terms not available.</p>',
        blood: bloodTermsTemplate ? bloodTermsTemplate.innerHTML : '<p>Terms not available.</p>'
    };

    function openTerms(type) {
        if (!termsTemplates[type]) return;

        termsTitle.textContent = type === 'organ'
            ? 'Organ Donation Terms and Conditions'
            : 'Blood Donation Terms and Conditions';
        termsBody.innerHTML = termsTemplates[type];
        termsModal.classList.add('show');
        termsModal.setAttribute('aria-hidden', 'false');
    }

    function closeTerms() {
        termsModal.classList.remove('show');
        termsModal.setAttribute('aria-hidden', 'true');
    }

    termsLinks.forEach(function(link) {
        link.addEventListener('click', function(e) {
            e.preventDefault();
            openTerms(link.getAttribute('data-type'));
        });
    });

    if (termsCloseBtn) {
        termsCloseBtn.addEventListener('click', closeTerms);
    }

    if (termsModal) {
        termsModal.addEventListener('click', function(e) {
            if (e.target === termsModal) closeTerms();
        });
    }
})();
</script>
</body>
</html>
