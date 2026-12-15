<?php
declare(strict_types=1);

/**
 * Core helpers: SQLite storage, auth, CSRF, flash, sorting and paging.
 */

define('ROOT', __DIR__);
define('DATA_DIR', ROOT . '/data');
define('UPLOAD_DIR', ROOT . '/uploads');
define('DATABASE_PATH', getenv('VMS_DATABASE_PATH') ?: dirname(ROOT) . '/' . basename(ROOT) . '.sqlite');
// Data files are .php files that start with this guard, so a browser can never read them.
define('DATA_GUARD', "<?php http_response_code(404); exit; ?>\n");

const APP_NAME = 'Violation Monitoring';
const CAMPUS_NAME = 'Our Lady of Fatima University Antipolo Campus';
const STATUS_LABELS = ['pending' => 'Pending', 'review' => 'Under Review', 'resolved' => 'Resolved'];
const ROLE_LABELS = [
    'student'  => 'Student',
    'security' => 'Security Guard',
    'guidance' => 'Guidance',
    'dean'     => 'Dean / Program Chair',
    'admin'    => 'Administrator',
    'maintenance' => 'Maintenance Personnel',
];
const SEVERITY_LABELS = ['minor' => 'Minor', 'major' => 'Major', 'grave' => 'Grave'];
// "No sanction" is always offered; these are the editable choices.
const DEFAULT_SANCTIONS = ['Verbal warning', 'Written warning', 'Community service', 'Suspension', 'Recommend dismissal'];
const DEFAULT_SEVERITY = [
    'Academic dishonesty' => 'major', 'Bullying or harassment' => 'major', 'Dress code violation' => 'minor',
    'Fighting or violence' => 'grave', 'Property damage' => 'major', 'Smoking or vaping' => 'minor',
    'Theft or lost property' => 'major', 'Trespassing or unauthorized entry' => 'major',
    'Suspicious person or activity' => 'minor', 'Safety hazard or accident' => 'minor', 'Other' => 'minor',
];
const RESET_MINUTES = 60;
const MAX_FILE_BYTES = 5242880; // 5 MB
const MAX_FILES = 3;
const ALLOWED_EXT = ['jpg', 'jpeg', 'png', 'pdf', 'doc', 'docx'];
const PER_PAGE = 10;
const IDLE_SECONDS = 1800;

date_default_timezone_set('Asia/Manila');
foreach ([DATA_DIR, UPLOAD_DIR] as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
}

session_name('olfu_vms');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
session_start();

/* ---------- Small helpers ---------- */

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function g(string $key, string $default = ''): string
{
    $v = $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function p(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function url(string $page, array $params = []): string
{
    $params = array_filter($params, fn($v) => $v !== null && $v !== '');
    return 'index.php?' . http_build_query(['page' => $page] + $params);
}

function redirect(string $page, array $params = []): void
{
    header('Location: ' . url($page, $params));
    exit;
}

function now(): string
{
    return date('c');
}

function fmt_date(?string $iso): string
{
    return $iso ? date('M j, Y', strtotime($iso)) : '—';
}

function fmt_datetime(?string $iso): string
{
    return $iso ? date('M j, Y g:i A', strtotime($iso)) : '—';
}

function fmt_size(int $bytes): string
{
    return $bytes >= 1048576 ? round($bytes / 1048576, 1) . ' MB' : max(1, (int)round($bytes / 1024)) . ' KB';
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/* ---------- Storage ---------- */

function database(): PDO
{
    static $pdo;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $directory = dirname(DATABASE_PATH);
    if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
        throw new RuntimeException('Unable to create the SQLite database directory: ' . $directory);
    }

    $oldUmask = umask(0077);
    try {
        $pdo = new PDO('sqlite:' . DATABASE_PATH);
    } finally {
        umask($oldUmask);
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    if (!chmod(DATABASE_PATH, 0600)) {
        throw new RuntimeException('Unable to secure the SQLite database file: ' . DATABASE_PATH);
    }
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('CREATE TABLE IF NOT EXISTS app_data (name TEXT PRIMARY KEY, payload TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS app_meta (name TEXT PRIMARY KEY, value TEXT NOT NULL)');
    import_legacy_data($pdo);
    return $pdo;
}

function import_legacy_data(PDO $pdo): void
{
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $check = $pdo->prepare('SELECT value FROM app_meta WHERE name = ?');
        $check->execute(['legacy_json_imported']);
        if ($check->fetchColumn() !== false) {
            $pdo->exec('COMMIT');
            return;
        }

        $save = $pdo->prepare('INSERT INTO app_data (name, payload) VALUES (?, ?)');
        foreach (glob(DATA_DIR . '/*.php') ?: [] as $path) {
            $name = pathinfo($path, PATHINFO_FILENAME);
            if (!preg_match('/^[a-z][a-z0-9_]*$/D', $name)) {
                continue;
            }
            $raw = file_get_contents($path);
            if ($raw === false) {
                throw new RuntimeException('Unable to read legacy data file: ' . $path);
            }
            if (str_starts_with($raw, DATA_GUARD)) {
                $raw = substr($raw, strlen(DATA_GUARD));
            }
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($data)) {
                throw new UnexpectedValueException('Legacy data file must contain a JSON array or object: ' . $path);
            }
            $payload = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $save->execute([$name, $payload]);
        }
        $mark = $pdo->prepare('INSERT INTO app_meta (name, value) VALUES (?, ?)');
        $mark->execute(['legacy_json_imported', now()]);
        $pdo->exec('COMMIT');
    } catch (Throwable $e) {
        $pdo->exec('ROLLBACK');
        throw $e;
    }
}

function db_read(string $name): array
{
    $stmt = database()->prepare('SELECT payload FROM app_data WHERE name = ?');
    $stmt->execute([$name]);
    $payload = $stmt->fetchColumn();
    if ($payload === false) {
        return [];
    }
    $data = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($data)) {
        throw new UnexpectedValueException('Stored data must be a JSON array or object: ' . $name);
    }
    return $data;
}

