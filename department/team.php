<?php
require_once __DIR__ . '/../config/db.php';

/* FETCH DOCTORS FROM TEAM TABLE */
$doctors = $conn->query("SELECT * FROM team WHERE status = 1 ORDER BY id ASC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Our Team | AyurVedam</title>

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<!-- ✅ Navbar CSS -->
<link rel="stylesheet" href="assets/css/global/navbar.css">

<!-- ✅ Global CSS -->
<link rel="stylesheet" href="assets/css/style.css">

<style>
:root{
  --primary:#004d40;
  --secondary:#009688;
  --bg:#f7f9fc;
  --dark:#1f2524;
  --shadow:0 14px 35px rgba(0,0,0,.12);
}

*{box-sizing:border-box}

body{
  margin:0;
  font-family:'Poppins',sans-serif;
  background:var(--bg);
  color:#333;
}

/* ================= MAIN ================= */
.container{
  max-width:1150px;
  margin:80px auto;
  padding:0 22px;
}

h1{
  text-align:center;
  color:var(--primary);
  margin-bottom:50px;
}

/* ================= TEAM GRID ================= */
.team-grid{
  display:grid;
  grid-template-columns:repeat(auto-fit,minmax(240px,1fr));
  gap:35px;
}

.team-card{
  background:#fff;
  padding:26px 26px 40px;
  border-radius:16px;
  text-align:center;
  box-shadow:var(--shadow);
  cursor:pointer;
  position:relative;
  transition:.3s;
}

.team-card:hover{
  transform:translateY(-8px);
}

.team-card img{
  width:120px;
  height:120px;
  border-radius:50%;
  object-fit:cover;
  margin-bottom:12px;
  border:4px solid var(--secondary);
}

.team-card h4{
  margin:8px 0 4px;
  color:var(--primary);
}

.team-card p{
  font-size:.95rem;
  color:#555;
}

/* ===== BOTTOM ARROW ===== */
.card-arrow{
  position:absolute;
  bottom:12px;
  left:50%;
  transform:translateX(-50%);
  font-size:18px;
  color:var(--secondary);
  transition:.3s;
}

.team-card:hover .card-arrow{
  transform:translateX(-50%) translateY(4px);
}

/* ================= MODAL ================= */
.modal{
  position:fixed;
  inset:0;
  background:rgba(0,0,0,.6);
  display:none;
  align-items:center;
  justify-content:center;
  z-index:2000;
}

.modal.active{display:flex}

.modal-box{
  background:#fff;
  max-width:900px;
  width:92%;
  border-radius:18px;
  padding:40px;
  position:relative;
  display:flex;
  gap:40px;
}

.modal-close{
  position:absolute;
  top:16px;
  right:18px;
  font-size:22px;
  cursor:pointer;
}

.modal img{
  width:260px;
  height:260px;
  object-fit:cover;
  border-radius:18px;
}

.modal h2{color:var(--primary);margin-top:0}
.modal h4{color:var(--secondary);margin:6px 0}
.modal p{font-size:1rem;line-height:1.7;margin-top:12px}

.modal .contact{
  margin-top:16px;
  font-size:.95rem;
}

@media(max-width:768px){
  .modal-box{
    flex-direction:column;
    text-align:center;
  }
}
</style>
</head>

<body>

<!-- ✅ INCLUDE NAVBAR -->
<?php include __DIR__ . '/../includes/navbar.php'; ?>

<main class="container">
<h1>Meet Our Expert Team</h1>

<div class="team-grid">
<?php if($doctors && $doctors->num_rows > 0): ?>
<?php while($d = $doctors->fetch_assoc()): ?>
  <div class="team-card"
    data-name="<?= htmlspecialchars($d['name']) ?>"
    data-designation="<?= htmlspecialchars($d['designation']) ?>"
    data-qualification="<?= htmlspecialchars($d['qualification']) ?>"
    data-description="<?= htmlspecialchars($d['description']) ?>"
    data-phone="<?= htmlspecialchars($d['phone']) ?>"
    data-email="<?= htmlspecialchars($d['email']) ?>"
    data-image="assets/images/doctors/doctors/<?= htmlspecialchars($d['image']) ?>"
  >
    <img src="assets/images/doctors/doctors/<?= htmlspecialchars($d['image']) ?>" alt="<?= htmlspecialchars($d['name']) ?>">
    <h4><?= htmlspecialchars($d['name']) ?></h4>
    <p><?= htmlspecialchars($d['designation']) ?></p>

    <div class="card-arrow">
      <i class="fas fa-long-arrow-alt-right"></i>
    </div>
  </div>
<?php endwhile; ?>
<?php else: ?>
  <p style="text-align:center;">No doctors available.</p>
<?php endif; ?>
</div>
</main>

<!-- ================= MODAL ================= -->
<div class="modal" id="doctorModal">
  <div class="modal-box">
    <span class="modal-close" onclick="closeModal()">✕</span>
    <img id="mImage" alt="">
    <div>
      <h2 id="mName"></h2>
      <h4 id="mQualification"></h4>
      <p id="mDescription"></p>
      <div class="contact">
        <p><i class="fas fa-phone"></i> <span id="mPhone"></span></p>
        <p><i class="fas fa-envelope"></i> <span id="mEmail"></span></p>
      </div>
    </div>
  </div>
</div>

<!-- ✅ INCLUDE FOOTER -->
<?php include __DIR__ . '/../includes/footer.php'; ?>
<script src="assets/js/pages/treatments.js"></script>

</body>
</html>
