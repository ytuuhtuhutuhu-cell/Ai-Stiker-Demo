<?php
session_start();
require_once 'db.php';

if (!class_exists('ZipArchive')) {
    die("เซิร์ฟเวอร์ PHP ยังไม่ได้เปิดใช้งานส่วนขยาย ZipArchive (กรุณาเปิด extension=zip ใน php.ini ของ XAMPP)");
}

$ids = [];
if (!empty($_POST['sticker_ids']) && is_array($_POST['sticker_ids'])) {
    foreach ($_POST['sticker_ids'] as $rawId) {
        $val = (int)$rawId;
        if ($val > 0 && !in_array($val, $ids, true)) {
            $ids[] = $val;
        }
    }
} elseif (!empty($_GET['ids'])) {
    foreach (explode(',', $_GET['ids']) as $rawId) {
        $val = (int)trim($rawId);
        if ($val > 0 && !in_array($val, $ids, true)) {
            $ids[] = $val;
        }
    }
} elseif (isset($_GET['source']) && $_GET['source'] === 'favorites' && isset($_SESSION['user_id'])) {
    $favStmt = $pdo->prepare("SELECT sticker_id FROM sticker_favorites WHERE user_id = ?");
    $favStmt->execute([(int)$_SESSION['user_id']]);
    foreach ($favStmt->fetchAll() as $row) {
        $ids[] = (int)$row['sticker_id'];
    }
}

if (count($ids) === 0) {
    die("กรุณาเลือกสติกเกอร์อย่างน้อย 1 รายการเพื่อดาวน์โหลดแบบแพ็ก (ZIP)");
}

$placeholders = implode(',', array_fill(0, count($ids), '?'));
$stmt = $pdo->prepare("SELECT * FROM stickers WHERE id IN ($placeholders) AND status = 'approved'");
$stmt->execute($ids);
$stickers = $stmt->fetchAll();

$validFiles = [];
foreach ($stickers as $s) {
    $fullPath = realpath(__DIR__ . '/../' . $s['image_path']);
    $uploadRoot = realpath(__DIR__ . '/../uploads/stickers');
    if ($fullPath && $uploadRoot && strpos($fullPath, $uploadRoot) === 0 && file_exists($fullPath)) {
        $validFiles[] = [
            'id' => (int)$s['id'],
            'title' => $s['title'],
            'path' => $fullPath,
            'ext' => strtolower(pathinfo($fullPath, PATHINFO_EXTENSION))
        ];
    }
}

if (count($validFiles) === 0) {
    die("ไม่พบไฟล์รูปภาพจริงที่สามารถนำมาสร้างไฟล์ ZIP ได้ในรายการที่เลือก");
}

$tmpZipPath = tempnam(sys_get_temp_dir(), 'stickerhub_pack_');
$zip = new ZipArchive();
if ($zip->open($tmpZipPath, ZipArchive::OVERWRITE) !== true) {
    die("ไม่สามารถสร้างไฟล์ ZIP ชั่วคราวได้");
}

$usedNames = [];
foreach ($validFiles as $item) {
    $safeBase = preg_replace('/[^a-zA-Z0-9ก-๙_-]/u', '_', $item['title']);
    if ($safeBase === '') {
        $safeBase = 'sticker_' . $item['id'];
    }
    $entryName = $safeBase . '.' . $item['ext'];
    if (isset($usedNames[$entryName])) {
        $usedNames[$entryName]++;
        $entryName = $safeBase . '_' . $usedNames[$entryName] . '.' . $item['ext'];
    } else {
        $usedNames[$entryName] = 1;
    }
    $zip->addFile($item['path'], $entryName);

    $pdo->prepare("UPDATE stickers SET downloads = downloads + 1 WHERE id = ?")->execute([$item['id']]);
}
$zip->close();

$downloadFilename = 'AI-StickerHub-Pack-' . date('Ymd-His') . '.zip';
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $downloadFilename . '"');
header('Content-Length: ' . filesize($tmpZipPath));
header('Pragma: no-cache');
header('Expires: 0');

readfile($tmpZipPath);
@unlink($tmpZipPath);
exit;
?>