/** Read and update one collection atomically. $fn receives the data by reference. */
function db_mutate(string $name, callable $fn)
{
    $pdo = database();
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $stmt = $pdo->prepare('SELECT payload FROM app_data WHERE name = ?');
        $stmt->execute([$name]);
        $payload = $stmt->fetchColumn();
        $data = $payload === false ? [] : json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data)) {
            throw new UnexpectedValueException('Stored data must be a JSON array or object: ' . $name);
        }
        $result = $fn($data);
        $payload = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $save = $pdo->prepare('INSERT INTO app_data (name, payload) VALUES (?, ?) ON CONFLICT(name) DO UPDATE SET payload = excluded.payload');
        $save->execute([$name, $payload]);
        $pdo->exec('COMMIT');
        return $result;
    } catch (Throwable $e) {
        $pdo->exec('ROLLBACK');
        throw $e;
    }
}

function next_id(array $rows): int
{
    $max = 0;
    foreach ($rows as $r) {
        $max = max($max, (int)($r['id'] ?? 0));
    }
    return $max + 1;
}

function settings(): array
{
    $s = db_read('settings');
    $mail = array_merge([
        'enabled' => false, 'from_email' => '', 'from_name' => APP_NAME, 'host' => '', 'port' => 587,
        'encryption' => 'tls', 'username' => '', 'password' => '', 'base_url' => '', 'guardian_notice' => true,
    ], $s['mail'] ?? []);
    return [
        'departments'     => $s['departments'] ?? [],
        'violation_types' => $s['violation_types'] ?? [],
        'type_severity'   => ($s['type_severity'] ?? []) + DEFAULT_SEVERITY,
        'sanctions'       => $s['sanctions'] ?? DEFAULT_SANCTIONS,
        'mail'            => $mail,
    ];
}

/* ---------- Auth ---------- */

function current_user(): ?array
{
    static $cache = false;
    if ($cache !== false) {
        return $cache;
    }
    $cache = null;
    if (empty($_SESSION['uid'])) {
        return null;
    }
    if (time() - ($_SESSION['last_seen'] ?? time()) > IDLE_SECONDS) {
        session_unset();
        flash('info', 'You were signed out after 30 minutes of inactivity. Please sign in again.');
        return null;
    }
    foreach (db_read('users') as $u) {
        if ($u['id'] === $_SESSION['uid'] && $u['active']) {
            $_SESSION['last_seen'] = time();
            return $cache = $u;
        }
    }
    session_unset();
    return null;
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = $user['id'];
    $_SESSION['last_seen'] = time();
    db_mutate('users', function (array &$rows) use ($user) {
        foreach ($rows as &$r) {
            if ($r['id'] === $user['id']) {
                $r['last_login'] = now();
            }
        }
    });
}

function user_by_id(int $id): ?array
{
    foreach (db_read('users') as $u) {
        if ($u['id'] === $id) {
            return $u;
        }
    }
    return null;
}

