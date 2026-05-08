<?php
session_start();

// Simple Hardcoded Admin Auth for V1
define('ADMIN_USER', 'admin');
define('ADMIN_PASS', 'agency2026');

function checkAuth($requireAdmin = false)
{
    if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
        header("Location: login.php");
        exit;
    }

    // If route requires admin, block clients
    if ($requireAdmin && $_SESSION['role'] !== 'admin') {
        // Redirect clients to their safe area
        header("Location: leads.php?client_id=" . $_SESSION['client_id']);
        exit;
    }
}
?>