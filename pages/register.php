<?php
require_once '../api/db.php';
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);

    try {
        $stmt = $pdo->prepare("INSERT INTO users (username, email, password) VALUES (?, ?, ?)");
        $stmt->execute([$username, $email, $password]);
        $newId = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)")
            ->execute([$newId, 'ยินดีต้อนรับสู่ AI Powerd sticker Database System', 'สมัครสมาชิกสำเร็จแล้ว สามารถอัปโหลดสติกเกอร์ กดถูกใจ และบันทึกรายการโปรดได้ทันที']);
        header("Location: login.php");
        exit;
    } catch (PDOException $e) {
        $msg = "ชื่อผู้ใช้หรืออีเมลนี้ถูกใช้งานแล้ว";
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>สมัครสมาชิก - AI Powerd sticker Database System</title>
  <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
  <div class="auth-box">
    <h2>สมัครสมาชิก</h2>
    <?php if ($msg): ?><p class="error"><?= $msg ?></p><?php endif; ?>
    <form method="POST">
      <input type="text" name="username" placeholder="ชื่อผู้ใช้" required>
      <input type="email" name="email" placeholder="อีเมล" required>
      <input type="password" name="password" placeholder="รหัสผ่าน" required>
      <button type="submit">สมัครสมาชิก</button>
    </form>
    <p><a href="login.php">เข้าสู่ระบบ</a></p>
  </div>
</body>
</html>
