<?php 
require_once __DIR__ . '/../config/db.php'; 
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Panchakarma – AyurVedam</title>

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">

<!-- ✅ Navbar CSS -->
<link rel="stylesheet" href="assets/css/global/navbar.css">

<!-- ✅ Body CSS -->
<link rel="stylesheet" href="assets/css/pages/treatments.css">

<!-- ✅ Global / Footer CSS -->
<link rel="stylesheet" href="assets/css/style.css">


</head>

<body>

<!-- ✅ INCLUDE NAVBAR -->
<?php include __DIR__ . '/../includes/navbar.php'; ?>

<div class="container">
<h1>Panchakarma Treatments</h1>

<p class="intro">
Panchakarma is a classical Ayurvedic detoxification therapy designed to cleanse the body, eliminate toxins, and restore internal balance through systematic rejuvenation.
</p>

<div class="card-grid">
<?php
$sql="SELECT title, description, image_path FROM treatments WHERE department='Panchakarma'";
$result=mysqli_query($conn,$sql);

if($result && mysqli_num_rows($result)>0){
  while($row=mysqli_fetch_assoc($result)){
    $img="assets/images/treatments/".$row['image_path'];
?>
<div class="card">
  <img src="<?= $img ?>" alt="<?= htmlspecialchars($row['title']) ?>">
  <div class="card-content">
    <h3><?= htmlspecialchars($row['title']) ?></h3>
    <p><?= htmlspecialchars($row['description']) ?></p>
    <button onclick="showDetail(
      '<?= htmlspecialchars($row['title'],ENT_QUOTES) ?>',
      '<?= htmlspecialchars($row['description'],ENT_QUOTES) ?>',
      '<?= $img ?>'
    )">Know More</button>
  </div>
</div>
<?php }} ?>
</div>
</div>

<!-- POPUP -->
<div id="detailOverlay" class="detail-overlay">
  <div class="detail-box">
    <span class="close-detail" onclick="closeDetail()">×</span>
    <div class="detail-image-wrapper">
      <img id="detailImage">
    </div>
    <div class="detail-text">
      <h2 id="detailTitle"></h2>
      <p id="detailDescription"></p>
      <div class="detail-buttons">
        <a href="appointment">Book Appointment</a>
      </div>
    </div>
  </div>
</div>

<!-- ✅ INCLUDE FOOTER -->
<?php include __DIR__ . '/../includes/footer.php'; ?>
<script src="assets/js/pages/treatments.js"></script>

</body>
</html>
