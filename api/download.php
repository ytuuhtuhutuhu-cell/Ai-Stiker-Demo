<?php
session_start();
require_once 'db.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    header("Location: ../index.php");
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM stickers WHERE id = ? AND status = 'approved'");
$stmt->execute([$id]);
$sticker = $stmt->fetch();

if (!$sticker) {
    header("Location: ../index.php");
    exit;
}

$filePath = __DIR__ . '/../' . $sticker['image_path'];
if (!is_file($filePath)) {
    die("ไม่พบไฟล์รูปภาพสติกเกอร์บนเซิร์ฟเวอร์");
}

$pdo->prepare("UPDATE stickers SET downloads = downloads + 1 WHERE id = ?")->execute([$id]);

$ext = pathinfo($filePath, PATHINFO_EXTENSION);
$safeTitle = preg_replace('/[^a-zA-Z0-9ก-๙_-]+/u', '_', $sticker['title']);
$downloadName = ($safeTitle !== '' ? $safeTitle : 'sticker_' . $id) . '.' . $ext;

header('Content-Description: File Transfer');
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . basename($downloadName) . '"');
header('Content-Length: ' . filesize($filePath));
readfile($filePath);
exit;
?>
