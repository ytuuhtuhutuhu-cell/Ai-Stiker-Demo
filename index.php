<?php
session_start();
require_once 'api/db.php';

$search = trim($_GET['q'] ?? '');
$selectedCategory = isset($_GET['category']) && $_GET['category'] !== '' ? (int)$_GET['category'] : 0;
$selectedTag = trim($_GET['tag'] ?? '');

$userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
$likedIds = [];
$favoritedIds = [];
$unreadNotifCount = 0;

if ($userId > 0) {
    $uCheck = $pdo->prepare("SELECT is_banned FROM users WHERE id = ?");
    $uCheck->execute([$userId]);
    $uRow = $uCheck->fetch();
    if ($uRow && (int)$uRow['is_banned'] === 1) {
        session_destroy();
        header("Location: pages/login.php?banned=1");
        exit;
    }

    $lStmt = $pdo->prepare("SELECT sticker_id FROM sticker_likes WHERE user_id = ?");
    $lStmt->execute([$userId]);
    $likedIds = array_map('intval', $lStmt->fetchAll(PDO::FETCH_COLUMN));

    $fStmt = $pdo->prepare("SELECT sticker_id FROM sticker_favorites WHERE user_id = ?");
    $fStmt->execute([$userId]);
    $favoritedIds = array_map('intval', $fStmt->fetchAll(PDO::FETCH_COLUMN));

    $nStmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    $nStmt->execute([$userId]);
    $unreadNotifCount = (int)$nStmt->fetchColumn();
}

$categories = $pdo->query("SELECT * FROM categories ORDER BY id ASC")->fetchAll();

$sql = "SELECT s.*, u.username, c.name AS category_name
        FROM stickers s
        JOIN users u ON s.user_id = u.id
        LEFT JOIN categories c ON s.category_id = c.id
        WHERE s.status = 'approved'";
$params = [];

if ($selectedCategory > 0) {
    $sql .= " AND s.category_id = ?";
    $params[] = $selectedCategory;
}

if ($selectedTag !== '') {
    $sql .= " AND s.tags LIKE ?";
    $params[] = "%$selectedTag%";
}