function active_users_by_role(string $role, ?string $department = null): array
{
    return array_values(array_filter(db_read('users'), function ($u) use ($role, $department) {
        return $u['active'] && $u['role'] === $role && ($department === null || ($u['department'] ?? '') === $department);
    }));
}

/* ---------- CSRF ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): void
{
    $sent = (string)($_POST['csrf'] ?? '');
    if (!hash_equals(csrf_token(), $sent)) {
        abort_page(419, 'Session expired', 'Your form session has expired. Go back, refresh the page and try again.');
    }
}

/* ---------- Cases and notifications ---------- */

function cases_for_user(array $u): array
{
    $all = db_read('cases');
    switch ($u['role']) {
        case 'student':
        case 'security':
            // People who file reports see the reports they filed.
            return array_values(array_filter($all, fn($c) => $c['reporter_id'] === $u['id']));
        case 'dean':
            // Deans see their department's incidents once Guidance has started reviewing them.
            return array_values(array_filter($all, fn($c) => $c['department'] === ($u['department'] ?? '') && $c['status'] !== 'pending'));
        case 'guidance':
            return $all;
    }
    return [];
}

/** Roles that can file reports (students and campus security guards). */
function is_reporter_role(string $role): bool
{
    return in_array($role, ['student', 'security'], true);
}

/** Plain-text name of the student or person involved, or a placeholder when not yet identified. */
function student_label(array $c): string
{
    if (($c['student_name'] ?? '') === '') {
        return 'Not identified';
    }
    return $c['student_name'] . (($c['student_no'] ?? '') !== '' ? ' (' . $c['student_no'] . ')' : '');
}

function find_case(array $u, int $id): ?array
{
    foreach (cases_for_user($u) as $c) {
        if ($c['id'] === $id) {
            return $c;
        }
    }
    return null;
}

function case_ref(array $c): string
{
    return $c['ref'];
}

function notify(array $userIds, string $message, ?string $link = null): void
{
    if (!$userIds) {
        return;
    }
    $ids = array_values(array_unique($userIds));
    db_mutate('notifications', function (array &$rows) use ($ids, $message, $link) {
        $id = next_id($rows);
        foreach ($ids as $uid) {
            $rows[] = ['id' => $id++, 'user_id' => $uid, 'message' => $message, 'link' => $link, 'read' => false, 'created_at' => now()];
        }
    });
    if (mail_enabled()) {
        $subject = '[' . APP_NAME . '] ' . mb_strimwidth($message, 0, 80, '…');
        $body = $message . "\n\n" . ($link ? 'Open it here: ' . abs_url($link) . "\n\n" : '')
            . 'You are receiving this because you have an account on ' . APP_NAME . '. You can turn off emails in My Profile.';
        foreach (db_read('users') as $u) {
            if (in_array($u['id'], $ids, true)) {
                email_user($u, $subject, $body);
            }
        }
    }
}

function unread_count(int $userId): int
{
    $n = 0;
    foreach (db_read('notifications') as $row) {
        if ($row['user_id'] === $userId && !$row['read']) {
            $n++;
        }
    }
    return $n;
}

function count_active_admins(): int
{
    return count(active_users_by_role('admin'));
}

/* ---------- Tables: sorting and paging ---------- */

function sort_rows(array $rows, string $sort, string $dir, array $keys): array
{
    if (!isset($keys[$sort])) {
        return $rows;
    }
    $f = $keys[$sort];
    usort($rows, function ($a, $b) use ($f, $dir) {
        $x = $f($a);
        $y = $f($b);
        $c = is_string($x) ? strcasecmp($x, (string)$y) : ($x <=> $y);
        return $dir === 'desc' ? -$c : $c;
    });
    return $rows;
}

function th_sort(string $label, string $key, string $curSort, string $curDir): string
{
    $params = $_GET;
    unset($params['p']);
    $active = $curSort === $key;
    $params['sort'] = $key;
    $params['dir'] = ($active && $curDir === 'asc') ? 'desc' : 'asc';
    $arrow = $active ? ($curDir === 'asc' ? '▲' : '▼') : '↕';
    $aria = $active ? ($curDir === 'asc' ? 'ascending' : 'descending') : 'none';
    return '<th aria-sort="' . $aria . '"><a class="sort' . ($active ? ' is-active' : '') . '" href="index.php?'
        . e(http_build_query($params)) . '">' . e($label) . ' <span aria-hidden="true">' . $arrow . '</span></a></th>';
}

