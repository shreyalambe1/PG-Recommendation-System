<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../PHPMailer/src/Exception.php';
require_once __DIR__ . '/../PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/../PHPMailer/src/SMTP.php';

function sendOTP($email, $otp) {

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->SMTPAuth = true;

        $mail->Username = 'pgsystem2005@gmail.com';
        $mail->Password = 'mlqdmckuucajrgla'; // NO SPACES

        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = 587;

        $mail->setFrom('yourgmail@gmail.com', 'PG System');
        $mail->addAddress($email);

        $mail->isHTML(true);
        $mail->Subject = "OTP for Password Reset";

        $mail->Body = "
        <div style='font-family:Arial;padding:20px'>
            <h2>Password Reset OTP</h2>
            <h1>$otp</h1>
            <p>Valid for 5 minutes only.</p>
        </div>";

        return $mail->send();

    } catch (Exception $e) {
        return false;
    }
}
?>