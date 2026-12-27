<?php
require_once __DIR__ . '/../config/db.php';

/* FETCH HISTORY FROM DB */
$history = $conn->query("SELECT * FROM history WHERE status = 1 ORDER BY id ASC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Our History | AyurVedam</title>

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">

<!-- ✅ Navbar CSS -->
<link rel="stylesheet" href="assets/css/global/navbar.css">

<!-- ✅ Global Style CSS (Footer included inside style.css if needed) -->
<link rel="stylesheet" href="assets/css/style.css">

<style>
:root{
  --primary:#004d40;
  --secondary:#009688;
  --bg:#f4fefc;
}
*{box-sizing:border-box}
body{
  margin:0;
  font-family:'Poppins',sans-serif;
  background:var(--bg);
  color:#333;
}

/* ===== TIMELINE CONTENT (UNCHANGED) ===== */
.container{
  max-width:1100px;
  margin:60px auto;
  padding:0 20px;
}
h1{
  text-align:center;
  color:var(--primary);
  margin-bottom:60px;
}

.timeline{position:relative}
.timeline::before{
  content:'';
  position:absolute;
  left:50%;
  top:0;
  bottom:0;
  width:3px;
  background:var(--secondary);
  transform:translateX(-50%);
}
.timeline-event{
  display:flex;
  justify-content:space-between;
  align-items:center;
  margin-bottom:90px;
  position:relative;
}
.timeline-event:nth-child(odd){flex-direction:row-reverse}

.timeline-dot{
  position:absolute;
  left:50%;
  top:50%;
  transform:translate(-50%,-50%);
  width:16px;
  height:16px;
  background:var(--primary);
  border-radius:50%;
  box-shadow:0 0 0 4px #fff,0 0 0 7px var(--secondary);
}
.timeline-content{
  width:45%;
  background:#fff;
  padding:28px;
  border-radius:18px;
  box-shadow:0 14px 30px rgba(0,0,0,.08);
}
.timeline-content h3{margin-top:0;color:#00695c}
.timeline-content p{font-size:.95rem;color:#555}

.timeline-image{
  width:38%;
  display:flex;
  justify-content:center;
}
.timeline-image img{
  width:100%;
  max-width:300px;
  max-height:220px;
  object-fit:cover;
  border-radius:16px;
}

/* ===== RESPONSIVE ===== */
@media(max-width:768px){
  .timeline::before{left:20px}
  .timeline-event,
  .timeline-event:nth-child(odd){
    flex-direction:column;
    padding-left:40px;
  }
  .timeline-dot{
    left:20px;
    top:20px;
    transform:none;
  }
  .timeline-content,
  .timeline-image{width:100%}
  .timeline-image{margin-top:18px}
}
</style>
</head>

<body>

<!-- ✅ INCLUDE NAVBAR -->
<?php include __DIR__ . '/../includes/navbar.php'; ?>

<div class="container">
<h1>📜 Our Journey Through Time</h1>

<div class="timeline">

<?php while($row = $history->fetch_assoc()): ?>
<div class="timeline-event">
  <span class="timeline-dot"></span>

  <div class="timeline-content">
    <h3><?= htmlspecialchars($row['year_title']) ?></h3>
    <p><?= htmlspecialchars($row['description']) ?></p>
  </div>

  <div class="timeline-image">
    <img src="assets/images/history/<?= htmlspecialchars($row['image']) ?>" alt="">
  </div>
</div>
<?php endwhile; ?>

</div>
</div>

<!-- ✅ INCLUDE FOOTER -->
<?php include __DIR__ . '/../includes/footer.php'; ?>

</body>
</html>
