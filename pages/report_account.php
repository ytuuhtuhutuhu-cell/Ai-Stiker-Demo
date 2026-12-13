<?php
session_start();
require_once '../api/db.php';
require_once '../api/auth_check.php';

$currentUser = refreshCurrentUserSession($pdo);
if (!$currentUser) {
    header("Location: login.php");
    exit;
}

$reporterId = (int)$currentUser['id'];
$preselectedTargetId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
$msg = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $reportedUserId = (int)($_POST['reported_user_id'] ?? 0);
    $reason = trim($_POST['reason'] ?? '');
    $details = trim($_POST['details'] ?? '');

    if ($reportedUserId <= 0) {
        $error = "กรุณาเลือกบัญชีที่ต้องการร้องเรียน";
    } elseif ($reportedUserId === $reporterId) {
        $error = "ไม่สามารถร้องเรียนบัญชีของตนเองได้";
    } elseif ($reason === '') {
        $error = "กรุณาเลือกหรือระบุหัวข้อการร้องเรียน";
    } elseif ($details === '') {
        $error = "กรุณาระบุรายละเอียดพฤติกรรมหรือหลักฐานที่ต้องการร้องเรียน";
    } else {
        $uStmt = $pdo->prepare("SELECT id, username, role FROM users WHERE id = ?");
        $uStmt->execute([$reportedUserId]);
        $targetUser = $uStmt->fetch();
        if (!$targetUser) {
            $error = "ไม่พบบัญชีที่ต้องการร้องเรียน";
        } else {
            $ins = $pdo->prepare("INSERT INTO account_reports (reporter_user_id, reported_user_id, reason, details) VALUES (?, ?, ?, ?)");
            $ins->execute([$reporterId, $reportedUserId, $reason, $details]);

            $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin'")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($admins as $admId) {
                $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)")
                    ->execute([(int)$admId, 'มีการร้องเรียนบัญชีผู้ใช้งานใหม่', 'บัญชี "' . $currentUser['username'] . '" ได้ร้องเรียนบัญชี "' . $targetUser['username'] . '" (หัวข้อ: ' . $reason . ')']);
            }

            $msg = "ส่งคำร้องเรียนบัญชีเรียบร้อยแล้ว ระบบจะส่งเรื่องให้แอดมินตรวจสอบ";
            $preselectedTargetId = 0;
        }
    }
}

$usersListStmt = $pdo->prepare("SELECT id, username, role, vip_level FROM users WHERE id != ? ORDER BY CASE WHEN role = 'admin' THEN 12 WHEN role = 'moderator' THEN 11 ELSE vip_level END DESC, username ASC");
$usersListStmt->execute([$reporterId]);
$otherUsers = $usersListStmt->fetchAll();

