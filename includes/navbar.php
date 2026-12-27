<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';

$logoFile = __DIR__ . '/../assets/images/AyurVedamLogo.png';
$logoUrl = app_url('/assets/images/AyurVedamLogo.png');

if (is_file($logoFile)) {
  $logoUrl .= '?v=' . filemtime($logoFile);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>
<body>

<!-- Navbar CSS -->

<header>
  <nav class="navbar">

    <!-- Logo -->
    <div class="navbar-brand">
      <a href="index">
        <img src="<?= htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="AyurVedam Logo">
      </a>
    </div>

    <!-- Hamburger -->
    <div class="hamburger" onclick="toggleMenu(this)">
      <span></span>
      <span></span>
      <span></span>
    </div>

    <!-- Navigation Menu -->
    <ul class="nav-menu">

      <li class="nav-item">
        <a class="nav-link" href="index">
          <span class="nav-text">Home</span>
        </a>
      </li>

      <li class="nav-item">
        <a class="nav-link" href="about">
          <span class="nav-text">About</span>
        </a>
      </li>

      <!-- Departments -->
      <li class="nav-item">
        <a class="nav-link" href="departments" onclick="toggleDropdown(this)">
          <span class="nav-text">Departments</span>
        </a>
        <ul class="dropdown-menu">
          <li><a href="cardiology">Cardiology</a></li>
          <li><a href="orthopedics">Orthopedics</a></li>
          <li><a href="neurology">Neurology</a></li>
          <li><a href="ayurveda">Ayurveda</a></li>
          <li><a href="panchakarma">Panchakarma</a></li>
          <li><a href="naturopathy">Naturopathy</a></li>
          <li><a href="physiotherapy">Physiotherapy</a></li>
          <li><a href="mental_wellness">Mental Wellness</a></li>
        </ul>
      </li>

      <!-- Doctors -->
      <li class="nav-item">
        <a class="nav-link" href="doctors" onclick="toggleDropdown(this)">
          <span class="nav-text">Doctors</span>
        </a>
        <ul class="dropdown-menu">
          <li><a href="senior_doctors">Senior Doctors</a></li>
          <li><a href="junior_doctors">Junior Doctors</a></li>
          <li><a href="visiting_consultants">Visiting Consultants</a></li>
          <li><a href="therapists">Therapists</a></li>
          <li><a href="diet_experts">Diet & Wellness Experts</a></li>
        </ul>
      </li>

      <li class="nav-item">
        <a class="nav-link" href="services">
          <span class="nav-text">Services</span>
        </a>
      </li>

      <li class="nav-item">
        <a class="nav-link" href="appointment">
          <span class="nav-text">Appointment</span>
        </a>
      </li>

      <li class="nav-item">
        <a class="nav-link" href="contact">
          <span class="nav-text">Contact</span>
        </a>
      </li>

      <!-- More -->
      <li class="nav-item">
        <a class="nav-link" href="javascript:void(0);" onclick="toggleDropdown(this)">
          <span class="nav-text">More</span>
        </a>
        <ul class="dropdown-menu">
          <li><a href="mission">Mission</a></li>
          <li><a href="team">Team</a></li>
          <li><a href="history">History</a></li>
          <li><a href="certifications">Certifications</a></li>
        </ul>
      </li>

    </ul>
  </nav>
</header>
</body>
<!-- Navbar JS -->
<script>
function toggleMenu(element) {
  element.classList.toggle("active");
  document.querySelector(".nav-menu").classList.toggle("active");
}

function toggleDropdown(element) {
  if (window.innerWidth <= 1199) {
    element.nextElementSibling.classList.toggle("active");
  }
}
</script>
</html>
