<?php 
require_once __DIR__ . '/../config/db.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Our Services – AyurVedam</title>

<!-- Google Font -->
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">

<!-- Font Awesome -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<!-- Navbar CSS -->
<link rel="stylesheet" href="assets/css/global/navbar.css">

<!-- Global Style CSS -->
<link rel="stylesheet" href="assets/css/style.css">

<style>
/* ================= RESET & BASE ================= */
* {
  box-sizing: border-box;
  margin: 0;
  padding: 0;
}

body {
  font-family: 'Poppins', sans-serif;
  background-color: #f8fafc;
  color: #1f2937;
  line-height: 1.6;
  min-height: 100vh;
}

a {
  text-decoration: none;
  color: inherit;
  transition: color 0.3s ease;
}

/* ================= CONTAINER ================= */
.container {
  max-width: 1200px;
  margin: 0 auto;
  padding: 60px 20px;
}

/* ================= HEADING ================= */
h1 {
  font-size: 2.5rem;
  font-weight: 600;
  color: #0f172a;
  text-align: center;
  margin-bottom: 50px;
  position: relative;
}

h1::after {
  content: '';
  position: absolute;
  bottom: -15px;
  left: 50%;
  transform: translateX(-50%);
  width: 80px;
  height: 3px;
  background: linear-gradient(90deg, #2563eb, #3b82f6);
  border-radius: 2px;
}

/* ================= SERVICES GRID ================= */
.services-container {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
  gap: 30px;
  max-width: 1200px;
  margin: 0 auto;
}

/* ================= SERVICE CARD ================= */
.service-card {
  background: #ffffff;
  border-radius: 20px;
  padding: 40px 30px;
  box-shadow: 0 8px 32px rgba(15, 23, 42, 0.1);
  text-align: center;
  transition: all 0.4s cubic-bezier(0.25, 0.46, 0.45, 0.94);
  position: relative;
  overflow: hidden;
  height: 340px;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  border: 1px solid rgba(226, 232, 240, 0.8);
  cursor: pointer;
}

.service-card::after {
  content: '';
  position: absolute;
  top: 0;
  left: 0;
  right: 0;
  bottom: 0;
  background: linear-gradient(135deg, rgba(37, 99, 235, 0.02) 0%, rgba(59, 130, 246, 0.02) 100%);
  opacity: 0;
  transition: opacity 0.4s ease;
  pointer-events: none;
}

.service-card::before {
  content: '';
  position: absolute;
  top: 0;
  left: 0;
  right: 0;
  height: 4px;
  background: linear-gradient(90deg, #2563eb, #3b82f6);
  transform: scaleX(0);
  transform-origin: left;
  transition: transform 0.3s ease;
}

.service-card:hover {
  transform: translateY(-12px) scale(1.02);
  box-shadow: 0 20px 50px rgba(15, 23, 42, 0.18);
  border-color: rgba(37, 99, 235, 0.3);
}

.service-card:hover::after {
  opacity: 1;
}

.service-card:hover::before {
  transform: scaleX(1);
}

/* ================= ICON ================= */
.service-icon {
  font-size: 3.5rem;
  margin-bottom: 25px;
  transition: all 0.4s cubic-bezier(0.25, 0.46, 0.45, 0.94);
  position: relative;
  display: inline-block;
}

.service-icon::before {
  content: '';
  position: absolute;
  top: 50%;
  left: 50%;
  transform: translate(-50%, -50%);
  width: 90px;
  height: 90px;
  border-radius: 50%;
  background: linear-gradient(135deg, rgba(37, 99, 235, 0.1), rgba(59, 130, 246, 0.05));
  z-index: -1;
  transition: all 0.4s ease;
  border: 2px solid rgba(37, 99, 235, 0.1);
}

/* Different background colors for each icon */
.service-card:nth-child(1) .service-icon::before {
  background: linear-gradient(135deg, rgba(59, 130, 246, 0.15), rgba(29, 78, 216, 0.08));
  border-color: rgba(59, 130, 246, 0.2);
}

.service-card:nth-child(2) .service-icon::before {
  background: linear-gradient(135deg, rgba(239, 68, 68, 0.15), rgba(220, 38, 38, 0.08));
  border-color: rgba(239, 68, 68, 0.2);
}

.service-card:nth-child(3) .service-icon::before {
  background: linear-gradient(135deg, rgba(34, 197, 94, 0.15), rgba(22, 163, 74, 0.08));
  border-color: rgba(34, 197, 94, 0.2);
}

.service-card:nth-child(4) .service-icon::before {
  background: linear-gradient(135deg, rgba(168, 85, 247, 0.15), rgba(147, 51, 234, 0.08));
  border-color: rgba(168, 85, 247, 0.2);
}

.service-card:nth-child(5) .service-icon::before {
  background: linear-gradient(135deg, rgba(249, 115, 22, 0.15), rgba(234, 88, 12, 0.08));
  border-color: rgba(249, 115, 22, 0.2);
}

.service-card:nth-child(6) .service-icon::before {
  background: linear-gradient(135deg, rgba(6, 182, 212, 0.15), rgba(8, 145, 178, 0.08));
  border-color: rgba(6, 182, 212, 0.2);
}

.service-card:nth-child(7) .service-icon::before {
  background: linear-gradient(135deg, rgba(236, 72, 153, 0.15), rgba(225, 29, 72, 0.08));
  border-color: rgba(236, 72, 153, 0.2);
}

.service-card:nth-child(8) .service-icon::before {
  background: linear-gradient(135deg, rgba(132, 204, 22, 0.15), rgba(101, 163, 13, 0.08));
  border-color: rgba(132, 204, 22, 0.2);
}

.service-card:nth-child(9) .service-icon::before {
  background: linear-gradient(135deg, rgba(245, 158, 11, 0.15), rgba(217, 119, 6, 0.08));
  border-color: rgba(245, 158, 11, 0.2);
}

.service-card:nth-child(10) .service-icon::before {
  background: linear-gradient(135deg, rgba(20, 184, 166, 0.15), rgba(15, 118, 110, 0.08));
  border-color: rgba(20, 184, 166, 0.2);
}

.service-card:nth-child(11) .service-icon::before {
  background: linear-gradient(135deg, rgba(244, 63, 94, 0.15), rgba(190, 24, 93, 0.08));
  border-color: rgba(244, 63, 94, 0.2);
}

.service-card:nth-child(12) .service-icon::before {
  background: linear-gradient(135deg, rgba(99, 102, 241, 0.15), rgba(79, 70, 229, 0.08));
  border-color: rgba(99, 102, 241, 0.2);
}

/* Different colors for each service icon with gradients */
.service-card:nth-child(1) .service-icon {
  background: linear-gradient(135deg, #3b82f6, #1d4ed8);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
}

.service-card:nth-child(2) .service-icon {
  background: linear-gradient(135deg, #ef4444, #dc2626);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
}

.service-card:nth-child(3) .service-icon {
  background: linear-gradient(135deg, #22c55e, #16a34a);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
}

.service-card:nth-child(4) .service-icon {
  background: linear-gradient(135deg, #a855f7, #9333ea);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
}

.service-card:nth-child(5) .service-icon {
  background: linear-gradient(135deg, #f97316, #ea580c);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
}

.service-card:nth-child(6) .service-icon {
  background: linear-gradient(135deg, #06b6d4, #0891b2);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
}

.service-card:nth-child(7) .service-icon {
  background: linear-gradient(135deg, #ec4899, #e11d48);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
}

.service-card:nth-child(8) .service-icon {
  background: linear-gradient(135deg, #84cc16, #65a30d);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
}

.service-card:nth-child(9) .service-icon {
  background: linear-gradient(135deg, #f59e0b, #d97706);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
}

.service-card:nth-child(10) .service-icon {
  background: linear-gradient(135deg, #14b8a6, #0f766e);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
}

.service-card:nth-child(11) .service-icon {
  background: linear-gradient(135deg, #f43f5e, #be185d);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
}

.service-card:nth-child(12) .service-icon {
  background: linear-gradient(135deg, #6366f1, #4f46e5);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
}

.service-card:hover .service-icon {
  transform: scale(1.2) rotate(8deg);
  filter: drop-shadow(0 10px 25px rgba(0,0,0,0.2));
}

.service-card:hover .service-icon::before {
  transform: translate(-50%, -50%) scale(1.3);
  opacity: 1;
  box-shadow: 0 8px 25px rgba(0,0,0,0.1);
}

/* ================= TITLE ================= */
.service-title {
  font-size: 1.45rem;
  font-weight: 700;
  color: #0f172a;
  margin-bottom: 18px;
  transition: all 0.3s ease;
  letter-spacing: -0.02em;
  line-height: 1.3;
}

.service-card:hover .service-title {
  color: #2563eb;
}

/* ================= DESCRIPTION ================= */
.service-desc {
  font-size: 1.05rem;
  color: #64748b;
  line-height: 1.8;
  transition: all 0.3s ease;
  font-weight: 400;
  flex-grow: 1;
  display: flex;
  align-items: center;
  justify-content: center;
}

.service-card:hover .service-desc {
  color: #475569;
}

/* ================= RESPONSIVE DESIGN ================= */
@media (max-width: 768px) {
  .container {
    padding: 40px 15px;
  }
  
  h1 {
    font-size: 2rem;
    margin-bottom: 40px;
  }
  
  .services-container {
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 25px;
  }
  
  .service-card {
    padding: 30px 20px;
    height: 300px;
  }
  
  .service-icon {
    font-size: 2.5rem;
  }
  
  .service-title {
    font-size: 1.2rem;
  }
}

@media (max-width: 480px) {
  .container {
    padding: 30px 15px;
  }
  
  h1 {
    font-size: 1.8rem;
    margin-bottom: 30px;
  }
  
  .services-container {
    grid-template-columns: 1fr;
    gap: 20px;
  }
  
  .service-card {
    padding: 25px 20px;
    height: 280px;
  }
  
  .service-icon {
    font-size: 2.2rem;
  }
  
  .service-title {
    font-size: 1.1rem;
  }
  
  .service-desc {
    font-size: 0.95rem;
  }
}

/* ================= EMPTY STATE ================= */
p[style*="text-align:center"] {
  text-align: center;
  color: #64748b;
  font-size: 1.1rem;
  font-weight: 500;
  padding: 60px 20px;
  background: #f1f5f9;
  border-radius: 12px;
  margin-top: 30px;
}

/* ================= ANIMATION DELAYS ================= */
.service-card:nth-child(1) { animation: fadeInUp 0.6s ease-out 0.1s both; }
.service-card:nth-child(2) { animation: fadeInUp 0.6s ease-out 0.2s both; }
.service-card:nth-child(3) { animation: fadeInUp 0.6s ease-out 0.3s both; }
.service-card:nth-child(4) { animation: fadeInUp 0.6s ease-out 0.4s both; }
.service-card:nth-child(5) { animation: fadeInUp 0.6s ease-out 0.5s both; }
.service-card:nth-child(6) { animation: fadeInUp 0.6s ease-out 0.6s both; }

@keyframes fadeInUp {
  from {
    opacity: 0;
    transform: translateY(30px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}
</style>

</head>
<body>

<!-- NAVBAR INCLUDE -->
<?php include __DIR__ . '/../includes/navbar.php'; ?>

<main class="container">
<h1>Our Services</h1>

<section class="services-container">

<?php
$query = "SELECT * FROM services";
$result = mysqli_query($conn, $query);

if ($result && mysqli_num_rows($result) > 0) {
  while ($row = mysqli_fetch_assoc($result)) {
    echo '
      <a href="' . htmlspecialchars($row['link']) . '">
        <div class="service-card">
          <div class="service-icon">
            <i class="' . htmlspecialchars($row['icon_class']) . '"></i>
          </div>
          <div class="service-title">' . htmlspecialchars($row['title']) . '</div>
          <div class="service-desc">' . htmlspecialchars($row['description']) . '</div>
        </div>
      </a>
    ';
  }
} else {
  echo '<p style="text-align:center;">No services found.</p>';
}
?>

</section>
</main>

<!-- FOOTER INCLUDE -->
<?php include __DIR__ . '/../includes/footer.php'; ?>

</body>
</html>
