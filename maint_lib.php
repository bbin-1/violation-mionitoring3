<?php
declare(strict_types=1);

/**
 * Campus Facility Maintenance module: constants, permissions and helpers.
 * Maintenance requests live in their own data files (maintenance, maint_history) and never touch violation cases.
 */

const MAINT_CATEGORIES = [
    'Broken Chairs and Tables', 'Electrical and Lighting Problems', 'Plumbing Problems', 'Damaged Doors and Windows',
    'Classroom Equipment Problems', 'Ceiling and Wall Damage', 'Restroom Problems', 'Air Conditioning Problems',
    'Cleanliness and Sanitation', 'Other Facility Issues',
];
const MAINT_STATUS = [
    'pending' => 'Pending', 'review' => 'Under Review', 'approved' => 'Approved', 'assigned' => 'Assigned',
    'progress' => 'In Progress', 'completed' => 'Completed', 'rejected' => 'Rejected',
];
const MAINT_PRIORITY = ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'urgent' => 'Urgent'];
const MAINT_OPEN = ['pending', 'review', 'approved', 'assigned', 'progress'];
const MAINT_MAX_PHOTOS = 5;
const MAINT_IMAGE_EXT = ['jpg', 'jpeg', 'png'];

function maint_badge(string $status): string
{
    return '<span class="badge badge-m-' . e($status) . '">' . e(MAINT_STATUS[$status] ?? $status) . '</span>';
}

function maint_priority_badge(string $p): string
{
    return '<span class="badge badge-p-' . e($p) . '">' . e(MAINT_PRIORITY[$p] ?? $p) . '</span>';
}

/** Requests this user may see: students their own, personnel their assigned tasks, administrators all. */
function maint_for_user(array $u): array
{
    $all = db_read('maintenance');
    switch ($u['role']) {
        case 'student':
            return array_values(array_filter($all, fn($r) => $r['student_id'] === $u['id']));
        case 'maintenance':
            return array_values(array_filter($all, fn($r) => ($r['assigned_to'] ?? 0) === $u['id']));
        case 'admin':
            return $all;
    }
    return [];
}

function maint_find(array $u, int $id): ?array
{
    foreach (maint_for_user($u) as $r) {
        if ($r['id'] === $id) {
            return $r;
        }
    }
    return null;
}

function maint_place(array $r): string
{
    $label = campus_label((string)$r['location_id'], (string)($r['sub_location'] ?? ''));
    return $label . ($r['area'] !== '' ? ', ' . $r['area'] : '');
}

/** Adds an entry to the separate maintenance activity history. */
function maint_log(int $requestId, string $text, bool $public, ?array $actor = null, string $action = ''): void
{
    global $user;
    $a = $actor ?? ($user ?? null);
    db_mutate('maint_history', function (array &$rows) use ($requestId, $text, $public, $a, $action) {
        $rows[] = ['id' => next_id($rows), 'request_id' => $requestId, 'at' => now(), 'by' => $a['name'] ?? 'System',
            'role' => $a['role'] ?? '', 'action' => $action, 'text' => $text, 'public' => $public];
    });
}

function maint_history(int $requestId, bool $publicOnly): array
{
    $rows = array_values(array_filter(db_read('maint_history'), fn($h) => $h['request_id'] === $requestId && (!$publicOnly || $h['public'])));
    return array_reverse($rows);
}

/** Updates fields of one request and stamps updated_at. Never call inside another db_mutate. */
function maint_update(int $id, array $fields, ?callable $also = null): void
{
    db_mutate('maintenance', function (array &$rows) use ($id, $fields, $also) {
        foreach ($rows as &$r) {
            if ($r['id'] === $id) {
                $r = array_merge($r, $fields, ['updated_at' => now()]);
                if ($also) $also($r);
            }
        }
    });
}

function maint_admin_ids(): array
{
    return array_column(active_users_by_role('admin'), 'id');
}

function maint_staff(): array
{
    return active_users_by_role('maintenance');
}

/**
 * Which workflow actions this user may take on this request right now.
 * Everything the pages do goes through this, so status changes cannot bypass permissions.
 */
function maint_allowed(array $u, array $r): array
{
    $s = $r['status'];
    $out = [];
    if ($u['role'] === 'admin') {
        if ($s === 'pending') $out[] = 'review';
        if (in_array($s, ['pending', 'review'], true)) $out[] = 'approve';
        if (in_array($s, ['pending', 'review', 'approved'], true)) $out[] = 'reject';
        if (in_array($s, ['approved', 'assigned'], true)) $out[] = 'assign';
        if (in_array($s, MAINT_OPEN, true)) $out[] = 'priority';
        if ($s === 'completed') {
            $out[] = 'reopen';
            if (empty($r['verified'])) $out[] = 'accept';
        }
    } elseif ($u['role'] === 'maintenance' && ($r['assigned_to'] ?? 0) === $u['id']) {
        if ($s === 'assigned') $out[] = 'start';
        if (in_array($s, ['assigned', 'progress'], true)) { $out[] = 'note'; $out[] = 'photo'; }
        if ($s === 'progress') $out[] = 'complete';
    }
    return $out;
}

