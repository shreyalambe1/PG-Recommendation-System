<?php
session_start();
require_once __DIR__ . "/../config/db.php";

$email = $_SESSION['reset_email'] ?? null;

if(!$email){
    header("Location: forgot_password.php");
    exit();
}

include "send_otp_mail.php";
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

.verify-btn{
  background:green;
}

.verify-btn:hover{
  background:#2e7d32;
}

.resend-btn{
  background:green;
  opacity:0.5;
}

.resend-btn:enabled{
  opacity:1;
}

.resend-btn:hover:enabled{
  background:#2e7d32;
}

.error{color:red;}
.success{color:lightgreen;}

.timer{
  color:yellow;
  font-size:18px;
}
</style>

</head>

<body>

<div class="box">

<h2>Verify OTP</h2>

<p class="timer">Time Left: <span id="countdown">300</span> sec</p>

<!-- VERIFY FORM -->
<form method="post">
    <input type="text" name="otp" placeholder="Enter OTP" required>
    <button type="submit" name="verify" class="verify-btn">Verify OTP</button>
</form>

<!-- RESEND FORM -->
<form method="post">
    <button type="submit" name="resend" class="resend-btn" id="resendBtn" disabled>
        🔁 Resend OTP
    </button>
</form>

<?php

// ================= VERIFY OTP =================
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

            header("Location: reset_password.php");
            exit();

        } else {
            echo "<p class='error'>OTP expired</p>";
        }

    } else {
        echo "<p class='error'>Invalid OTP</p>";
    }
}

// ================= RESEND OTP =================
if(isset($_POST['resend']) && $email){

    $otp = rand(100000,999999);

    $insert = $conn->query("
        INSERT INTO password_resets(email,otp,created_at)
        VALUES('$email','$otp',NOW())
    ");

    if($insert){

        $mailSent = sendOTP($email, $otp);

        if($mailSent){

            $_SESSION['otp_time'] = time();

            echo "<script>alert('OTP Resent Successfully');</script>";

        } else {
            echo "<p class='error'>Action not performed (Email failed)</p>";
        }

    } else {
        echo "<p class='error'>Action not performed (DB error)</p>";
    }
}

?>

</div>

<!-- TIMER SCRIPT -->
<script>
let timeLeft = 300;
let resendBtn = document.getElementById("resendBtn");

let timer = setInterval(() => {

    timeLeft--;
    document.getElementById("countdown").innerHTML = timeLeft;

    if(timeLeft <= 0){
        clearInterval(timer);
        document.getElementById("countdown").innerHTML = "Expired";
        resendBtn.disabled = false;
    }

},1000);

// enable resend after 30 seconds
setTimeout(() => {
    resendBtn.disabled = false;
}, 30000);
</script>

</body>
</html>