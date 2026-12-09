<?php
/*
 * Printable KP Form No. 7 (Complaint) for a barangay complaint.
 * Available to barangay workers and to the resident who filed the complaint.
 */
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$role = $_SESSION['role'] ?? '';
if ($role === 'resident') {
    require_once __DIR__ . '/resident/auth.php';
} elseif ($role === 'worker') {
    require_once __DIR__ . '/worker/auth.php';
    require_once __DIR__ . '/dbconn.php';
} else {
    header('Location: index.php');
    exit();
}
require_once __DIR__ . '/classes/barangay_complaint.php';

function kp_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$complaintId = (int)filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT);
$complaint = $complaintId > 0 ? BarangayComplaint::find($pdo, $complaintId) : null;
if (!$complaint || ($role === 'resident' && (int)$complaint['resident_user_id'] !== (int)$_SESSION['user_id'])) {
    http_response_code(404);
    exit('Complaint not found.');
}

$complainants = BarangayComplaint::lines($complaint['complainants']);
$respondents = BarangayComplaint::lines($complaint['respondents']);
$made = (string)$complaint['created_at'];
$received = $complaint['received_at'] ? (string)$complaint['received_at'] : null;
$backUrl = $role === 'worker'
    ? 'worker/kp_complaint_view.php?id=' . $complaintId
    : 'resident/kp_complaints.php';

