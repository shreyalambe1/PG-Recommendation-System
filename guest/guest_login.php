<?php
session_start();
require_once __DIR__ . "/../config/db.php";

$redirect = trim((string) ($_GET['redirect'] ?? ''));
$loginMessage = trim((string) ($_GET['message'] ?? ''));

function guestLoginRedirectTarget(string $redirect): string
{
    if ($redirect !== '') {
        return $redirect;
    }

    return 'guest_dashboard.php';
}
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

/* NEW for eye */
.input-box{
  position:relative;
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

.error{
  color:red;
}

.success{
  color:lightgreen;
}

.notice{
  color:#ffe082;
  background:#4e3f0a;
  padding:10px 12px;
  border-radius:8px;
  margin-bottom:15px;
}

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

<?php if ($redirect !== '' || $loginMessage === 'login_required'): ?>
  <p class="notice">Please login/register to continue booking</p>
<?php endif; ?>

<form method="post">

<input type="email" name="email" placeholder="Email" required>

<!-- PASSWORD WITH EYE -->
<div class="input-box">
    <input type="password" id="password" name="password" placeholder="Password" required>
    <span class="eye" onclick="togglePass()">👁️</span>
</div>

<button type="submit" name="login">Login</button>

</form>

<div class="link">

<?php
$registerQuery = '';

if ($redirect !== '') {
    $registerQuery = '?redirect=' . urlencode($redirect);
}
?>

<p>
  New user?
  <a href="guest_registration.php<?php echo $registerQuery; ?>">
    Register here
  </a>
</p>

<p>
  <a href="guest_forgot_password.php">
    Forgot Password?
  </a>
</p>

</div>

<?php

if(isset($_POST['login'])){

    $email = trim($_POST['email']);
    $password = trim($_POST['password']);

    // VALIDATIONS
    if(empty($email) || empty($password)){

        echo "<p class='error'>All fields are required!</p>";

    }
    elseif(!filter_var($email, FILTER_VALIDATE_EMAIL)){

        echo "<p class='error'>Enter valid email!</p>";

    }
    elseif(strlen($password) < 6){

        echo "<p class='error'>Password must be at least 6 characters!</p>";

    }
    else{

        $sql = "SELECT * FROM guests WHERE email='$email'";
        $result = $conn->query($sql);

        if($result->num_rows > 0){

            $row = $result->fetch_assoc();
            $guest_id = $row['id'];

            // VERIFY HASHED PASSWORD
            if(password_verify($password, $row['password'])){

                $_SESSION['guest'] = $email;
                $_SESSION['user_id'] = intval($guest_id);
                $_SESSION['user_name'] = trim((string) ($row['name'] ?? ''));

                $conn->query("INSERT INTO guest_login_logs(guest_id) VALUES('$guest_id')");

                echo "<p class='success'>Login Successful!</p>";

                $target = guestLoginRedirectTarget($redirect);

                header("refresh:2;url=$target");

            } else {

                echo "<p class='error'>Invalid Email or Password!</p>";

            }

        } else {

            echo "<p class='error'>Invalid Email or Password!</p>";

        }
    }
}
?>

</div>

<!-- TOGGLE SCRIPT -->
<script>
function togglePass(){

    let input = document.getElementById("password");

    if(input.type === "password"){
        input.type = "text";
    }else{
        input.type = "password";
    }
}
</script>

</body>
</html>