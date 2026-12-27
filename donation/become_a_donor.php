<?php
require_once __DIR__ . '/../config/db.php';

/* FETCH DONATION DATA */
$stmt = $conn->prepare("SELECT * FROM donation_details WHERE status = 1 LIMIT 1");
$stmt->execute();
$result = $stmt->get_result();
$data = $result->fetch_assoc();
$stmt->close();

/* Prevent undefined index errors */
$data = $data ?? [];

function buildDonationApplyLink(string $baseLink, string $type): string
{
    $fallback = "donation/donation_form.php?type={$type}";
    $baseLink = trim($baseLink);

    if ($baseLink === '' || $baseLink === '#') {
        return $fallback;
    }

    $parts = parse_url($baseLink);
    if ($parts === false) {
        return $fallback;
    }

    $queryParams = [];
    if (isset($parts['query'])) {
        parse_str($parts['query'], $queryParams);
    }
    $queryParams['type'] = $type;
    $newQuery = http_build_query($queryParams);

    $result = '';
    if (isset($parts['scheme'])) {
        $result .= $parts['scheme'] . '://';
    }
    if (isset($parts['user'])) {
        $result .= $parts['user'];
        if (isset($parts['pass'])) {
            $result .= ':' . $parts['pass'];
        }
        $result .= '@';
    }
    if (isset($parts['host'])) {
        $result .= $parts['host'];
    }
    if (isset($parts['port'])) {
        $result .= ':' . $parts['port'];
    }
    if (isset($parts['path'])) {
        $result .= $parts['path'];
    }

    $result .= '?' . $newQuery;

    if (isset($parts['fragment'])) {
        $result .= '#' . $parts['fragment'];
    }

    return $result === '' ? $fallback : $result;
}

$organApplyLink = buildDonationApplyLink((string) ($data['organ_link'] ?? ''), 'organ');
$bloodApplyLink = buildDonationApplyLink((string) ($data['blood_link'] ?? ''), 'blood');
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Become a Donor – AyurVedam</title>

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/global/navbar.css">
<link rel="stylesheet" href="assets/css/pages/donation.css">
<link rel="stylesheet" href="assets/css/style.css">
</head>

<body>

<?php include __DIR__ . '/../includes/navbar.php'; ?>

<!-- HERO SECTION -->
<section class="donor-hero"
  style="background-image:
    linear-gradient(rgba(0,0,0,0.64), rgba(0,0,0,0.64)),
    url('assets/images/donation/<?= htmlspecialchars($data['hero_image'] ?? 'default.jpg') ?>');
    background-size:cover;
    background-position:center;
    background-repeat:no-repeat;">
  
  <h1><?= htmlspecialchars($data['section_title'] ?? 'Become a Life Saver') ?></h1>
  <p><?= htmlspecialchars($data['section_description'] ?? 'Join our mission to save lives.') ?></p>
</section>

<!-- DONOR CARDS -->
<section class="donor-section">

  <!-- ORGAN DONATION CARD -->
  <div class="donor-card">
    <img src="assets/images/donation/<?= htmlspecialchars($data['organ_image'] ?? 'default-organ.png') ?>" alt="Organ Donation">
    
    <div class="donor-content">
      <h2><?= htmlspecialchars($data['organ_title'] ?? 'Organ Donation') ?></h2>
      <p><?= htmlspecialchars($data['organ_description'] ?? '') ?></p>
      
      <a href="<?= htmlspecialchars($organApplyLink) ?>" class="btn-donor">
        Apply Now
      </a>
    </div>
  </div>

  <!-- BLOOD DONATION CARD -->
  <div class="donor-card reverse">
    <img src="assets/images/donation/<?= htmlspecialchars($data['blood_image'] ?? 'default-blood.png') ?>" alt="Blood Donation">
    
    <div class="donor-content">
      <h2><?= htmlspecialchars($data['blood_title'] ?? 'Blood Donation') ?></h2>
      <p><?= htmlspecialchars($data['blood_description'] ?? '') ?></p>
      
      <a href="<?= htmlspecialchars($bloodApplyLink) ?>" class="btn-donor">
        Apply Now
      </a>
    </div>
  </div>

</section>

<?php include __DIR__ . '/../includes/footer.php'; ?>

</body>
</html>
