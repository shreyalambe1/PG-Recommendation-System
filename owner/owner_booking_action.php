<?php
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require_once __DIR__ . '/../db.php';
require __DIR__ . '/owner_module_helpers.php';

if (!isset($_SESSION['owner'])) {
    header("Location: owner_login.php");
    exit();
}

ownerEnsureOwnerModuleSchema($conn);

$owner = ownerGetLoggedInOwner($conn, $_SESSION['owner']);
if (!$owner) {
    header("Location: owner_login.php");
    exit();
}

$ownerId = intval($owner['id']);
$action = trim((string) ($_POST['booking_action'] ?? ''));
$bookingId = intval($_POST['booking_id'] ?? 0);
$redirectUrl = 'owner_booking_requests.php';
$redirectQuery = trim((string) ($_POST['redirect_query'] ?? ''));
$redirectQuery = str_replace(["\r", "\n"], '', ltrim($redirectQuery, '?'));

if ($bookingId > 0) {
    if ($action === 'accept') {
        $result = ownerTransitionBookingStatus($conn, $bookingId, $ownerId, 'agreement_pending');
        ownerSetFlash($result['message'], $result['type']);
        if (!empty($result['ok'])) {
            header("Location: owner_agreement.php?booking_id=" . $bookingId);
            exit();
        }
    } elseif ($action === 'verify_confirm') {
        $result = ownerTransitionBookingStatus($conn, $bookingId, $ownerId, 'confirmed');
        ownerSetFlash($result['message'], $result['type']);
    } elseif ($action === 'reject_agreement') {
        $reason = trim((string) ($_POST['rejection_reason'] ?? ''));
        $guestMessage = $reason !== ''
            ? 'Agreement rejected. Reason: ' . $reason
            : 'Agreement rejected. Please upload a corrected signed agreement.';
        $stmt = $conn->prepare("
            UPDATE bookings b
            JOIN rooms r ON r.id = b.room_id
            JOIN pg_listings p ON p.id = r.pg_id
            SET b.status = 'Agreement_Pending',
                b.agreement_status = 'Generated',
                b.owner_status = 'seen',
                b.owner_message = ?,
                b.guest_message = ?,
                b.agreement_rejection_reason = ?
            WHERE b.id = ?
              AND p.owner_id = ?
              AND LOWER(COALESCE(b.status, '')) = 'agreement_submitted'
        ");
        if (!$stmt) {
            die($conn->error);
        }
        $stmt->bind_param("sssii", $guestMessage, $guestMessage, $reason, $bookingId, $ownerId);
        $stmt->execute();
        ownerSetFlash($stmt->affected_rows > 0 ? 'Agreement rejected. Guest can upload a corrected copy.' : 'Only submitted agreements can be rejected.', $stmt->affected_rows > 0 ? 'success' : 'warning');
    } elseif ($action === 'reject') {
        $result = ownerTransitionBookingStatus($conn, $bookingId, $ownerId, 'rejected');
        ownerSetFlash($result['message'], $result['type']);
    } elseif ($action === 'checkout') {
        $result = ownerTransitionBookingStatus($conn, $bookingId, $ownerId, 'cancelled');
        ownerSetFlash($result['message'], $result['type']);
    } elseif ($action === 'upload_documents') {
        $ownershipStmt = $conn->prepare("
            SELECT b.id, b.agreement, b.id_proof, b.agreement_status
            FROM bookings b
            JOIN rooms r ON r.id = b.room_id
            JOIN pg_listings p ON p.id = r.pg_id
            WHERE b.id = ? AND p.owner_id = ?
            LIMIT 1
        ");
        $ownershipStmt->bind_param("ii", $bookingId, $ownerId);
        $ownershipStmt->execute();
        $booking = $ownershipStmt->get_result()->fetch_assoc();

        if ($booking) {
            $paymentStatus = trim((string) ($_POST['payment_status'] ?? 'Pending'));
            if (!in_array($paymentStatus, ['Paid', 'Pending'], true)) {
                $paymentStatus = 'Pending';
            }

            $agreement = ownerUploadSingleFileToDirectory($_FILES, 'agreement', 'agreements');
            $idProof = ownerUploadSingleFileToDirectory($_FILES, 'id_proof', 'id_proofs');
            $agreementStatus = trim((string) ($booking['agreement_status'] ?? 'None'));
            if ($agreement !== '' && $agreementStatus === 'None') {
                $agreementStatus = 'Generated';
            }
            $agreement = $agreement !== '' ? $agreement : trim((string) ($booking['agreement'] ?? ''));
            $idProof = $idProof !== '' ? $idProof : trim((string) ($booking['id_proof'] ?? ''));

            $updateStmt = $conn->prepare("
                UPDATE bookings
                SET payment_status = ?, agreement_status = ?, agreement = ?, id_proof = ?
                WHERE id = ?
            ");
            $updateStmt->bind_param("ssssi", $paymentStatus, $agreementStatus, $agreement, $idProof, $bookingId);
            if ($updateStmt->execute()) {
                ownerSyncBookingWorkflowState($conn, $bookingId);
                ownerSetFlash('Booking documents updated successfully.');
            } else {
                ownerSetFlash('Unable to update booking documents right now.', 'warning');
            }
        } else {
            ownerSetFlash('Booking request not found.', 'warning');
        }
    } elseif ($action === 'mark_paid') {
        $paymentStmt = $conn->prepare("
            UPDATE bookings b
            JOIN rooms r ON r.id = b.room_id
            JOIN pg_listings p ON p.id = r.pg_id
            SET b.payment_status = 'Paid',
                b.last_payment_date = CURRENT_DATE
            WHERE b.id = ?
              AND p.owner_id = ?
              AND LOWER(COALESCE(b.status, '')) IN ('confirmed')
        ");
        $paymentStmt->bind_param("ii", $bookingId, $ownerId);
        $paymentStmt->execute();

        if ($paymentStmt->affected_rows > 0) {
            ownerSyncBookingWorkflowState($conn, $bookingId);
            ownerSetFlash('Payment marked as paid successfully.');
        } else {
            ownerSetFlash('Unable to update payment for this booking.', 'warning');
        }
    } else {
        ownerSetFlash('Unsupported booking action.', 'warning');
    }
} else {
    ownerSetFlash('Booking request not found.', 'warning');
}

header("Location: " . $redirectUrl . ($redirectQuery !== '' ? '?' . $redirectQuery : ''));
exit();
