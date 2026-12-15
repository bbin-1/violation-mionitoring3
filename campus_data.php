<?php
declare(strict_types=1);

/**
 * OLFU Antipolo campus map: locations and the SVG drawing.
 * Coordinates follow the official campus map image (viewBox 462 232 1430 905).
 * Building names and numbers are exactly as in the map legend.
 */

function campus_locations(): array
{
    static $locs = null;
    if ($locs !== null) {
        return $locs;
    }
    $locs = [
        'vms' => ['num' => '1', 'name' => 'Vicente M. Santos (VMS) Bldg.', 'type' => 'building',
            'poly' => '598,437 722,296 748,250 806,298 782,326 690,432 640,474',
            'num_at' => [662, 355], 'anchor' => [690, 400],
            'subs' => [
                ['code' => '1a', 'name' => 'Admissions Office', 'poly' => '640,428 693,404 705,446 657,474', 'at' => [677, 451]],
                ['code' => '1b', 'name' => 'Registrar’s Office', 'poly' => '710,366 756,316 780,336 734,386', 'at' => [755, 357]],
            ]],
        'jsb' => ['num' => '2', 'name' => 'Juliet Santos Building (JSB)', 'type' => 'building',
            'poly' => '752,462 838,370 885,396 942,406 905,490 845,545 800,512',
            'num_at' => [877, 475], 'anchor' => [850, 450],
            'subs' => [
                ['code' => '2a', 'name' => 'Learning Resource Center', 'poly' => '752,462 838,370 884,400 800,492', 'at' => [818, 442]],
                ['code' => '2nd flr', 'name' => 'Center for Guidance Services', 'poly' => '', 'at' => [885, 440]],
            ]],
        'sjbh' => ['num' => '3', 'name' => 'St. John the Baptist Hall (SJBH)', 'type' => 'building',
            'poly' => '990,467 1183,480 1185,548 990,534',
            'num_at' => [1130, 512], 'anchor' => [1090, 500],
            'subs' => [
                ['code' => '3a', 'name' => 'Student Financial Services', 'poly' => '990,500 1087,512 1083,542 990,531', 'at' => [1037, 534]],
            ]],
        'sch' => ['num' => '4', 'name' => 'St. Catherine Hall (SCH)', 'type' => 'building',
            'poly' => '1298,462 1478,462 1478,527 1298,527',
            'num_at' => [1432, 496], 'anchor' => [1400, 490],
            'subs' => [
                ['code' => '4a', 'name' => 'Learning Resource Center', 'poly' => '1298,487 1390,487 1390,527 1298,527', 'at' => [1345, 517]],
            ]],
        'spc' => ['num' => '5', 'name' => 'San Pedro Calungsod (SPC) Bldg.', 'type' => 'building',
            'poly' => '1550,361 1679,361 1679,425 1628,425 1628,545 1550,545',
            'num_at' => [1591, 455], 'anchor' => [1590, 420], 'subs' => []],
        'lounge' => ['num' => '6', 'name' => 'Student Lounge', 'type' => 'building', 'light' => true,
            'poly' => '825,314 1015,368 1011,383 822,330',
            'num_at' => [920, 326], 'anchor' => [940, 352], 'subs' => []],
        'canteen' => ['num' => '7', 'name' => 'Canteen and Faculty Bldg.', 'type' => 'building', 'light' => true,
            'poly' => '1058,430 1195,438 1210,472 1062,462',
            'num_at' => [1127, 423], 'anchor' => [1130, 452], 'subs' => []],
        'library' => ['num' => '8', 'name' => 'Library Extension Canteen Bldg.', 'type' => 'building', 'light' => true,
            'poly' => '1292,416 1480,416 1480,450 1292,450',
            'num_at' => [1404, 409], 'anchor' => [1390, 436], 'subs' => []],
        'court' => ['num' => '9', 'name' => 'Covered Court', 'type' => 'building', 'light' => true,
            'poly' => '1483,415 1540,415 1540,530 1483,530',
            'num_at' => [1510, 467], 'anchor' => [1511, 500], 'subs' => []],
        'gate1' => ['num' => '', 'name' => 'Gate 1', 'type' => 'gate',
            'poly' => '600,478 648,462 686,514 634,542', 'num_at' => [638, 502], 'anchor' => [645, 515], 'subs' => []],
        'gate2' => ['num' => '', 'name' => 'Gate 2', 'type' => 'gate',
            'poly' => '700,508 758,534 744,584 698,556', 'num_at' => [740, 544], 'anchor' => [728, 560], 'subs' => []],
        'gate3' => ['num' => '', 'name' => 'Gate 3', 'type' => 'gate',
            'poly' => '1190,518 1277,518 1277,545 1190,545', 'num_at' => [1232, 531], 'anchor' => [1232, 556], 'subs' => []],
        'gate4' => ['num' => '', 'name' => 'Gate 4', 'type' => 'gate',
            'poly' => '1468,532 1506,532 1506,609 1468,609', 'num_at' => [1487, 570], 'anchor' => [1487, 592], 'subs' => []],
        'gate5' => ['num' => '', 'name' => 'Gate 5', 'type' => 'gate',
            'poly' => '1718,425 1756,425 1756,512 1718,512', 'num_at' => [1710, 469], 'anchor' => [1737, 470], 'subs' => []],
    ];
    return $locs;
}

