<?php
declare(strict_types=1);

/* ---------- Parent / guardian notice ---------- */

/** The student account that matches a case's student number, if any. */
function student_by_number(string $no): ?array
{
    $no = strtoupper(trim($no));
    if ($no === '') {
        return null;
    }
    foreach (db_read('users') as $u) {
        if ($u['role'] === 'student' && strtoupper((string)($u['student_no'] ?? '')) === $no) {
            return $u;
        }
    }
    return null;
}

/** Does this case qualify for a guardian notice (Major or Grave, resolved with a real sanction)? */
function guardian_notice_due(array $c): bool
{
    return is_upheld($c) && in_array(severity_of($c['type']), ['major', 'grave'], true) && empty($c['guardian_notice']);
}

/**
 * Emails the student's parent or guardian once per case. Contains only the type, severity and
 * sanction; never the findings, the reporter or any other student. Never throws.
 * @return string a short result for the case history, or '' when nothing was due
 */
function guardian_notice_send(int $caseId, array $actor): string
{
    $case = null;
    foreach (db_read('cases') as $c) {
        if ($c['id'] === $caseId) $case = $c;
    }
    if (!$case || !guardian_notice_due($case) || empty(settings()['mail']['guardian_notice'])) {
        return '';
    }
    $stu = student_by_number((string)$case['student_no']);
    $to = (string)($stu['guardian_email'] ?? '');
    $note = '';
    if (!$stu || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        $note = 'Guardian notice not sent: no parent or guardian email is saved for this student.';
    } elseif (!mail_enabled()) {
        $note = 'Guardian notice not sent: email is turned off in System Settings.';
    } else {
        $name = mail_clean((string)($stu['guardian_name'] ?? '')) ?: 'Parent or Guardian';
        $sev = SEVERITY_LABELS[severity_of($case['type'])];
        $body = "Good day, {$name},\n\n"
            . "The Guidance Office of Our Lady of Fatima University Antipolo Campus would like to inform you that a "
            . "{$sev} violation involving your son or daughter, " . mail_clean($stu['name']) . " (" . mail_clean($case['student_no']) . "), has been recorded.\n\n"
            . "Reference: {$case['ref']}\n"
            . "Violation: {$case['type']} ({$sev})\n"
            . "Date: " . fmt_date($case['date']) . "\n"
            . "Sanction: {$case['sanction']}\n\n"
            . "Please contact the Guidance Office so we can discuss this together and support your child.\n\n"
            . "This message is confidential and meant only for the student's parent or guardian.\n"
            . "Guidance Office, OLFU Antipolo";
        try {
            [$ok, $res] = send_mail($to, '[' . APP_NAME . '] Notice to parent or guardian: ' . $case['ref'], $body);
        } catch (Throwable $e) {
            [$ok, $res] = [false, $e->getMessage()];
        }
        if (!$ok) {
            $note = 'Guardian notice could not be sent (' . $res . ').';
        } else {
            db_mutate('cases', function (array &$rows) use ($caseId, $to, $actor) {
                foreach ($rows as &$r) {
                    if ($r['id'] === $caseId) {
                        $r['guardian_notice'] = ['at' => now(), 'to' => $to];
                        $r['history'][] = ['at' => now(), 'by' => $actor['name'], 'public' => false, 'text' => 'Parent/guardian notified by email (' . $to . ').'];
                    }
                }
            });
            audit('Notified parent/guardian', $case['ref'] . ' → ' . $to, $caseId, $actor);
            return 'Parent or guardian was emailed.';
        }
    }
    return $note;
}

/* ---------- Print-ready reports: letterhead and signature lines ---------- */

/** School letterhead for a printed report. Hidden on screen, shown only when printing. */
function print_letterhead(string $title, string $detail = '', bool $always = false): string
{
    global $user;
    return '<header class="letterhead' . ($always ? '' : ' print-only') . '">'
        . '<img src="olfu%20logo.png" alt="" class="letterhead-logo">'
        . '<div class="letterhead-text"><p class="lh-uni">Our Lady of Fatima University</p><p class="lh-campus">Antipolo Campus</p>'
        . '<p class="lh-office">Student Violation Monitoring and Incident Reporting System</p></div></header>'
        . '<div class="' . ($always ? '' : 'print-only ') . 'report-title"><h1>' . e($title) . '</h1>'
        . ($detail !== '' ? '<p>' . e($detail) . '</p>' : '')
        . '<p class="muted">Generated ' . e(fmt_datetime(now())) . ' by ' . e($user['name']) . ' (' . e(ROLE_LABELS[$user['role']]) . ')</p></div>';
}

/** Signature lines at the end of a printed report. */
function print_signatures(array $roles, bool $always = false): string
{
    global $user;
    $h = '<section class="signatures' . ($always ? '' : ' print-only') . '"><div class="sig-grid">';
    foreach ($roles as $i => $r) {
        $h .= '<div class="sig"><span class="sig-line"></span><strong>' . ($i === 0 ? e($user['name']) : '&nbsp;') . '</strong><small>' . e($r) . '</small>'
            . '<small class="sig-date">Date: ____________</small></div>';
    }
    return $h . '</div><p class="lh-foot">Generated from ' . e(APP_NAME) . ' · ' . e(CAMPUS_NAME) . '</p></section>';
}
