<?php
// includes/footer.php

// Optional BASE_URL support (safe fallback)
if (!defined('BASE_URL')) {
  define('BASE_URL', '');
}
?>

<footer class="footer">

  <div class="footer-columns">

    <!-- ABOUT -->
    <div>
      <h3>About Hospital</h3>
      <p>
        AyurVedam is committed to providing the best and most affordable
        treatments with a holistic approach. Our expert doctors blend
        ancient Ayurvedic wisdom with modern healthcare to ensure safe,
        effective, and compassionate care for every patient.
      </p>
    </div>

    <!-- CONTACT -->
    <div>
      <h3>Contact</h3>
      <p><i class="fas fa-map-marker-alt"></i> 45 Green Life Road, AyurCity, India</p>
      <p><i class="fas fa-phone-alt"></i> +91-9876543210</p>
      <p><i class="fas fa-envelope"></i> support@ayurvedam.in</p>
    </div>

    <!-- QUICK LINKS -->
    <div class="quick-links">
      <h3 class="quick">Quick Links</h3>
      <ul>
        <li>
          <a href="index">
            <i class="fas fa-home"></i> Home
          </a>
        </li>
        <li>
          <a href="services">
            <i class="fas fa-stethoscope"></i> Services
          </a>
        </li>
        <li>
          <a href="departments">
            <i class="fas fa-hospital"></i> Departments
          </a>
        </li>
        <li>
          <a href="contact">
            <i class="fas fa-envelope-open-text"></i> Contact
          </a>
        </li>
      </ul>
    </div>

    <!-- NEWSLETTER -->
    <div>
      <h3>Newsletter</h3>
      <input type="email" placeholder="Enter your email" />
      <button type="button">Subscribe</button>
    </div>

  </div>

  <!-- SOCIAL MEDIA -->
  <div class="social-media">
    <span>Follow us:</span>
    <a href="#" aria-label="Facebook"><i class="fab fa-facebook-f"></i></a>
    <a href="#" aria-label="Instagram"><i class="fab fa-instagram"></i></a>
    <a href="#" aria-label="YouTube"><i class="fab fa-youtube"></i></a>
  </div>

</footer>