function campus_location(string $id): ?array
{
    return campus_locations()[$id] ?? null;
}

/** Valid sub-location names for a location. */
function campus_sub_names(string $id): array
{
    $loc = campus_location($id);
    return $loc ? array_column($loc['subs'], 'name') : [];
}

/** Text saved with a report, e.g. "Vicente M. Santos (VMS) Bldg. – Admissions Office (1a)". */
function campus_label(string $id, string $sub = ''): string
{
    $loc = campus_location($id);
    if (!$loc) {
        return '';
    }
    $label = $loc['name'];
    if ($sub !== '') {
        foreach ($loc['subs'] as $s) {
            if ($s['name'] === $sub) {
                $label .= ' – ' . $s['name'] . ' (' . $s['code'] . ')';
            }
        }
    }
    return $label;
}

/** Plain list for JavaScript. */
function campus_js_data(): array
{
    $out = [];
    foreach (campus_locations() as $id => $l) {
        $out[$id] = ['id' => $id, 'num' => $l['num'], 'name' => $l['name'], 'type' => $l['type'],
            'anchor' => $l['anchor'], 'subs' => array_map(fn($s) => ['code' => $s['code'], 'name' => $s['name'], 'at' => $s['at']], $l['subs'])];
    }
    return $out;
}

/** The campus drawing. Surroundings are decoration; only buildings and gates are clickable. */
function campus_map_svg(): string
{
    $svg = '<div class="map-wrap"><div class="map-tools" role="group" aria-label="Zoom map">'
        . '<button type="button" class="btn btn-outline btn-sm" data-zoom="out" aria-label="Zoom out">−</button>'
        . '<button type="button" class="btn btn-outline btn-sm" data-zoom="in" aria-label="Zoom in">+</button>'
        . '<button type="button" class="btn btn-outline btn-sm" data-zoom="reset">Fit</button>'
        . '<span class="muted small map-hint">Drag to move around the map</span></div>'
        . '<div class="map-scroll" id="map-scroll" tabindex="0" aria-label="Campus map, scrollable"><svg id="campus-svg" class="campus-svg" viewBox="462 232 1570 905" role="group" aria-label="OLFU Antipolo campus map" xmlns="http://www.w3.org/2000/svg">';
    // Surroundings (not clickable)
    $svg .= '<g class="cm-context" aria-hidden="true">'
        . '<path class="cm-road" d="M522 527 Q 700 540 790 690 Q 830 780 770 900 L 735 1122 L 610 1122 L 700 880 Q 735 760 650 650 Q 590 640 522 640 Z"/>'
        . '<path class="cm-road-line" d="M795 880 L 1385 1052 Q 1560 1100 1650 1040 Q 1798 940 1798 760 L 1798 342"/>'
        . '<polygon class="cm-ext" points="790,570 1188,570 1188,698 870,698"/>'
        . '<polygon class="cm-ext" points="832,677 1070,677 1070,733 1150,745 1265,805 1224,955 852,848 858,760 832,700"/>'
        . '<text class="cm-t cm-t-dark" x="1012" y="618" text-anchor="middle">Fatima University</text><text class="cm-t cm-t-dark" x="1012" y="643" text-anchor="middle">Medical Center</text>'
        . '<text class="cm-t cm-t-dark" x="1056" y="820" text-anchor="middle">Antipolo Valley</text><text class="cm-t cm-t-dark" x="1056" y="846" text-anchor="middle">Mall</text>'
        . '<text class="cm-t" x="474" y="720">TO MASINAG</text>'
        . '<text class="cm-t" x="678" y="797">SUMULONG</text><text class="cm-t" x="690" y="823">HIGHWAY</text>'
        . '<text class="cm-t" x="770" y="1088">TO ANTIPOLO</text><text class="cm-t" x="764" y="1114">TOWN PROPER</text>'
        . '<text class="cm-t" x="1845" y="365">TO</text><text class="cm-t" x="1845" y="391">MARILAQUE</text><text class="cm-t" x="1845" y="417">HIGHWAY</text>'
        . '<text class="cm-t cm-t-road" transform="translate(946 922) rotate(19)">Ambassador Neri Avenue</text>'
        . '<text class="cm-heart" x="958" y="408">I ♥</text><text class="cm-t cm-t-sm" x="956" y="424">OLFU</text>'
        . '</g>';
    $svg .= '<g id="cm-places">';
    foreach (campus_locations() as $id => $l) {
        $cls = 'cm-place cm-' . $l['type'] . (!empty($l['light']) ? ' cm-light' : '');
        $svg .= '<g class="' . $cls . '" data-id="' . $id . '" tabindex="0" role="button" aria-label="' . htmlspecialchars($l['name'], ENT_QUOTES) . '">';
        $svg .= '<polygon class="cm-shape" points="' . $l['poly'] . '"/>';
        foreach ($l['subs'] as $s) {
            if ($s['poly'] !== '') {
                $svg .= '<polygon class="cm-sub" data-sub="' . htmlspecialchars($s['name'], ENT_QUOTES) . '" points="' . $s['poly'] . '"><title>' . htmlspecialchars($s['code'] . ' – ' . $s['name'], ENT_QUOTES) . '</title></polygon>';
            }
        }
        if ($l['type'] === 'gate') {
            $svg .= '<text class="cm-gate-t" x="' . $l['num_at'][0] . '" y="' . ($l['num_at'][1] + 6) . '" text-anchor="middle">' . strtoupper($l['name']) . '</text>';
        } else {
            $svg .= '<circle class="cm-badge" cx="' . $l['num_at'][0] . '" cy="' . $l['num_at'][1] . '" r="27"/>'
                . '<text class="cm-num" x="' . $l['num_at'][0] . '" y="' . ($l['num_at'][1] + 15) . '" text-anchor="middle">' . $l['num'] . '</text>';
            foreach ($l['subs'] as $s) {
                if ($s['poly'] !== '') {
                    $svg .= '<circle class="cm-badge cm-badge-sm" cx="' . $s['at'][0] . '" cy="' . $s['at'][1] . '" r="18"/>'
                        . '<text class="cm-subnum" x="' . $s['at'][0] . '" y="' . ($s['at'][1] + 7) . '" text-anchor="middle">' . $s['code'] . '</text>';
                }
            }
        }
        $svg .= '</g>';
    }
    $svg .= '</g><g id="cm-markers"></g></svg></div></div>';
    return $svg;
}
