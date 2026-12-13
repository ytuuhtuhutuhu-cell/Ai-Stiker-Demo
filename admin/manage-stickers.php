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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reject_id'])) {
    if (!$canManage) {
        $error = "สิทธิ์ VIP สามารถดูระบบหลังบ้านได้เท่านั้น ไม่สามารถอนุมัติหรือปฏิเสธสติกเกอร์ได้";
    } else {
        $rid = (int)$_POST['reject_id'];
        $reason = trim($_POST['reject_reason'] ?? 'ไม่เป็นไปตามเงื่อนไขของระบบ');
        $sInfo = $pdo->prepare("SELECT s.user_id, s.title, u.role AS uploader_role FROM stickers s JOIN users u ON s.user_id = u.id WHERE s.id = ?");
        $sInfo->execute([$rid]);
        $stRow = $sInfo->fetch();

        if ($stRow) {
            if ($isMod && $stRow['uploader_role'] === 'admin') {
                $error = "ผู้ดูแลไม่สามารถปฏิเสธหรือทำอะไรกับสติกเกอร์ของแอดมินได้";
            } else {
                $pdo->prepare("UPDATE stickers SET status = 'rejected', reject_reason = ? WHERE id = ?")->execute([$reason, $rid]);
                $notifTitle = 'สติกเกอร์ไม่ได้รับการอนุมัติ';
                $notifMsg = 'สติกเกอร์ "' . $stRow['title'] . '" ถูกปฏิเสธ (เหตุผล: ' . $reason . ')';
                $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)")
                    ->execute([(int)$stRow['user_id'], $notifTitle, $notifMsg]);
                $msg = "ปฏิเสธสติกเกอร์และส่งการแจ้งเตือนให้ผู้ใช้งานแล้ว";
            }
        }
    }
}

if (isset($_GET['action']) && isset($_GET['id'])) {
    if (!$canManage) {
        $error = "สิทธิ์ VIP สามารถดูระบบหลังบ้านได้เท่านั้น ไม่สามารถแก้ไข/อนุมัติ/ลบสติกเกอร์ได้";
    } else {
        $id = (int)$_GET['id'];
        $sInfo = $pdo->prepare("SELECT s.user_id, s.title, s.image_path, u.role AS uploader_role FROM stickers s JOIN users u ON s.user_id = u.id WHERE s.id = ?");
        $sInfo->execute([$id]);
        $stRow = $sInfo->fetch();

        if ($stRow && $isMod && $stRow['uploader_role'] === 'admin') {
            $error = "ผู้ดูแลไม่สามารถอนุมัติ ลบ หรือทำอะไรกับสติกเกอร์ของแอดมินได้";
        } elseif ($_GET['action'] === 'approve' && $stRow) {
            $pdo->prepare("UPDATE stickers SET status = 'approved', reject_reason = NULL WHERE id = ?")->execute([$id]);
            $notifTitle = 'สติกเกอร์ได้รับการอนุมัติแล้ว';
            $notifMsg = 'สติกเกอร์ "' . $stRow['title'] . '" ได้รับการอนุมัติและแสดงบนหน้าคลังสติกเกอร์แล้ว';
            $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)")
                ->execute([(int)$stRow['user_id'], $notifTitle, $notifMsg]);
            header("Location: manage-stickers.php?approved=1");
            exit;
        } elseif ($_GET['action'] === 'delete' && $stRow) {
            if (!empty($stRow['image_path']) && file_exists('../' . $stRow['image_path'])) {
                @unlink('../' . $stRow['image_path']);
            }
            $pdo->prepare("DELETE FROM stickers WHERE id = ?")->execute([$id]);
            $notifTitle = 'สติกเกอร์ถูกลบออกจากระบบ';
            $notifMsg = 'สติกเกอร์ "' . $stRow['title'] . '" ถูกลบออกจากระบบ';
            $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)")
                ->execute([(int)$stRow['user_id'], $notifTitle, $notifMsg]);
            header("Location: manage-stickers.php?deleted=1");
            exit;
        }
    }
}

if (isset($_GET['approved'])) $msg = "อนุมัติสติกเกอร์และส่งการแจ้งเตือนเรียบร้อยแล้ว";
if (isset($_GET['deleted'])) $msg = "ลบสติกเกอร์เรียบร้อยแล้ว";

