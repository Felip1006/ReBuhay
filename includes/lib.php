<?php
require_once __DIR__ . '/config.php';
session_start();

// Connects to MySQL once and reuses the connection. PDO is PHP's built-in way to talk to a database.
function db(): PDO {
    static $pdo = null;
    if (!$pdo) {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}
// Makes user text safe to print in HTML (stops people from injecting scripts).
function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function redirect(string $url): never { header("Location: $url"); exit; }
function flash(string $type, string $msg): void { $_SESSION['flash'] = [$type, $msg]; }

// CSRF token: a secret code in every form so other websites cannot submit forms for the user.
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">'; }
function csrf_check(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) { http_response_code(400); exit('Invalid form token. Go back and try again.'); }
}

function user(): ?array { return $_SESSION['user'] ?? null; }
// Put at the top of a page: sends visitors to the login page, and blocks roles that may not open it.
function require_login(array $roles = []): array {
    $u = user();
    if (!$u) redirect('index.php');
    if ($roles && !in_array($u['role'], $roles, true)) { http_response_code(403); exit('Access denied for your role.'); }
    return $u;
}
// Saves who did what into the activity_log table.
function log_action(string $action, string $details = ''): void {
    $u = user(); if (!$u) return;
    db()->prepare('INSERT INTO activity_log (USER_ID,LOG_ACTION,LOG_DETAILS,LOG_IP_ADDRESS) VALUES (?,?,?,?)')
        ->execute([$u['id'], $action, mb_substr($details, 0, 255), $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0']);
}
function age(string $birth): int { return (new DateTime($birth))->diff(new DateTime())->y; }

// Small inline SVG icons (stroke style) used in menus, buttons and form fields.
function icon(string $name): string {
    static $p = [
        'home' => '<path d="M3 11l9-8 9 8v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>',
        'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.5-3.5 3-5.5 6.5-5.5s6 2 6.5 5.5"/><circle cx="17.5" cy="9" r="2.5"/><path d="M17 14.5c2.5.2 4 1.8 4.5 4.5"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c.6-4.5 4-6.5 8-6.5s7.4 2 8 6.5"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'file' => '<path d="M6 3h8l5 5v13H6z"/><path d="M14 3v5h5M9 13h6M9 17h6"/>',
        'calendar' => '<rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4"/>',
        'alert' => '<path d="M12 3.5l9.5 16.5h-19z"/><path d="M12 10v4.5M12 17.3v.2"/>',
        'clip' => '<rect x="5" y="4.5" width="14" height="16.5" rx="2"/><path d="M9 4.5h6v2.5H9zM9 13l2.2 2.2L15.5 11"/>',
        'warn' => '<circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.3v.2"/>',
        'logout' => '<path d="M10 4H5a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h5M15 8l4 4-4 4M19 12H9"/>',
        'search' => '<circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/>',
        'pencil' => '<path d="M4 20l1-4L16.5 4.5a2 2 0 0 1 3 3L8 19z"/>',
        'trash' => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v6M14 11v6"/>',
        'print' => '<path d="M7 9V3h10v6M7 17H4v-7h16v7h-3M7 14h10v7H7z"/>',
        'download' => '<path d="M12 4v11M7 10.5l5 5 5-5M5 20h14"/>',
        'check' => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
        'eye' => '<path d="M2 12s3.5-6.5 10-6.5S22 12 22 12s-3.5 6.5-10 6.5S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'mail' => '<rect x="3" y="5.5" width="18" height="13" rx="2"/><path d="M3.5 7l8.5 6 8.5-6"/>',
        'lock' => '<rect x="5" y="11" width="14" height="9.5" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
        'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'back' => '<path d="M19 12H5M11 6l-6 6 6 6"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8v.1"/>',
    ];
    return '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$name] ?? '') . '</svg>';
}

/* Top of every page. $auth = true gives the plain login/register layout with the background picture. */
function page_header(string $title, string $active = '', bool $auth = false): void {
    $u = user();
    $nav = [];
    if ($u && !$auth) {
        $nav['dashboard.php'] = ['Dashboard', 'home'];
        switch ($u['role']) {
            case 'Hospital Staff':
                $nav += ['patients.php' => ['Patients', 'users'], 'discharge_form.php' => ['New Discharge', 'plus'], 'discharges.php' => ['Discharges', 'file']]; break;
            case 'BHW':
                $nav += ['tasks.php' => ['My Visits', 'calendar'], 'patients.php' => ['My Patients', 'users']]; break;
            case 'RHU Nurse':
                $nav += ['patients.php' => ['Patients', 'users'], 'discharges.php' => ['Discharges', 'file'], 'alerts.php' => ['Alerts', 'info']]; break;
            case 'Admin':
                $nav += ['admin_users.php' => ['Users', 'users'], 'discharges.php' => ['Discharges', 'file']]; break;
        }
    }
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>' . h($title) . ' - ' . APP_NAME . '</title><link rel="icon" type="image/png" href="assets/img/logo-icon.png?v=2"><link rel="shortcut icon" href="assets/img/logo-icon.png?v=2"><link rel="stylesheet" href="assets/style.css"></head>';
    echo '<body class="' . ($auth ? 'auth' : '') . '">';
    if (!$auth) {
        echo '<header class="top"><a class="brand" href="' . ($u ? 'dashboard.php' : 'index.php') . '"><img src="assets/img/logo-icon.png" alt="">ReBuhay</a><nav>';
        foreach ($nav as $href => [$label, $ic]) echo '<a href="' . $href . '"' . ($href === $active ? ' class="on"' : '') . '>' . icon($ic) . h($label) . '</a>';
        echo '</nav>';
        if ($u) echo '<div class="who"><span class="avatar">' . icon('user') . '</span><span class="who-text"><b>' . h($u['name']) . ' (' . h($u['role']) . ')</b>'
            . (!empty($u['fac_name']) ? '<small>' . h($u['fac_name']) . '</small>' : '') . '</span><a class="logout" href="logout.php">' . icon('logout') . 'Log out</a></div>';
        echo '</header>';
    }
    echo '<main' . ($auth ? ' class="auth-main"' : '') . '>';
    if (!empty($_SESSION['flash'])) {
        [$t, $m] = $_SESSION['flash']; unset($_SESSION['flash']);
        echo '<div class="msg ' . h($t) . '">' . h($m) . '</div>';
    }
}
function page_footer(): void {
    echo '</main><script src="assets/app.js"></script></body></html>';
}

/** Patients a user may see (SQL fragment + params). */
// Decides which patients each role may see: BHW = own patients, RHU Nurse = own barangays, others = all.
function patient_scope(array $u): array {
    return match ($u['role']) {
        'BHW' => ['p.PAT_ID IN (SELECT d.PAT_ID FROM discharge_record d JOIN patient_assignment pa ON pa.DISCH_ID=d.DISCH_ID WHERE pa.USER_ID=? AND pa.PA_IS_CURRENT=\'Y\')', [$u['id']]],
        'RHU Nurse' => ['p.BRGY_ID IN (SELECT BRGY_ID FROM barangay WHERE FAC_ID=?)', [$u['fac_id'] ?? 0]],
        default => ['1=1', []],
    };
}
