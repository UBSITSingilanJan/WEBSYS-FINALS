<?php
session_start();require_once __DIR__ . '/auth.php';if(!isset($_SESSION['user_id'],$_SESSION['role'])||$_SESSION['role']!=='worker'){header('Location: ../index.php');exit;}
require_once '../dbconn.php';function e($v){return htmlspecialchars((string)($v??''),ENT_QUOTES,'UTF-8');}
$summary=$pdo->query("SELECT COUNT(*) applicants,SUM(status='Pending') pending,SUM(status='Approved') approved,SUM(status='Rejected') rejected,COUNT(DISTINCT CASE WHEN status='Approved' THEN COALESCE(user_id, resident_id, applicant_id) END) beneficiaries FROM application")->fetch();
$byProgram=$pdo->query("SELECT p.program_name,COUNT(a.applicant_id) applicants,SUM(a.status='Approved') approved,SUM(a.status='Rejected') rejected FROM assistance_program p LEFT JOIN application a ON a.aid_type=p.program_name GROUP BY p.program_id,p.program_name ORDER BY p.program_name")->fetchAll();
$monthly=$pdo->query("SELECT DATE_FORMAT(release_date,'%Y-%m') month,COUNT(*) releases FROM assistance_release GROUP BY DATE_FORMAT(release_date,'%Y-%m') ORDER BY month DESC LIMIT 12")->fetchAll();
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="financial-aid-report-' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    if ($out === false) {
        http_response_code(500);
        exit('Unable to generate the report.');
    }

    fputcsv($out, ['Program', 'Applicants', 'Approved', 'Rejected']);
    foreach ($byProgram as $row) {
        $programName = (string)$row['program_name'];
        if (preg_match('/^[\t\r\n ]*[=+\-@]/', $programName) === 1) {
            $programName = "'" . $programName;
        }
        fputcsv($out, [$programName, $row['applicants'], $row['approved'], $row['rejected']]);
    }
    fclose($out);
    exit;
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Reports</title><link rel="stylesheet" href="../theme.css"><style>.report-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px}.report-card{background:#fff;border:1px solid #e0e4e8;border-radius:9px;padding:18px}.report-card strong{font-size:26px;color:#104878}</style></head><body><div class="dashboard"><?php $activePage='reports';require __DIR__.'/sidebar.php';?><main class="main-content"><div class="topbar"><h2>Reports and Analytics</h2><a class="search-clear" href="?export=csv">Export CSV</a></div><section class="panel"><h3>Application Summary</h3><div class="report-cards"><?php foreach(['Total Applicants'=>'applicants','Pending'=>'pending','Approved'=>'approved','Rejected'=>'rejected','Approved Beneficiaries'=>'beneficiaries'] as $label=>$key):?><div class="report-card"><p><?=e($label)?></p><strong><?=number_format((int)($summary[$key]??0))?></strong></div><?php endforeach;?></div></section><section class="panel"><h3>Program Performance</h3><div class="table-wrapper"><table class="applicant-table"><thead><tr><th>Program</th><th>Applicants</th><th>Approved</th><th>Rejected</th></tr></thead><tbody><?php foreach($byProgram as $r):?><tr><td><?=e($r['program_name'])?></td><td><?=number_format((int)$r['applicants'])?></td><td><?=number_format((int)$r['approved'])?></td><td><?=number_format((int)$r['rejected'])?></td></tr><?php endforeach;?><?php if(!$byProgram):?><tr><td colspan="4">No program data available.</td></tr><?php endif;?></tbody></table></div></section><section class="panel"><h3>Monthly Distribution Summary</h3><div class="table-wrapper"><table class="applicant-table"><thead><tr><th>Month</th><th>Number of Releases</th></tr></thead><tbody><?php foreach($monthly as $r):?><tr><td><?=e(date('F Y',strtotime($r['month'].'-01')))?></td><td><?=number_format((int)$r['releases'])?></td></tr><?php endforeach;?><?php if(!$monthly):?><tr><td colspan="2">No releases recorded.</td></tr><?php endif;?></tbody></table></div></section><p><button onclick="window.print()">Print Report</button></p></main></div></body></html>
