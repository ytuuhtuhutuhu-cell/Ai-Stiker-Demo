<?php
session_start();
require_once '../api/db.php';

$msg = '';
$error = '';

$defaultName = $_SESSION['username'] ?? '';
$defaultEmail = '';
if (isset($_SESSION['user_id'])) {
    $uStmt = $pdo->prepare("SELECT email FROM users WHERE id = ?");
    $uStmt->execute([$_SESSION['user_id']]);
    $uRow = $uStmt->fetch();
    if ($uRow) {
        $defaultEmail = $uRow['email'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $senderName = trim($_POST['sender_name'] ?? '');
    $senderEmail = trim($_POST['sender_email'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');
    $userId = $_SESSION['user_id'] ?? null;

    if ($senderName === '' || !filter_var($senderEmail, FILTER_VALIDATE_EMAIL) || $subject === '' || $message === '') {
        $error = "กรุณากรอกข้อมูลให้ครบถ้วนและระบุอีเมลให้ถูกต้อง";
    } else {
        $stmt = $pdo->prepare("INSERT INTO contact_messages (user_id, sender_name, sender_email, subject, message) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$userId, $senderName, $senderEmail, $subject, $message]);
        $msg = "ส่งข้อความถึงแอดมินเรียบร้อยแล้ว เราจะตรวจสอบและตอบกลับโดยเร็วที่สุด";
    }
}

$myMessages = [];
if (isset($_SESSION['user_id'])) {
    $mStmt = $pdo->prepare("SELECT * FROM contact_messages WHERE user_id = ? ORDER BY created_at DESC");
    $mStmt->execute([$_SESSION['user_id']]);
    $myMessages = $mStmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>ติดต่อแอดมิน - AI Powerd sticker Database System</title>
  <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
  <nav class="navbar">
    <a href="../index.php" class="logo">AI Powerd sticker Database System</a>
    <div class="nav-links">
      <a href="../index.php">หน้าแรก</a>
      <a href="contact.php">ติดต่อแอดมิน</a>
      <?php if (isset($_SESSION['user_id'])): ?>
        <a href="profile.php">โปรไฟล์ของฉัน</a>
        <a href="upload.php">อัปโหลดสติกเกอร์</a>
        <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
          <a href="../admin/dashboard.php" class="badge-admin">ระบบแอดมิน</a>
        <?php endif; ?>
        <a href="../api/logout.php">ออกจากระบบ (<?= htmlspecialchars($_SESSION['username']) ?>)</a>
      <?php else: ?>
        <a href="login.php">เข้าสู่ระบบ</a>
        <a href="register.php">สมัครสมาชิก</a>
      <?php endif; ?>
    </div>
  </nav>

  <main class="container">
    <div class="auth-box" style="max-width: 560px; margin: 30px auto;">
      <h2>ติดต่อผู้ดูแลระบบ (Admin)</h2>
      <p style="margin-top:-10px; margin-bottom:20px; color:#64748b;">แจ้งปัญหาการใช้งาน สอบถามข้อมูล หรือแนะนำฟีเจอร์เพิ่มเติม</p>

      <?php if ($msg): ?><p class="success"><?= htmlspecialchars($msg) ?></p><?php endif; ?>
      <?php if ($error): ?><p class="error"><?= htmlspecialchars($error) ?></p><?php endif; ?>

      <form method="POST">
        <input type="text" name="sender_name" placeholder="ชื่อของคุณ" value="<?= htmlspecialchars($defaultName) ?>" required>
        <input type="email" name="sender_email" placeholder="อีเมลสำหรับติดต่อกลับ" value="<?= htmlspecialchars($defaultEmail) ?>" required>
        <input type="text" name="subject" placeholder="หัวข้อเรื่อง" required>
        <textarea name="message" placeholder="รายละเอียดข้อความที่ต้องการติดต่อแอดมิน..." rows="5" required></textarea>
        <button type="submit">ส่งข้อความถึงแอดมิน</button>
      </form>
    </div>

    <?php if (isset($_SESSION['user_id']) && count($myMessages) > 0): ?>
      <div class="history-box">
        <h2>ข้อความที่คุณเคยส่ง</h2>
        <?php foreach ($myMessages as $item): ?>
          <div class="msg-item">
            <div class="msg-head">
              <strong><?= htmlspecialchars($item['subject']) ?></strong>
              <span><?= date('d/m/Y H:i', strtotime($item['created_at'])) ?></span>
            </div>
            <p class="msg-body"><?= nl2br(htmlspecialchars($item['message'])) ?></p>
            <?php if (!empty($item['admin_reply'])): ?>
              <div class="reply-box">
                <strong>คำตอบจากแอดมิน:</strong>
                <p><?= nl2br(htmlspecialchars($item['admin_reply'])) ?></p>
              </div>
            <?php else: ?>
              <small style="color:#d97706;">สถานะ: รอแอดมินตอบกลับ</small>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>
</body>
</html>
