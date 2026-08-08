<?php
session_start();
require_once __DIR__ . "/../config/db.php";
include_once __DIR__ . "/../auth/send_otp_mail.php";

$email = $_SESSION['reset_email'] ?? null;

if(!$email){
    header("Location: guest_forgot_password.php");
    exit();
}
?>

<!DOCTYPE html>
<html>
<head>
<title>Verify OTP</title>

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
  width:350px;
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
  border:none;
  cursor:pointer;
  color:white;
}
.verify-btn{background:green;}
.resend-btn{background:green;opacity:0.5;}
.resend-btn:enabled{opacity:1;}
.error{color:red;}
.timer{color:yellow;}
</style>

</head>

<body>

<div class="box">

<h2>Verify OTP</h2>

<p class="timer">Time Left: <span id="countdown">300</span> sec</p>

<form method="post">
<input type="text" name="otp" placeholder="Enter OTP" required>
<button name="verify" class="verify-btn">Verify OTP</button>
</form>

<form method="post">
<button name="resend" class="resend-btn" id="resendBtn" disabled>Resend OTP</button>
</form>

<?php

// VERIFY OTP
if(isset($_POST['verify'])){

    $otp = $_POST['otp'];

    $check = $conn->query("
        SELECT * FROM password_resets 
        WHERE email='$email' AND otp='$otp'
        ORDER BY id DESC LIMIT 1
    ");

    if($check->num_rows > 0){

        $row = $check->fetch_assoc();

        if(time() - strtotime($row['created_at']) <= 300){

            $_SESSION['otp_verified'] = true;
            header("Location: guest_reset_password.php");
            exit();

        } else {
            echo "<p class='error'>OTP expired</p>";
        }

    } else {
        echo "<p class='error'>Invalid OTP</p>";
    }
}

// RESEND OTP
if(isset($_POST['resend'])){

    $otp = rand(100000,999999);

    $conn->query("INSERT INTO password_resets(email,otp,created_at) VALUES('$email','$otp',NOW())");

    if(sendOTP($email,$otp)){
        echo "<script>alert('OTP Resent Successfully');</script>";
    }
}
?>

</div>

<script>
let timeLeft = 300;
let btn = document.getElementById("resendBtn");

let timer = setInterval(()=>{
    timeLeft--;
    document.getElementById("countdown").innerHTML = timeLeft;

    if(timeLeft <= 0){
        clearInterval(timer);
        btn.disabled = false;
    }
},1000);

setTimeout(()=>{btn.disabled=false;},30000);
</script>

</body>
</html>