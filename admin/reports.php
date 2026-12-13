<?php
session_start();
require_once '../api/db.php';
require_once '../api/auth_check.php';

$currentUser = refreshCurrentUserSession($pdo);
if (!$currentUser || !canViewBackend($currentUser)) {
    header("Location: ../pages/login.php");
    exit;
}

$isAdmin = isAdminUser($currentUser);
$isMod = isModeratorUser($currentUser);
$canManage = canManageBackend($currentUser);
$msg = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['report_id'])) {
    if (!$canManage) {
        $error = "สิทธิ์ VIP สามารถดูข้อมูลร้องเรียนได้เท่านั้น ไม่สามารถดำเนินการได้";
    } else {
        $reportId = (int)$_POST['report_id'];
        $statusChoice = $_POST['status'] ?? 'resolved';
        if (!in_array($statusChoice, ['open', 'resolved', 'dismissed'], true)) {
            $statusChoice = 'resolved';
        }
        $adminNote = trim($_POST['admin_note'] ?? '');
        $banReported = isset($_POST['ban_reported']) && $_POST['ban_reported'] === '1';

        $repStmt = $pdo->prepare("SELECT r.*, u.username AS reported_username, u.role AS reported_role
                                  FROM account_reports r
                                  JOIN users u ON r.reported_user_id = u.id
                                  WHERE r.id = ?");
        $repStmt->execute([$reportId]);
        $repRow = $repStmt->fetch();

        if (!$repRow) {
            $error = "ไม่พบรายการร้องเรียนที่เลือก";
        } elseif ($isMod && isProtectedAdminAccount(['role' => $repRow['reported_role']])) {
            $error = "ผู้ดูแลไม่สามารถยุ่งหรือทำอะไรกับบัญชีแอดมินได้";
        } else {
            if ($banReported && (int)$repRow['reported_user_id'] !== (int)$currentUser['id']) {
                $reasonBan = $adminNote !== '' ? $adminNote : ('ถูกร้องเรียน: ' . $repRow['reason']);
                $pdo->prepare("UPDATE users SET is_banned = 1, ban_reason = ? WHERE id = ?")
                    ->execute([$reasonBan, (int)$repRow['reported_user_id']]);
            }

            $pdo->prepare("UPDATE account_reports SET status = ?, admin_note = ?, handled_by = ? WHERE id = ?")
                ->execute([$statusChoice, $adminNote, (int)$currentUser['id'], $reportId]);

            $statusLabel = $statusChoice === 'resolved' ? 'ดำเนินการแล้ว' : ($statusChoice === 'dismissed' ? 'ไม่เข้าข่าย/ยกเลิก' : 'กำลังตรวจสอบ');
            $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)")
                ->execute([(int)$repRow['reporter_user_id'], 'อัปเดตสถานะคำร้องเรียนบัญชี', 'คำร้องเรียนบัญชี "' . $repRow['reported_username'] . '" มีสถานะ: ' . $statusLabel]);

            $msg = "อัปเดตผลการตรวจสอบคำร้องเรียนเรียบร้อยแล้ว";
        }
    }
}