if ($search !== '') {
    $sql .= " AND (s.title LIKE ? OR s.prompt LIKE ? OR s.tags LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$sql .= " ORDER BY s.created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$stickers = $stmt->fetchAll();

$allTagsStmt = $pdo->query("SELECT tags FROM stickers WHERE status = 'approved' AND tags != ''");
$tagCounts = [];
foreach ($allTagsStmt->fetchAll() as $row) {
    foreach (explode(',', $row['tags']) as $part) {
        $cleanTag = trim($part);
        if ($cleanTag !== '') {
            $tagCounts[$cleanTag] = ($tagCounts[$cleanTag] ?? 0) + 1;
        }
    }
}
arsort($tagCounts);
$popularTags = array_slice(array_keys($tagCounts), 0, 12);
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>AI Powerd sticker Database System - แหล่งรวมสติกเกอร์ AI</title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
  <nav class="navbar">
    <a href="index.php" class="logo">AI Powerd sticker Database System</a>
    <div class="nav-links">
      <a href="index.php">หน้าแรก</a>
      <a href="pages/contact.php">ติดต่อแอดมิน</a>
      <?php if ($userId > 0): ?>
        <a href="pages/profile.php">โปรไฟล์ของฉัน <?= $unreadNotifCount > 0 ? "<span class='nav-badge'>$unreadNotifCount</span>" : "" ?></a>
        <a href="pages/upload.php">อัปโหลดสติกเกอร์</a>
        <a href="pages/report_account.php">ร้องเรียนบัญชีอื่น</a>
        <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
          <a href="admin/dashboard.php" class="badge-admin">ระบบแอดมิน</a>
        <?php endif; ?>
        <a href="api/logout.php">ออกจากระบบ (<?= htmlspecialchars($_SESSION['username']) ?>)</a>
      <?php else: ?>
        <a href="pages/login.php">เข้าสู่ระบบ</a>
        <a href="pages/register.php">สมัครสมาชิก</a>
      <?php endif; ?>
    </div>
  </nav>

  <main class="container">
    <div class="top-bar">
      <h1>คลังสติกเกอร์ AI ล่าสุด</h1>
    </div>

    <div class="center-search-wrapper">
      <form method="GET" class="sky-white-search">
        <?php if ($selectedCategory > 0): ?>
          <input type="hidden" name="category" value="<?= $selectedCategory ?>">
        <?php endif; ?>
        <?php if ($selectedTag !== ''): ?>
          <input type="hidden" name="tag" value="<?= htmlspecialchars($selectedTag) ?>">
        <?php endif; ?>
        <input type="text" name="q" placeholder="ค้นหาชื่อสติกเกอร์, Prompt หรือแท็ก..." value="<?= htmlspecialchars($search) ?>">
        <button type="submit">ค้นหา</button>
      </form>
    </div>

    <div class="filter-section">
      <div class="category-pills">
        <a href="index.php" class="pill <?= $selectedCategory === 0 && $selectedTag === '' ? 'active' : '' ?>">ทั้งหมด</a>
        <?php foreach ($categories as $cat): ?>
          <a href="?category=<?= $cat['id'] ?><?= $search !== '' ? '&q=' . urlencode($search) : '' ?>"
             class="pill <?= $selectedCategory === (int)$cat['id'] ? 'active' : '' ?>">
            <?= htmlspecialchars($cat['name']) ?>
          </a>
        <?php endforeach; ?>
      </div>

      <?php if (count($popularTags) > 0): ?>
        <div class="tag-cloud">
          <span class="tag-label">แท็กยอดนิยม:</span>
          <?php foreach ($popularTags as $tag): ?>
            <a href="?tag=<?= urlencode($tag) ?><?= $selectedCategory > 0 ? '&category=' . $selectedCategory : '' ?>"
               class="tag-chip <?= mb_strtolower($selectedTag) === mb_strtolower($tag) ? 'active' : '' ?>">
              #<?= htmlspecialchars($tag) ?>
            </a>
          <?php endforeach; ?>
          <?php if ($selectedTag !== '' || $selectedCategory > 0 || $search !== ''): ?>
            <a href="index.php" class="clear-filter">ล้างตัวกรอง</a>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>

    <form method="POST" action="api/download_pack.php" id="packForm">
      <div class="pack-toolbar">
        <label class="select-all-label">
          <input type="checkbox" id="selectAllStickers"> เลือกทั้งหมด
        </label>
        <div class="pack-actions">
          <span id="selectedCountText">เลือกแล้ว 0 รายการ</span>
          <button type="submit" class="btn-zip">ดาวน์โหลดแบบแพ็ก (ZIP)</button>
        </div>
      </div>

      <div class="sticker-grid">
        <?php if (count($stickers) === 0): ?>
          <p>ไม่พบสติกเกอร์ที่ตรงกับเงื่อนไข</p>
        <?php else: ?>
          <?php foreach ($stickers as $s): ?>
            <?php
              $sid = (int)$s['id'];
              $isLiked = in_array($sid, $likedIds, true);
              $isFav = in_array($sid, $favoritedIds, true);
              $currentUrl = $_SERVER['REQUEST_URI'] ?? 'index.php';
            ?>
            <div class="sticker-card">
              <div class="card-top-row">
                <label class="pack-check" title="เลือกเข้าแพ็ก ZIP">
                  <input type="checkbox" name="sticker_ids[]" value="<?= $sid ?>" class="sticker-checkbox">
                  <span>แพ็ก</span>
                </label>
                <span class="cat-badge"><?= htmlspecialchars($s['category_name'] ?? 'ทั่วไป') ?></span>
              </div>

              <img src="<?= htmlspecialchars($s['image_path']) ?>" alt="<?= htmlspecialchars($s['title']) ?>" onerror="this.src='https://via.placeholder.com/150?text=Sticker'">
              <h3><?= htmlspecialchars($s['title']) ?></h3>
              <p class="prompt"><?= htmlspecialchars($s['prompt']) ?></p>

              <?php if (!empty($s['tags'])): ?>
                <div class="card-tags">
                  <?php foreach (explode(',', $s['tags']) as $t): ?>
                    <?php $tClean = trim($t); ?>
                    <?php if ($tClean !== ''): ?>
                      <a href="?tag=<?= urlencode($tClean) ?>" class="mini-tag">#<?= htmlspecialchars($tClean) ?></a>
                    <?php endif; ?>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>

              <div class="social-actions">
                <button type="submit" formaction="api/like_favorite.php" formmethod="POST"
                        onclick="this.form.action='api/like_favorite.php'; this.form.innerHTML += '<input type=hidden name=action value=like><input type=hidden name=sticker_id value=<?= $sid ?>><input type=hidden name=redirect value=<?= htmlspecialchars(urlencode($currentUrl)) ?>>';"
                        class="btn-like <?= $isLiked ? 'active' : '' ?>">
                  <?= $isLiked ? 'ถูกใจแล้ว' : 'ถูกใจ' ?> (<?= (int)$s['likes_count'] ?>)
                </button>

                <button type="submit" formaction="api/like_favorite.php" formmethod="POST"
                        onclick="this.form.action='api/like_favorite.php'; this.form.innerHTML += '<input type=hidden name=action value=favorite><input type=hidden name=sticker_id value=<?= $sid ?>><input type=hidden name=redirect value=<?= htmlspecialchars(urlencode($currentUrl)) ?>>';"
                        class="btn-fav <?= $isFav ? 'active' : '' ?>">
                  <?= $isFav ? 'บันทึกแล้ว' : 'รายการโปรด' ?>
                </button>
              </div>

              <div class="meta-info">
                <span>โดย: <?= htmlspecialchars($s['username']) ?></span>
                <span>โหลด: <?= (int)$s['downloads'] ?> ครั้ง</span>
              </div>
              <a href="api/download.php?id=<?= $sid ?>" class="btn-download">ดาวน์โหลดสติกเกอร์</a>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </form>
  </main>

  <script>
    const selectAll = document.getElementById('selectAllStickers');
    const checkboxes = document.querySelectorAll('.sticker-checkbox');
    const countText = document.getElementById('selectedCountText');

    function updateSelectedCount() {
      const checkedCount = document.querySelectorAll('.sticker-checkbox:checked').length;
      countText.textContent = `เลือกแล้ว ${checkedCount} รายการ`;
      if (selectAll && checkboxes.length > 0) {
        selectAll.checked = checkedCount === checkboxes.length;
      }
    }

    if (selectAll) {
      selectAll.addEventListener('change', () => {
        checkboxes.forEach(cb => cb.checked = selectAll.checked);
        updateSelectedCount();
      });
    }

    checkboxes.forEach(cb => cb.addEventListener('change', updateSelectedCount));
  </script>
</body>
</html>
