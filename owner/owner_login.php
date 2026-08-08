<?php
session_start();
require_once __DIR__ . "/../config/db.php";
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

/* NEW: for eye positioning */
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
.error{color:red;}
.success{color:lightgreen;}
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

<!-- 🔥 PASSWORD WITH EYE -->
<div class="input-box">
    <input type="password" id="password" name="password" placeholder="Password" required>
    <span class="eye" onclick="togglePass()">👁️</span>
</div>

<button type="submit" name="login">Login</button>
</form>

<div class="link">
  <p>New user? <a href="owner_register.php">Register here</a></p>
   <p><a href="../auth/forgot_password.php">Forgot Password?</a></p>
</div>

<?php
if(isset($_POST['login'])){

    $email = trim($_POST['email']);
    $password = trim($_POST['password']);

    if(empty($email) || empty($password)){
        echo "<p class='error'>All fields required!</p>";
    }
    else{

        $sql = "SELECT * FROM owners WHERE email='$email'";
        $result = $conn->query($sql);

        if($result->num_rows > 0){

            $row = $result->fetch_assoc();
            $owner_id = $row['id'];

            if(password_verify($password, $row['password'])){

                $_SESSION['owner'] = $email;

                $conn->query("INSERT INTO owner_login_logs(owner_id) VALUES('$owner_id')");

                echo "<p class='success'>Login Successful!</p>";

                header("refresh:2;url=pg_management.php");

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

<!-- 🔥 TOGGLE SCRIPT -->
<script>
function togglePass(){
    let input = document.getElementById("password");

    if(input.type === "password"){
        input.type = "text";
    } else {
        input.type = "password";
    }
}
</script>

</body>
</html>
</html>