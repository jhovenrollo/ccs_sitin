<?php
date_default_timezone_set('Asia/Manila');

require_once __DIR__ . '/db.php';

define('ADMIN_ID', 'admin');
define('ADMIN_PW', 'admin123');

function startAppSession(): void {
    if (session_status() === PHP_SESSION_NONE) session_start();
}

function getCurrentUser(): ?array {
    startAppSession();
    return $_SESSION['ccs_user'] ?? null;
}

function setCurrentUser(array $user): void {
    startAppSession();
    $_SESSION['ccs_user'] = $user;
}

function clearCurrentUser(): void {
    startAppSession();
    unset($_SESSION['ccs_user']);
}

function requireLogin(): void {
    if (!getCurrentUser()) {
        header('Location: index.php');
        exit;
    }
}

function requireAdmin(): void {
    $user = getCurrentUser();
    if (!$user || $user['role'] !== 'admin') {
        header('Location: index.php');
        exit;
    }
}

function requireStudent(): void {
    $user = getCurrentUser();
    if (!$user || $user['role'] !== 'student') {
        header('Location: index.php');
        exit;
    }
}

function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function setFlashMessage(string $type, string $message): void {
    startAppSession();
    $_SESSION['flash_' . $type] = $message;
}

function getFlashMessage(string $type): string {
    startAppSession();
    $msg = $_SESSION['flash_' . $type] ?? '';
    unset($_SESSION['flash_' . $type]);
    return $msg;
}