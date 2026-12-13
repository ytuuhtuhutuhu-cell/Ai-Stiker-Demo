<?php
session_start();
require_once '../api/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../pages/login.php");
    exit;
}

$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reply_id'])) {
    $msgId = (int)$_POST['reply_id'];
    $replyText = trim($_POST['admin_reply'] ?? '');
    if ($replyText !== '') {
        $stmt = $pdo->prepare("UPDATE contact_messages SET admin_reply = ?, status = 'replied', replied_at = NOW() WHERE id = ?");
        $stmt->execute([$replyText, $msgId]);

        $mRow = $pdo->prepare("SELECT user_id, subject FROM contact_messages WHERE id = ?");
        $mRow->execute([$msgId]);
        $mInfo = $mRow->fetch();
        if ($mInfo && !empty($mInfo['user_id'])) {
            $notifTitle = 'แอดมินตอบกลับข้อความติดต่อ';
            $notifMsg = 'หัวข้อ "' . $mInfo['subject'] . '" ได้รับการตอบกลับแล้ว';
            $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)")
                ->execute([(int)$mInfo['user_id'], $notifTitle, $notifMsg]);
        }

        $msg = "บันทึกคำตอบข้อความเรียบร้อยแล้ว";
    }
}

if (isset($_GET['action']) && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    if ($_GET['action'] === 'mark_read') {
        $stmt = $pdo->prepare("UPDATE contact_messages SET status = 'read' WHERE id = ? AND status = 'unread'");
        $stmt->execute([$id]);
        header("Location: messages.php");
        exit;
    } elseif ($_GET['action'] === 'delete') {
        $stmt = $pdo->prepare("DELETE FROM contact_messages WHERE id = ?");
        $stmt->execute([$id]);
        header("Location: messages.php?deleted=1");
        exit;
    }
}

if (isset($_GET['deleted'])) {
    $msg = "ลบข้อความเรียบร้อยแล้ว";
}

$messages = $pdo->query("SELECT * FROM contact_messages ORDER BY created_at DESC")->fetchAll();
$unreadMessages = $pdo->query("SELECT COUNT(*) FROM contact_messages WHERE status = 'unread'")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>ข้อความติดต่อแอดมิน - AI Powerd sticker Database System</title>
  <link rel="stylesheet" href="admin.css">
</head>
<body>
  <aside class="sidebar">
    <h2>AI Powerd sticker Database System Admin</h2>
    <a href="dashboard.php">ภาพรวมระบบ</a>
    <a href="manage-categories.php">หมวดหมู่สติกเกอร์</a>
    <a href="manage-stickers.php">จัดการสติกเกอร์</a>
    <a href="manage-users.php">จัดการสมาชิก</a>
    <a href="reports.php">ร้องเรียนบัญชี</a>
    <a href="messages.php" class="active">ข้อความติดต่อ <?= $unreadMessages > 0 ? "($unreadMessages)" : "" ?></a>
    <a href="../index.php">ดูหน้าเว็บไซต์</a>
    <a href="../api/logout.php" class="logout-btn">ออกจากระบบ</a>
  </aside>

  <main class="main-content">
    <div class="header">
      <h1>ข้อความติดต่อจากผู้ใช้งาน</h1>
      <p>อ่าน ตอบกลับ หรือลบข้อความที่ส่งผ่านหน้าติดต่อแอดมิน</p>
    </div>

    <?php if ($msg): ?><div class="alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>

    <div class="msg-list">
      <?php if (count($messages) === 0): ?>
        <p>ยังไม่มีข้อความติดต่อเข้ามา</p>
      <?php else: ?>
        <?php foreach ($messages as $m): ?>
          <div class="msg-card">
            <div class="msg-card-top">
              <div>
                <strong><?= htmlspecialchars($m['subject']) ?></strong>
                <span class="badge msg-<?= $m['status'] ?>">
                  <?= $m['status'] === 'unread' ? 'ยังไม่อ่าน' : ($m['status'] === 'replied' ? 'ตอบกลับแล้ว' : 'อ่านแล้ว') ?>
                </span>
              </div>
              <small><?= date('d/m/Y H:i', strtotime($m['created_at'])) ?></small>
            </div>
            <p class="msg-sender">จาก: <strong><?= htmlspecialchars($m['sender_name']) ?></strong> (<?= htmlspecialchars($m['sender_email']) ?>)</p>
            <p class="msg-content"><?= nl2br(htmlspecialchars($m['message'])) ?></p>

            <form method="POST" class="reply-form">
              <input type="hidden" name="reply_id" value="<?= $m['id'] ?>">
              <textarea name="admin_reply" rows="2" placeholder="พิมพ์ข้อความตอบกลับแอดมิน..." required><?= htmlspecialchars($m['admin_reply'] ?? '') ?></textarea>
              <div class="msg-actions">
                <button type="submit" class="action-btn btn-approve" style="border:none; cursor:pointer;">บันทึกคำตอบ</button>
                <?php if ($m['status'] === 'unread'): ?>
                  <a href="?action=mark_read&id=<?= $m['id'] ?>" class="action-btn btn-search">ทำเครื่องหมายว่าอ่านแล้ว</a>
                <?php endif; ?>
                <a href="?action=delete&id=<?= $m['id'] ?>" class="action-btn btn-delete" onclick="return confirm('ต้องการลบข้อความนี้หรือไม่?')">ลบข้อความ</a>
              </div>
            </form>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </main>
</body>
</html>
