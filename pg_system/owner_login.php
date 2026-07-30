<?php
session_start();
require "db.php";
?>

<!DOCTYPE html>
<html>
<head>
<title>Owner Login</title>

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
<h2>🏠 Owner Login</h2>

<form method="post">
<input type="email" name="email" placeholder="Email" required>
<input type="password" name="password" placeholder="Password" required>
<button type="submit" name="login">Login</button>
</form>

<div class="link">
  <p>New user? <a href="owner_register.php">Register here</a></p>
</div>

<?php
if(isset($_POST['login'])){

    $email = trim($_POST['email']);
    $password = trim($_POST['password']);

    if(empty($email) || empty($password)){
        echo "<p class='error'>All fields required!</p>";
    }
    elseif(!filter_var($email, FILTER_VALIDATE_EMAIL)){
        echo "<p class='error'>Invalid Email!</p>";
    }
    elseif(strlen($password) < 6){
        echo "<p class='error'>Password must be at least 6 characters!</p>";
    }
    else{

        $sql = "SELECT * FROM owners WHERE email='$email' AND password='$password'";
        $result = $conn->query($sql);

        if($result->num_rows > 0){

            $row = $result->fetch_assoc();
            $owner_id = $row['id'];

            $_SESSION['owner'] = $email;

            // ✅ SAVE LOGIN LOG
            $conn->query("INSERT INTO owner_login_logs(owner_id) VALUES('$owner_id')");

            echo "<p class='success'>Login Successful!</p>";

            // ✅ REDIRECT TO PG MANAGEMENT
            header("refresh:2;url=pg_management.php");

        } else {
            echo "<p class='error'>Invalid Email or Password!</p>";
        }
    }
}
?>

</div>

</body>
</html>