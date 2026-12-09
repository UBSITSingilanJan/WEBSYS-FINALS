<?php
session_start();require_once __DIR__ . '/auth.php';if(!isset($_SESSION['user_id'],$_SESSION['role'])||$_SESSION['role']!=='worker'){header('Location: ../index.php');exit;}
require_once '../dbconn.php';function e($v){return htmlspecialchars((string)($v??''),ENT_QUOTES,'UTF-8');}$message='';
if($_SERVER['REQUEST_METHOD']==='POST'){$head=trim($_POST['household_head']??'');$address=trim($_POST['address']??'');$barangay=trim($_POST['barangay']??'');$size=filter_var($_POST['household_size']??null,FILTER_VALIDATE_INT);$income=$_POST['monthly_household_income']??'';$emergencyName=trim($_POST['emergency_contact_name']??'');$emergencyNumber=trim($_POST['emergency_contact_number']??'');$notes=trim($_POST['vulnerability_notes']??'');$members=trim($_POST['members']??'');if($head===''||$address===''||$barangay===''||!$size||$size<1||($income!==''&&(!is_numeric($income)||(float)$income<0))||($emergencyNumber!==''&&!preg_match('/^[0-9]{11}$/',$emergencyNumber))){$message='Complete the required household fields with valid values.';}else{$code='HH-'.date('Y').'-'.strtoupper(bin2hex(random_bytes(3)));$pdo->beginTransaction();try{$q=$pdo->prepare('INSERT INTO household_record(household_code,household_head,address,barangay,household_size,emergency_contact_name,emergency_contact_number,monthly_household_income,vulnerability_notes,created_by) VALUES(?,?,?,?,?,?,?,?,?,?)');$q->execute([$code,$head,$address,$barangay,$size,$emergencyName?:null,$emergencyNumber?:null,$income===''?null:$income,$notes?:null,(int)$_SESSION['user_id']]);$hid=(int)$pdo->lastInsertId();$mi=$pdo->prepare('INSERT INTO household_member(household_id,member_name,relationship_to_head) VALUES(?,?,?)');foreach(preg_split('/\r\n|\r|\n/',$members) as $line){$line=trim($line);if($line!==''){$parts=array_map('trim',explode('|',$line,2));$mi->execute([$hid,$parts[0],$parts[1]??null]);}}$pdo->commit();$message='Household record saved: '.$code;}catch(Throwable $e){$pdo->rollBack();$message='Unable to save household record.';}}}
$rows=$pdo->query('SELECT h.*,COUNT(m.household_member_id) recorded_members FROM household_record h LEFT JOIN household_member m ON m.household_id=h.household_id GROUP BY h.household_id ORDER BY h.created_at DESC')->fetchAll();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Household Registry</title>
    <link rel="stylesheet" href="../theme.css?v=<?= (int)filemtime(__DIR__ . '/../theme.css') ?>">
</head>
<body>
<div class="dashboard">
    <?php $activePage = 'households'; require __DIR__ . '/sidebar.php'; ?>
    <main class="main-content">
        <div class="topbar"><h2>Household Registry</h2></div>
        <?php if ($message): ?><div class="alert-message"><?= e($message) ?></div><?php endif; ?>
        <section class="panel">
            <h3>Register Household</h3>
            <form method="post" class="house-form">
                <label>Household head *<input name="household_head" required></label>
                <label>Barangay *<input name="barangay" required></label>
                <label class="wide">Complete address *<input name="address" required></label>
                <label>Number of household members *<input type="number" name="household_size" min="1" value="1" required></label>
                <label>Emergency contact name<input name="emergency_contact_name"></label>
                <label>Emergency contact number<input name="emergency_contact_number" inputmode="numeric" pattern="[0-9]{11}" maxlength="11"></label>
                <label>Monthly household income (₱)<input type="number" name="monthly_household_income" min="0" step="0.01"></label>
                <label class="wide">Household members (one per line; format: Name | Relationship)<textarea name="members" rows="4"></textarea></label>
                <label class="wide">Vulnerability details / notes<textarea name="vulnerability_notes" rows="3"></textarea></label>
                <button type="submit">Save Household</button>
            </form>
        </section>
        <section class="panel">
            <h3>Registered Households</h3>
            <div class="table-wrapper">
                <table class="applicant-table">
                    <thead>
                        <tr>
                            <th>Household Code</th>
                            <th>Household Head</th>
                            <th>Address</th>
                            <th>Members</th>
                            <th>Emergency Contact</th>
                            <th>Monthly Income</th>
                            <th>Vulnerability Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td><?= e($row['household_code']) ?></td>
                                <td><?= e($row['household_head']) ?></td>
                                <td><?= e($row['address']) ?>, <?= e($row['barangay']) ?></td>
                                <td><?= e($row['household_size']) ?> (<?= e($row['recorded_members']) ?> listed)</td>
                                <td><?= e($row['emergency_contact_name'] ?: '—') ?> <?= e($row['emergency_contact_number'] ?: '') ?></td>
                                <td><?= $row['monthly_household_income'] === null ? '—' : '₱' . number_format((float)$row['monthly_household_income'], 2) ?></td>
                                <td><?= e($row['vulnerability_notes'] ?: '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$rows): ?>
                            <tr><td colspan="7">No household records yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</div>
</body>
</html>
