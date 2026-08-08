<?php
session_start();
require_once __DIR__ . "/../config/db.php";
include_once __DIR__ . "/../auth/send_otp_mail.php";
?>

<!DOCTYPE html>
<html>
<head>
<title>Forgot Password</title>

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
  cursor:pointer;
}
.error{color:red;}
.success{color:lightgreen;}
</style>

</head>

<body>

<div class="box">

<h2>Forgot Password</h2>

<form method="post">
<input type="email" name="email" placeholder="Enter Email" required>
<button type="submit" name="send">Send OTP</button>
</form>

<?php
if(isset($_POST['send'])){

    $email = trim($_POST['email']);

    $check = $conn->query("SELECT * FROM owners WHERE email='$email'");

    if($check->num_rows > 0){

        $otp = rand(100000,999999);

        $conn->query("INSERT INTO password_resets(email,otp,created_at)
                      VALUES('$email','$otp',NOW())");

        if(sendOTP($email,$otp)){

            $_SESSION['reset_email'] = $email;
            $_SESSION['otp_time'] = time();

            header("Location: verify_otp.php");
            exit();

        } else {
            echo "<p class='error'>Email sending failed</p>";
        }

    } else {
        echo "<p class='error'>Email not found</p>";
    }
}
?>

</div>

</body>
</html>