/** Validates image uploads (JPG/PNG only, real images, 5 MB each). */
function maint_collect_images(string $field, array &$errors, int $max = MAINT_MAX_PHOTOS): array
{
    $out = [];
    if (empty($_FILES[$field]) || !is_array($_FILES[$field]['name'])) {
        return $out;
    }
    $f = $_FILES[$field];
    for ($i = 0, $n = count($f['name']); $i < $n; $i++) {
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        $name = (string)$f['name'][$i];
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($f['error'][$i] !== UPLOAD_ERR_OK) {
            $errors[$field] = '“' . $name . '” could not be uploaded. Try a smaller photo.';
        } elseif (!in_array($ext, MAINT_IMAGE_EXT, true)) {
            $errors[$field] = '“' . $name . '” is not allowed. Use JPG or PNG photos.';
        } elseif ($f['size'][$i] > MAX_FILE_BYTES) {
            $errors[$field] = '“' . $name . '” is larger than 5 MB.';
        } elseif (!is_uploaded_file($f['tmp_name'][$i]) || @getimagesize($f['tmp_name'][$i]) === false) {
            $errors[$field] = '“' . $name . '” is not a valid photo.';
        } else {
            $out[] = ['tmp' => $f['tmp_name'][$i], 'name' => $name, 'ext' => $ext, 'size' => (int)$f['size'][$i]];
        }
    }
    if (count($out) > $max) {
        $errors[$field] = 'Attach at most ' . $max . ' photos.';
    }
    return $out;
}

/** "3 days 4 hours" style duration. */
function maint_duration(int $seconds): string
{
    if ($seconds < 3600) return max(1, intdiv($seconds, 60)) . ' min';
    if ($seconds < 86400) return round($seconds / 3600, 1) . ' hours';
    return round($seconds / 86400, 1) . ' days';
}

/** Reminds personnel and administrators once when a task is due within two days. Call from dashboards. */
function maint_check_deadlines(): void
{
    $limit = date('Y-m-d', strtotime('+2 days'));
    $due = [];
    foreach (db_read('maintenance') as $r) {
        if (in_array($r['status'], ['assigned', 'progress'], true) && ($r['expected_date'] ?? '') !== '' && $r['expected_date'] <= $limit && empty($r['deadline_notified'])) {
            $due[] = $r;
        }
    }
    foreach ($due as $r) {
        maint_update($r['id'], ['deadline_notified' => true]);
        $link = url('maint_view', ['id' => $r['id']]);
        $msg = 'Maintenance task ' . $r['ref'] . ' is due ' . ($r['expected_date'] < date('Y-m-d') ? 'and overdue (' : 'on ') . fmt_date($r['expected_date']) . ($r['expected_date'] < date('Y-m-d') ? ')' : '') . '.';
        notify(array_values(array_unique(array_merge([(int)$r["assigned_to"]], maint_admin_ids()))), $msg, $link);
    }
}

/** Filters a list of requests by the common report/list filters. */
function maint_filter(array $rows, array $f): array
{
    return array_values(array_filter($rows, function ($r) use ($f) {
        if (($f['status'] ?? '') !== '' && $r['status'] !== $f['status']) return false;
        if (($f['category'] ?? '') !== '' && $r['category'] !== $f['category']) return false;
        if (($f['building'] ?? '') !== '' && $r['location_id'] !== $f['building']) return false;
        if (($f['priority'] ?? '') !== '' && $r['priority'] !== $f['priority']) return false;
        if (($f['from'] ?? '') !== '' && $r['date'] < $f['from']) return false;
        if (($f['to'] ?? '') !== '' && $r['date'] > $f['to']) return false;
        $q = mb_strtolower((string)($f['q'] ?? ''));
        return $q === '' || str_contains(mb_strtolower($r['ref'] . ' ' . $r['title'] . ' ' . $r['student_name'] . ' ' . $r['category']), $q);
    }));
}

function maint_tabs(string $active): string
{
    $tabs = ['maint_dashboard' => 'Overview', 'maint_requests' => 'Requests', 'campus_map' => 'Campus map', 'maint_reports' => 'Reports'];
    $h = '<nav class="pills maint-tabs" aria-label="Maintenance sections">';
    foreach ($tabs as $pg => $label) {
        $h .= '<a href="' . e(url($pg)) . '" class="pill' . ($pg === $active ? ' is-active' : '') . '">' . e($label) . '</a>';
    }
    return $h . '</nav>';
}
