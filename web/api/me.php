<?php
// filepath: c:\Users\andreas\Documents\GitHub\connex.github.io\web\api\me.php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

session_start();

$username = $_SESSION['username'] ?? null;

if (!is_string($username) || $username === '') {
    http_response_code(401);
    echo json_encode(['loggedIn' => false]);
    exit;
}

echo json_encode([
    'loggedIn' => true,
    'username' => $username,
], JSON_UNESCAPED_UNICODE);