$stickers = $pdo->query("SELECT s.*, u.username, u.role AS uploader_role, u.vip_level AS uploader_vip, c.name AS category_name
                          FROM stickers s
                          JOIN users u ON s.user_id = u.id
                          LEFT JOIN categories c ON s.category_id = c.id
                          ORDER BY
                            CASE WHEN u.role = 'user' AND u.vip_level BETWEEN 1 AND 10 THEN u.vip_level ELSE 0 END DESC,
                            s.created_at DESC")->fetchAll();
$unreadMessages = $pdo->query("SELECT COUNT(*) FROM contact_messages WHERE status = 'unread'")->fetchColumn();
$openReports = $pdo->query("SELECT COUNT(*) FROM account_reports WHERE status = 'open'")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>จัดการสติกเกอร์ - AI Powerd sticker Database System</title>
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
    <a href="manage-stickers.php" class="active">จัดการสติกเกอร์</a>
    <a href="manage-users.php">จัดการสมาชิก</a>
    <a href="reports.php">ร้องเรียนบัญชี <?= $openReports > 0 ? "($openReports)" : "" ?></a>
    <a href="messages.php">ข้อความติดต่อ <?= $unreadMessages > 0 ? "($unreadMessages)" : "" ?></a>
    <a href="../index.php">ดูหน้าเว็บไซต์</a>
    <a href="../api/logout.php" class="logout-btn">ออกจากระบบ</a>
  </aside>

  <main class="main-content">
    <div class="header">
      <h1>รายการสติกเกอร์และการอนุมัติอัปโหลด</h1>
      <p><?= $canManage ? ($isMod ? 'ผู้ดูแลสามารถอนุมัติ/ปฏิเสธ/ลบสติกเกอร์ของสมาชิกได้ แต่ไม่สามารถยุ่งกับสติกเกอร์ของแอดมินได้' : 'แอดมินสามารถอนุมัติ ปฏิเสธ หรือลบรายการอัปโหลดสติกเกอร์ทั้งหมดได้') : 'โหมดดูข้อมูลสำหรับ VIP (ดูได้อย่างเดียว)' ?></p>
    </div>

    <?php if (!$canManage): ?>
      <div class="readonly-banner">คุณกำลังดูระบบหลังบ้านในฐานะ <strong><?= htmlspecialchars(formatMemberRankLabel($currentUser)) ?></strong> — ดูได้อย่างเดียว</div>
    <?php elseif ($isMod): ?>
      <div class="readonly-banner"><strong>ข้อจำกัดของผู้ดูแล:</strong> สติกเกอร์ที่อัปโหลดโดยแอดมินจะถูกคุ้มครอง ผู้ดูแลไม่สามารถแก้ไข ปฏิเสธ หรือลบได้</div>
    <?php endif; ?>

    <?php if ($msg): ?><div class="alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <table>
      <thead>
        <tr>
          <th>รูปภาพ</th>
          <th>ชื่อสติกเกอร์</th>
          <th>หมวดหมู่</th>
          <th>ผู้อัปโหลด / ลำดับ</th>
          <th>ถูกใจ / โหลด</th>
          <th>สถานะ</th>
          <th>จัดการ</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($stickers as $s): ?>
        <?php
          $uVip = (int)($s['uploader_vip'] ?? 0);
          $uRole = $s['uploader_role'] ?? 'user';
          $uIsAdmin = ($uRole === 'admin');
          $uIsMod = ($uRole === 'moderator');
          $rankText = $uIsAdmin ? 'แอดมิน' : ($uIsMod ? 'ผู้ดูแล' : ($uVip >= 1 ? "VIP $uVip" : 'ทั่วไป'));
          $rowLockedForMod = ($isMod && $uIsAdmin);
        ?>
        <tr>
          <td><img src="../<?= htmlspecialchars($s['image_path']) ?>" class="sticker-thumb" onerror="this.src='https://via.placeholder.com/50'"></td>
          <td>
            <strong><?= htmlspecialchars($s['title']) ?></strong>
            <?php if (!empty($s['tags'])): ?><br><small style="color:#64748b;">แท็ก: <?= htmlspecialchars($s['tags']) ?></small><?php endif; ?>
          </td>
          <td><?= htmlspecialchars($s['category_name'] ?? 'ทั่วไป') ?></td>
          <td>
            <?= htmlspecialchars($s['username']) ?><br>
            <span class="badge <?= $uIsAdmin ? 'role-admin' : ($uIsMod || $uVip >= 1 ? 'role-vip' : 'role-user') ?>"><?= htmlspecialchars($rankText) ?></span>
          </td>
          <td><?= (int)$s['likes_count'] ?> ไลก์ / <?= (int)$s['downloads'] ?> โหลด</td>
          <td>
            <?php if ($s['status'] === 'approved'): ?>
              <span class="badge approved">อนุมัติแล้ว</span>
            <?php elseif ($s['status'] === 'rejected'): ?>
              <span class="badge rejected">ถูกปฏิเสธ</span>
              <?php if (!empty($s['reject_reason'])): ?><br><small style="color:#dc2626;"><?= htmlspecialchars($s['reject_reason']) ?></small><?php endif; ?>
            <?php else: ?>
              <span class="badge pending">รออนุมัติ</span>
            <?php endif; ?>
          </td>
          <td>
            <?php if (!$canManage): ?>
              <span class="readonly-tag">ดูได้อย่างเดียว</span>
            <?php elseif ($rowLockedForMod): ?>
              <span class="readonly-tag">คุ้มครองบัญชีแอดมิน</span>
            <?php else: ?>
              <?php if ($s['status'] !== 'approved'): ?>
                <a href="?action=approve&id=<?= $s['id'] ?>" class="action-btn btn-approve" onclick="return confirm('ยืนยันการอนุมัติสติกเกอร์นี้?')">อนุมัติ</a>
              <?php endif; ?>
              <?php if ($s['status'] !== 'rejected'): ?>
                <form method="POST" style="display:inline-flex; gap:4px; align-items:center; margin-top:4px;">
                  <input type="hidden" name="reject_id" value="<?= $s['id'] ?>">
                  <input type="text" name="reject_reason" placeholder="เหตุผลที่ปฏิเสธ" style="padding:4px 6px; border:1px solid #cbd5e1; border-radius:4px; font-size:0.8rem; width:125px;">
                  <button type="submit" class="action-btn btn-warn" style="border:none; cursor:pointer;">ปฏิเสธ</button>
                </form>
              <?php endif; ?>
              <a href="?action=delete&id=<?= $s['id'] ?>" class="action-btn btn-delete" onclick="return confirm('ต้องการลบสติกเกอร์นี้ถาวร?')">ลบ</a>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </main>
</body>
</html>
