<?php
session_start();
require "db.php";
?>

<!DOCTYPE html>
<html>
<head>
<title>Guest Login</title>

<style>
body{
  font-family: Arial;
  background:#222;
  color:white;
  text-align:center;
  padding-top:100px;
}
.box{
  background:#333;
  padding:30px;
  width:320px;
  margin:auto;
  border-radius:10px;
}
input{
  width:100%;
  padding:10px;
  margin:10px 0;
}
button{
  width:100%;
  padding:10px;
  background:green;
  color:white;
  border:none;
  cursor:pointer;
}
button:hover{
  background:#2e7d32;
}
.error{color:red;}
.success{color:lightgreen;}

.link{
  margin-top:15px;
}
.link a{
  color:#90ee90;
  text-decoration:none;
}
</style>

</head>

<body>

<div class="box">
<h2>👤 Guest Login</h2>

<form method="post">

<input type="email" name="email" placeholder="Email" required>
<input type="password" name="password" placeholder="Password" required>

<button type="submit" name="login">Login</button>

</form>

<div class="link">
  <p>New user? <a href="guest_registration.php">Register here</a></p>
</div>

<?php
if(isset($_POST['login'])){

    $email = trim($_POST['email']);
    $password = trim($_POST['password']);

    // 🔴 EMPTY CHECK
    if(empty($email) || empty($password)){
        echo "<p class='error'>All fields are required!</p>";
    }

    // 🔴 EMAIL VALIDATION
    elseif(!filter_var($email, FILTER_VALIDATE_EMAIL)){
        echo "<p class='error'>Enter valid email!</p>";
    }

    // 🔴 PASSWORD LENGTH
    elseif(strlen($password) < 6){
        echo "<p class='error'>Password must be at least 6 characters!</p>";
    }

    else{

        // 🔍 CHECK USER
        $sql = "SELECT * FROM guests WHERE email='$email' AND password='$password'";
        $result = $conn->query($sql);

        if($result->num_rows > 0){

            $row = $result->fetch_assoc();
            $guest_id = $row['id'];

            $_SESSION['guest'] = $email;

            // ✅ SAVE LOGIN LOG
            $conn->query("INSERT INTO guest_login_logs(guest_id) VALUES('$guest_id')");

            echo "<p class='success'>Login Successful!</p>";

            header("refresh:2;url=guest_dashboard.php");

        } else {
            echo "<p class='error'>Invalid Email or Password!</p>";
        }
    }
}
?>

</div>

</body>
</html>