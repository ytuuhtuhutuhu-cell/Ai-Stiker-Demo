<?php
function refreshCurrentUserSession(PDO $pdo): ?array {
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $stmt = $pdo->prepare("SELECT id, username, email, avatar_path, role, vip_level, is_banned, ban_reason FROM users WHERE id = ?");
    $stmt->execute([(int)$_SESSION['user_id']]);
    $u = $stmt->fetch();
    if (!$u || (int)($u['is_banned'] ?? 0) === 1) {
        session_destroy();
        return null;
    }
    $vip = max(0, min(10, (int)($u['vip_level'] ?? 0)));

    $_SESSION['user_id'] = (int)$u['id'];
    $_SESSION['username'] = $u['username'];
    $_SESSION['role'] = $u['role'];
    $_SESSION['vip_level'] = $vip;
    $u['vip_level'] = $vip;
    return $u;
}

function isAdminUser(?array $user): bool {
    return $user !== null && (($user['role'] ?? '') === 'admin');
}

function isModeratorUser(?array $user): bool {
    return $user !== null && (($user['role'] ?? '') === 'moderator');
}

function isProtectedAdminAccount(?array $targetUser): bool {
    return $targetUser !== null && (($targetUser['role'] ?? '') === 'admin');
}

function getVipLevel(?array $user): int {
    if ($user === null) return 0;
    $lvl = (int)($user['vip_level'] ?? 0);
    return max(0, min(10, $lvl));
}

function canViewBackend(?array $user): bool {
    return isAdminUser($user) || isModeratorUser($user) || getVipLevel($user) >= 1;
}

function canManageBackend(?array $user): bool {
    return isAdminUser($user) || isModeratorUser($user);
}

function formatMemberRankLabel(?array $user): string {
    if ($user === null) return 'ผู้เยี่ยมชม';
    if (isAdminUser($user)) {
        return 'แอดมิน (สูงสุด / คุ้มครอง)';
    }
    if (isModeratorUser($user)) {
        return 'ผู้ดูแล (ห้ามยุ่งกับแอดมิน)';
    }
    $vip = getVipLevel($user);
    if ($vip >= 1) {
        return 'VIP ' . $vip;
    }
    return 'สมาชิกทั่วไป';
}
