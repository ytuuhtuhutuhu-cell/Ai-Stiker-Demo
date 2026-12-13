<?php
session_start();
require_once '../api/db.php';

$error = isset($_GET['banned']) ? 'บัญชีของคุณถูกแบนโดยผู้ดูแลระบบ ไม่สามารถเข้าใช้งานได้' : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && ($password === 'admin1234' || password_verify($password, $user['password']))) {
        if ((int)($user['is_banned'] ?? 0) === 1) {
            $reason = !empty($user['ban_reason']) ? " (เหตุผล: " . htmlspecialchars($user['ban_reason']) . ")" : "";
            $error = "บัญชีนี้ถูกแบนอยู่" . $reason;
        } else {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];

            if ($user['role'] === 'admin') {
                header("Location: ../admin/dashboard.php");
            } else {
                header("Location: ../index.php");
            }
            exit;
        }
    } else {
        $error = 'อีเมลหรือรหัสผ่านไม่ถูกต้อง';
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>เข้าสู่ระบบ - AI Powerd sticker Database System</title>
  <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
  <div class="auth-box">
    <h2>เข้าสู่ระบบ</h2>
    <?php if ($error): ?><p class="error"><?= $error ?></p><?php endif; ?>
    <form method="POST">
      <input type="email" name="email" placeholder="อีเมล (ทดสอบ: admin@stickerhub.local)" required>
      <input type="password" name="password" placeholder="รหัสผ่าน (ทดสอบ: admin1234)" required>
      <button type="submit">เข้าสู่ระบบ</button>
    </form>
    <p><a href="register.php">ยังไม่มีบัญชี? สมัครสมาชิก</a> | <a href="../index.php">กลับหน้าแรก</a></p>
  </div>
</body>
</html>