$myReportsStmt = $pdo->prepare("SELECT r.*, u.username AS reported_username, u.role AS reported_role, h.username AS handler_username
                                FROM account_reports r
                                JOIN users u ON r.reported_user_id = u.id
                                LEFT JOIN users h ON r.handled_by = h.id
                                WHERE r.reporter_user_id = ?
                                ORDER BY r.created_at DESC");
$myReportsStmt->execute([$reporterId]);
$myReports = $myReportsStmt->fetchAll();

$unreadNotifStmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
$unreadNotifStmt->execute([$reporterId]);
$unreadNotifCount = (int)$unreadNotifStmt->fetchColumn();
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>ร้องเรียนบัญชีอื่น - AI Powerd sticker Database System</title>
  <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
  <nav class="navbar">
    <a href="../index.php" class="logo">AI Powerd sticker Database System</a>
    <div class="nav-links">
      <a href="../index.php">หน้าแรก</a>
      <a href="upload.php">อัปโหลดสติกเกอร์</a>
      <a href="report_account.php">ร้องเรียนบัญชีอื่น</a>
      <a href="contact.php">ติดต่อแอดมิน</a>
      <a href="profile.php">โปรไฟล์ของฉัน <?= $unreadNotifCount > 0 ? "<span class='nav-badge'>$unreadNotifCount</span>" : "" ?></a>
      <?php if (canViewBackend($currentUser)): ?>
        <a href="../admin/dashboard.php" class="badge-admin">ระบบหลังบ้าน</a>
      <?php endif; ?>
      <a href="../api/logout.php">ออกจากระบบ</a>
    </div>
  </nav>

  <main class="container" style="max-width:860px;">
    <h1>ร้องเรียนบัญชีอื่น</h1>
    <p class="subtitle">หากพบบัญชีอื่นที่มีพฤติกรรมไม่เหมาะสม สแปม หรือละเมิดกฎของระบบ สามารถส่งคำร้องเรียนให้แอดมินตรวจสอบได้</p>

    <?php if ($msg): ?><div class="success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <div class="contact-card" style="margin-bottom:24px;">
      <form method="POST">
        <label class="field-label">เลือกบัญชีที่ต้องการร้องเรียน</label>
        <select name="reported_user_id" required class="form-input">
          <option value="">-- เลือกบัญชีผู้ใช้งาน --</option>
          <?php foreach ($otherUsers as $ou): ?>
            <?php
              $oRole = $ou['role'] ?? 'user';
              $oVip = (int)($ou['vip_level'] ?? 0);
              $oRank = $oRole === 'admin' ? 'แอดมิน' : ($oRole === 'moderator' ? 'ผู้ดูแล' : ($oVip >= 1 ? "VIP $oVip" : 'สมาชิกทั่วไป'));
            ?>
            <option value="<?= (int)$ou['id'] ?>" <?= $preselectedTargetId === (int)$ou['id'] ? 'selected' : '' ?>>
              <?= htmlspecialchars($ou['username']) ?> (<?= htmlspecialchars($oRank) ?>)
            </option>
          <?php endforeach; ?>
        </select>

        <label class="field-label">หัวข้อการร้องเรียน</label>
        <select name="reason" required class="form-input">
          <option value="">-- เลือกหัวข้อการร้องเรียน --</option>
          <option value="สแปมหรืออัปโหลดสติกเกอร์ซ้ำซ้อน">สแปมหรืออัปโหลดสติกเกอร์ซ้ำซ้อน</option>
          <option value="รูปภาพหรือข้อความไม่เหมาะสม">รูปภาพหรือข้อความไม่เหมาะสม</option>
          <option value="แอบอ้างตัวตนหรือละเมิดลิขสิทธิ์">แอบอ้างตัวตนหรือละเมิดลิขสิทธิ์</option>
          <option value="พฤติกรรมคุกคามหรือละเมิดกฎชุมชน">พฤติกรรมคุกคามหรือละเมิดกฎชุมชน</option>
          <option value="อื่นๆ">อื่นๆ</option>
        </select>

        <label class="field-label">รายละเอียดเพิ่มเติม</label>
        <textarea name="details" rows="4" class="form-input" placeholder="อธิบายเหตุการณ์ ชื่อสติกเกอร์ หรือรายละเอียดที่พบ..." required></textarea>

        <button type="submit" class="btn-primary-sm" style="padding:10px 20px; border:none; cursor:pointer;">ส่งคำร้องเรียนบัญชี</button>
      </form>
    </div>

    <h2>ประวัติการร้องเรียนบัญชีของคุณ</h2>
    <?php if (count($myReports) === 0): ?>
      <p class="empty-note">คุณยังไม่เคยส่งคำร้องเรียนบัญชีอื่น</p>
    <?php else: ?>
      <div class="notif-list">
        <?php foreach ($myReports as $rep): ?>
          <div class="notif-item">
            <div>
              <strong>บัญชีที่ร้องเรียน: <?= htmlspecialchars($rep['reported_username']) ?></strong>
              <span> (<?= $rep['status'] === 'resolved' ? 'ดำเนินการแล้ว' : ($rep['status'] === 'dismissed' ? 'ยกเลิก/ไม่เข้าข่าย' : 'รอแอดมินตรวจสอบ') ?>)</span>
              <p>หัวข้อ: <strong><?= htmlspecialchars($rep['reason']) ?></strong> • วันที่: <?= date('d/m/Y H:i', strtotime($rep['created_at'])) ?></p>
              <p><?= nl2br(htmlspecialchars($rep['details'])) ?></p>
              <?php if (!empty($rep['admin_note'])): ?>
                <p style="color:#0284c7;"><strong>บันทึกจากแอดมิน:</strong> <?= nl2br(htmlspecialchars($rep['admin_note'])) ?></p>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>
</body>
</html>
