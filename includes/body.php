<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';

if (!isset($conn)) {
  die('Database connection failed.');
}

// Helper function to get correct image path with fallback
function getImageUrl($basePath, $filename, $fallback = null) {
  if (empty($filename)) {
    return $fallback ?: BASE_URL . '/assets/images/AyurVedamLogo.png';
  }
  
  $filename = trim($filename);
  $fullPath = BASE_URL . '/' . ltrim($basePath, '/') . '/' . $filename;
  
  // Dynamic server path - works for any folder name
  $serverPath = $_SERVER['DOCUMENT_ROOT'] . parse_url($fullPath, PHP_URL_PATH);
  
  // If DOCUMENT_ROOT is empty (like in some XAMPP setups), construct it
  if (empty($serverPath) || $serverPath === parse_url($fullPath, PHP_URL_PATH)) {
    $serverPath = 'C:/xampp/htdocs' . parse_url($fullPath, PHP_URL_PATH);
  }
  
  if (!file_exists($serverPath)) {
    // Log missing file for debugging
    error_log("Image file not found: " . $serverPath);
    return $fallback ?: BASE_URL . '/assets/images/AyurVedamLogo.png';
  }
  
  return $fullPath;
}
?>

<!-- HERO -->
<main class="hero-section">
  <div id="text-div">
    <h1 id="typewriter-text"></h1>
    <p>Holistic Healing for Mind, Body & Spirit</p>
  </div>
</main>

<!-- CTA -->
<section class="cta-buttons">
  <a href="<?= BASE_URL ?>/appointment" class="cta-button">Book Appointment</a>
  <a href="<?= BASE_URL ?>/emergency" class="cta-button emergency">Emergency Call</a>
  <a href="<?= BASE_URL ?>/become_a_donor" class="cta-button become-a-donor">Become a Donor</a>
</section>

<!-- WHY CHOOSE US -->
<section class="why-choose-us">
  <h2>Why Choose Us?</h2>

  <div class="cards-container">
    <?php
    $features = mysqli_query($conn, "SELECT icon, title, description FROM home_features");

    while ($feature = mysqli_fetch_assoc($features)):
      $img = getImageUrl('assets/images/icons', $feature['icon'], BASE_URL . '/assets/images/AyurVedamLogo.png');
    ?>
      <div class="flip-card">
        <div class="flip-card-inner">
          <div class="flip-card-front">
            <img src="<?= htmlspecialchars($img) ?>" alt="<?= htmlspecialchars($feature['title']) ?>" onerror="this.src='<?= BASE_URL ?>/assets/images/AyurVedamLogo.png'">
            <p><?= htmlspecialchars($feature['title']) ?></p>
          </div>
          <div class="flip-card-back">
            <h3><?= htmlspecialchars($feature['title']) ?></h3>
            <p><?= htmlspecialchars($feature['description']) ?></p>
          </div>
        </div>
      </div>
    <?php endwhile; ?>
  </div>
</section>

<!-- =======================
     DEPARTMENTS SECTION
     ======================= -->
<section class="top-departments">
  <h2>Top Departments</h2>

  <div class="department-icons">
    <?php
    $departments = mysqli_query($conn, "SELECT name, icon, link FROM departments");

    while ($dept = mysqli_fetch_assoc($departments)):
      $img = getImageUrl('assets/images/icons', $dept['icon'], BASE_URL . '/assets/images/AyurVedamLogo.png');
    ?>
      <a href="<?= htmlspecialchars($dept['link']) ?>" class="department">
        <img src="<?= htmlspecialchars($img) ?>" class="department-image" alt="<?= htmlspecialchars($dept['name']) ?>" onerror="this.src='<?= BASE_URL ?>/assets/images/AyurVedamLogo.png'">
        <span class="department-text"><?= htmlspecialchars($dept['name']) ?></span>
      </a>
    <?php endwhile; ?>
  </div>
</section>


