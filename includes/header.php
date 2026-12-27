<!DOCTYPE html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />

    <!-- Mobile Responsive Meta -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Navbar</title>
  </head>

  <body>
    <!-- ===========================
              HEADER + NAVBAR
         =========================== -->
    <header>
      <!-- Navbar Main Container -->
      <div class="navbar">
        <!-- Website Logo -->
        <a class="navbar-brand" href="#">
          <img src="assets/images/AyurVedamLogo.png" alt="AyurVedam Logo" />
        </a>

        <!-- Hamburger Menu Icon (Mobile Only) -->
        <div class="hamburger" onclick="toggleMenu(event)">

          <span></span><span></span><span></span>
        </div>

        <!-- Navigation Menu -->
        <div class="nav-menu" id="navMenu" onclick="event.stopPropagation()">
          <!-- Home -->
          <div class="nav-item">
            <a class="nav-link" href="index">
              <i class="fas fa-home"></i><span class="nav-text">Home</span>
            </a>
          </div>

          <!-- About -->
          <a href="about" class="nav-link">
            <i class="fas fa-info-circle"></i>
            <span class="nav-text">About</span>
          </a>


          <!-- Department + Dropdown -->
          <div class="nav-item">
            <a class="nav-link" href="departments">
              <i class="fas fa-building"></i
              ><span class="nav-text">Departments</span>
            </a>

            <!-- Dropdown Menu -->
            <div class="dropdown-menu">
              <a href="cardiology">Cardiology</a>
              <a href="orthopedics">Orthopedics</a>
              <a href="neurology">Neurology</a>
              <a href="ayurveda">Ayurveda</a>
              <a href="panchakarma">Panchakarma</a>
              <a href="naturopathy">Naturopathy</a>
              <a href="physiotherapy">Physiotherapy</a>
              <a href="mental_wellness">Mental Wellness</a>
            </div>
          </div>

          <!-- Doctors + Dropdown -->
          <div class="nav-item">
            <a class="nav-link" href="doctors">
              <i class="fas fa-user-md"></i
              ><span class="nav-text">Doctors</span>
            </a>

            <!-- Dropdown Menu -->
            <div class="dropdown-menu">
              <a href="senior_doctors">Senior Doctors</a>
              <a href="junior_doctors">Junior Doctors</a>
              <a href="visiting_consultants">Visiting Consultants</a>
              <a href="therapists">Therapists</a>
              <a href="diet_experts">Diet & Wellness Experts</a>
            </div>
          </div>

          <!-- Services -->
          <div class="nav-item">
            <a class="nav-link" href="services">
              <i class="fas fa-stethoscope"></i
              ><span class="nav-text">Services</span>
            </a>
          </div>

          <!-- Appointment -->
          <div class="nav-item">
            <a class="nav-link" href="appointment">
              <i class="fas fa-calendar-check"></i
              ><span class="nav-text">Appointment</span>
            </a>
          </div>

          <!-- Contact -->
          <div class="nav-item">
            <a class="nav-link" href="contact">
              <i class="fas fa-envelope"></i
              ><span class="nav-text">Contact Us</span>
            </a>
          </div>

          <!-- Patient Login Button -->
          <div class="nav-item">
            <a class="btn-outline-primary" href="login">
              <i class="fas fa-sign-in-alt"></i> Patient Login
            </a>
          </div>
        </div>
        <!-- nav-menu end -->
      </div>
      <!-- navbar end -->
    </header>
  </body>
</html>
