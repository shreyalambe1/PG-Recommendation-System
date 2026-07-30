<?php
session_start();
require "db.php";

// check access
if(!isset($_SESSION['otp_verified']) || !isset($_SESSION['reset_email'])){
    header("Location: forgot_password.php");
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

.input-box{
  position:relative;
}

input{
  width:100%;
  padding:10px;
  margin:10px 0;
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
  cursor:pointer;
}
button:hover{
  background:#2e7d32;
}

.error{color:red;}
.success{color:lightgreen;}
</style>

</head>

<body>

<div class="box">

<h2>🔑 Reset Password</h2>

<form method="post">

<div class="input-box">
    <input type="password" id="pass" name="pass" placeholder="New Password" required>
    <span class="eye" onclick="togglePass('pass', this)">👁️</span>
</div>

<div class="input-box">
    <input type="password" id="cpass" name="cpass" placeholder="Confirm Password" required>
    <span class="eye" onclick="togglePass('cpass', this)">👁️</span>
</div>

<button type="submit" name="reset">Update Password</button>

</form>

<?php
if(isset($_POST['reset'])){

    $pass = $_POST['pass'];
    $cpass = $_POST['cpass'];

    // validation
    if(strlen($pass) < 6){
        echo "<p class='error'>Minimum 6 characters required</p>";
    }
    elseif($pass !== $cpass){
        echo "<p class='error'>Passwords do not match</p>";
    }
    else{

        // 🔐 HASH PASSWORD
        $hashed = password_hash($pass, PASSWORD_DEFAULT);

        $update = $conn->query("UPDATE owners SET password='$hashed' WHERE email='$email'");

        if($update){

            // delete OTP
            $conn->query("DELETE FROM password_resets WHERE email='$email'");

            // destroy session
            session_destroy();

            echo "<p class='success'>Password Updated Successfully! Redirecting...</p>";

            // 🔥 AUTO REDIRECT
            echo "<script>
                setTimeout(function(){
                    window.location.href='owner_login.php';
                },2000);
            </script>";

        } else {
            echo "<p class='error'>Database update failed</p>";
        }
    }
}
?>

</div>

<script>
// 👁️ Toggle password visibility
function togglePass(id, el){
    let input = document.getElementById(id);
    if(input.type === "password"){
        input.type = "text";
        el.innerHTML = "🙈";
    } else {
        input.type = "password";
        el.innerHTML = "👁️";
    }
}
</script>

</body>
</html>