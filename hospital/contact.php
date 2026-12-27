<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/csrf.php';

$documentRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
$projectRoot = str_replace('\\', '/', realpath(dirname(__DIR__)) ?: dirname(__DIR__));
$appRoot = '';

if ($documentRoot !== '' && $projectRoot !== '' && stripos($projectRoot, $documentRoot) === 0) {
  $relativePath = trim(substr($projectRoot, strlen($documentRoot)), '/');
  $appRoot = $relativePath === '' ? '' : '/' . $relativePath;
}

$inquiryAction = $appRoot . '/inquiry/inquiry.php';
$contactOld = is_array($_SESSION['contact_inquiry_old'] ?? null) ? $_SESSION['contact_inquiry_old'] : [];
unset($_SESSION['contact_inquiry_old']);

function contact_old(array $values, string $key): string
{
  return htmlspecialchars((string) ($values[$key] ?? ''), ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>Contact Us - AyurVedam</title>

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet" />
<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<!-- ✅ Navbar CSS -->
<link rel="stylesheet" href="assets/css/global/navbar.css">

<!-- ✅ Main Global CSS (Footer included inside style.css if needed) -->
<link rel="stylesheet" href="assets/css/style.css">

<style>
:root{
  --primary:#004d40;
  --secondary:#009688;
  --bg:#f3fdfc;
  --dark:#1f2524;
  --white:#ffffff;
  --shadow-sm:0 6px 18px rgba(0,0,0,.08);
  --shadow-md:0 14px 35px rgba(0,0,0,.10);
}

*{box-sizing:border-box}

body{
  font-family:"Poppins",sans-serif;
  margin:0;
  padding:0;
  background:linear-gradient(180deg,#f7fdfc,#eef7f5);
  color:#333;
}

/* ================= MAIN ================= */
.container{
  max-width:1000px;
  margin:60px auto;
  padding:0 22px;
}

h1{
  text-align:center;
  color:var(--primary);
  margin-bottom:28px;
  font-size:2.2rem;
}

.emergency{
  background:linear-gradient(135deg,#ff5252,#e53935);
  color:white;
  padding:14px 22px;
  text-align:center;
  font-size:1.1rem;
  font-weight:600;
  border-radius:10px;
  margin:25px auto;
  max-width:620px;
  box-shadow:var(--shadow-sm);
}

.admin-flash-message{
  display:flex;
  align-items:flex-start;
  gap:14px;
  margin:22px auto 0;
  padding:18px 20px;
  border-radius:14px;
  border:1px solid #d7ebe7;
  background:#ffffff;
  box-shadow:var(--shadow-sm);
}

.admin-flash-message.success{
  border-color:#bde7d9;
  background:#f2fcf8;
}

.admin-flash-message.error{
  border-color:#f5c9c9;
  background:#fff7f7;
}

.admin-flash-message .flash-icon{
  width:42px;
  height:42px;
  border-radius:50%;
  display:grid;
  place-items:center;
  flex:0 0 42px;
  background:rgba(0,150,136,.12);
  color:var(--secondary);
}

.admin-flash-message.error .flash-icon{
  background:rgba(229,57,53,.12);
  color:#d32f2f;
}

.admin-flash-message .flash-content{
  flex:1 1 auto;
}

.admin-flash-message .flash-content h4{
  margin:0 0 4px;
  color:var(--primary);
}

.admin-flash-message .flash-content p{
  margin:0;
  color:#45605b;
  line-height:1.6;
}

.flash-close{
  border:0;
  background:transparent;
  color:#5f7c75;
  cursor:pointer;
  padding:4px;
}

/* ================= CONTACT GRID ================= */
.contact-grid{
  display:grid;
  grid-template-columns:1.2fr 1.8fr;
  gap:35px;
  margin-top:35px;
}

.contact-info,
form{
  background:white;
  padding:30px;
  border-radius:14px;
  box-shadow:var(--shadow-md);
}

.contact-info h3,
form h3{
  color:#00695c;
  margin-bottom:12px;
  margin-top:0;
}

.contact-info p{
  color:#555;
  line-height:1.6;
  margin-bottom:18px;
}

.contact-info i{
  color:var(--secondary);
  margin-right:10px;
}

form label{
  display:block;
  margin-bottom:6px;
  font-weight:500;
  color:#00695c;
}

form input,
form textarea{
  width:100%;
  padding:13px 16px;
  margin-bottom:18px;
  border-radius:10px;
  border:1px solid #ccc;
  font-family:inherit;
  font-size:1rem;
}

form input:focus,
form textarea:focus{
  outline:none;
  border-color:var(--secondary);
  box-shadow:0 0 0 3px rgba(0,150,136,.12);
}

form button{
  background:linear-gradient(135deg,#009688,#00796b);
  color:white;
  border:none;
  padding:14px 24px;
  border-radius:10px;
  font-weight:600;
  cursor:pointer;
}

/* ================= MAP ================= */
.map{
  margin-top:55px;
  border-radius:16px;
  overflow:hidden;
  box-shadow:var(--shadow-md);
}

iframe{
  width:100%;
  height:420px;
  border:none;
}

/* ================= RESPONSIVE ================= */
@media(max-width:768px){
  .contact-grid{grid-template-columns:1fr}
}
</style>

</head>

<body>

<!-- ✅ INCLUDE NAVBAR -->
<?php include __DIR__ . '/../includes/navbar.php'; ?>

<div class="container">

  <h1>📞 Get in Touch</h1>

  <div class="emergency">🚑 Emergency Helpline: +91-9876543210 (24×7)</div>

  <?php flash_message(); ?>

  <div class="contact-grid">

    <div class="contact-info">
      <h3>📍 Hospital Address</h3>
      <p><i class="fa-solid fa-location-dot"></i>
        AyurVedam Hospital, 123 Healing Street,<br>
        Green Valley, New Delhi, India
      </p>

      <h3>📞 Phone</h3>
      <p><i class="fa-solid fa-phone"></i> +91-9876543210</p>

      <h3>📧 Email</h3>
      <p><i class="fa-solid fa-envelope"></i> support@ayurvedamhospital.com</p>
    </div>

    <form method="POST" action="<?= htmlspecialchars($inquiryAction, ENT_QUOTES, 'UTF-8') ?>">
      <?= csrf_field('public_forms') ?>
      <h3>📝 Quick Inquiry</h3>

      <label>Your Name</label>
      <input type="text" name="name" value="<?= contact_old($contactOld, 'name') ?>" required>

      <label>Your Email</label>
      <input type="email" name="email" value="<?= contact_old($contactOld, 'email') ?>" required>

      <label>Message</label>
      <textarea name="message" rows="4" required><?= contact_old($contactOld, 'message') ?></textarea>

      <button type="submit">Submit Inquiry</button>
    </form>

  </div>

  <div class="map">
    <iframe
      src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d14026.400183708645!2d77.2313786!3d28.6139398!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x390ce36875d36f87%3A0x83b00c2c777beac0!2sConnaught%20Place%2C%20New%20Delhi%2C%20Delhi!5e0!3m2!1sen!2sin!4v1667389432980!5m2!1sen!2sin"
      allowfullscreen=""
      loading="lazy"
      referrerpolicy="no-referrer-when-downgrade">
    </iframe>
  </div>

</div>

<!-- ✅ INCLUDE FOOTER -->
<?php include __DIR__ . '/../includes/footer.php'; ?>

</body>
</html>