function paginate(array $rows, int $per = PER_PAGE): array
{
    $total = count($rows);
    $pages = max(1, (int)ceil($total / $per));
    $page = min(max(1, (int)($_GET['p'] ?? 1)), $pages);
    return [
        array_slice($rows, ($page - 1) * $per, $per),
        ['page' => $page, 'pages' => $pages, 'total' => $total,
         'from' => $total ? ($page - 1) * $per + 1 : 0, 'to' => min($total, $page * $per)],
    ];
}

function pager(array $m): string
{
    if ($m['total'] === 0) {
        return '';
    }
    $link = function (int $page, string $label, bool $enabled): string {
        if (!$enabled) {
            return '<span class="btn btn-outline btn-sm is-disabled" aria-disabled="true">' . $label . '</span>';
        }
        $params = $_GET;
        $params['p'] = $page;
        return '<a class="btn btn-outline btn-sm" href="index.php?' . e(http_build_query($params)) . '">' . $label . '</a>';
    };
    return '<nav class="pager" aria-label="Pagination"><span class="muted">Showing ' . $m['from'] . '–' . $m['to'] . ' of ' . $m['total']
        . '</span><span class="pager-buttons">' . $link($m['page'] - 1, 'Previous', $m['page'] > 1)
        . '<span class="muted">Page ' . $m['page'] . ' of ' . $m['pages'] . '</span>'
        . $link($m['page'] + 1, 'Next', $m['page'] < $m['pages']) . '</span></nav>';
}

/* ---------- Uploads ---------- */

/** Validates uploaded files for $field and returns a list of accepted files. Adds to $errors on problems. */
function collect_uploads(string $field, array &$errors): array
{
    $out = [];
    if (empty($_FILES[$field]) || !is_array($_FILES[$field]['name'])) {
        return $out;
    }
    $f = $_FILES[$field];
    for ($i = 0, $n = count($f['name']); $i < $n; $i++) {
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $name = (string)$f['name'][$i];
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($f['error'][$i] !== UPLOAD_ERR_OK) {
            $errors[$field] = '“' . $name . '” could not be uploaded. Try a smaller file.';
        } elseif (!in_array($ext, ALLOWED_EXT, true)) {
            $errors[$field] = '“' . $name . '” is not allowed. Use JPG, PNG, PDF, DOC or DOCX.';
        } elseif ($f['size'][$i] > MAX_FILE_BYTES) {
            $errors[$field] = '“' . $name . '” is larger than 5 MB.';
        } elseif (!is_uploaded_file($f['tmp_name'][$i])) {
            $errors[$field] = '“' . $name . '” could not be uploaded.';
        } else {
            $out[] = ['tmp' => $f['tmp_name'][$i], 'name' => $name, 'ext' => $ext, 'size' => (int)$f['size'][$i]];
        }
    }
    if (count($out) > MAX_FILES) {
        $errors[$field] = 'Attach at most ' . MAX_FILES . ' files.';
    }
    return $out;
}

/** Moves accepted uploads to private storage and returns the attachment records. */
function store_uploads(array $files): array
{
    $saved = [];
    foreach ($files as $f) {
        $stored = bin2hex(random_bytes(16)) . '.dat';
        if (move_uploaded_file($f['tmp'], UPLOAD_DIR . '/' . $stored)) {
            $clean = preg_replace('/[^A-Za-z0-9._ -]/', '_', $f['name']);
            $saved[] = ['name' => $clean, 'stored' => $stored, 'size' => $f['size']];
        }
    }
    return $saved;
}


/* ---------- Severity, sanctions, offense history ---------- */

function severity_of(string $type): string
{
    $sev = settings()['type_severity'][$type] ?? 'minor';
    return isset(SEVERITY_LABELS[$sev]) ? $sev : 'minor';
}

function severity_badge(string $severity): string
{
    return '<span class="badge badge-' . e($severity) . '">' . e(SEVERITY_LABELS[$severity] ?? $severity) . '</span>';
}

function sanction_options(): array
{
    return array_merge(['No sanction'], settings()['sanctions']);
}

/** A case counts as an offense when it was resolved with a real sanction. */
function is_upheld(array $c): bool
{
    return ($c['status'] ?? '') === 'resolved' && !in_array($c['sanction'] ?? '', ['', 'No sanction'], true);
}

function suggested_sanction(string $severity, int $offenseNo): string
{
    $table = [
        'minor' => ['Verbal warning', 'Written warning', 'Community service'],
        'major' => ['Written warning', 'Community service', 'Suspension'],
        'grave' => ['Suspension', 'Recommend dismissal'],
    ];
    $list = $table[$severity] ?? $table['minor'];
    return $list[min(max($offenseNo, 1), count($list)) - 1];
}

