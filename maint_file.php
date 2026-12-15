<?php
declare(strict_types=1);

// Sends a maintenance photo only to people allowed to see that request.
// Evidence = the student's photos; repair = personnel before/after photos (students see those once completed).
$r = maint_find($user, (int)g('id'));
$set = g('set') === 'repair' ? 'repairs' : 'photos';
$i = (int)g('i', '-1');
$ok = $r && isset($r[$set][$i]);
if ($ok && $set === 'repairs' && $user['role'] === 'student' && $r['status'] !== 'completed') {
    $ok = false;
}
if (!$ok) {
    abort_page(404, 'File not found', 'This photo does not exist or you do not have access to it.');
}
$att = $r[$set][$i];
$path = UPLOAD_DIR . '/' . basename($att['stored']);
if (!is_file($path)) {
    abort_page(404, 'File not found', 'This photo is no longer available.');
}
$ext = strtolower(pathinfo($att['name'], PATHINFO_EXTENSION));
$mime = $ext === 'png' ? 'image/png' : 'image/jpeg';
if (g('dl') === '1') {
    audit('Downloaded maintenance photo', $r['ref'] . ': ' . $att['name']);
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . str_replace('"', '', $att['name']) . '"');
} else {
    header('Content-Type: ' . $mime);
    header('Content-Disposition: inline');
}
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; img-src 'self'");
header('Cache-Control: private, max-age=300');
readfile($path);
exit;
