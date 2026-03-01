<?php
session_start();

function requireLogin() {
    if (empty($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }
}

function requireOwner() {
    requireLogin();
    if ($_SESSION['role'] !== 'owner') {
        header('Location: dashboard.php');
        exit;
    }
}

function isOwner() {
    return !empty($_SESSION['role']) && $_SESSION['role'] === 'owner';
}

function currentUserId() {
    return (int) ($_SESSION['user_id'] ?? 0);
}

function currentUserName() {
    return $_SESSION['username'] ?? '';
}
