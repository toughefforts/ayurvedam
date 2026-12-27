<?php 
require_once __DIR__ . '/../config/db.php';

/* FETCH EMERGENCY DATA */
$stmt = $conn->prepare("SELECT * FROM emergency_details WHERE status = 1 LIMIT 1");
$stmt->execute();
$result = $stmt->get_result();
$data = $result->fetch_assoc();
$stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Emergency Services – AyurVedam</title>

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/global/navbar.css">
<link rel="stylesheet" href="assets/css/pages/emergency.css">
<link rel="stylesheet" href="assets/css/style.css">
</head>

<body>

<?php include __DIR__ . '/../includes/navbar.php'; ?>

<!-- HERO -->
<section class="hero"
    style="background-image:
    linear-gradient(rgba(0,0,0,.70), rgba(0,0,0,.70)),
    url('assets/images/emergency/<?= htmlspecialchars($data['hero_image']) ?>');">

  <h1><?= htmlspecialchars($data['hero_title']) ?></h1>
  <p><?= htmlspecialchars($data['hero_description']) ?></p>

  <a href="tel:<?= htmlspecialchars($data['helpline_phone']) ?>" class="btn">
    🚑 Call Emergency Now
  </a>

</section>

<div class="container">

<!-- ALERT -->
<div class="alert-box">
  <?= htmlspecialchars($data['alert_message']) ?>
</div>

<!-- FEATURES -->
<h2 class="section-title">Emergency Facilities</h2>

<div class="features">

  <div class="feature-card">
    <img src="assets/images/emergency/<?= htmlspecialchars($data['feature1_icon']) ?>" alt="">
    <h3><?= htmlspecialchars($data['feature1_title']) ?></h3>
    <p><?= htmlspecialchars($data['feature1_desc']) ?></p>
  </div>

  <div class="feature-card">
    <img src="assets/images/emergency/<?= htmlspecialchars($data['feature2_icon']) ?>" alt="">
    <h3><?= htmlspecialchars($data['feature2_title']) ?></h3>
    <p><?= htmlspecialchars($data['feature2_desc']) ?></p>
  </div>

  <div class="feature-card">
    <img src="assets/images/emergency/<?= htmlspecialchars($data['feature3_icon']) ?>" alt="">
    <h3><?= htmlspecialchars($data['feature3_title']) ?></h3>
    <p><?= htmlspecialchars($data['feature3_desc']) ?></p>
  </div>

</div>

<!-- CONTACT + IMAGE -->
<div class="contact-section">

  <div class="contact-card">
    <h3>Emergency Helpline</h3>
    <p><strong>Phone:</strong> <?= htmlspecialchars($data['helpline_phone']) ?></p>
    <p><strong>Ambulance:</strong> <?= htmlspecialchars($data['ambulance_phone']) ?></p>
    <p><strong>Email:</strong> <?= htmlspecialchars($data['emergency_email']) ?></p>

    <a href="tel:<?= htmlspecialchars($data['helpline_phone']) ?>" class="btn">
      🚑 Call Now
    </a>
  </div>

  <div class="image-box">
    <img src="assets/images/emergency/<?= htmlspecialchars($data['er_image']) ?>" alt="">
  </div>

</div>

<!-- ER INFORMATION -->
<div class="er-info">
  <h3>Emergency Room Information</h3>
  <p><strong>Location:</strong> <?= htmlspecialchars($data['er_location']) ?></p>
  <p><strong>Hours:</strong> <?= htmlspecialchars($data['er_hours']) ?></p>
  <p><?= htmlspecialchars($data['er_description']) ?></p>
</div>

</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>

</body>
</html>
