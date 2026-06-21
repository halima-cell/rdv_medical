<?php
// ─────────────────────────────────────────────
//  includes/functions.php
// ─────────────────────────────────────────────
require_once __DIR__ . '/../config/database.php';

// ── Session ───────────────────────────────────
function startSession(): void {
    if (session_status() === PHP_SESSION_NONE) session_start();
}
function isLoggedIn(): bool {
    startSession();
    return isset($_SESSION['user_id']);
}
function currentUser(): ?array {
    startSession();
    return $_SESSION['user'] ?? null;
}
function requireLogin(): void {
    if (!isLoggedIn()) redirect('/login.php');
}
function requireRole(string ...$roles): void {
    requireLogin();
    $user = currentUser();
    if (!$user || !in_array($user['role'], $roles)) redirect('/index.php');
}
function isRole(string $role): bool {
    $user = currentUser();
    return $user !== null && $user['role'] === $role;
}

// ── Redirections ──────────────────────────────
function redirect(string $url): never {
    if (str_starts_with($url, '/') && !str_starts_with($url, '/rdv_medical')) {
        $url = '/rdv_medical' . $url;
    }
    header("Location: $url");
    exit;
}
function redirectByRole(): void {
    $user = currentUser();
    if (!$user) redirect('/login.php');
    match($user['role']) {
        'patient' => redirect('/patient/dashboard.php'),
        'doctor'  => redirect('/doctor/dashboard.php'),
        'admin'   => redirect('/admin/dashboard.php'),
        default   => redirect('/index.php'),
    };
}

// ── Sécurité ──────────────────────────────────
function e(string $str): string {
    return htmlspecialchars($str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function hashPassword(string $p): string {
    return password_hash($p, PASSWORD_BCRYPT, ['cost' => 12]);
}
function verifyPassword(string $p, string $h): bool {
    return password_verify($p, $h);
}
function sanitize(string $str): string {
    return trim(strip_tags($str));
}

// ── Flash ─────────────────────────────────────
function setFlash(string $type, string $message): void {
    startSession();
    $_SESSION['flash'] = compact('type', 'message');
}
function getFlash(): ?array {
    startSession();
    if (isset($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}
function renderFlash(): string {
    $f = getFlash();
    if (!$f) return '';
    $icons = [
        'success' => 'bi-check-circle-fill',
        'danger'  => 'bi-exclamation-triangle-fill',
        'warning' => 'bi-exclamation-circle-fill',
        'info'    => 'bi-info-circle-fill',
    ];
    $ic = $icons[$f['type']] ?? 'bi-info-circle-fill';
    return '<div class="alert-flash alert-flash--' . $f['type'] . '" role="alert">'
         . '<i class="bi ' . $ic . '"></i>'
         . '<span>' . e($f['message']) . '</span>'
         . '<button onclick="this.parentElement.remove()" aria-label="Fermer">'
         . '<i class="bi bi-x"></i></button></div>';
}

// ── Formatage ─────────────────────────────────
function formatDate(string $date, string $fmt = 'd/m/Y'): string {
    $ts = strtotime($date);
    if ($ts === false) return $date;
    if (str_contains($fmt, 'l') || str_contains($fmt, 'F')) {
        $days   = ['Sunday'=>'Dimanche','Monday'=>'Lundi','Tuesday'=>'Mardi',
                   'Wednesday'=>'Mercredi','Thursday'=>'Jeudi','Friday'=>'Vendredi','Saturday'=>'Samedi'];
        $months = ['January'=>'Janvier','February'=>'Février','March'=>'Mars','April'=>'Avril',
                   'May'=>'Mai','June'=>'Juin','July'=>'Juillet','August'=>'Août',
                   'September'=>'Septembre','October'=>'Octobre','November'=>'Novembre','December'=>'Décembre'];
        return strtr(date($fmt, $ts), array_merge($days, $months));
    }
    return date($fmt, $ts);
}
function formatTime(string $time): string {
    return substr($time, 0, 5);
}
function formatPrice(float $price): string {
    return number_format($price, 2, ',', ' ') . ' DT';
}
function statusLabel(string $status): string {
    return match($status) {
        'pending'   => '<span class="status-badge status-badge--pending">En attente</span>',
        'confirmed' => '<span class="status-badge status-badge--confirmed">Confirmé</span>',
        'completed' => '<span class="status-badge status-badge--completed">Terminé</span>',
        'cancelled' => '<span class="status-badge status-badge--cancelled">Annulé</span>',
        'no_show'   => '<span class="status-badge status-badge--no-show">Absent</span>',
        default     => '<span class="status-badge">' . e($status) . '</span>',
    };
}
function verificationLabel(string $status): string {
    return match($status) {
        'pending'  => '<span class="status-badge status-badge--pending"><i class="bi bi-hourglass-split"></i> En attente</span>',
        'approved' => '<span class="status-badge status-badge--confirmed"><i class="bi bi-check-circle"></i> Approuvé</span>',
        'rejected' => '<span class="status-badge status-badge--cancelled"><i class="bi bi-x-circle"></i> Rejeté</span>',
        default    => '<span class="status-badge">' . e($status) . '</span>',
    };
}
function avatarInitials(string $fn, string $ln): string {
    return strtoupper(mb_substr($fn, 0, 1) . mb_substr($ln, 0, 1));
}

// ── CSRF ──────────────────────────────────────
function csrfToken(): string {
    startSession();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}
function verifyCsrf(): void {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals(csrfToken(), $token)) {
        setFlash('danger', 'Requête invalide. Veuillez réessayer.');
        redirect($_SERVER['HTTP_REFERER'] ?? '/index.php');
    }
}

// ── Pagination ────────────────────────────────
function paginate(int $total, int $page, int $perPage): array {
    $pages = max(1, (int)ceil($total / $perPage));
    return [
        'total'   => $total,
        'page'    => max(1, min($page, $pages)),
        'pages'   => $pages,
        'offset'  => (max(1, min($page, $pages)) - 1) * $perPage,
        'perPage' => $perPage,
    ];
}

// ── Bouton retour accueil (utilisé sur toutes les pages) ──
function backHomeButton(string $class = 'btn btn-ghost btn-sm'): string {
    return '<a href="' . BASE_URL . '/index.php" class="' . $class . '">'
         . '<i class="bi bi-house-door"></i> Accueil</a>';
}
