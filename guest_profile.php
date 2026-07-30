<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require "db.php";

if(!isset($_SESSION['guest'])){
    header("Location: guest_login.php");
    exit();
}

function guestProfileColumnExists($conn, $column){
    $column = $conn->real_escape_string($column);
    $result = $conn->query("SHOW COLUMNS FROM guests LIKE '$column'");
    return $result && $result->num_rows > 0;
}

function ensureGuestProfileColumns($conn){

    if(!guestProfileColumnExists($conn, 'location')){
        $conn->query("ALTER TABLE guests ADD COLUMN location VARCHAR(150) NULL AFTER phone");
    }

    if(!guestProfileColumnExists($conn, 'profile_image')){
        $conn->query("ALTER TABLE guests ADD COLUMN profile_image VARCHAR(255) NULL AFTER location");
    }
}

ensureGuestProfileColumns($conn);

$email = $_SESSION['guest'];

$stmt = $conn->prepare("SELECT * FROM guests WHERE email=?");
$stmt->bind_param("s", $email);
$stmt->execute();

$guest = $stmt->get_result()->fetch_assoc();

if(!$guest){
    header("Location: guest_login.php");
    exit();
}

$error = '';

if(isset($_POST['save_profile'])){

    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $profileImage = trim($guest['profile_image'] ?? '');

    if($name === ''){

        $error = 'Name is required.';

    } elseif(!preg_match('/^[0-9]{10}$/', $phone)){

        $error = 'Phone number must be 10 digits.';

    } else {

        /* IMAGE UPLOAD */

        if(
            isset($_FILES['profile_image']) &&
            $_FILES['profile_image']['error'] !== UPLOAD_ERR_NO_FILE
        ){

            if($_FILES['profile_image']['error'] === UPLOAD_ERR_OK){

                $tmp = $_FILES['profile_image']['tmp_name'];

                $allowedTypes = [
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    'image/webp' => 'webp'
                ];

                $mimeType = mime_content_type($tmp);

                if(isset($allowedTypes[$mimeType])){

                    if(!is_dir(__DIR__ . '/uploads')){
                        mkdir(__DIR__ . '/uploads', 0777, true);
                    }

                    $fileName =
                        'guest_' .
                        intval($guest['id']) .
                        '_' .
                        time() .
                        '.' .
                        $allowedTypes[$mimeType];

                    $destination =
                        __DIR__ . '/uploads/' . $fileName;

                    if(move_uploaded_file($tmp, $destination)){

                        $profileImage = $fileName;

                    } else {

                        $error = 'Image upload failed.';
                    }

                } else {

                    $error =
                        'Only JPG, PNG, and WEBP images are allowed.';
                }

            } else {

                $error = 'Image upload failed.';
            }
        }

        /* UPDATE PROFILE */

        if($error === ''){

            $stmt = $conn->prepare("
                UPDATE guests
                SET
                    name=?,
                    phone=?,
                    location=?,
                    profile_image=?
                WHERE email=?
            ");

            if(!$stmt){

                $error =
                    'Profile update query failed: ' .
                    $conn->error;
            }

            if($error === ''){

                $stmt->bind_param(
                    "sssss",
                    $name,
                    $phone,
                    $location,
                    $profileImage,
                    $email
                );
            }

            if($error === '' && $stmt->execute()){

                $stmt = $conn->prepare("
                    SELECT * FROM guests
                    WHERE email=?
                ");

                $stmt->bind_param("s", $email);
                $stmt->execute();

                $guest = $stmt->get_result()->fetch_assoc();

                header("Location: guest_profile.php");
                exit();
            }

            if($error === ''){

                $error =
                    'Profile update failed: ' .
                    $stmt->error;
            }
        }
    }
}

/* PROFILE IMAGE */

$imageName = trim($guest['profile_image'] ?? '');

$imagePath =
    $imageName !== ''
    ? "uploads/" . $imageName
    : "uploads/default.png";

if(!file_exists(__DIR__ . "/" . $imagePath)){

    $imagePath = "uploads/default.png";
}
?>

<!DOCTYPE html>
<html>

<head>

<title>Edit Guest Profile</title>

<meta charset="utf-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1"
>

<link
    href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
    rel="stylesheet"
>

<link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"
>

<style>

body{
    background:#eef4fb;
    font-family:'Segoe UI',sans-serif;
    color:#0f172a;
}

.topbar{
    background:linear-gradient(90deg,#2563eb,#06b6d4);
    color:#fff;
    padding:20px 0;
    margin-bottom:34px;
}

.edit-card{
    max-width:860px;
    margin:auto;
    background:#fff;
    border-radius:18px;
    box-shadow:0 22px 50px rgba(15,23,42,.10);
    padding:30px;
}

.preview-img{
    width:130px;
    height:130px;
    border-radius:50%;
    object-fit:cover;
    border:5px solid #f8fafc;
    box-shadow:0 10px 24px rgba(15,23,42,.12);
}

.btn,
.form-control{
    border-radius:12px;
}

</style>

</head>

<body>

<div class="topbar">

    <div class="container d-flex justify-content-between align-items-center">

        <h4 class="mb-0">
            <i class="fas fa-user-edit me-2"></i>
            Edit Guest Profile
        </h4>

        <a
            href="guest_profile.php"
            class="btn btn-light btn-sm"
        >
            Back to Profile
        </a>

    </div>

</div>

<div class="container mb-5">

    <div class="edit-card">

        <?php if($error): ?>

            <div class="alert alert-danger">
                <?php echo htmlspecialchars($error); ?>
            </div>

        <?php endif; ?>

        <form method="post" enctype="multipart/form-data">

            <div class="text-center mb-4">

                <img
                    src="<?php echo htmlspecialchars($imagePath); ?>"
                    class="preview-img"
                    alt="Current profile image"
                >

            </div>

            <div class="row g-3">

                <div class="col-md-6">

                    <label class="form-label">
                        Name
                    </label>

                    <input
                        type="text"
                        name="name"
                        class="form-control"
                        value="<?php echo htmlspecialchars($guest['name'] ?? ''); ?>"
                        required
                    >

                </div>

                <div class="col-md-6">

                    <label class="form-label">
                        Email
                    </label>

                    <input
                        type="email"
                        class="form-control"
                        value="<?php echo htmlspecialchars($guest['email'] ?? ''); ?>"
                        readonly
                    >

                </div>

                <div class="col-md-6">

                    <label class="form-label">
                        Phone
                    </label>

                    <input
                        type="text"
                        name="phone"
                        class="form-control"
                        value="<?php echo htmlspecialchars($guest['phone'] ?? ''); ?>"
                        required
                    >

                </div>

                <div class="col-md-6">

                    <label class="form-label">
                        Location
                    </label>

                    <input
                        type="text"
                        name="location"
                        class="form-control"
                        value="<?php echo htmlspecialchars($guest['location'] ?? ''); ?>"
                    >

                </div>

                <div class="col-md-12">

                    <label class="form-label">
                        Profile Image
                    </label>

                    <input
                        type="file"
                        name="profile_image"
                        class="form-control"
                        accept="image/jpeg,image/png,image/webp"
                    >

                </div>

            </div>

            <div class="d-flex gap-2 mt-4">

                <button
                    type="submit"
                    name="save_profile"
                    class="btn btn-primary"
                >
                    <i class="fas fa-save me-1"></i>
                    Save Changes
                </button>

                <a
                    href="guest_profile.php"
                    class="btn btn-outline-secondary"
                >
                    Cancel
                </a>

            </div>

        </form>

    </div>

</div>

</body>
</html>