<?php 
require_once __DIR__ . '/../config/db.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Our Doctors – AyurVedam</title>

<!-- Google Font -->
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">

<!-- Common Navbar CSS -->
<link rel="stylesheet" href="assets/css/global/navbar.css">

<!-- Common Doctors CSS -->
<link rel="stylesheet" href="assets/css/pages/doctors.css">

<!-- Global CSS -->
<link rel="stylesheet" href="assets/css/style.css">

</head>

<body>

<!-- ✅ NAVBAR INCLUDE -->
<?php include __DIR__ . '/../includes/navbar.php'; ?>

<div class="container">
<h1>Our Doctors</h1>

<?php

$departments = [
  'Senior Doctor',
  'Junior Doctor',
  'Visiting Consultant',
  'Therapist',
  'Diet & Wellness',
  'Emergency'
];

foreach ($departments as $dept) {

  $stmt = $conn->prepare("
    SELECT name, qualification, specialty, experience, availability, image_path 
    FROM doctors 
    WHERE department = ?
  ");

  $stmt->bind_param("s", $dept);
  $stmt->execute();
  $result = $stmt->get_result();

  if ($result->num_rows > 0) {

    echo "<h2>" . htmlspecialchars($dept) . "</h2>";
    echo "<div class='doctor-row'>";

    while ($row = $result->fetch_assoc()) {

      $name = htmlspecialchars($row['name']);
      $qualification = htmlspecialchars($row['qualification']);
      $specialty = htmlspecialchars($row['specialty']);
      $experience = htmlspecialchars($row['experience']);
      $availability = htmlspecialchars($row['availability']);

      $imagePath = !empty($row['image_path']) 
        ? "assets/images/doctors/" . htmlspecialchars($row['image_path'])
        : "assets/images/default.png";

      echo "
        <div class='doctor-card'>
          <img src='{$imagePath}' alt='{$name}'>
          <h3>{$name}</h3>
          <p>{$qualification}</p>";

      if (!empty($experience)) {
        echo "<p>Experience: {$experience}</p>";
      }

      if (!empty($availability)) {
        echo "<p>Available: {$availability}</p>";
      }

      if (!empty($specialty)) {
        echo "<span class='badge'>{$specialty}</span>";
      }

      echo "</div>";
    }

    echo "</div>";
  }

  $stmt->close();
}
?>

</div>

<!-- ✅ FOOTER INCLUDE -->
<?php include __DIR__ . '/../includes/footer.php'; ?>

</body>
</html>
