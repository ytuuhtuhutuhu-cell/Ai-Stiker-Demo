<?php
session_start();
require_once '../api/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$userId = (int)$_SESSION['user_id'];
$msg = '';
$error = '';

$uploadDir = realpath(__DIR__ . '/../uploads/avatars');
if ($uploadDir === false) {
    $createdDir = __DIR__ . '/../uploads/avatars';
    if (!is_dir($createdDir)) {
        @mkdir($createdDir, 0777, true);
    }
    $uploadDir = realpath($createdDir);
}

$uStmt = $pdo->prepare("SELECT id, username, email, avatar_path, role, is_banned, ban_reason, created_at FROM users WHERE id = ?");
$uStmt->execute([$userId]);
$user = $uStmt->fetch();

if (!$user || (int)$user['is_banned'] === 1) {
    session_destroy();
    header("Location: login.php?banned=1");
    exit;
}

function saveAvatarFromBase64($base64Data, $userId, $uploadDir) {
    if (!$uploadDir || !is_writable($uploadDir)) {
        return [false, 'โฟลเดอร์เก็บโปรไฟล์ uploads/avatars ไม่พร้อมใช้งานหรือเขียนไฟล์ไม่ได้'];
    }

    if (!preg_match('/^data:image\/(png|jpeg|jpg|webp);base64,/i', $base64Data, $matches)) {
        return [false, 'ข้อมูลรูปภาพจากกล้องไม่ถูกต้อง'];
    }

    $ext = strtolower($matches[1]);
    if ($ext === 'jpeg') {
        $ext = 'jpg';
    }

    $rawBase64 = substr($base64Data, strpos($base64Data, ',') + 1);
    $binary = base64_decode($rawBase64, true);
    if ($binary === false || strlen($binary) === 0) {
        return [false, 'ไม่สามารถถอดรหัสรูปภาพที่ถ่ายได้'];
    }

    if (strlen($binary) > 5 * 1024 * 1024) {
        return [false, 'ไฟล์รูปภาพใหญ่เกิน 5MB'];
    }

    $fileName = 'avatar_' . $userId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $fullTarget = $uploadDir . DIRECTORY_SEPARATOR . $fileName;

    if (file_put_contents($fullTarget, $binary) === false) {
        return [false, 'บันทึกไฟล์รูปโปรไฟล์ลงเซิร์ฟเวอร์ไม่สำเร็จ'];
    }

    $imgInfo = @getimagesize($fullTarget);
    if ($imgInfo === false) {
        @unlink($fullTarget);
        return [false, 'ไฟล์ที่บันทึกไม่ใช่รูปภาพที่สมบูรณ์'];
    }

    return [true, 'uploads/avatars/' . $fileName];
}

function saveAvatarFromUpload($fileArr, $userId, $uploadDir) {
    if (!$uploadDir || !is_writable($uploadDir)) {
        return [false, 'โฟลเดอร์เก็บโปรไฟล์ uploads/avatars ไม่พร้อมใช้งานหรือเขียนไฟล์ไม่ได้'];
    }

    if (!isset($fileArr['error']) || (int)$fileArr['error'] !== UPLOAD_ERR_OK) {
        return [false, 'อัปโหลดไฟล์รูปภาพไม่สำเร็จ (รหัสข้อผิดพลาด: ' . ($fileArr['error'] ?? 'unknown') . ')'];
    }

    if ((int)$fileArr['size'] > 5 * 1024 * 1024) {
        return [false, 'ขนาดไฟล์ต้องไม่เกิน 5MB'];
    }

    $ext = strtolower(pathinfo($fileArr['name'], PATHINFO_EXTENSION));
    $allowedExt = ['png', 'jpg', 'jpeg', 'webp'];
    if (!in_array($ext, $allowedExt, true)) {
        return [false, 'รองรับเฉพาะไฟล์ PNG, JPG, JPEG หรือ WEBP'];
    }

    $imgInfo = @getimagesize($fileArr['tmp_name']);
    if ($imgInfo === false) {
        return [false, 'ไฟล์ที่เลือกไม่ใช่รูปภาพที่ถูกต้อง'];
    }

    $fileName = 'avatar_' . $userId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $fullTarget = $uploadDir . DIRECTORY_SEPARATOR . $fileName;

    if (!move_uploaded_file($fileArr['tmp_name'], $fullTarget)) {
        return [false, 'ย้ายไฟล์รูปโปรไฟล์ไปยังโฟลเดอร์ปลายทางไม่สำเร็จ'];
    }

    return [true, 'uploads/avatars/' . $fileName];
}

