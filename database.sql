CREATE DATABASE IF NOT EXISTS ai_stickerhub CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE ai_stickerhub;

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  email VARCHAR(100) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  avatar_path VARCHAR(255) DEFAULT NULL,
  role ENUM('user', 'moderator', 'admin') DEFAULT 'user',
  vip_level TINYINT UNSIGNED NOT NULL DEFAULT 0,
  is_banned TINYINT(1) DEFAULT 0,
  ban_reason VARCHAR(255) DEFAULT NULL,
  reset_token VARCHAR(128) DEFAULT NULL,
  reset_expires DATETIME DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS categories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL UNIQUE,
  slug VARCHAR(80) NOT NULL UNIQUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS stickers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  category_id INT DEFAULT 1,
  title VARCHAR(150) NOT NULL,
  prompt TEXT,
  tags VARCHAR(255) DEFAULT '',
  image_path VARCHAR(255) NOT NULL,
  downloads INT DEFAULT 0,
  likes_count INT DEFAULT 0,
  status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
  reject_reason VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS sticker_likes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  sticker_id INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_user_like (user_id, sticker_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (sticker_id) REFERENCES stickers(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS sticker_favorites (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  sticker_id INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_user_fav (user_id, sticker_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (sticker_id) REFERENCES stickers(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS notifications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  title VARCHAR(150) NOT NULL,
  message TEXT NOT NULL,
  is_read TINYINT(1) DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS contact_messages (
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
);

CREATE TABLE IF NOT EXISTS account_reports (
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
);

INSERT IGNORE INTO categories (id, name, slug) VALUES
(1, 'ทั่วไป', 'general'),
(2, 'น่ารัก / คาวาอี้', 'cute'),
(3, 'สัตว์เลี้ยง / แมว / หมา', 'animals'),
(4, 'กวนๆ / มีม', 'funny'),
(5, 'อนิเมะ / คาแรกเตอร์', 'anime');

INSERT IGNORE INTO users (id, username, email, password, avatar_path, role, vip_level, is_banned) VALUES 
(1, 'admin', 'admin@stickerhub.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', NULL, 'admin', 10, 0);

INSERT IGNORE INTO stickers (id, user_id, category_id, title, prompt, tags, image_path, downloads, likes_count, status) VALUES
(1, 1, 3, 'แมวอ้วนถือแก้วกาแฟ', 'cute chubby cat holding iced coffee, sticker style, white border', 'แมว, กาแฟ, น่ารัก, คาเฟ่', 'uploads/stickers/sample1.png', 12, 3, 'approved'),
(2, 1, 4, 'หมาชิบะใส่แว่นกันแดด', 'cool shiba inu wearing sunglasses, vector sticker', 'ชิบะ, กวนๆ, แว่นดำ, เท่', 'uploads/stickers/sample2.png', 0, 0, 'pending');

INSERT IGNORE INTO contact_messages (id, user_id, sender_name, sender_email, subject, message, status) VALUES
(1, NULL, 'ผู้ใช้งานทดสอบ', 'tester@example.com', 'สอบถามการอัปโหลดสติกเกอร์ AI', 'สวัสดีครับ สติกเกอร์ที่อัปโหลดต้องใช้เวลานานแค่ไหนถึงจะได้รับการอนุมัติครับ?', 'unread');
