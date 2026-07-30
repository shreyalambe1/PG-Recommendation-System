<?php
session_start();
require "db.php";

if(!isset($_SESSION['otp_verified'])){
    header("Location: guest_forgot_password.php");
    exit();
}

$email = $_SESSION['reset_email'];
?>

<!DOCTYPE html>
<html>
<head>
<title>Reset Password</title>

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
input,button{
  width:100%;
  padding:10px;
  margin:10px 0;
}
button{
  background:green;
  color:white;
  border:none;
}
.error{color:red;}
.success{color:lightgreen;}
.input-box{position:relative;}
.eye{position:absolute;right:10px;top:50%;transform:translateY(-50%);cursor:pointer;color:black;}
</style>

</head>

<body>

<div class="box">

<h2>Reset Password</h2>

<form method="post">

<div class="input-box">
<input type="password" id="pass" name="pass" placeholder="New Password" required>
<span class="eye" onclick="toggle('pass')">👁️</span>
</div>

<div class="input-box">
<input type="password" id="cpass" name="cpass" placeholder="Confirm Password" required>
<span class="eye" onclick="toggle('cpass')">👁️</span>
</div>

<button name="reset">Update Password</button>

</form>

<?php
if(isset($_POST['reset'])){

    $p = $_POST['pass'];
    $cp = $_POST['cpass'];

    if(strlen($p) < 6){
        echo "<p class='error'>Minimum 6 characters required</p>";
    }
    elseif($p != $cp){
        echo "<p class='error'>Passwords do not match</p>";
    }
    else{

        $hash = password_hash($p, PASSWORD_DEFAULT);

        $conn->query("UPDATE guests SET password='$hash' WHERE email='$email'");
        $conn->query("DELETE FROM password_resets WHERE email='$email'");

        session_destroy();

        echo "<p class='success'>Password Updated Successfully!</p>";

        echo "<script>
        setTimeout(function(){
            window.location='guest_login.php';
        },2000);
        </script>";
    }
}
?>

</div>

<script>
function toggle(id){
    let input = document.getElementById(id);
    if(input.type === "password"){
        input.type = "text";
    } else {
        input.type = "password";
    }
}
</script>

</body>
</html>