/** Earlier upheld offenses of the same student, and which offense number this case would be. */
function offense_stats(array $all, array $case): array
{
    $no = strtoupper((string)($case['student_no'] ?? ''));
    if ($no === '') {
        return ['known' => false, 'prior' => [], 'offense_no' => 1];
    }
    $cut = $case['resolved_at'] ?? null;
    $prior = array_values(array_filter($all, function ($c) use ($case, $no, $cut) {
        return $c['id'] !== $case['id'] && strtoupper((string)($c['student_no'] ?? '')) === $no && is_upheld($c)
            && ($cut === null || (($c['resolved_at'] ?? '') !== '' && $c['resolved_at'] < $cut));
    }));
    usort($prior, fn($a, $b) => strcmp((string)$a['resolved_at'], (string)$b['resolved_at']));
    return ['known' => true, 'prior' => $prior, 'offense_no' => count($prior) + 1];
}

function ordinal(int $n): string
{
    $s = ['th', 'st', 'nd', 'rd'];
    $v = $n % 100;
    return $n . ($s[($v - 20) % 10] ?? $s[$v] ?? $s[0]);
}

/* ---------- Audit log (append-only) ---------- */

/** Never call this from inside a db_mutate() callback. */
function audit(string $action, string $details = '', ?int $caseId = null, ?array $actor = null): void
{
    $actor = $actor ?? current_user();
    $row = [
        'at' => now(), 'user_id' => $actor['id'] ?? null, 'user_name' => $actor['name'] ?? '(not signed in)',
        'role' => $actor['role'] ?? '', 'action' => $action, 'details' => mb_substr($details, 0, 300),
        'case_id' => $caseId, 'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
    ];
    db_mutate('audit', function (array &$rows) use ($row) {
        $row['id'] = next_id($rows);
        $rows[] = $row;
    });
}

/** Records a view once per user per target within a time window, so the log is not flooded. */
function audit_once(string $action, string $details, ?int $caseId, int $seconds = 1800): void
{
    $u = current_user();
    if (!$u) {
        return;
    }
    $rows = db_read('audit');
    for ($i = count($rows) - 1; $i >= 0 && $i >= count($rows) - 400; $i--) {
        $r = $rows[$i];
        if (time() - strtotime($r['at']) > $seconds) {
            break;
        }
        if ($r['user_id'] === $u['id'] && $r['action'] === $action && $r['case_id'] === $caseId && $r['details'] === mb_substr($details, 0, 300)) {
            return;
        }
    }
    audit($action, $details, $caseId, $u);
}

/* ---------- Email (SMTP, or PHP mail() when no server is set) ---------- */

function mail_enabled(): bool
{
    $m = settings()['mail'];
    return !empty($m['enabled']) && filter_var($m['from_email'], FILTER_VALIDATE_EMAIL) !== false;
}

