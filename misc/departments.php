<?php
require_once __DIR__ . '/../config/db.php';
$baseHref = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME']))), '/') . '/';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<base href="<?= htmlspecialchars($baseHref, ENT_QUOTES, 'UTF-8') ?>">
<title>Departments – AyurVedam</title>

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
<!-- Common Navbar CSS -->
<link rel="stylesheet" href="assets/css/global/navbar.css">
<!-- Global CSS -->
<link rel="stylesheet" href="assets/css/style.css">

<style>
:root{
  --primary:#0f766e;
  --secondary:#14b8a6;
  --dark:#0f172a;
  --gray:#64748b;
  --light:#f8fafc;
  --border:#e5e7eb;
  --shadow:0 12px 30px rgba(0,0,0,.08);
}
*{box-sizing:border-box}

body{
  margin:0;
  font-family:'Poppins',sans-serif;
  background:var(--light);
  color:#1e293b;
}

/* ===== CONTAINER ===== */
.container{
  max-width:1200px;
  margin:70px auto;
  padding:0 20px;
}
h1{
  text-align:center;
  font-size:2.2rem;
  margin-bottom:50px;
  color:var(--dark);
}

/* ===== GRID ===== */
.dept-grid{
  display:grid;
  grid-template-columns:repeat(auto-fit,minmax(260px,1fr));
  gap:28px;
}

/* ===== CARD ===== */
.dept-card{
  background:#fff;
  border-radius:14px;
  padding:32px 26px 54px;
  text-align:center;
  border:1px solid var(--border);
  box-shadow:var(--shadow);
  position:relative;
  transition:.3s ease;
}
.dept-card:hover{
  transform:translateY(-6px);
  box-shadow:0 20px 45px rgba(0,0,0,.12);
}

/* ICON */
.dept-card img{
  width:70px;
  height:70px;
  margin-bottom:18px;
}

/* TITLE */
.dept-card h3{
  font-size:1.15rem;
  margin-bottom:14px;
  color:var(--dark);
}

/* ARROW BUTTON */
.dept-arrow{
  position:absolute;
  bottom:16px;
  left:50%;
  transform:translateX(-50%);
  padding:10px 18px;
  border-radius:30px;
  background:var(--primary);
  color:#fff;
  font-size:14px;
  cursor:pointer;
  transition:.3s;
}
.dept-arrow:hover{
  background:var(--secondary);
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
  width:95%;
  max-width:900px;
  border-radius:16px;
  padding:40px;
  display:flex;
  gap:32px;
  position:relative;
}

.modal-box img{
  width:260px;
  height:260px;
  object-fit:contain;
}

.modal-content h2{
  margin-top:0;
  color:var(--dark);
}
.modal-content p{
  line-height:1.8;
  color:var(--gray);
  margin-bottom:24px;
}

.modal-btn{
  display:inline-block;
  padding:12px 26px;
  border-radius:6px;
  background:var(--primary);
  color:#fff;
  text-decoration:none;
  font-size:.95rem;
}
.modal-btn:hover{background:var(--secondary)}

.modal-close{
  position:absolute;
  top:16px;
  right:20px;
  font-size:22px;
  cursor:pointer;
}

/* ===== RESPONSIVE ===== */
@media(max-width:700px){
  .modal-box{flex-direction:column;text-align:center}
  .modal-box img{margin:auto}
}
</style>
</head>

<body>

<?php include __DIR__ . '/../includes/navbar.php'; ?>

<div class="container">
<h1>Our Departments</h1>

<div class="dept-grid">
<?php
$res=mysqli_query($conn,"SELECT * FROM departments ORDER BY type,id");
while($d=mysqli_fetch_assoc($res)):
$imgPath="assets/images/icons/".$d['icon'];
?>
<div class="dept-card"
 data-name="<?= htmlspecialchars($d['name']) ?>"
 data-desc="<?= htmlspecialchars($d['description']) ?>"
 data-img="<?= $imgPath ?>"
 data-link="<?= htmlspecialchars($d['link']) ?>">
  <img src="<?= $imgPath ?>">
  <h3><?= htmlspecialchars($d['name']) ?></h3>
  <div class="dept-arrow">View Details</div>
</div>
<?php endwhile; ?>
</div>
</div>

<!-- MODAL -->
<div class="modal" id="deptModal">
  <div class="modal-box">
    <span class="modal-close" onclick="closeModal()">✕</span>
    <img id="mImg">
    <div class="modal-content">
      <h2 id="mTitle"></h2>
      <p id="mDesc"></p>
      <a id="mLink" class="modal-btn">Know More</a>
    </div>
  </div>
</div>

<!-- FOOTER INCLUDE -->
<?php include __DIR__ . '/../includes/footer.php'; ?>

<script>
const modal=document.getElementById('deptModal');
document.querySelectorAll('.dept-arrow').forEach(btn=>{
  btn.onclick=()=>{
    const c=btn.closest('.dept-card');
    mImg.src=c.dataset.img;
    mTitle.innerText=c.dataset.name;
    mDesc.innerText=c.dataset.desc;
    mLink.href=c.dataset.link;
    modal.classList.add('active');
  }
});
function closeModal(){modal.classList.remove('active')}
</script>

</body>
</html>