$reports = $pdo->query("SELECT r.*,
                               rep.username AS reporter_username,
                               tgt.username AS reported_username, tgt.role AS reported_role, tgt.is_banned AS reported_banned,
                               h.username AS handler_username
                        FROM account_reports r
                        JOIN users rep ON r.reporter_user_id = rep.id
                        JOIN users tgt ON r.reported_user_id = tgt.id
                        LEFT JOIN users h ON r.handled_by = h.id
                        ORDER BY CASE WHEN r.status = 'open' THEN 0 ELSE 1 END, r.created_at DESC")->fetchAll();

$unreadMessages = $pdo->query("SELECT COUNT(*) FROM contact_messages WHERE status = 'unread'")->fetchColumn();
$openReports = $pdo->query("SELECT COUNT(*) FROM account_reports WHERE status = 'open'")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>จัดการคำร้องเรียนบัญชี - AI Powerd sticker Database System</title>
  <link rel="stylesheet" href="admin.css">
</head>
<body>
  <aside class="sidebar">
    <h2>AI Powerd sticker Database System Admin</h2>
    <div class="sidebar-rank-box">
      <strong><?= htmlspecialchars($currentUser['username']) ?></strong>
      <span><?= htmlspecialchars(formatMemberRankLabel($currentUser)) ?></span>
    </div>
    <a href="dashboard.php">ภาพรวมระบบ</a>
    <a href="manage-categories.php">หมวดหมู่สติกเกอร์</a>
    <a href="manage-stickers.php">จัดการสติกเกอร์</a>
    <a href="manage-users.php">จัดการสมาชิก</a>
    <a href="reports.php" class="active">ร้องเรียนบัญชี <?= $openReports > 0 ? "($openReports)" : "" ?></a>
    <a href="messages.php">ข้อความติดต่อ <?= $unreadMessages > 0 ? "($unreadMessages)" : "" ?></a>
    <a href="../index.php">ดูหน้าเว็บไซต์</a>
    <a href="../api/logout.php" class="logout-btn">ออกจากระบบ</a>
  </aside>

  <main class="main-content">
    <div class="header">
      <h1>รายการร้องเรียนบัญชีผู้ใช้งาน</h1>
      <p>ตรวจสอบคำร้องเรียนบัญชีอื่น บันทึกสถานะ และดำเนินการตามความเหมาะสม</p>
    </div>

    <?php if (!$canManage): ?>
      <div class="readonly-banner">คุณกำลังดูระบบหลังบ้านในฐานะ <strong><?= htmlspecialchars(formatMemberRankLabel($currentUser)) ?></strong> — ดูได้อย่างเดียว</div>
    <?php elseif ($isMod): ?>
      <div class="readonly-banner"><strong>การคุ้มครองบัญชีแอดมิน:</strong> ผู้ดูแลไม่สามารถยุ่งหรือทำอะไรกับคำร้องเรียนหรือบัญชีแอดมินได้</div>
    <?php endif; ?>

    <?php if ($msg): ?><div class="alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <div class="msg-list">
      <?php if (count($reports) === 0): ?>
        <p>ยังไม่มีรายการร้องเรียนบัญชี</p>
      <?php else: ?>
        <?php foreach ($reports as $rep): ?>
          <?php
            $targetIsAdmin = ($rep['reported_role'] ?? '') === 'admin';
            $targetAlreadyBanned = (int)($rep['reported_banned'] ?? 0) === 1;
            $lockedForMod = ($isMod && $targetIsAdmin);
          ?>
          <div class="msg-card">
            <div class="msg-card-top">
              <div>
                <strong>ร้องเรียนบัญชี: <?= htmlspecialchars($rep['reported_username']) ?></strong>
                <span class="badge <?= $targetIsAdmin ? 'role-admin' : 'role-user' ?>">
                  <?= $targetIsAdmin ? 'แอดมิน' : ($rep['reported_role'] === 'moderator' ? 'ผู้ดูแล' : 'สมาชิก') ?>
                </span>
                <?php if ($targetAlreadyBanned): ?>
                  <span class="badge rejected" style="margin-left:4px;">ถูกแบนแล้ว</span>
                <?php endif; ?>
                <span class="badge <?= $rep['status'] === 'resolved' ? 'approved' : ($rep['status'] === 'dismissed' ? 'rejected' : 'pending') ?>" style="margin-left:6px;">
                  <?= $rep['status'] === 'resolved' ? 'ดำเนินการแล้ว' : ($rep['status'] === 'dismissed' ? 'ยกเลิก/ไม่เข้าข่าย' : 'รอตรวจสอบ') ?>
                </span>
              </div>
              <small><?= date('d/m/Y H:i', strtotime($rep['created_at'])) ?></small>
            </div>
            <p class="msg-sender">ผู้ร้องเรียน: <strong><?= htmlspecialchars($rep['reporter_username']) ?></strong> • หัวข้อ: <strong><?= htmlspecialchars($rep['reason']) ?></strong></p>
            <p class="msg-content"><?= nl2br(htmlspecialchars($rep['details'])) ?></p>

            <?php if (!$canManage): ?>
              <?php if (!empty($rep['admin_note'])): ?>
                <p style="font-size:0.88rem; color:#475569;">หมายเหตุ: <?= htmlspecialchars($rep['admin_note']) ?></p>
              <?php endif; ?>
              <span class="readonly-tag">ดูได้อย่างเดียว</span>
            <?php elseif ($lockedForMod): ?>
              <span class="readonly-tag">ห้ามยุ่งกับบัญชีแอดมิน</span>
            <?php else: ?>
              <form method="POST" class="reply-form">
                <input type="hidden" name="report_id" value="<?= $rep['id'] ?>">
                <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin-bottom:10px;">
                  <select name="status" style="padding:6px 10px; border:1px solid #cbd5e1; border-radius:6px;">
                    <option value="open" <?= $rep['status'] === 'open' ? 'selected' : '' ?>>รอตรวจสอบ</option>
                    <option value="resolved" <?= $rep['status'] === 'resolved' ? 'selected' : '' ?>>ดำเนินการแล้ว</option>
                    <option value="dismissed" <?= $rep['status'] === 'dismissed' ? 'selected' : '' ?>>ยกเลิก/ไม่เข้าข่าย</option>
                  </select>

                  <?php if (!$targetAlreadyBanned): ?>
                    <label style="font-size:0.85rem; display:inline-flex; align-items:center; gap:5px; cursor:pointer;">
                      <input type="checkbox" name="ban_reported" value="1"> แบนบัญชีที่ถูกร้องเรียนทันที
                    </label>
                  <?php endif; ?>
                </div>
                <textarea name="admin_note" rows="2" placeholder="บันทึกผลการตรวจสอบหรือหมายเหตุ..."><?= htmlspecialchars($rep['admin_note'] ?? '') ?></textarea>
                <button type="submit" class="action-btn btn-approve" style="border:none; cursor:pointer;">บันทึกผลการตรวจสอบ</button>
              </form>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </main>
</body>
</html>
