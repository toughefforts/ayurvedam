<?php
require_once __DIR__ . '/../config/db.php';
$certs = $conn->query("SELECT * FROM certifications WHERE status = 1 ORDER BY id ASC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Certifications | AyurVedam</title>

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">

<!-- ✅ Navbar CSS -->
<link rel="stylesheet" href="assets/css/global/navbar.css">

<!-- ✅ Global/Footer CSS -->
<link rel="stylesheet" href="assets/css/style.css">

<style>
:root{
  --primary:#004d40;
  --secondary:#009688;
  --bg:#f7fdfc;
  --shadow:0 18px 45px rgba(0,0,0,.14);
}

*{box-sizing:border-box}

body{
  margin:0;
  font-family:'Poppins',sans-serif;
  background:var(--bg);
  color:#333;
}

/* ===== MAIN ===== */
.container{
  max-width:1150px;
  margin:80px auto;
  padding:0 22px;
}

h1{
  text-align:center;
  color:var(--primary);
  font-size:2.4rem;
}

.subtitle{
  text-align:center;
  max-width:760px;
  margin:14px auto 60px;
  font-size:1rem;
  line-height:1.7;
  color:#555;
}

/* ===== GRID ===== */
.cert-grid{
  display:grid;
  grid-template-columns:repeat(auto-fit,minmax(280px,1fr));
  gap:40px;
}

/* ===== CARD ===== */
.cert-card{
  background:#fff;
  border-radius:22px;
  box-shadow:var(--shadow);
  overflow:hidden;
  transition:.35s ease;
}

.cert-card:hover{
  transform:translateY(-8px);
}

.cert-card img{
  width:100%;
  aspect-ratio:4/3;
  object-fit:contain;
  background:#fff;
  padding:18px;
  border-bottom:1px solid #eee;
}

.cert-content{
  padding:18px 22px 10px;
  text-align:center;
}

.cert-content h3{
  color:var(--primary);
  font-size:1.15rem;
  font-weight:600;
  margin:0;
}

.cert-toggle{
  text-align:center;
  font-size:28px;
  font-weight:800;
  color:var(--secondary);
  cursor:pointer;
  margin:6px auto 18px;
  transition:.3s;
}

.cert-toggle:hover{
  transform:scale(1.2);
  color:var(--primary);
}

/* ===== MODAL ===== */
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
  width:90%;
  max-width:900px;
  border-radius:18px;
  padding:36px;
  display:flex;
  gap:35px;
  position:relative;
  animation:slideDown .35s ease;
}

@keyframes slideDown{
  from{transform:translateY(-30px);opacity:0}
  to{transform:translateY(0);opacity:1}
}

.modal-box img{
  width:300px;
  aspect-ratio:1/1;
  object-fit:contain;
  background:#fff;
}

.modal-content h2{
  color:var(--primary);
  margin-top:0;
}

.modal-content p{
  font-size:1.05rem;
  line-height:1.8;
  margin:14px 0;
}

.modal-content .date{
  color:var(--secondary);
  font-weight:500;
}

.modal-close{
  position:absolute;
  top:18px;
  right:22px;
  font-size:22px;
  cursor:pointer;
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
<h1>Our Certifications</h1>

<p class="subtitle">
  AyurVedam is accredited by nationally and internationally recognized
  organizations, ensuring quality, safety, and authenticity.
</p>

<div class="cert-grid">

<?php while($c=$certs->fetch_assoc()): ?>
<div class="cert-card"
 data-title="<?= htmlspecialchars($c['title']) ?>"
 data-desc="<?= htmlspecialchars($c['description']) ?>"
 data-date="<?= htmlspecialchars($c['awarded_date']) ?>"
 data-image="assets/images/certifications/<?= htmlspecialchars($c['image']) ?>">
  
  <img src="assets/images/certifications/<?= htmlspecialchars($c['image']) ?>" 
       alt="<?= htmlspecialchars($c['title']) ?>">

  <div class="cert-content">
    <h3><?= htmlspecialchars($c['title']) ?></h3>
  </div>

  <div class="cert-toggle">➜</div>
</div>
<?php endwhile; ?>

</div>
</main>

<!-- MODAL -->
<div class="modal" id="certModal">
  <div class="modal-box">
    <span class="modal-close" onclick="closeModal()">✕</span>
    <img id="mImg">
    <div class="modal-content">
      <h2 id="mTitle"></h2>
      <p id="mDesc"></p>
      <div class="date" id="mDate"></div>
    </div>
  </div>
</div>

<!-- ✅ INCLUDE FOOTER -->
<?php include __DIR__ . '/../includes/footer.php'; ?>

<script>
const modal=document.getElementById('certModal');

document.querySelectorAll('.cert-toggle').forEach(btn=>{
  btn.onclick=()=>{
    const card=btn.closest('.cert-card');
    document.getElementById('mImg').src=card.dataset.image;
    document.getElementById('mTitle').innerText=card.dataset.title;
    document.getElementById('mDesc').innerText=card.dataset.desc;
    document.getElementById('mDate').innerText=
      card.dataset.date ? "Awarded on: " + card.dataset.date : "";
    modal.classList.add('active');
  }
});

function closeModal(){
  modal.classList.remove('active');
}
</script>

</body>
</html>