// Pad the party lists so the form always shows at least two lines, like the paper form.
$complainantLines = array_pad($complainants, 2, '');
$respondentLines = array_pad($respondents, 2, '');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>KP Form No. 7 – <?= kp_e($complaint['case_no'] ?: $complaint['reference_no']) ?></title>
    <style>
        @page { size: A4; margin: 0; } /* zero margin hides the browser's date / URL header and footer */
        * { box-sizing: border-box; }
        body { margin: 0; background: #eef1f4; color: #000; font-family: Arial, Helvetica, sans-serif; font-size: 11.5pt; line-height: 1.45; }
        .toolbar { position: sticky; top: 0; z-index: 2; display: flex; justify-content: center; gap: 10px; padding: 12px; background: #0b3d6b; }
        .toolbar a, .toolbar button { display: inline-flex; align-items: center; gap: 7px; padding: 9px 16px; border: 1px solid #fff; border-radius: 8px; background: #fff; color: #0b3d6b; font: 600 13px Arial, sans-serif; text-decoration: none; cursor: pointer; }
        .toolbar a { background: transparent; color: #fff; }
        .note { max-width: 210mm; margin: 12px auto 0; padding: 0 4px; color: #6b7c8f; font-size: 12px; text-align: center; }
        .sheet { width: 210mm; min-height: 297mm; margin: 14px auto 30px; padding: 18mm 20mm; background: #fff; box-shadow: 0 8px 30px rgba(0, 0, 0, .12); }
        .form-no { font-style: italic; margin-bottom: 26px; }
        .heading { text-align: center; line-height: 1.35; }
        .heading u { font-weight: 700; }
        .office { margin: 24px 0 30px; text-align: center; font-weight: 700; letter-spacing: .02em; }
        .caption { display: grid; grid-template-columns: 1fr 1fr; gap: 0 40px; }
        .party-line { min-height: 1.6em; padding: 0 2px; border-bottom: 1px solid #000; margin-top: 6px; }
        .party-label { margin: 6px 0 0 60px; }
        .against { margin: 14px 0 16px 90px; }
        .case-row { display: flex; align-items: flex-end; gap: 8px; margin-bottom: 4px; }
        .case-row span.label { white-space: nowrap; }
        .case-row .fill { flex: 1; min-height: 1.5em; padding: 0 4px; border-bottom: 1px solid #000; font-weight: 700; }
        .for-fill { margin-left: 52px; }
        .for-fill div { min-height: 1.5em; padding: 0 4px; border-bottom: 1px solid #000; }
        .title { margin: 26px 0 14px; text-align: center; font-weight: 700; letter-spacing: .45em; }
        .para { text-align: justify; text-indent: 40px; margin: 0; }
        .lined { margin: 6px 0 18px; padding: 0 4px; white-space: pre-line; overflow-wrap: anywhere; line-height: 26px; min-height: 78px;
                 background-image: linear-gradient(to bottom, transparent 25px, #000 25px, #000 26px); background-size: 100% 26px; text-indent: 40px; }
        .dated { margin: 22px 0 0 40px; }
        .dated .blank { display: inline-block; min-width: 90px; padding: 0 4px; border-bottom: 1px solid #000; text-align: center; font-weight: 700; }
        .dated .blank.month { min-width: 130px; }
        .dated .blank.year { min-width: 34px; }
        .signature { width: 270px; margin: 44px 0 0 auto; text-align: center; }
        .signature .line { min-height: 1.5em; border-bottom: 1px solid #000; font-weight: 700; }
        .received { margin-top: 48px; }
        .meta { margin-top: 36px; padding-top: 8px; border-top: 1px dashed #999; color: #555; font-size: 8.5pt; }
        @media print {
            body { background: #fff; font-size: 11pt; line-height: 1.38; }
            .caption .party-line { margin-top: 4px; }
            .against { margin: 10px 0 12px 90px; }
            .dated { margin-top: 16px; }
            .toolbar, .note { display: none; }
            .sheet { width: auto; min-height: 0; margin: 0; padding: 15mm 18mm; box-shadow: none; }
            .lined { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .form-no { margin-bottom: 18px; }
            .office { margin: 18px 0 22px; }
            .title { margin: 20px 0 10px; }
            .signature { margin-top: 34px; }
            .received { margin-top: 34px; }
            .meta { margin-top: 24px; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="<?= kp_e($backUrl) ?>">&larr; Back</a>
        <button type="button" onclick="window.print()">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9V3h12v6"/><rect x="3" y="9" width="18" height="8" rx="1.5"/><path d="M6 14h12v7H6z"/></svg>
            Print form
        </button>
    </div>
    <?php if ($complaint['status'] === 'Pending'): ?>
        <p class="note">This complaint is still waiting for residency verification. The case number and "Received and filed" date are added once a barangay worker accepts it.</p>
    <?php elseif ($complaint['status'] === 'Rejected'): ?>
        <p class="note">This complaint was returned and was not filed.</p>
    <?php endif; ?>

    <main class="sheet">
        <div class="form-no">KP Form No. 7</div>

        <div class="heading">
            Republic of the Philippines<br>
            City of <u><?= kp_e(BarangayComplaint::CITY) ?></u><br>
            Barangay <u><?= kp_e(BarangayComplaint::BARANGAY) ?></u>
        </div>

        <div class="office">OFFICE OF THE LUPONG TAGAPAMAYAPA</div>

        <div class="caption">
            <div>
                <?php foreach ($complainantLines as $line): ?><div class="party-line"><?= kp_e($line) ?></div><?php endforeach; ?>
                <div class="party-label">Complainant/s</div>
                <div class="against">-against-</div>
                <?php foreach ($respondentLines as $line): ?><div class="party-line"><?= kp_e($line) ?></div><?php endforeach; ?>
                <div class="party-label">Respondent/s</div>
            </div>
            <div>
                <div class="case-row"><span class="label">Barangay Case No.</span><span class="fill"><?= kp_e($complaint['case_no']) ?></span></div>
                <div class="case-row"><span class="label">For:</span><span class="fill"><?= kp_e($complaint['complaint_for']) ?></span></div>
                <div class="for-fill"><div></div></div>
            </div>
        </div>

        <div class="title">COMPLAINT</div>

        <p class="para">I/WE hereby complain against above named respondent/s for violating my/our rights and interests in the following manner:</p>
        <div class="lined"><?= kp_e($complaint['complaint_body']) ?></div>

        <p class="para">THEREFORE, I/WE pray that the following relief/s be granted to me/us in accordance with law and/or equity.</p>
        <div class="lined"><?= kp_e($complaint['reliefs']) ?></div>

        <div class="dated">
            Made this <span class="blank"><?= kp_e(BarangayComplaint::ordinalDay($made)) ?></span> day of
            <span class="blank month"><?= kp_e(date('F', strtotime($made))) ?></span>, 20<span class="blank year"><?= kp_e(date('y', strtotime($made))) ?></span>.
        </div>

        <div class="signature">
            <div class="line"><?= kp_e(implode(', ', $complainants)) ?></div>
            (Complainant/s)
        </div>

        <div class="dated received">
            Received and filed this <span class="blank"><?= $received ? kp_e(BarangayComplaint::ordinalDay($received)) : '' ?></span> day of
            <span class="blank month"><?= $received ? kp_e(date('F', strtotime($received))) : '' ?></span>, 20<span class="blank year"><?= $received ? kp_e(date('y', strtotime($received))) : '' ?></span>.
        </div>

        <div class="signature">
            <div class="line"><?= kp_e(BarangayComplaint::LUPON_CHAIRMAN_NAME) ?></div>
            Punong Barangay/Lupon Chairman
        </div>

        <div class="meta">
            Ref. <?= kp_e($complaint['reference_no']) ?> · Proof of residency: <?= kp_e($complaint['id_type']) ?>
            (<?= $complaint['residency_status'] === 'Verified' ? 'verified' : strtolower(kp_e($complaint['residency_status'])) ?><?= $complaint['verified_at'] ? ' on ' . kp_e(date('M j, Y', strtotime($complaint['verified_at']))) : '' ?>)
            <?php if (!empty($complaint['respondent_address'])): ?> · Respondent address: <?= kp_e($complaint['respondent_address']) ?><?php endif; ?>
        </div>
    </main>
</body>
</html>
