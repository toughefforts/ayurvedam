<?php require_once __DIR__ . '/../config/db.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Our Mission & Vision | AyurVedam</title>

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<!-- ✅ Navbar CSS -->
<link rel="stylesheet" href="assets/css/global/navbar.css">

<!-- ✅ Global Style CSS (Footer + common styles) -->
<link rel="stylesheet" href="assets/css/style.css">

<style>
:root {
  --primary:#004d40;
  --secondary:#009688;
  --bg:#f3faf9;

  --shadow-sm:0 6px 18px rgba(0,0,0,.06);
  --shadow-md:0 14px 35px rgba(0,0,0,.08);
  --shadow-lg:0 20px 45px rgba(0,0,0,.12);
}

*{box-sizing:border-box}

body{
  margin:0;
  font-family:'Poppins',sans-serif;
  background:linear-gradient(180deg,#f7fdfc,#eef7f5);
  color:#2f2f2f;
  line-height:1.7;
}

/* ================= MAIN ================= */
.container{
  max-width:1180px;
  margin:90px auto;
  padding:0 24px;
}

h1{
  text-align:center;
  color:var(--primary);
  font-size:2.45rem;
  margin-bottom:80px;
}

/* ================= CARD ================= */
.section{
  background:#fff;
  padding:48px;
  border-radius:22px;
  box-shadow:var(--shadow-md);
  margin-bottom:70px;
  transition:.3s ease;
}

.section:hover{
  transform:translateY(-4px);
  box-shadow:var(--shadow-lg);
}

.section-title{
  text-align:center;
  font-size:1.95rem;
  color:var(--secondary);
  margin-bottom:40px;
  font-weight:600;
}

/* ================= IMAGE + TEXT ================= */
.content-row{
  display:flex;
  align-items:center;
  gap:55px;
}

.content-row.reverse{
  flex-direction:row-reverse;
}

.content-image{
  flex:0 0 380px;
}

.content-image img{
  width:100%;
  border-radius:20px;
  box-shadow:var(--shadow-lg);
  transition:.35s ease;
}

.content-image img:hover{
  transform:scale(1.02);
}

.content-text{
  flex:1;
  max-width:560px;
  font-size:1.03rem;
  color:#3a3a3a;
}

/* ================= CORE VALUES ================= */
.core-row{
  display:flex;
  align-items:center;
  gap:55px;
}

.core-image{
  flex:0 0 360px;
}

.core-image img{
  width:100%;
  border-radius:20px;
  box-shadow:var(--shadow-lg);
}

.core-text{
  flex:1;
  max-width:560px;
}

.core-text ul{
  padding-left:22px;
  margin:0;
}

.core-text li{
  margin-bottom:14px;
  font-size:1.02rem;
}

/* ================= RESPONSIVE ================= */
@media(max-width:900px){
  .content-row,
  .content-row.reverse,
  .core-row{
    flex-direction:column;
    text-align:center;
  }

  .content-text,
  .core-text{
    max-width:100%;
  }
}
</style>
</head>

<body>

<!-- ✅ INCLUDE NAVBAR -->
<?php include __DIR__ . '/../includes/navbar.php'; ?>

<main class="container">
  <h1>🌿 Our Mission & Vision</h1>

  <!-- MISSION -->
  <div class="section">
    <h2 class="section-title">Our Mission</h2>
    <div class="content-row">
      <div class="content-image">
        <img src="assets/images/mission/mission.jpg" alt="Mission">
      </div>
      <div class="content-text">
        At AyurVedam, our mission is to provide compassionate, natural, and holistic healthcare using the timeless principles of Ayurveda...
      </div>
    </div>
  </div>

  <!-- VISION -->
  <div class="section">
    <h2 class="section-title">Our Vision</h2>
    <div class="content-row reverse">
      <div class="content-image">
        <img src="assets/images/mission/vision.jpg" alt="Vision">
      </div>
      <div class="content-text">
        We envision a healthier world where traditional Ayurvedic wisdom is seamlessly integrated with modern scientific methods...
      </div>
    </div>
  </div>

  <!-- CORE VALUES -->
  <div class="section">
    <h2 class="section-title">Core Values</h2>
    <div class="core-row">
      <div class="core-image">
        <img src="assets/images/mission/core-values.jpg" alt="Core Values">
      </div>
      <div class="core-text">
        <ul>
          <li>🌱 Integrity in every consultation and treatment</li>
          <li>🤝 Patient-centric care rooted in empathy and trust</li>
          <li>📚 Lifelong learning and adaptation of Ayurvedic knowledge</li>
          <li>🌍 Sustainability and harmony with nature</li>
          <li>💚 Empowering individuals with wellness education</li>
        </ul>
      </div>
    </div>
  </div>
</main>

<!-- ✅ INCLUDE FOOTER -->
<?php include __DIR__ . '/../includes/footer.php'; ?>

</body>
</html>
