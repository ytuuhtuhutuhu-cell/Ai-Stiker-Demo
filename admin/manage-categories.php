<?php
session_start();
require_once '../api/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../pages/login.php");
    exit;
}

$msg = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['category_name'])) {
    $catName = trim($_POST['category_name']);
    if ($catName === '') {
        $error = "กรุณาระบุชื่อหมวดหมู่";
    } else {
        $slugBase = preg_replace('/[^a-zA-Z0-9ก-๙_-]+/u', '-', mb_strtolower($catName));
        $slugBase = trim($slugBase, '-');
        if ($slugBase === '') {
            $slugBase = 'cat-' . time();
        }
        $slug = $slugBase . '-' . rand(100, 999);

        try {
            $stmt = $pdo->prepare("INSERT INTO categories (name, slug) VALUES (?, ?)");
            $stmt->execute([$catName, $slug]);
            $msg = "เพิ่มหมวดหมู่เรียบร้อยแล้ว";
        } catch (PDOException $e) {
            $error = "มีหมวดหมู่นี้อยู่แล้วในระบบ";
        }
    }
}

if (isset($_GET['delete'])) {
    $delId = (int)$_GET['delete'];
    if ($delId === 1) {
        $error = "ไม่สามารถลบหมวดหมู่หลัก (ทั่วไป) ได้";
    } else {
        $pdo->prepare("UPDATE stickers SET category_id = 1 WHERE category_id = ?")->execute([$delId]);
        $pdo->prepare("DELETE FROM categories WHERE id = ?")->execute([$delId]);
        header("Location: manage-categories.php?deleted=1");
        exit;
    }
}

if (isset($_GET['deleted'])) {
    $msg = "ลบหมวดหมู่เรียบร้อยแล้ว";
}

$categories = $pdo->query("SELECT c.*, (SELECT COUNT(*) FROM stickers s WHERE s.category_id = c.id) AS sticker_count FROM categories c ORDER BY c.id ASC")->fetchAll();
$unreadMessages = $pdo->query("SELECT COUNT(*) FROM contact_messages WHERE status = 'unread'")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>จัดการหมวดหมู่สติกเกอร์ - AI Powerd sticker Database System</title>
  <link rel="stylesheet" href="admin.css">
</head>
<body>
  <aside class="sidebar">
    <h2>AI Powerd sticker Database System Admin</h2>
    <a href="dashboard.php">ภาพรวมระบบ</a>
    <a href="manage-categories.php" class="active">หมวดหมู่สติกเกอร์</a>
    <a href="manage-stickers.php">จัดการสติกเกอร์</a>
    <a href="manage-users.php">จัดการสมาชิก</a>
    <a href="reports.php">ร้องเรียนบัญชี</a>
    <a href="messages.php">ข้อความติดต่อ <?= $unreadMessages > 0 ? "($unreadMessages)" : "" ?></a>
    <a href="../index.php">ดูหน้าเว็บไซต์</a>
    <a href="../api/logout.php" class="logout-btn">ออกจากระบบ</a>
  </aside>

  <main class="main-content">
    <div class="header">
      <h1>จัดการหมวดหมู่สติกเกอร์</h1>
      <p>เพิ่มหรือลบหมวดหมู่สำหรับจัดกลุ่มสติกเกอร์ AI</p>
    </div>

    <?php if ($msg): ?><div class="alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <form method="POST" class="search-bar">
      <input type="text" name="category_name" placeholder="ชื่อหมวดหมู่ใหม่ เช่น สายกิน, ทำงาน, อวยพร..." required>
      <button type="submit" class="btn-search">เพิ่มหมวดหมู่</button>
    </form>

    <table>
      <thead>
        <tr>
          <th>ID</th>
          <th>ชื่อหมวดหมู่</th>
          <th>จำนวนสติกเกอร์</th>
          <th>จัดการ</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($categories as $cat): ?>
        <tr>
          <td>#<?= $cat['id'] ?></td>
          <td><strong><?= htmlspecialchars($cat['name']) ?></strong></td>
          <td><?= (int)$cat['sticker_count'] ?> รายการ</td>
          <td>
            <?php if ((int)$cat['id'] !== 1): ?>
              <a href="?delete=<?= $cat['id'] ?>" class="action-btn btn-delete" onclick="return confirm('ยืนยันการลบหมวดหมู่นี้? สติกเกอร์ในหมวดนี้จะถูกย้ายไปที่หมวดทั่วไป')">ลบ</a>
            <?php else: ?>
              <span style="color:#94a3b8; font-size:0.85rem;">หมวดหมู่เริ่มต้น</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </main>
</body>
</html>
