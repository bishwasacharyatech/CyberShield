<?php
require_once 'includes/config.php';

// If logged in, send to the role dashboard
if (!empty($_SESSION['uid']) && !empty($_SESSION['role'])) {
    header('Location: ' . BASE_URL . '/' . $_SESSION['role'] . '/dashboard.php');
    exit;
}

// Otherwise show the public landing page
require_once 'landing.php';