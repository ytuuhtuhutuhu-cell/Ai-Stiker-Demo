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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['set_rank_user_id'])) {
    if (!$canManage) {
        $error = "สิทธิ์ VIP สามารถดูระบบหลังบ้านได้เท่านั้น ไม่สามารถกำหนดลำดับสมาชิกได้";
    } else {
        $targetId = (int)$_POST['set_rank_user_id'];
        $rankChoice = $_POST['rank_choice'] ?? 'vip_0';

        $uTargetStmt = $pdo->prepare("SELECT id, username, role, vip_level FROM users WHERE id = ?");
        $uTargetStmt->execute([$targetId]);
        $uTarget = $uTargetStmt->fetch();

        if (!$uTarget) {
            $error = "ไม่พบข้อมูลสมาชิกที่ต้องการกำหนดลำดับ";
        } elseif ((int)$currentUser['id'] === (int)$uTarget['id']) {
            $error = "ไม่สามารถเปลี่ยนลำดับของบัญชีตนเองที่กำลังใช้งานอยู่ได้";
        } elseif ($isMod && isProtectedAdminAccount($uTarget)) {
            $error = "ผู้ดูแลไม่สามารถยุ่งหรือทำอะไรกับแอดมินได้";
        } elseif ($isMod && $rankChoice === 'admin') {
            $error = "ผู้ดูแลไม่สามารถแต่งตั้งสมาชิกอื่นเป็นแอดมินได้";
        } elseif ($rankChoice === 'admin') {
            if (!$isAdmin) {
                $error = "เฉพาะแอดมินเท่านั้นที่สามารถแต่งตั้งแอดมินได้";
            } else {
                $pdo->prepare("UPDATE users SET role = 'admin', vip_level = 10 WHERE id = ?")->execute([$targetId]);
                $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)")
                    ->execute([$targetId, 'อัปเดตลำดับสมาชิก', 'แอดมินได้ปรับลำดับบัญชีของคุณเป็น แอดมิน']);
                $msg = 'กำหนดให้ "' . $uTarget['username'] . '" เป็น แอดมิน เรียบร้อยแล้ว';
            }
        } elseif ($rankChoice === 'moderator') {
            $pdo->prepare("UPDATE users SET role = 'moderator', vip_level = 0 WHERE id = ?")->execute([$targetId]);
            $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)")
                ->execute([$targetId, 'อัปเดตลำดับสมาชิก', 'บัญชีของคุณได้รับการกำหนดลำดับเป็น ผู้ดูแล (ไม่สามารถยุ่งกับแอดมินได้)']);
            $msg = 'กำหนดลำดับสมาชิกของ "' . $uTarget['username'] . '" เป็น ผู้ดูแล เรียบร้อยแล้ว';
        } else {
            $vipNum = max(0, min(10, (int)str_replace('vip_', '', $rankChoice)));
            $pdo->prepare("UPDATE users SET role = 'user', vip_level = ? WHERE id = ?")->execute([$vipNum, $targetId]);
            $labelNew = $vipNum >= 1 ? "VIP " . $vipNum : "สมาชิกทั่วไป";
            $notifExtra = $vipNum >= 1 ? " (สติกเกอร์ที่คุณอัปโหลดจะถูกจัดอันดับแนะนำบนหน้าแรกตามลำดับ VIP 10 -> 1)" : "";
            $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)")
                ->execute([$targetId, 'อัปเดตลำดับสมาชิก', "ลำดับสมาชิกของคุณถูกกำหนดเป็น " . $labelNew . $notifExtra]);
            $msg = 'กำหนดลำดับสมาชิกของ "' . $uTarget['username'] . '" เป็น ' . $labelNew . ' เรียบร้อยแล้ว';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ban_user_id'])) {
    if (!$canManage) {
        $error = "สิทธิ์ VIP สามารถดูระบบหลังบ้านได้เท่านั้น ไม่สามารถแบนสมาชิกได้";
    } else {
        $targetId = (int)$_POST['ban_user_id'];
        $reason = trim($_POST['ban_reason'] ?? 'ละเมิดเงื่อนไขการใช้งานระบบ');

        $uTargetStmt = $pdo->prepare("SELECT id, username, role FROM users WHERE id = ?");
        $uTargetStmt->execute([$targetId]);
        $uTarget = $uTargetStmt->fetch();

        if (!$uTarget) {
            $error = "ไม่พบบัญชีที่ต้องการแบน";
        } elseif ((int)$currentUser['id'] === (int)$uTarget['id']) {
            $error = "ไม่สามารถแบนบัญชีตนเองที่กำลังใช้งานอยู่ได้";
        } elseif ($isMod && isProtectedAdminAccount($uTarget)) {
            $error = "ผู้ดูแลไม่สามารถแบนหรือทำอะไรกับแอดมินได้";
        } else {
            $pdo->prepare("UPDATE users SET is_banned = 1, ban_reason = ? WHERE id = ?")->execute([$reason, $targetId]);
            $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)")
                ->execute([$targetId, 'บัญชีของคุณถูกแบน', "บัญชีของคุณถูกระงับการใช้งาน (เหตุผล: " . $reason . ")"]);
            $msg = "แบนสมาชิกและบันทึกเหตุผลเรียบร้อยแล้ว";
        }
    }
}

