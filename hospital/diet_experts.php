<?php 
require_once __DIR__ . '/../config/db.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Diet & Wellness Experts – AyurVedam</title>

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
<h1>Our Diet & Wellness Experts</h1>

<div class="doctor-row">

<?php

$stmt = $conn->prepare("
  SELECT name, qualification, specialty, experience, image_path 
  FROM doctors 
  WHERE department = 'Diet & Wellness'
");

$stmt->execute();
$result = $stmt->get_result();

if($result->num_rows > 0){

  while ($row = $result->fetch_assoc()) {

    $name = htmlspecialchars($row['name']);
    $qualification = htmlspecialchars($row['qualification']);
    $experience = htmlspecialchars($row['experience']);
    $specialty = htmlspecialchars($row['specialty']);

    $imagePath = !empty($row['image_path']) 
        ? "assets/images/doctors/" . htmlspecialchars($row['image_path'])
        : "assets/images/default.png";

    echo "
      <div class='doctor-card'>
        <img src='{$imagePath}' alt='{$name}'>
        <h3>{$name}</h3>
        <p>{$qualification}</p>
        <p>Experience: {$experience}</p>";

    if (!empty($specialty)) {
      echo "<span class='badge'>{$specialty}</span>";
    }

    echo "</div>";
  }

}else{
  echo "<p style='text-align:center;'>No Diet & Wellness Experts Found.</p>";
}

$stmt->close();

?>

</div>
</div>

<!-- ✅ FOOTER INCLUDE -->
<?php include __DIR__ . '/../includes/footer.php'; ?>

</body>
</html>