function removeOldAvatarIfSafe($oldRelPath, $uploadDir) {
    if (empty($oldRelPath) || !$uploadDir) return;
    $candidate = realpath(__DIR__ . '/../' . $oldRelPath);
    if ($candidate && strpos($candidate, $uploadDir) === 0 && is_file($candidate)) {
        @unlink($candidate);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['profile_action'])) {
    $profAction = $_POST['profile_action'];

    if ($profAction === 'update_profile') {
        $newUsername = trim($_POST['username'] ?? '');
        $newEmail = trim($_POST['email'] ?? '');
        $capturedPhoto = trim($_POST['captured_avatar'] ?? '');
        $hasFileUpload = isset($_FILES['avatar_file']) && !empty($_FILES['avatar_file']['name']);

        if ($newUsername === '' || mb_strlen($newUsername) < 2) {
            $error = 'กรุณาระบุชื่อสมาชิกอย่างน้อย 2 ตัวอักษร';
        } elseif (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            $error = 'รูปแบบอีเมลไม่ถูกต้อง';
        } else {
            $dupStmt = $pdo->prepare("SELECT id FROM users WHERE (username = ? OR email = ?) AND id != ?");
            $dupStmt->execute([$newUsername, $newEmail, $userId]);
            if ($dupStmt->fetch()) {
                $error = 'ชื่อผู้ใช้นี้หรืออีเมลนี้ถูกสมาชิกอื่นใช้งานแล้ว';
            } else {
                $newAvatarRel = $user['avatar_path'];
                $avatarUpdated = false;

                if ($capturedPhoto !== '') {
                    [$okCam, $camRes] = saveAvatarFromBase64($capturedPhoto, $userId, $uploadDir);
                    if (!$okCam) {
                        $error = $camRes;
                    } else {
                        removeOldAvatarIfSafe($user['avatar_path'], $uploadDir);
                        $newAvatarRel = $camRes;
                        $avatarUpdated = true;
                    }
                } elseif ($hasFileUpload) {
                    [$okUp, $upRes] = saveAvatarFromUpload($_FILES['avatar_file'], $userId, $uploadDir);
                    if (!$okUp) {
                        $error = $upRes;
                    } else {
                        removeOldAvatarIfSafe($user['avatar_path'], $uploadDir);
                        $newAvatarRel = $upRes;
                        $avatarUpdated = true;
                    }
                }

                if ($error === '') {
                    $upd = $pdo->prepare("UPDATE users SET username = ?, email = ?, avatar_path = ? WHERE id = ?");
                    $upd->execute([$newUsername, $newEmail, $newAvatarRel, $userId]);
                    $_SESSION['username'] = $newUsername;

                    $uStmt->execute([$userId]);
                    $user = $uStmt->fetch();
                    $msg = $avatarUpdated
                        ? 'บันทึกข้อมูลโปรไฟล์และอัปเดตรูปโปรไฟล์เรียบร้อยแล้ว'
                        : 'บันทึกข้อมูลโปรไฟล์สมาชิกเรียบร้อยแล้ว';
                }
            }
        }
    } elseif ($profAction === 'remove_avatar') {
        removeOldAvatarIfSafe($user['avatar_path'], $uploadDir);
        $pdo->prepare("UPDATE users SET avatar_path = NULL WHERE id = ?")->execute([$userId]);
        $uStmt->execute([$userId]);
        $user = $uStmt->fetch();
        $msg = 'ลบรูปโปรไฟล์และกลับไปใช้ไอคอนเริ่มต้นเรียบร้อยแล้ว';
    }
}

if (isset($_GET['read_all'])) {
    $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?")->execute([$userId]);
    header("Location: profile.php");
    exit;
}

if (isset($_GET['read_notif'])) {
    $nid = (int)$_GET['read_notif'];
    $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?")->execute([$nid, $userId]);
    header("Location: profile.php");
    exit;
}

