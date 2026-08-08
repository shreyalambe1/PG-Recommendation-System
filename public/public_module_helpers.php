<?php

/* =========================
   SAFE PUBLIC HELPERS
   NO SESSION DEPENDENCY
========================= */

/**
 * Safe guest fetch (returns null if not logged in)
 */
function publicGetGuest($conn, $email = null)
{
    if (!$email || !is_string($email)) {
        return null;
    }

    $stmt = $conn->prepare("SELECT * FROM guests WHERE email = ? LIMIT 1");
    $stmt->bind_param("s", $email);
    $stmt->execute();

    return $stmt->get_result()->fetch_assoc();
}

/**
 * Safe session guest getter
 */
function publicGetSessionGuest($conn)
{
    if (!isset($_SESSION['guest']) || !is_string($_SESSION['guest'])) {
        return null;
    }

    return publicGetGuest($conn, $_SESSION['guest']);
}

/**
 * Safe array splitter
 */
function publicExplodeTags($str)
{
    if (!$str) return [];
    return array_filter(array_map('trim', explode(',', $str)));
}

/**
 * Safe number helper
 */
function publicInt($value)
{
    return intval($value ?? 0);
}