<!-- TESTIMONIALS -->
<section class="testimonials">
  <h2>What Our Patients Say</h2>

  <div class="testimonial-video-grid">
    <?php
    $testimonials = mysqli_query(
      $conn,
      "SELECT image, title, name, video_url FROM testimonials"
    );

    while ($row = mysqli_fetch_assoc($testimonials)):

      /* Image full path with fallback */
      $img = getImageUrl('assets/images/patients', $row['image'], BASE_URL . '/assets/images/AyurVedamLogo.png');

      /* Video full path (MP4 / YouTube handled) */
      $rawVideo = trim($row['video_url']);

      if (
        strpos($rawVideo, 'http') === 0 ||
        strpos($rawVideo, 'https') === 0
      ) {
        // YouTube or external link
        $video = $rawVideo;
      } else {
        // Local video file
        $video = !empty($rawVideo) ? BASE_URL . '/assets/videos/' . $rawVideo : '';
      }
    ?>
      <div class="video-card"
           style="background-image:url('<?= htmlspecialchars($img) ?>')"
           data-video="<?= htmlspecialchars($video) ?>"
           onerror="this.style.backgroundImage='url(<?= BASE_URL ?>/assets/images/AyurVedamLogo.png)'">

        <!-- PLAY ICON -->
        <div class="play-btn">
          <i class="fas fa-play"></i>
        </div>

        <div class="overlay">
          <div class="text">
            <h3><?= htmlspecialchars($row['title']) ?></h3>
            <p><?= htmlspecialchars($row['name']) ?></p>
          </div>
        </div>

      </div>
    <?php endwhile; ?>
  </div>
</section>

<!-- VIDEO MODAL -->
<div class="video-modal" id="videoModal">
  <div class="video-modal-content">
    <span class="close-modal" id="closeVideo"></span>
    <div id="videoContainer"></div>
  </div>
</div>



<!-- BLOG -->
<section class="blog-section">
  <h2>🩺 Health Tips</h2>

  <div class="blog-slider">
    <div class="blog-track">
      <?php
      $blogs = mysqli_query($conn, "SELECT title, content, image, image_label FROM blog_posts WHERE status = 'published' ORDER BY id DESC");
      if ($blogs && mysqli_num_rows($blogs) > 0):
      while ($blog = mysqli_fetch_assoc($blogs)):
        $img = getImageUrl('assets/images/blog', $blog['image'], BASE_URL . '/assets/images/AyurVedamLogo.png');
      ?>
        <div class="blog-card slider-card">

          <!-- IMAGE WITH BOTTOM TEXT -->
          <div class="blog-image-wrapper">
            <img src="<?= htmlspecialchars($img) ?>" alt="<?= htmlspecialchars($blog['title']) ?>" onerror="this.src='<?= BASE_URL ?>/assets/images/AyurVedamLogo.png'">
            <div class="image-label">
              <?= htmlspecialchars($blog['image_label']) ?>
            </div>
          </div>

          <h3><?= htmlspecialchars($blog['title']) ?></h3>
          <p><?= htmlspecialchars($blog['content']) ?></p>
        </div>
      <?php endwhile; ?>

      <!-- DUPLICATE FOR INFINITE LOOP -->
      <?php
      mysqli_data_seek($blogs, 0);
      while ($blog = mysqli_fetch_assoc($blogs)):
        $img = getImageUrl('assets/images/blog', $blog['image'], BASE_URL . '/assets/images/AyurVedamLogo.png');
      ?>
        <div class="blog-card slider-card">

          <div class="blog-image-wrapper">
            <img src="<?= htmlspecialchars($img) ?>" alt="<?= htmlspecialchars($blog['title']) ?>" onerror="this.src='<?= BASE_URL ?>/assets/images/AyurVedamLogo.png'">
            <div class="image-label">
              <?= htmlspecialchars($blog['image_label']) ?>
            </div>
          </div>

          <h3><?= htmlspecialchars($blog['title']) ?></h3>
          <p><?= htmlspecialchars($blog['content']) ?></p>
        </div>
      <?php endwhile; ?>
      <?php else: ?>
        <div class="blog-card slider-card">
          <h3>Health Tips Coming Soon</h3>
          <p>Published wellness articles will appear here.</p>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>