function abs_url(string $rel = ''): string
{
    $base = trim((string)settings()['mail']['base_url']);
    if ($base !== '') {
        return rtrim($base, '/') . '/' . ltrim($rel, '/');
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $host = preg_replace('/[^A-Za-z0-9.:\-\[\]]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return ($https ? 'https' : 'http') . '://' . $host . $dir . '/' . ltrim($rel, '/');
}

function mail_clean(string $v): string
{
    return trim(str_replace(["\r", "\n"], ' ', $v));
}

function log_mail(string $to, string $subject, bool $ok, string $note): void
{
    db_mutate('mail_log', function (array &$rows) use ($to, $subject, $ok, $note) {
        $rows[] = ['at' => now(), 'to' => $to, 'subject' => mb_substr($subject, 0, 120), 'ok' => $ok, 'note' => mb_substr($note, 0, 200)];
        if (count($rows) > 100) {
            $rows = array_slice($rows, -100);
        }
    });
}

/** @return array{0:bool,1:string} */
function smtp_send(array $cfg, string $to, string $subject, string $body): array
{
    $enc = $cfg['encryption'];
    $fp = @stream_socket_client(($enc === 'ssl' ? 'ssl://' : '') . $cfg['host'] . ':' . (int)$cfg['port'], $errno, $errstr, 8);
    if (!$fp) {
        return [false, 'Could not connect to the mail server (' . $errstr . ').'];
    }
    stream_set_timeout($fp, 8);
    $read = function () use ($fp): string {
        $data = '';
        while (($line = fgets($fp, 515)) !== false) {
            $data .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        return $data;
    };
    $cmd = function (string $c, array $ok) use ($fp, $read): array {
        if ($c !== '') {
            fwrite($fp, $c . "\r\n");
        }
        $r = $read();
        return [in_array((int)substr($r, 0, 3), $ok, true), trim($r)];
    };
    $fail = function (string $msg) use ($fp): array {
        @fwrite($fp, "QUIT\r\n");
        @fclose($fp);
        return [false, $msg];
    };

    [$ok, $r] = $cmd('', [220]);
    if (!$ok) return $fail('Mail server greeting failed: ' . $r);
    $me = 'localhost';
    [$ok, $r] = $cmd('EHLO ' . $me, [250]);
    if (!$ok) return $fail('EHLO failed: ' . $r);
    if ($enc === 'tls') {
        [$ok, $r] = $cmd('STARTTLS', [220]);
        if (!$ok) return $fail('The server does not support TLS: ' . $r);
        if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) return $fail('Could not start a secure (TLS) connection.');
        [$ok, $r] = $cmd('EHLO ' . $me, [250]);
        if (!$ok) return $fail('EHLO after TLS failed: ' . $r);
    }
    if ($cfg['username'] !== '') {
        [$ok, $r] = $cmd('AUTH LOGIN', [334]);
        if (!$ok) return $fail('The server does not accept sign-in: ' . $r);
        [$ok, $r] = $cmd(base64_encode($cfg['username']), [334]);
        if (!$ok) return $fail('Username rejected: ' . $r);
        [$ok, $r] = $cmd(base64_encode($cfg['password']), [235]);
        if (!$ok) return $fail('Sign-in failed. Check the username and password (Gmail needs an app password). ' . $r);
    }
    $from = mail_clean($cfg['from_email']);
    $to = mail_clean($to);
    [$ok, $r] = $cmd('MAIL FROM:<' . $from . '>', [250]);
    if (!$ok) return $fail('Sender rejected: ' . $r);
    [$ok, $r] = $cmd('RCPT TO:<' . $to . '>', [250, 251]);
    if (!$ok) return $fail('Recipient rejected: ' . $r);
    [$ok, $r] = $cmd('DATA', [354]);
    if (!$ok) return $fail('DATA rejected: ' . $r);
    $name = mail_clean($cfg['from_name'] ?: APP_NAME);
    $headers = [
        'From: =?UTF-8?B?' . base64_encode($name) . '?= <' . $from . '>',
        'To: <' . $to . '>',
        'Subject: =?UTF-8?B?' . base64_encode(mail_clean($subject)) . '?=',
        'Date: ' . date('r'),
        'Message-ID: <' . bin2hex(random_bytes(8)) . '@' . (parse_url(abs_url(), PHP_URL_HOST) ?: 'localhost') . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
    ];
    $data = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($body), 76, "\r\n");
    fwrite($fp, $data . ".\r\n");
    [$ok, $r] = $cmd('', [250]);
    @fwrite($fp, "QUIT\r\n");
    @fclose($fp);
    return $ok ? [true, 'Sent'] : [false, 'Message rejected: ' . $r];
}

/** @return array{0:bool,1:string} */
function send_mail(string $to, string $subject, string $body): array
{
    $cfg = settings()['mail'];
    if ($cfg['host'] !== '') {
        [$ok, $note] = smtp_send($cfg, $to, $subject, $body);
    } else {
        $headers = 'From: ' . mail_clean($cfg['from_name'] ?: APP_NAME) . ' <' . mail_clean($cfg['from_email']) . ">\r\nContent-Type: text/plain; charset=UTF-8";
        $ok = @mail($to, '=?UTF-8?B?' . base64_encode(mail_clean($subject)) . '?=', $body, $headers);
        $note = $ok ? 'Sent with PHP mail()' : 'PHP mail() could not send. Set an SMTP server in System Settings.';
    }
    log_mail($to, $subject, $ok, $note);
    return [$ok, $note];
}

/** Emails one user if email is on and they have not turned it off. Never throws. */
function email_user(array $u, string $subject, string $body): void
{
    if (!mail_enabled() || empty($u['active']) || ($u['email_notify'] ?? true) === false
        || !filter_var($u['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
        return;
    }
    try {
        send_mail($u['email'], $subject, $body);
    } catch (Throwable $e) {
        log_mail($u['email'], $subject, false, 'Error: ' . $e->getMessage());
    }
}
