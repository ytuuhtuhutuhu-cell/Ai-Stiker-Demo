<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../pages/login.php");
    exit;
}

$userId = (int)$_SESSION['user_id'];

$uCheck = $pdo->prepare("SELECT is_banned, ban_reason FROM users WHERE id = ?");
$uCheck->execute([$userId]);
$uInfo = $uCheck->fetch();
if ($uInfo && (int)$uInfo['is_banned'] === 1) {
    session_destroy();
    header("Location: ../pages/login.php?banned=1");
    exit;
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$stickerId = (int)($_POST['sticker_id'] ?? $_GET['sticker_id'] ?? 0);
$redirect = $_POST['redirect'] ?? $_GET['redirect'] ?? '../index.php';

if (strpos($redirect, 'http') === 0 || strpos($redirect, '//') === 0) {
    $redirect = '../index.php';
}

if ($stickerId <= 0) {
    header("Location: $redirect");
    exit;
}

if ($action === 'like') {
    $check = $pdo->prepare("SELECT id FROM sticker_likes WHERE user_id = ? AND sticker_id = ?");
    $check->execute([$userId, $stickerId]);
    if ($check->fetch()) {
        $pdo->prepare("DELETE FROM sticker_likes WHERE user_id = ? AND sticker_id = ?")->execute([$userId, $stickerId]);
    } else {
        $pdo->prepare("INSERT IGNORE INTO sticker_likes (user_id, sticker_id) VALUES (?, ?)")->execute([$userId, $stickerId]);
    }

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM sticker_likes WHERE sticker_id = ?");
    $countStmt->execute([$stickerId]);
    $likesTotal = (int)$countStmt->fetchColumn();
    $pdo->prepare("UPDATE stickers SET likes_count = ? WHERE id = ?")->execute([$likesTotal, $stickerId]);
} elseif ($action === 'favorite') {
    $check = $pdo->prepare("SELECT id FROM sticker_favorites WHERE user_id = ? AND sticker_id = ?");
    $check->execute([$userId, $stickerId]);
    if ($check->fetch()) {
        $pdo->prepare("DELETE FROM sticker_favorites WHERE user_id = ? AND sticker_id = ?")->execute([$userId, $stickerId]);
    } else {
        $pdo->prepare("INSERT IGNORE INTO sticker_favorites (user_id, sticker_id) VALUES (?, ?)")->execute([$userId, $stickerId]);
    }
}

header("Location: $redirect");
exit;
?>