if (isset($_GET['action']) && $_GET['action'] === 'unban' && isset($_GET['id'])) {
    if (!$canManage) {
        $error = "สิทธิ์ VIP สามารถดูระบบหลังบ้านได้เท่านั้น ไม่สามารถปลดแบนสมาชิกได้";
    } else {
        $targetId = (int)$_GET['id'];
        $uTargetStmt = $pdo->prepare("SELECT id, role FROM users WHERE id = ?");
        $uTargetStmt->execute([$targetId]);
        $uTarget = $uTargetStmt->fetch();
        if ($uTarget && $isMod && isProtectedAdminAccount($uTarget)) {
            $error = "ผู้ดูแลไม่สามารถยุ่งหรือทำอะไรกับบัญชีแอดมินได้";
        } else {
            $pdo->prepare("UPDATE users SET is_banned = 0, ban_reason = NULL WHERE id = ?")->execute([$targetId]);
            $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)")
                ->execute([$targetId, 'ปลดแบนบัญชีเรียบร้อยแล้ว', 'บัญชีของคุณได้รับการปลดแบนและสามารถกลับมาใช้งานได้ตามปกติ']);
            header("Location: manage-users.php?unbanned=1");
            exit;
        }
    }
}

if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    if (!$canManage) {
        $error = "สิทธิ์ VIP สามารถดูระบบหลังบ้านได้เท่านั้น ไม่สามารถลบสมาชิกได้";
    } else {
        $targetId = (int)$_GET['id'];
        $uTargetStmt = $pdo->prepare("SELECT id, role, avatar_path FROM users WHERE id = ?");
        $uTargetStmt->execute([$targetId]);
        $uTarget = $uTargetStmt->fetch();

        if (!$uTarget) {
            $error = "ไม่พบบัญชีที่ต้องการลบ";
        } elseif ((int)$currentUser['id'] === (int)$uTarget['id']) {
            $error = "ไม่สามารถลบบัญชีตนเองที่กำลังใช้งานอยู่ได้";
        } elseif ($isMod && isProtectedAdminAccount($uTarget)) {
            $error = "ผู้ดูแลไม่สามารถลบหรือทำอะไรกับแอดมินได้";
        } else {
            if (!empty($uTarget['avatar_path']) && file_exists('../' . $uTarget['avatar_path'])) {
                @unlink('../' . $uTarget['avatar_path']);
            }

            $stmtImg = $pdo->prepare("SELECT image_path FROM stickers WHERE user_id = ?");
            $stmtImg->execute([$targetId]);
            foreach ($stmtImg->fetchAll() as $img) {
                if (!empty($img['image_path']) && file_exists('../' . $img['image_path'])) {
                    @unlink('../' . $img['image_path']);
                }
            }

            $del = $pdo->prepare("DELETE FROM users WHERE id = ?");
            $del->execute([$targetId]);
            header("Location: manage-users.php?deleted=1");
            exit;
        }
    }
}

if (isset($_GET['unbanned'])) $msg = "ปลดแบนสมาชิกเรียบร้อยแล้ว";
if (isset($_GET['deleted'])) $msg = "ลบสมาชิกและข้อมูลสติกเกอร์ที่เกี่ยวข้องเรียบร้อยแล้ว";

