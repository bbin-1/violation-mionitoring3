<?php
declare(strict_types=1);

// Student search for guards and Guidance: matches registered student accounts by number or name.
// It returns only what is needed to verify who someone is (no email, no history).
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$q = mb_strtolower(trim(g('q')));
$out = [];
if (mb_strlen($q) >= 3) {
    foreach (db_read('users') as $u) {
        if ($u['role'] !== 'student' || !$u['active']) continue;
        if (str_contains(mb_strtolower($u['name'] . ' ' . ($u['student_no'] ?? '')), $q)) {
            $out[] = ['name' => $u['name'], 'student_no' => $u['student_no'] ?? '', 'department' => $u['department'] ?? ''];
        }
        if (count($out) >= 6) break;
    }
}
echo json_encode(['results' => $out], JSON_UNESCAPED_UNICODE);
exit;
