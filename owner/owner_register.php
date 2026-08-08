<?php
session_start();
require_once __DIR__ . "/../config/db.php";
?>

<!DOCTYPE html>
<html>
<head>
<title>Owner Registration</title>

<style>
body{
  font-family: Arial;
  background:#222;
  color:white;
  text-align:center;
  padding-top:50px;
}
.box{
  background:#333;
  padding:30px;
  width:320px;
  margin:auto;
  border-radius:10px;
}
input, select{
  width:100%;
  padding:10px;
  margin:8px 0;
}
.pass-box{
  position: relative;
}
.eye{
  position:absolute;
  right:10px;
  top:50%;
  transform:translateY(-50%);
  cursor:pointer;
  color:black;
}
button{
  width:100%;
  padding:10px;
  background:green;
  color:white;
  border:none;
}
.error{color:red;}
.success{color:lightgreen;}
</style>

</head>

<body>

<div class="box">
<h2>🏠 Owner Registration</h2>

<form method="post">

<input type="text" name="name" placeholder="Full Name" pattern="[A-Za-z ]{3,}" required>

<input type="text" name="phone" placeholder="Phone Number" pattern="[0-9]{10}" required>

<input type="text" name="address" placeholder="Address" required>

<select name="gender" required>
  <option value="">Select Gender</option>
  <option value="Male">Male</option>
  <option value="Female">Female</option>
  <option value="Other">Other</option>
</select>

<input type="email" name="email" placeholder="Email ID" required>

<div class="pass-box">
  <input type="password" id="password" name="password"
  placeholder="Password"
  pattern="(?=.*[A-Za-z])(?=.*\d).{6,}" required>
  <span class="eye" onclick="togglePass('password')">👁️</span>
</div>

<div class="pass-box">
  <input type="password" id="confirm" name="confirm_password"
  placeholder="Confirm Password" required>
  <span class="eye" onclick="togglePass('confirm')">👁️</span>
</div>

<button type="submit" name="register">Register</button>

</form>

<?php
if(isset($_POST['register'])){

  $name = trim($_POST['name']);
  $phone = trim($_POST['phone']);
  $address = trim($_POST['address']);
  $gender = trim($_POST['gender']);
  $email = trim($_POST['email']);

  // 🔥 FIX START
  $raw_password = trim($_POST['password']);
  $confirm = trim($_POST['confirm_password']);
  // 🔥 FIX END

  // VALIDATIONS
  if(!preg_match("/^[A-Za-z ]{3,}$/", $name)){
      echo "<p class='error'>Invalid Name</p>";
  }
  elseif(!preg_match("/^[0-9]{10}$/", $phone)){
      echo "<p class='error'>Invalid Phone</p>";
  }
  elseif(empty($address)){
      echo "<p class='error'>Address required</p>";
  }
  elseif(empty($gender)){
      echo "<p class='error'>Select Gender</p>";
  }
  elseif(!filter_var($email, FILTER_VALIDATE_EMAIL)){
      echo "<p class='error'>Invalid Email</p>";
  }
  elseif(!preg_match("/^(?=.*[A-Za-z])(?=.*\d).{6,}$/", $raw_password)){
      echo "<p class='error'>Weak Password</p>";
  }
  elseif($raw_password !== $confirm){
      echo "<p class='error'>Passwords do not match</p>";
  }
  else{

      // 🔥 HASH PASSWORD
      $password = password_hash($raw_password, PASSWORD_DEFAULT);

      $check = $conn->query("SELECT * FROM owners WHERE email='$email'");

      if($check->num_rows > 0){
          echo "<p class='error'>Email already exists</p>";
      }
      else{

          $sql = "INSERT INTO owners(name, phone, address, gender, email, password)
                  VALUES('$name', '$phone', '$address', '$gender', '$email', '$password')";

          if($conn->query($sql)){
              echo "<p class='success'>Registered Successfully</p>";
              header("refresh:2;url=owner_login.php");
          } else {
              echo "<p class='error'>".$conn->error."</p>";
          }
      }
  }
}
?>

</div>

<script>
function togglePass(id){
  let input = document.getElementById(id);
  input.type = (input.type === "password") ? "text" : "password";
}
</script>

</body>
</html>