$search = trim($_GET['search'] ?? '');
if ($search !== '') {
    $stmt = $pdo->prepare("SELECT u.*, (SELECT COUNT(*) FROM stickers s WHERE s.user_id = u.id) AS sticker_count
                           FROM users u
                           WHERE u.username LIKE ? OR u.email LIKE ?
                           ORDER BY CASE WHEN u.role = 'admin' THEN 12 WHEN u.role = 'moderator' THEN 11 ELSE u.vip_level END DESC, u.id ASC");
    $stmt->execute(["%$search%", "%$search%"]);
} else {
    $stmt = $pdo->query("SELECT u.*, (SELECT COUNT(*) FROM stickers s WHERE s.user_id = u.id) AS sticker_count
                         FROM users u
                         ORDER BY CASE WHEN u.role = 'admin' THEN 12 WHEN u.role = 'moderator' THEN 11 ELSE u.vip_level END DESC, u.id ASC");
}
$users = $stmt->fetchAll();
$unreadMessages = $pdo->query("SELECT COUNT(*) FROM contact_messages WHERE status = 'unread'")->fetchColumn();
$openReports = $pdo->query("SELECT COUNT(*) FROM account_reports WHERE status = 'open'")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>จัดการสมาชิก - AI Powerd sticker Database System</title>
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
    <a href="manage-users.php" class="active">จัดการสมาชิก</a>
    <a href="reports.php">ร้องเรียนบัญชี <?= $openReports > 0 ? "($openReports)" : "" ?></a>
    <a href="messages.php">ข้อความติดต่อ <?= $unreadMessages > 0 ? "($unreadMessages)" : "" ?></a>
    <a href="../index.php">ดูหน้าเว็บไซต์</a>
    <a href="../api/logout.php" class="logout-btn">ออกจากระบบ</a>
  </aside>

  <main class="main-content">
    <div class="header">
      <h1>ลำดับสมาชิกและการจัดการสมาชิก</h1>
      <p><?= $canManage ? ($isMod ? 'ผู้ดูแลสามารถจัดการลำดับ VIP 1–10 / ทั่วไป และแบนสมาชิกทั่วไปได้ แต่ไม่สามารถยุ่งหรือทำอะไรกับแอดมินได้' : 'แอดมินสามารถกำหนดลำดับ VIP 1–10 / ผู้ดูแล / แอดมิน และจัดการสมาชิกทั้งหมดได้') : 'โหมดดูข้อมูลสำหรับ VIP (ดูได้อย่างเดียว)' ?></p>
    </div>

    <?php if (!$canManage): ?>
      <div class="readonly-banner">คุณกำลังดูระบบหลังบ้านในฐานะ <strong><?= htmlspecialchars(formatMemberRankLabel($currentUser)) ?></strong> — ดูได้อย่างเดียว</div>
    <?php elseif ($isMod): ?>
      <div class="readonly-banner"><strong>การคุ้มครองบัญชีแอดมิน:</strong> ผู้ดูแลไม่สามารถเปลี่ยนลำดับ แบน ปลดแบน ลบ หรือทำอะไรกับบัญชีแอดมินได้ และไม่สามารถตั้งใครเป็นแอดมินได้</div>
    <?php endif; ?>

    <?php if ($msg): ?><div class="alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <form method="GET" class="search-bar">
      <input type="text" name="search" placeholder="ค้นหาชื่อผู้ใช้ หรือ อีเมล..." value="<?= htmlspecialchars($search) ?>">
      <button type="submit" class="btn-search">ค้นหา</button>
      <?php if ($search !== ''): ?>
        <a href="manage-users.php" class="btn-reset">ล้างค่า</a>
      <?php endif; ?>
    </form>

    <table>
      <thead>
        <tr>
          <th>ID</th>
          <th>ชื่อผู้ใช้</th>
          <th>อีเมล</th>
          <th>ลำดับสมาชิก / สถานะ</th>
          <th>สติกเกอร์</th>
          <th>จัดการลำดับและการดำเนินการ</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($users) === 0): ?>
          <tr><td colspan="6" style="text-align:center;">ไม่พบข้อมูลสมาชิก</td></tr>
        <?php else: ?>
          <?php foreach ($users as $u): ?>
          <?php
            $isBanned = (int)($u['is_banned'] ?? 0) === 1;
            $uRole = $u['role'] ?? 'user';
            $uVip = max(0, min(10, (int)($u['vip_level'] ?? 0)));
            $isRowAdmin = ($uRole === 'admin');
            $isRowMod = ($uRole === 'moderator');
            $rankBadgeClass = $isRowAdmin ? 'role-admin' : ($isRowMod || $uVip >= 1 ? 'role-vip' : 'role-user');
            $rankBadgeLabel = $isRowAdmin ? 'แอดมิน (สูงสุด)' : ($isRowMod ? 'ผู้ดูแล' : ($uVip >= 1 ? "VIP " . $uVip : 'ทั่วไป'));
            $isSelf = ((int)$u['id'] === (int)$currentUser['id']);
            $protectedFromMod = ($isMod && $isRowAdmin);
          ?>
          <tr>
            <td>#<?= $u['id'] ?></td>
            <td><strong><?= htmlspecialchars($u['username']) ?></strong></td>
            <td><?= htmlspecialchars($u['email']) ?></td>
            <td>
              <span class="badge <?= $rankBadgeClass ?>"><?= htmlspecialchars($rankBadgeLabel) ?></span>
              <?php if ($isBanned): ?>
                <span class="badge rejected" style="margin-left:4px;">ถูกแบน</span>
                <?php if (!empty($u['ban_reason'])): ?>
                  <br><small style="color:#dc2626;">เหตุผล: <?= htmlspecialchars($u['ban_reason']) ?></small>
                <?php endif; ?>
              <?php endif; ?>
            </td>
            <td><?= (int)$u['sticker_count'] ?> รายการ</td>
            <td>
              <?php if (!$canManage): ?>
                <span class="readonly-tag">ดูได้อย่างเดียว</span>
              <?php elseif ($isSelf): ?>
                <span style="color:#94a3b8; font-size:0.85rem;">บัญชีของคุณที่กำลังใช้งาน</span>
              <?php elseif ($protectedFromMod): ?>
                <span class="readonly-tag">ห้ามยุ่งกับบัญชีแอดมิน</span>
              <?php else: ?>
                <form method="POST" style="display:inline-flex; gap:4px; align-items:center; margin-bottom:6px;">
                  <input type="hidden" name="set_rank_user_id" value="<?= $u['id'] ?>">
                  <select name="rank_choice" style="padding:4px 6px; border:1px solid #cbd5e1; border-radius:4px; font-size:0.8rem;">
                    <option value="vip_0" <?= (!$isRowAdmin && !$isRowMod && $uVip === 0) ? 'selected' : '' ?>>ทั่วไป (ไม่มี VIP)</option>
                    <?php for ($lv = 1; $lv <= 10; $lv++): ?>
                      <option value="vip_<?= $lv ?>" <?= (!$isRowAdmin && !$isRowMod && $uVip === $lv) ? 'selected' : '' ?>>VIP <?= $lv ?><?= $lv === 10 ? ' (สูงสุดใน VIP)' : ($lv === 1 ? ' (ต่ำสุดใน VIP)' : '') ?></option>
                    <?php endfor; ?>
                    <option value="moderator" <?= $isRowMod ? 'selected' : '' ?>>ผู้ดูแล</option>
                    <?php if ($isAdmin): ?>
                      <option value="admin" <?= $isRowAdmin ? 'selected' : '' ?>>แอดมิน (สูงกว่าผู้ดูแล & VIP)</option>
                    <?php endif; ?>
                  </select>
                  <button type="submit" class="action-btn btn-search" style="border:none; cursor:pointer; padding:5px 10px;">บันทึกลำดับ</button>
                </form>
                <br>
                <?php if ($isBanned): ?>
                  <a href="?action=unban&id=<?= $u['id'] ?>" class="action-btn btn-approve" onclick="return confirm('ยืนยันการปลดแบนสมาชิกคนนี้?')">ปลดแบน</a>
                <?php else: ?>
                  <form method="POST" style="display:inline-flex; gap:4px; align-items:center;">
                    <input type="hidden" name="ban_user_id" value="<?= $u['id'] ?>">
                    <input type="text" name="ban_reason" placeholder="เหตุผลในการแบน" style="padding:4px 6px; border:1px solid #cbd5e1; border-radius:4px; font-size:0.8rem; width:125px;">
                    <button type="submit" class="action-btn btn-warn" style="border:none; cursor:pointer;">แบน</button>
                  </form>
                <?php endif; ?>
                <a href="?action=delete&id=<?= $u['id'] ?>" class="action-btn btn-delete" onclick="return confirm('ยืนยันการลบสมาชิก <?= htmlspecialchars($u['username']) ?>?')">ลบ</a>
                <a href="../pages/report_account.php?user_id=<?= $u['id'] ?>" class="action-btn" style="background:#fff1f2; color:#be123c; border:1px solid #fecdd3; margin-left:4px;">ร้องเรียนบัญชี</a>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </main>
</body>
</html>
