<?php
$host = getenv('DB_HOST') ?: 'localhost';
$dbname = getenv('DB_NAME') ?: 'ai_stickerhub';
$username = getenv('DB_USER') ?: 'root';
$password = getenv('DB_PASS') ?: '';
$port = getenv('DB_PORT') ?: '3306';

$isDebug = filter_var(getenv('APP_DEBUG') ?: '0', FILTER_VALIDATE_BOOLEAN);

try {
    $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    if (!$pdo->query("SHOW COLUMNS FROM users LIKE 'avatar_path'")->fetch()) {
        $pdo->exec("ALTER TABLE users ADD COLUMN avatar_path VARCHAR(255) DEFAULT NULL AFTER password");
    }
    $roleCol = $pdo->query("SHOW COLUMNS FROM users LIKE 'role'")->fetch();
    if ($roleCol && strpos((string)$roleCol['Type'], 'moderator') === false) {
        $pdo->exec("ALTER TABLE users MODIFY COLUMN role ENUM('user', 'moderator', 'admin') DEFAULT 'user'");
    }
    if (!$pdo->query("SHOW COLUMNS FROM users LIKE 'vip_level'")->fetch()) {
        $pdo->exec("ALTER TABLE users ADD COLUMN vip_level TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER role");
    }
    if (!$pdo->query("SHOW COLUMNS FROM users LIKE 'is_banned'")->fetch()) {
        $pdo->exec("ALTER TABLE users ADD COLUMN is_banned TINYINT(1) DEFAULT 0 AFTER vip_level");
    }
    if (!$pdo->query("SHOW COLUMNS FROM users LIKE 'ban_reason'")->fetch()) {
        $pdo->exec("ALTER TABLE users ADD COLUMN ban_reason VARCHAR(255) DEFAULT NULL AFTER is_banned");
    }
    if (!$pdo->query("SHOW COLUMNS FROM users LIKE 'reset_token'")->fetch()) {
        $pdo->exec("ALTER TABLE users ADD COLUMN reset_token VARCHAR(128) DEFAULT NULL AFTER ban_reason");
    }
    if (!$pdo->query("SHOW COLUMNS FROM users LIKE 'reset_expires'")->fetch()) {
        $pdo->exec("ALTER TABLE users ADD COLUMN reset_expires DATETIME DEFAULT NULL AFTER reset_token");
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS categories (
      id INT AUTO_INCREMENT PRIMARY KEY,
      name VARCHAR(80) NOT NULL UNIQUE,
      slug VARCHAR(80) NOT NULL UNIQUE,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    $pdo->exec("INSERT IGNORE INTO categories (id, name, slug) VALUES
      (1, 'ทั่วไป', 'general'),
      (2, 'น่ารัก / คาวาอี้', 'cute'),
      (3, 'สัตว์เลี้ยง / แมว / หมา', 'animals'),
      (4, 'กวนๆ / มีม', 'funny'),
      (5, 'อนิเมะ / คาแรกเตอร์', 'anime')
    ");

    if (!$pdo->query("SHOW COLUMNS FROM stickers LIKE 'category_id'")->fetch()) {
        $pdo->exec("ALTER TABLE stickers ADD COLUMN category_id INT DEFAULT 1 AFTER user_id");
    }
    if (!$pdo->query("SHOW COLUMNS FROM stickers LIKE 'tags'")->fetch()) {
        $pdo->exec("ALTER TABLE stickers ADD COLUMN tags VARCHAR(255) DEFAULT '' AFTER prompt");
    }
    if (!$pdo->query("SHOW COLUMNS FROM stickers LIKE 'likes_count'")->fetch()) {
        $pdo->exec("ALTER TABLE stickers ADD COLUMN likes_count INT DEFAULT 0 AFTER downloads");
    }
    if (!$pdo->query("SHOW COLUMNS FROM stickers LIKE 'reject_reason'")->fetch()) {
        $pdo->exec("ALTER TABLE stickers ADD COLUMN reject_reason VARCHAR(255) DEFAULT NULL AFTER status");
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS sticker_likes (
      id INT AUTO_INCREMENT PRIMARY KEY,
      user_id INT NOT NULL,
      sticker_id INT NOT NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      UNIQUE KEY uniq_user_like (user_id, sticker_id),
      FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
      FOREIGN KEY (sticker_id) REFERENCES stickers(id) ON DELETE CASCADE
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS sticker_favorites (
      id INT AUTO_INCREMENT PRIMARY KEY,
      user_id INT NOT NULL,
      sticker_id INT NOT NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      UNIQUE KEY uniq_user_fav (user_id, sticker_id),
      FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
      FOREIGN KEY (sticker_id) REFERENCES stickers(id) ON DELETE CASCADE
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS notifications (
      id INT AUTO_INCREMENT PRIMARY KEY,
      user_id INT NOT NULL,
      title VARCHAR(150) NOT NULL,
      message TEXT NOT NULL,
      is_read TINYINT(1) DEFAULT 0,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS contact_messages (
      id INT AUTO_INCREMENT PRIMARY KEY,
      user_id INT DEFAULT NULL,
      sender_name VARCHAR(100) NOT NULL,
      sender_email VARCHAR(120) NOT NULL,
      subject VARCHAR(150) NOT NULL,
      message TEXT NOT NULL,
      status ENUM('unread', 'read', 'replied') DEFAULT 'unread',
      admin_reply TEXT DEFAULT NULL,
      replied_at TIMESTAMP NULL DEFAULT NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS account_reports (
      id INT AUTO_INCREMENT PRIMARY KEY,
      reporter_user_id INT NOT NULL,
      reported_user_id INT NOT NULL,
      reason VARCHAR(120) NOT NULL,
      details TEXT,
      status ENUM('open', 'resolved', 'dismissed') DEFAULT 'open',
      admin_note TEXT DEFAULT NULL,
      handled_by INT DEFAULT NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      FOREIGN KEY (reporter_user_id) REFERENCES users(id) ON DELETE CASCADE,
      FOREIGN KEY (reported_user_id) REFERENCES users(id) ON DELETE CASCADE,
      FOREIGN KEY (handled_by) REFERENCES users(id) ON DELETE SET NULL
    )");
} catch (PDOException $e) {
    if ($isDebug) {
        die("เชื่อมต่อฐานข้อมูลล้มเหลว: " . $e->getMessage());
    }
    error_log("Database connection failed: " . $e->getMessage());
    die("เชื่อมต่อฐานข้อมูลล้มเหลว กรุณาตรวจสอบการตั้งค่าฐานข้อมูลบนเซิร์ฟเวอร์");
}
?>
