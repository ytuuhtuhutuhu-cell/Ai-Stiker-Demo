<?php
session_start();
require_once '../api/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$userId = (int)$_SESSION['user_id'];
$uCheck = $pdo->prepare("SELECT is_banned FROM users WHERE id = ?");
$uCheck->execute([$userId]);
$uRow = $uCheck->fetch();
if ($uRow && (int)$uRow['is_banned'] === 1) {
    session_destroy();
    header("Location: login.php?banned=1");
    exit;
}

$categories = $pdo->query("SELECT * FROM categories ORDER BY id ASC")->fetchAll();
$msg = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['sticker'])) {
    $title = trim($_POST['title']);
    $categoryId = !empty($_POST['category_id']) ? (int)$_POST['category_id'] : 1;
    $prompt = trim($_POST['prompt']);

    $rawTags = explode(',', $_POST['tags'] ?? '');
    $cleanTagsList = [];
    foreach ($rawTags as $rt) {
        $item = trim(ltrim($rt, '#'));
        if ($item !== '' && !in_array($item, $cleanTagsList, true)) {
            $cleanTagsList[] = $item;
        }
    }
    $tagsString = implode(', ', $cleanTagsList);

    $file = $_FILES['sticker'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowed = ['png', 'jpg', 'jpeg', 'webp'];

    if (in_array($ext, $allowed) && $file['error'] === 0) {
        $newName = uniqid('stk_') . '.' . $ext;
        $target = '../uploads/stickers/' . $newName;
        if (move_uploaded_file($file['tmp_name'], $target)) {
            $dbPath = 'uploads/stickers/' . $newName;
            $stmt = $pdo->prepare("INSERT INTO stickers (user_id, category_id, title, prompt, tags, image_path) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$userId, $categoryId, $title, $prompt, $tagsString, $dbPath]);

            $notifStmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)");
            $notifStmt->execute([$userId, 'ส่งสติกเกอร์รออนุมัติ', 'คุณได้อัปโหลดสติกเกอร์ "' . $title . '" เรียบร้อยแล้ว ระบบกำลังรอแอดมินตรวจสอบ']);

            $msg = "อัปโหลดสำเร็จ! รอแอดมินตรวจสอบและอนุมัติ";
        }
    } else {
        $error = "รองรับเฉพาะไฟล์รูปภาพ PNG, JPG, WEBP เท่านั้น";
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>อัปโหลดสติกเกอร์ - AI Powerd sticker Database System</title>
  <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
  <div class="auth-box" style="max-width:460px;">
    <h2>อัปโหลดสติกเกอร์ AI</h2>
    <?php if ($msg): ?><p class="success"><?= htmlspecialchars($msg) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="error"><?= htmlspecialchars($error) ?></p><?php endif; ?>
    <form method="POST" enctype="multipart/form-data">
      <input type="text" name="title" placeholder="ชื่อสติกเกอร์" required>
      <select name="category_id" required>
        <?php foreach ($categories as $cat): ?>
          <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <textarea name="prompt" placeholder="AI Prompt ที่ใช้สร้าง (ถ้ามี)" rows="3"></textarea>
      <input type="text" name="tags" placeholder="แท็กสติกเกอร์ คั่นด้วยจุลภาค เช่น น่ารัก, แมว, กวนๆ">
      <input type="file" name="sticker" accept="image/*" required>
      <button type="submit">อัปโหลด</button>
    </form>
    <p><a href="profile.php">ดูสถานะในโปรไฟล์</a> | <a href="../index.php">กลับหน้าแรก</a></p>
  </div>
</body>
</html>
