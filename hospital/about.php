<?php
require_once __DIR__ . '/../config/db.php';

/* ------------------------------
   FETCH DATA
-------------------------------- */
$mission        = $conn->query("SELECT content FROM about_us WHERE section='mission' LIMIT 1")->fetch_assoc();
$vision         = $conn->query("SELECT content FROM about_us WHERE section='vision' LIMIT 1")->fetch_assoc();
$team           = $conn->query("SELECT * FROM about_us WHERE section='team'");
$history        = $conn->query("SELECT * FROM about_us WHERE section='history' ORDER BY title ASC");
$certifications = $conn->query("SELECT content FROM about_us WHERE section='certification'");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>About Us | AyurVedam</title>

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<!-- Navbar CSS -->
<link rel="stylesheet" href="assets/css/global/navbar.css">

<!-- Footer CSS -->
<link rel="stylesheet" href="assets/css/style.css">

<style>
:root{
  --primary:#004d40;
  --secondary:#009688;
  --bg:#f7f9fc;
}

*{box-sizing:border-box}

body{
  margin:0;
  font-family:'Poppins',sans-serif;
  background:var(--bg);
  color:#333;
}

/* ================= CONTENT ================= */
.container{
  max-width:1100px;
  margin:50px auto;
  padding:0 20px;
}

h1,h2{color:var(--primary)}

h1{
  text-align:center;
  margin-bottom:40px;
}

section{margin-bottom:60px}

.mission-vision p{
  font-size:1.05rem;
  line-height:1.75;
  margin:12px 0;
}

/* ================= TEAM ================= */
.team-grid{
  display:grid;
  grid-template-columns:repeat(auto-fit,minmax(240px,1fr));
  gap:30px;
  margin-top:25px;
}

.team-member{
  background:#fff;
  border-radius:14px;
  padding:22px;
  text-align:center;
  box-shadow:0 10px 24px rgba(0,0,0,0.1);
  transition:transform .3s ease;
}

.team-member:hover{transform:translateY(-6px)}

.team-member img{
  width:140px;
  height:140px;
  border-radius:50%;
  object-fit:cover;
  margin-bottom:12px;
}

.team-member h4{
  margin:10px 0 6px;
  color:var(--primary);
}

/* ================= TIMELINE ================= */
.timeline{
  border-left:4px solid var(--secondary);
  padding-left:25px;
}

.timeline-item{
  margin-bottom:25px;
  position:relative;
  line-height:1.6;
}

.timeline-item::before{
  content:"📌";
  position:absolute;
  left:-36px;
  top:0;
}

/* ================= CERTIFICATIONS ================= */
.certifications ul{
  list-style:none;
  padding-left:0;
}

.certifications li{
  margin:12px 0;
  padding-left:26px;
  position:relative;
}

.certifications li::before{
  content:"✔️";
  position:absolute;
  left:0;
}

@media(max-width:768px){
  .team-grid{grid-template-columns:1fr}
}
</style>
</head>

<body>

<!-- ✅ INCLUDE NAVBAR -->
<?php include __DIR__ . '/../includes/navbar.php'; ?>

<main class="container">

<h1>About AyurVedam</h1>

<section class="mission-vision">
  <h2>🌿 Our Mission & Vision</h2>
  <p><strong>Mission:</strong> <?= htmlspecialchars($mission['content'] ?? '') ?></p>
  <p><strong>Vision:</strong> <?= htmlspecialchars($vision['content'] ?? '') ?></p>
</section>

<section>
  <h2>👨‍⚕️ Meet Our Team</h2>
  <div class="team-grid">
    <?php while($member=$team->fetch_assoc()): ?>
    <div class="team-member">
      <img src="assets/images/doctors/doctors/<?= htmlspecialchars($member['image']) ?>">
      <h4><?= htmlspecialchars($member['title']) ?></h4>
      <p><?= htmlspecialchars($member['content']) ?></p>
    </div>
    <?php endwhile; ?>
  </div>
</section>

<section class="timeline">
  <h2>📅 Our Journey</h2>
  <?php while($event=$history->fetch_assoc()): ?>
    <div class="timeline-item">
      <strong><?= htmlspecialchars($event['title']) ?>:</strong>
      <?= htmlspecialchars($event['content']) ?>
    </div>
  <?php endwhile; ?>
</section>

<section class="certifications">
  <h2>🏆 Accreditation & Certifications</h2>
  <ul>
    <?php while($cert=$certifications->fetch_assoc()): ?>
      <li><?= htmlspecialchars($cert['content']) ?></li>
    <?php endwhile; ?>
  </ul>
</section>

</main>

<!-- ✅ INCLUDE FOOTER -->
<?php include __DIR__ . '/../includes/footer.php'; ?>

</body>
</html>
