<?php
declare(strict_types=1);

// JSON feed for the campus map. It lists where incidents happened, never who was involved.
$status = g('status');
$building = g('building');
$from = g('from');
$to = g('to');
$validDate = fn(string $d) => $d === '' || (($x = DateTime::createFromFormat('Y-m-d', $d)) && $x->format('Y-m-d') === $d);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (!$validDate($from) || !$validDate($to)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid date']);
    exit;
}

// Violation incidents and maintenance requests are separate records that share the campus locations.
// Only administrators can switch to maintenance data; everyone else sees violation incidents only.
$isAdmin = $user['role'] === 'admin';
$type = $isAdmin ? g('type', 'maintenance') : 'violation';
if (!in_array($type, ['all', 'violation', 'maintenance'], true)) {
    $type = 'maintenance';
}
$category = $type === 'maintenance' ? g('category') : '';
if ($type === 'all') {
    $status = '';
}

$items = [];
if ($type !== 'maintenance') {
    foreach (db_read('cases') as $c) {
        if (empty($c['location_id']) || !campus_location((string)$c['location_id'])) continue;
        if ($status !== '' && $c['status'] !== $status) continue;
        if ($building !== '' && $c['location_id'] !== $building) continue;
        if ($from !== '' && $c['date'] < $from) continue;
        if ($to !== '' && $c['date'] > $to) continue;
        $items[] = [
            'kind' => 'violation', 'key' => 'v' . $c['id'], 'id' => $c['id'], 'ref' => $c['ref'], 'type' => $c['type'], 'status' => $c['status'], 'date' => $c['date'],
            'location_id' => $c['location_id'], 'sub_location' => $c['sub_location'] ?? '',
            'place' => campus_label($c['location_id'], $c['sub_location'] ?? ''),
            'urgent' => !empty($c['urgent']) && $c['status'] !== 'resolved',
            'url' => find_case($user, (int)$c['id']) ? url('case', ['id' => $c['id']]) : null, '_sort' => $c['date'] . sprintf('%08d', $c['id']),
        ];
    }
}
if ($isAdmin && $type !== 'violation') {
    foreach (db_read('maintenance') as $m) {
        if (!campus_location((string)$m['location_id'])) continue;
        if ($status !== '' && $m['status'] !== $status) continue;
        if ($category !== '' && $m['category'] !== $category) continue;
        if ($building !== '' && $m['location_id'] !== $building) continue;
        if ($from !== '' && $m['date'] < $from) continue;
        if ($to !== '' && $m['date'] > $to) continue;
        $items[] = [
            'kind' => 'maintenance', 'key' => 'm' . $m['id'], 'id' => $m['id'], 'ref' => $m['ref'], 'title' => $m['title'], 'category' => $m['category'],
            'status' => $m['status'], 'priority' => $m['priority'], 'date' => $m['date'],
            'location_id' => $m['location_id'], 'sub_location' => $m['sub_location'] ?? '',
            'place' => campus_label($m['location_id'], $m['sub_location'] ?? '') . ($m['area'] !== '' ? ', ' . $m['area'] : ''),
            'open' => in_array($m['status'], MAINT_OPEN, true),
            'urgent' => $m['priority'] === 'urgent' && in_array($m['status'], MAINT_OPEN, true),
            'url' => url('maint_view', ['id' => $m['id']]), '_sort' => $m['date'] . sprintf('%08d', $m['id']),
        ];
    }
}
usort($items, fn($a, $b) => strcmp($b['_sort'], $a['_sort']));
foreach ($items as &$it) unset($it['_sort']);
unset($it);

$v = array_filter($items, fn($i) => $i['kind'] === 'violation');
$m = array_filter($items, fn($i) => $i['kind'] === 'maintenance');
$cnt = fn(array $list, string $s) => count(array_filter($list, fn($i) => $i['status'] === $s));
$out = ['type' => $type, 'incidents' => array_values($items),
    'totals' => ['all' => count($v), 'pending' => $cnt($v, 'pending'), 'review' => $cnt($v, 'review'), 'resolved' => $cnt($v, 'resolved')]];
if ($type === 'violation') {
    $out['totals_list'] = [['Total', count($v)], ['Pending', $cnt($v, 'pending')], ['Under review', $cnt($v, 'review')], ['Resolved', $cnt($v, 'resolved')]];
} elseif ($type === 'maintenance') {
    $out['totals_list'] = [['Total', count($m)]];
    foreach (MAINT_STATUS as $k => $l) {
        if ($k !== 'rejected') $out['totals_list'][] = [$l, $cnt($m, $k)];
    }
    $out['totals_list'][] = ['Unresolved', count(array_filter($m, fn($i) => $i['open']))];
} else {
    $out['totals_list'] = [['Violation incidents', count($v)], ['Maintenance requests', count($m)],
        ['Unresolved maintenance', count(array_filter($m, fn($i) => $i['open']))]];
}
echo json_encode($out, JSON_UNESCAPED_UNICODE);
exit;
