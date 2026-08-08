<?php
session_start();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>PG Finder</title>

<style>
body {
  margin: 0;
  font-family: Arial, sans-serif;
  background-color: #f4f6f8;
}

/* Navbar */
.navbar {
  background: linear-gradient(90deg, #4CAF50, #2e7d32);
  color: white;
  padding: 15px 30px;
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
}

.navbar h1 {
  margin: 0;
  font-size: 28px;
}

.nav-links {
  display: flex;
  flex-wrap: wrap;
}

.nav-links a {
  color: white;
  margin-left: 20px;
  text-decoration: none;
  font-weight: bold;
  transition: 0.3s;
}

.nav-links a:hover {
  color: #dcedc8;
}

/* Hero Section */
.hero {
  text-align: center;
  padding: 120px 20px;
  color: white;
  background:
    linear-gradient(rgba(0,0,0,0.6), rgba(0,0,0,0.6)),
    url('https://images.unsplash.com/photo-1505693416388-ac5ce068fe85');
  background-size: cover;
  background-position: center;
}

.hero h2 {
  font-size: 45px;
  margin-bottom: 10px;
}

.hero p {
  font-size: 18px;
  margin-bottom: 25px;
}

.hero button {
  padding: 14px 30px;
  font-size: 16px;
  border: none;
  background: #4CAF50;
  color: white;
  cursor: pointer;
  border-radius: 25px;
  transition: 0.3s;
}

.hero button:hover {
  background: #2e7d32;
  transform: scale(1.05);
}

/* Features */
.features {
  display: flex;
  justify-content: space-around;
  padding: 60px 20px;
  text-align: center;
  flex-wrap: wrap;
  gap: 20px;
}

.feature-box {
  background: white;
  padding: 25px;
  width: 25%;
  min-width: 250px;
  border-radius: 15px;
  box-shadow: 0 5px 15px rgba(0,0,0,0.1);
  transition: 0.3s;
}

.feature-box:hover {
  transform: translateY(-10px);
}

.feature-box img {
  width: 80px;
  margin-bottom: 15px;
}

.feature-box h3 {
  margin-bottom: 10px;
}

/* Footer */
.footer {
  text-align: center;
  padding: 15px;
  background-color: #333;
  color: white;
}

/* Responsive */
@media(max-width: 768px) {

  .navbar {
    flex-direction: column;
    align-items: center;
  }

  .nav-links {
    margin-top: 10px;
  }

  .nav-links a {
    margin: 10px;
  }

  .hero h2 {
    font-size: 32px;
  }

  .feature-box {
    width: 90%;
  }
}
</style>
</head>

<body>

<!-- Navbar -->
<div class="navbar">

  <h1>🏠 PG Recommendation</h1>

  <div class="nav-links">
    <a href="index.php">Home</a>
   

    <!-- Always Visible -->
    <a href="guest/guest_login.php">Guest</a>
    <a href="owner/owner_login.php">Owner</a>
  </div>

</div>

<!-- Hero Section -->
<div class="hero">

  <h2>Find Your Perfect PG Easily</h2>

  <p>
    Search from hundreds of verified PGs near you
  </p>

  <button onclick="goToSearch()">
    Explore PGs
  </button>

</div>

<!-- Features -->
<div class="features">

  <div class="feature-box">
    <img src="https://cdn-icons-png.flaticon.com/512/622/622669.png">

    <h3>Easy Search</h3>

    <p>
      Find PGs by location, price, and amenities.
    </p>
  </div>

  <div class="feature-box">
    <img src="https://cdn-icons-png.flaticon.com/512/1046/1046857.png">

    <h3>Verified Listings</h3>

    <p>
      All PGs are verified for safety and comfort.
    </p>
  </div>

  <div class="feature-box">
    <img src="https://cdn-icons-png.flaticon.com/512/1170/1170576.png">

    <h3>Affordable Prices</h3>

    <p>
      Choose PGs that fit your budget.
    </p>
  </div>

</div>

<!-- Footer -->
<div class="footer">
  <p>© 2026 PG Recommendation System | All Rights Reserved</p>
</div>

<script>

function goToSearch() {

  window.location.href = "guest/explore_pg.php";

}

</script>

</body>
</html>