if (isset($_GET['delete_sticker'])) {
    $delId = (int)$_GET['delete_sticker'];
    $sCheck = $pdo->prepare("SELECT image_path FROM stickers WHERE id = ? AND user_id = ?");
    $sCheck->execute([$delId, $userId]);
    $sRow = $sCheck->fetch();
    if ($sRow) {
        if (!empty($sRow['image_path']) && file_exists('../' . $sRow['image_path'])) {
            @unlink('../' . $sRow['image_path']);
        }
        $pdo->prepare("DELETE FROM stickers WHERE id = ? AND user_id = ?")->execute([$delId, $userId]);
    }
    header("Location: profile.php?deleted=1");
    exit;
}

$myStickersStmt = $pdo->prepare("SELECT s.*, c.name AS category_name FROM stickers s LEFT JOIN categories c ON s.category_id = c.id WHERE s.user_id = ? ORDER BY s.created_at DESC");
$myStickersStmt->execute([$userId]);
$myStickers = $myStickersStmt->fetchAll();

$favStmt = $pdo->prepare("SELECT s.*, u.username, c.name AS category_name
                          FROM sticker_favorites f
                          JOIN stickers s ON f.sticker_id = s.id
                          JOIN users u ON s.user_id = u.id
                          LEFT JOIN categories c ON s.category_id = c.id
                          WHERE f.user_id = ? AND s.status = 'approved'
                          ORDER BY f.created_at DESC");
$favStmt->execute([$userId]);
$favorites = $favStmt->fetchAll();

$likedStmt = $pdo->prepare("SELECT s.*, u.username, c.name AS category_name
                            FROM sticker_likes l
                            JOIN stickers s ON l.sticker_id = s.id
                            JOIN users u ON s.user_id = u.id
                            LEFT JOIN categories c ON s.category_id = c.id
                            WHERE l.user_id = ? AND s.status = 'approved'
                            ORDER BY l.created_at DESC");
$likedStmt->execute([$userId]);
$likedStickers = $likedStmt->fetchAll();

$notifStmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 20");
$notifStmt->execute([$userId]);
$notifications = $notifStmt->fetchAll();
$unreadNotifCount = 0;
foreach ($notifications as $n) {
    if ((int)$n['is_read'] === 0) $unreadNotifCount++;
}

$hasAvatar = !empty($user['avatar_path']) && is_file(__DIR__ . '/../' . $user['avatar_path']);
$avatarSrc = $hasAvatar ? '../' . htmlspecialchars($user['avatar_path']) . '?v=' . time() : '';
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>โปรไฟล์สมาชิก - AI Powerd sticker Database System</title>
  <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
  <nav class="navbar">
    <a href="../index.php" class="logo">AI Powerd sticker Database System</a>
    <div class="nav-links">
      <a href="../index.php">หน้าแรก</a>
      <a href="contact.php">ติดต่อแอดมิน</a>
      <a href="profile.php">โปรไฟล์ของฉัน <?= $unreadNotifCount > 0 ? "<span class='nav-badge'>$unreadNotifCount</span>" : "" ?></a>
      <a href="upload.php">อัปโหลดสติกเกอร์</a>
      <a href="report_account.php">ร้องเรียนบัญชีอื่น</a>
      <?php if ($user['role'] === 'admin'): ?>
        <a href="../admin/dashboard.php" class="badge-admin">ระบบแอดมิน</a>
      <?php endif; ?>
      <a href="../api/logout.php">ออกจากระบบ (<?= htmlspecialchars($user['username']) ?>)</a>
    </div>
  </nav>

  <main class="container">
    <?php if ($msg): ?><div class="success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <div class="profile-header-card">
      <div class="profile-identity">
        <div class="avatar-circle" id="currentAvatarDisplay">
          <?php if ($hasAvatar): ?>
            <img src="<?= $avatarSrc ?>" alt="รูปโปรไฟล์ของ <?= htmlspecialchars($user['username']) ?>">
          <?php else: ?>
            <span><?= mb_strtoupper(mb_substr($user['username'], 0, 1)) ?></span>
          <?php endif; ?>
        </div>
        <div>
          <h1>โปรไฟล์สมาชิก: <?= htmlspecialchars($user['username']) ?></h1>
          <p>อีเมล: <?= htmlspecialchars($user['email']) ?> | สมัครเมื่อ: <?= date('d/m/Y', strtotime($user['created_at'])) ?></p>
        </div>
      </div>

      <div class="profile-stats">
        <div class="mini-stat"><strong><?= count($myStickers) ?></strong><span>อัปโหลดแล้ว</span></div>
        <div class="mini-stat"><strong><?= count($favorites) ?></strong><span>รายการโปรด</span></div>
        <div class="mini-stat"><strong><?= count($likedStickers) ?></strong><span>ถูกใจ</span></div>
      </div>
    </div>

    <section class="profile-section">
      <div class="section-head">
        <h2>แก้ไขโปรไฟล์สมาชิกและถ่ายรูปโปรไฟล์</h2>
        <?php if ($hasAvatar): ?>
          <form method="POST" style="display:inline;">
            <input type="hidden" name="profile_action" value="remove_avatar">
            <button type="submit" class="btn-delete-sm" style="margin-top:0; border:none; cursor:pointer;" onclick="return confirm('ต้องการลบรูปโปรไฟล์นี้หรือไม่?')">ลบรูปโปรไฟล์</button>
          </form>
        <?php endif; ?>
      </div>

      <form method="POST" enctype="multipart/form-data" class="profile-edit-form" id="profileEditForm">
        <input type="hidden" name="profile_action" value="update_profile">
        <input type="hidden" name="captured_avatar" id="capturedAvatarInput">

        <div class="profile-form-grid">
          <div>
            <label class="field-label">ชื่อสมาชิก (Username)</label>
            <input type="text" name="username" value="<?= htmlspecialchars($user['username']) ?>" required class="form-input">

            <label class="field-label">อีเมล (Email)</label>
            <input type="email" name="email" value="<?= htmlspecialchars($user['email']) ?>" required class="form-input">

            <label class="field-label">หรือเลือกไฟล์รูปภาพจากเครื่อง (PNG, JPG, WEBP สูงสุด 5MB)</label>
            <input type="file" name="avatar_file" id="avatarFileInput" accept="image/png,image/jpeg,image/webp" class="form-input">
          </div>

          <div class="camera-box">
            <label class="field-label">ถ่ายรูปโปรไฟล์ผ่านกล้องเว็บแคม / มือถือ</label>
            <div class="camera-controls">
              <button type="button" id="openCamBtn" class="btn-cam-open">เปิดกล้องถ่ายรูป</button>
              <button type="button" id="snapPhotoBtn" class="btn-cam-snap" disabled>ถ่ายรูป</button>
              <button type="button" id="closeCamBtn" class="btn-cam-close" disabled>ปิดกล้อง</button>
              <button type="button" id="clearPhotoBtn" class="btn-cam-clear" style="display:none;">ล้างรูปที่ถ่าย</button>
            </div>

            <p id="camStatusText" class="cam-status">พร้อมใช้งาน — กด "เปิดกล้องถ่ายรูป" เพื่อถ่ายรูปโปรไฟล์ หรือเลือกไฟล์จากเครื่อง</p>

            <div class="camera-stage" id="cameraStage" style="display:none;">
              <video id="camVideo" autoplay playsinline muted></video>
            </div>
            <canvas id="camCanvas" style="display:none;"></canvas>

            <div id="photoPreviewWrap" class="photo-preview-wrap" style="display:none;">
              <p class="preview-label">ตัวอย่างรูปที่ถ่าย / เลือกไว้ (จะถูกบันทึกเมื่อกด "บันทึกโปรไฟล์"):</p>
              <img id="photoPreviewImg" src="" alt="ตัวอย่างรูปโปรไฟล์">
            </div>
          </div>
        </div>

        <div style="margin-top:16px;">
          <button type="submit" class="btn-primary-sm" style="padding:10px 20px; border:none; cursor:pointer; font-size:0.95rem;">บันทึกโปรไฟล์</button>
        </div>
      </form>
    </section>

    <section class="profile-section">
      <div class="section-head">
        <h2>การแจ้งเตือนสถานะ <?= $unreadNotifCount > 0 ? "<span class='notif-pill'>$unreadNotifCount ใหม่</span>" : "" ?></h2>
        <?php if ($unreadNotifCount > 0): ?>
          <a href="?read_all=1" class="btn-small-link">ทำเครื่องหมายว่าอ่านทั้งหมด</a>
        <?php endif; ?>
      </div>

      <?php if (count($notifications) === 0): ?>
        <p class="empty-note">ยังไม่มีการแจ้งเตือนสถานะ</p>
      <?php else: ?>
        <div class="notif-list">
          <?php foreach ($notifications as $n): ?>
            <div class="notif-item <?= (int)$n['is_read'] === 0 ? 'unread' : '' ?>">
              <div>
                <strong><?= htmlspecialchars($n['title']) ?></strong>
                <p><?= htmlspecialchars($n['message']) ?></p>
                <small><?= date('d/m/Y H:i', strtotime($n['created_at'])) ?></small>
              </div>
              <?php if ((int)$n['is_read'] === 0): ?>
                <a href="?read_notif=<?= (int)$n['id'] ?>" class="btn-small-link">อ่านแล้ว</a>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <section class="profile-section">
      <div class="section-head">
        <h2>สติกเกอร์ที่คุณอัปโหลด</h2>
        <a href="upload.php" class="btn-primary-sm">+ อัปโหลดเพิ่ม</a>
      </div>

      <?php if (count($myStickers) === 0): ?>
        <p class="empty-note">คุณยังไม่ได้อัปโหลดสติกเกอร์</p>
      <?php else: ?>
        <div class="sticker-grid">
          <?php foreach ($myStickers as $ms): ?>
            <div class="sticker-card">
              <span class="cat-badge"><?= htmlspecialchars($ms['category_name'] ?? 'ทั่วไป') ?></span>
              <img src="../<?= htmlspecialchars($ms['image_path']) ?>" alt="<?= htmlspecialchars($ms['title']) ?>" onerror="this.src='https://via.placeholder.com/150?text=Sticker'">
              <h3><?= htmlspecialchars($ms['title']) ?></h3>
              <p class="prompt">สถานะ:
                <?php if ($ms['status'] === 'approved'): ?>
                  <strong style="color:#16a34a;">อนุมัติแล้ว</strong>
                <?php elseif ($ms['status'] === 'rejected'): ?>
                  <strong style="color:#dc2626;">ถูกปฏิเสธ</strong>
                  <?php if (!empty($ms['reject_reason'])): ?>
                    <br><small style="color:#dc2626;">เหตุผล: <?= htmlspecialchars($ms['reject_reason']) ?></small>
                  <?php endif; ?>
                <?php else: ?>
                  <strong style="color:#d97706;">รออนุมัติ</strong>
                <?php endif; ?>
              </p>
              <a href="?delete_sticker=<?= (int)$ms['id'] ?>" class="btn-delete-sm" onclick="return confirm('ต้องการลบสติกเกอร์นี้หรือไม่?')">ลบสติกเกอร์</a>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <section class="profile-section">
      <div class="section-head">
        <h2>รายการโปรดของฉัน</h2>
        <?php if (count($favorites) > 0): ?>
          <a href="../api/download_pack.php?source=favorites" class="btn-zip">ดาวน์โหลดรายการโปรดทั้งหมด (ZIP)</a>
        <?php endif; ?>
      </div>

      <?php if (count($favorites) === 0): ?>
        <p class="empty-note">ยังไม่มีสติกเกอร์ในรายการโปรด</p>
      <?php else: ?>
        <div class="sticker-grid">
          <?php foreach ($favorites as $fav): ?>
            <div class="sticker-card">
              <span class="cat-badge"><?= htmlspecialchars($fav['category_name'] ?? 'ทั่วไป') ?></span>
              <img src="../<?= htmlspecialchars($fav['image_path']) ?>" alt="<?= htmlspecialchars($fav['title']) ?>" onerror="this.src='https://via.placeholder.com/150?text=Sticker'">
              <h3><?= htmlspecialchars($fav['title']) ?></h3>
              <a href="../api/download.php?id=<?= (int)$fav['id'] ?>" class="btn-download">ดาวน์โหลดสติกเกอร์</a>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  </main>

  <script>
    const openCamBtn = document.getElementById('openCamBtn');
    const snapPhotoBtn = document.getElementById('snapPhotoBtn');
    const closeCamBtn = document.getElementById('closeCamBtn');
    const clearPhotoBtn = document.getElementById('clearPhotoBtn');
    const camStatusText = document.getElementById('camStatusText');
    const cameraStage = document.getElementById('cameraStage');
    const camVideo = document.getElementById('camVideo');
    const camCanvas = document.getElementById('camCanvas');
    const photoPreviewWrap = document.getElementById('photoPreviewWrap');
    const photoPreviewImg = document.getElementById('photoPreviewImg');
    const capturedAvatarInput = document.getElementById('capturedAvatarInput');
    const avatarFileInput = document.getElementById('avatarFileInput');

    let mediaStream = null;

    function stopCameraStream() {
      if (mediaStream) {
        mediaStream.getTracks().forEach(track => track.stop());
        mediaStream = null;
      }
      camVideo.srcObject = null;
      cameraStage.style.display = 'none';
      snapPhotoBtn.disabled = true;
      closeCamBtn.disabled = true;
      openCamBtn.disabled = false;
    }

    if (openCamBtn) {
      openCamBtn.addEventListener('click', async () => {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
          camStatusText.textContent = 'เบราว์เซอร์นี้ไม่รองรับกล้อง หรือเปิดผ่าน HTTP ที่ไม่ได้รับอนุญาต — กรุณาใช้ปุ่มเลือกไฟล์รูปภาพแทน';
          return;
        }

        try {
          camStatusText.textContent = 'กำลังขออนุญาตใช้งานกล้อง...';
          mediaStream = await navigator.mediaDevices.getUserMedia({
            video: { width: { ideal: 640 }, height: { ideal: 640 }, facingMode: 'user' },
            audio: false
          });
          camVideo.srcObject = mediaStream;
          cameraStage.style.display = 'block';
          snapPhotoBtn.disabled = false;
          closeCamBtn.disabled = false;
          openCamBtn.disabled = true;
          camStatusText.textContent = 'กล้องพร้อมแล้ว — จัดตำแหน่งใบหน้าแล้วกด "ถ่ายรูป"';
        } catch (err) {
          camStatusText.textContent = 'ไม่สามารถเปิดกล้องได้ (' + (err.message || 'ไม่ได้รับอนุญาตหรือไม่มีกล้อง') + ') — คุณยังเลือกไฟล์รูปจากเครื่องได้ตามปกติ';
        }
      });
    }

    if (snapPhotoBtn) {
      snapPhotoBtn.addEventListener('click', () => {
        if (!mediaStream || !camVideo.videoWidth) {
          camStatusText.textContent = 'กล้องยังไม่พร้อมรับภาพ กรุณารอสักครู่แล้วลองใหม่';
          return;
        }

        const size = Math.min(camVideo.videoWidth, camVideo.videoHeight);
        const sx = Math.floor((camVideo.videoWidth - size) / 2);
        const sy = Math.floor((camVideo.videoHeight - size) / 2);

        camCanvas.width = 400;
        camCanvas.height = 400;
        const ctx = camCanvas.getContext('2d');
        ctx.drawImage(camVideo, sx, sy, size, size, 0, 0, 400, 400);

        const dataUrl = camCanvas.toDataURL('image/jpeg', 0.9);
        capturedAvatarInput.value = dataUrl;
        if (avatarFileInput) {
          avatarFileInput.value = '';
        }
        photoPreviewImg.src = dataUrl;
        photoPreviewWrap.style.display = 'block';
        clearPhotoBtn.style.display = 'inline-block';
        camStatusText.textContent = 'ถ่ายรูปเรียบร้อยแล้ว กด "บันทึกโปรไฟล์" เพื่ออัปเดตรูปโปรไฟล์';
        stopCameraStream();
      });
    }

    if (closeCamBtn) {
      closeCamBtn.addEventListener('click', () => {
        stopCameraStream();
        camStatusText.textContent = 'ปิดกล้องเรียบร้อยแล้ว';
      });
    }

    if (clearPhotoBtn) {
      clearPhotoBtn.addEventListener('click', () => {
        capturedAvatarInput.value = '';
        if (avatarFileInput) {
          avatarFileInput.value = '';
        }
        photoPreviewImg.src = '';
        photoPreviewWrap.style.display = 'none';
        clearPhotoBtn.style.display = 'none';
        camStatusText.textContent = 'ล้างรูปที่เลือก/ถ่ายเรียบร้อยแล้ว';
      });
    }

    if (avatarFileInput) {
      avatarFileInput.addEventListener('change', () => {
        const file = avatarFileInput.files && avatarFileInput.files[0];
        if (!file) return;
        capturedAvatarInput.value = '';
        const reader = new FileReader();
        reader.onload = (e) => {
          photoPreviewImg.src = e.target.result;
          photoPreviewWrap.style.display = 'block';
          clearPhotoBtn.style.display = 'inline-block';
          camStatusText.textContent = 'เลือกไฟล์รูปภาพแล้ว กด "บันทึกโปรไฟล์" เพื่อบันทึก';
        };
        reader.readAsDataURL(file);
      });
    }

    window.addEventListener('beforeunload', stopCameraStream);
  </script>
</body>
</html>
