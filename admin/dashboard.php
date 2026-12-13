<?php
session_start();
require_once '../api/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../pages/login.php");
    exit;
}

$total = $pdo->query("SELECT COUNT(*) FROM stickers")->fetchColumn();
$pending = $pdo->query("SELECT COUNT(*) FROM stickers WHERE status = 'pending'")->fetchColumn();
$approved = $pdo->query("SELECT COUNT(*) FROM stickers WHERE status = 'approved'")->fetchColumn();
$usersCount = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$bannedCount = $pdo->query("SELECT COUNT(*) FROM users WHERE is_banned = 1")->fetchColumn();
$categoriesCount = $pdo->query("SELECT COUNT(*) FROM categories")->fetchColumn();
$totalDownloads = $pdo->query("SELECT COALESCE(SUM(downloads), 0) FROM stickers")->fetchColumn();
$totalLikes = $pdo->query("SELECT COALESCE(SUM(likes_count), 0) FROM stickers")->fetchColumn();
$unreadMessages = $pdo->query("SELECT COUNT(*) FROM contact_messages WHERE status = 'unread'")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>Admin Dashboard - AI Powerd sticker Database System</title>
  <link rel="stylesheet" href="admin.css">
</head>
<body>
  <aside class="sidebar">
    <h2>AI Powerd sticker Database System Admin</h2>
    <a href="dashboard.php" class="active">ภาพรวมระบบ</a>
    <a href="manage-categories.php">หมวดหมู่สติกเกอร์</a>
    <a href="manage-stickers.php">จัดการสติกเกอร์</a>
    <a href="manage-users.php">จัดการสมาชิก</a>
    <a href="reports.php">ร้องเรียนบัญชี</a>
    <a href="messages.php">ข้อความติดต่อ <?= $unreadMessages > 0 ? "($unreadMessages)" : "" ?></a>
    <a href="../index.php">ดูหน้าเว็บไซต์</a>
    <a href="../api/logout.php" class="logout-btn">ออกจากระบบ</a>
  </aside>

  <main class="main-content">
    <div class="header">
      <h1>ภาพรวมระบบ</h1>
      <p>ยินดีต้อนรับ, <?= htmlspecialchars($_SESSION['username']) ?></p>
    </div>

    <div class="stats-grid">
      <div class="stat-card"><h3>สติกเกอร์ทั้งหมด</h3><p><?= $total ?></p></div>
      <div class="stat-card"><h3>รออนุมัติ</h3><p style="color:#d97706;"><?= $pending ?></p></div>
      <div class="stat-card"><h3>อนุมัติแล้ว</h3><p style="color:#16a34a;"><?= $approved ?></p></div>
      <div class="stat-card"><h3>หมวดหมู่ทั้งหมด</h3><p style="color:#0891b2;"><?= $categoriesCount ?></p></div>
      <div class="stat-card"><h3>ยอดดาวน์โหลดรวม</h3><p style="color:#7c3aed;"><?= $totalDownloads ?></p></div>
      <div class="stat-card"><h3>ยอดถูกใจรวม</h3><p style="color:#ec4899;"><?= $totalLikes ?></p></div>
      <div class="stat-card"><h3>สมาชิกทั้งหมด</h3><p style="color:#0284c7;"><?= $usersCount ?></p></div>
      <div class="stat-card"><h3>สมาชิกที่ถูกแบน</h3><p style="color:#dc2626;"><?= $bannedCount ?></p></div>
      <div class="stat-card"><h3>ข้อความยังไม่อ่าน</h3><p style="color:#e11d48;"><?= $unreadMessages ?></p></div>
    </div>
  </main>
</body>
</html>
