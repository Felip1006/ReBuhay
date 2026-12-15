<?php
require_once 'includes/lib.php';
$u = require_login();
$pdo = db();
$cards = [];
[$scope, $sp] = patient_scope($u);
$one = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return (int)$s->fetchColumn(); };

$cards['Patients'] = $one("SELECT COUNT(*) FROM patient p WHERE $scope", $sp);
$cards['Active discharges'] = $one("SELECT COUNT(*) FROM discharge_record d JOIN patient p ON p.PAT_ID=d.PAT_ID WHERE d.DISCH_STATUS='Active' AND $scope", $sp);
if ($u['role'] === 'BHW') {
    $cards['Visits due today or overdue'] = $one("SELECT COUNT(*) FROM visit v JOIN patient_assignment pa ON pa.PA_ID=v.PA_ID WHERE pa.USER_ID=? AND pa.PA_IS_CURRENT='Y' AND v.VISIT_STATUS='Scheduled' AND v.VISIT_DUE_DATE<=CURDATE()", [$u['id']]);
} else {
    $cards['Overdue visits'] = $one("SELECT COUNT(*) FROM visit v JOIN patient_assignment pa ON pa.PA_ID=v.PA_ID JOIN discharge_record d ON d.DISCH_ID=pa.DISCH_ID JOIN patient p ON p.PAT_ID=d.PAT_ID WHERE v.VISIT_STATUS='Scheduled' AND v.VISIT_DUE_DATE<CURDATE() AND $scope", $sp);
    $cards['Open "Needs Attention" alerts'] = $one("SELECT COUNT(*) FROM alert a JOIN visit v ON v.VISIT_ID=a.VISIT_ID JOIN patient_assignment pa ON pa.PA_ID=v.PA_ID JOIN discharge_record d ON d.DISCH_ID=pa.DISCH_ID JOIN patient p ON p.PAT_ID=d.PAT_ID WHERE a.ALERT_STATUS='Open' AND $scope", $sp);
}
if ($u['role'] === 'Admin') $cards['Registrations waiting'] = $one("SELECT COUNT(*) FROM user WHERE USER_STATUS='Pending'");

// Who may see which events: BHW = only his own assignments and visits, Hospital Staff = only discharges he entered,
// RHU Nurse = patients in the RHU's barangays, Admin = everything.
[$fscope, $fsp] = [$scope, $sp];
if ($u['role'] === 'BHW') { $fscope .= ' AND pa.USER_ID = ?'; $fsp[] = $u['id']; }
elseif ($u['role'] === 'Hospital Staff') { $fscope .= ' AND d.USER_ID = ?'; $fsp[] = $u['id']; }
// Recent activity: real follow-up events from the database, limited to what this role may see.
// Each event = [time, has_time, icon, bold title, detail text, barangay, pill text, pill css class].
$ev = [];
$rows = function (string $extra, string $sql) use ($pdo, $fscope, $fsp) {
    $s = $pdo->prepare("SELECT p.PAT_FNAME,p.PAT_LNAME,p.PAT_SEX,p.PAT_BIRTHDATE,b.BRGY_NAME,d.DISCH_DIAGNOSIS,r.RISK_FINAL_LEVEL,bu.USER_FNAME AS bf,bu.USER_LNAME AS bl,$extra
        FROM discharge_record d JOIN patient p ON p.PAT_ID=d.PAT_ID JOIN barangay b ON b.BRGY_ID=p.BRGY_ID
        LEFT JOIN risk_assessment r ON r.DISCH_ID=d.DISCH_ID
        LEFT JOIN patient_assignment pa ON pa.DISCH_ID=d.DISCH_ID AND pa.PA_IS_CURRENT='Y'
        LEFT JOIN user bu ON bu.USER_ID=pa.USER_ID $sql");
    $s->execute($fsp);
    return $s->fetchAll();
};
$risk = fn($r) => [strtoupper($r['RISK_FINAL_LEVEL'] ?? 'Low') . ' RISK', strtolower($r['RISK_FINAL_LEVEL'] ?? 'low')];
$nm = fn($r) => $r['PAT_FNAME'] . ' ' . $r['PAT_LNAME'];
$bhw = fn($r) => $r['bf'] ? 'BHW ' . $r['bf'] . ' ' . $r['bl'] : 'the assigned BHW';

$isBhw = $u['role'] === 'BHW';
foreach ($isBhw ? [] : $rows('d.DISCH_CREATED_AT AS t', "WHERE $fscope ORDER BY d.DISCH_ID DESC LIMIT 8") as $r)
    $ev[] = [$r['t'], true, 'logout', 'Patient Discharged', ' — ' . $nm($r) . ' (' . age($r['PAT_BIRTHDATE']) . '/' . $r['PAT_SEX'] . ', ' . $r['DISCH_DIAGNOSIS'] . '). Assigned to ' . $bhw($r) . '.', $r['BRGY_NAME'], ...$risk($r)];
foreach ($rows('v.VISIT_DATE AS t,v.VISIT_MEDICINES_OK mo,v.VISIT_DIET_OK dok,v.VISIT_DANGER_SIGNS ds', "JOIN visit v ON v.PA_ID=pa.PA_ID WHERE v.VISIT_STATUS='Completed' AND $fscope ORDER BY v.VISIT_ID DESC LIMIT 8") as $r)
    $ev[] = [$r['t'], false, 'clip', 'BHW Home Visit Completed', ' — ' . $nm($r) . ' visited by ' . $bhw($r) . '. Medicines: ' . ($r['mo'] === 'Y' ? 'taken' : 'not taken') . ', diet: ' . ($r['dok'] === 'Y' ? 'followed' : 'not followed') . ', danger signs: ' . ($r['ds'] === 'Y' ? 'yes' : 'none') . '.', $r['BRGY_NAME'], ...$risk($r)];
foreach ($rows('a.ALERT_CREATED_AT AS t,a.ALERT_STATUS st', "JOIN visit v ON v.PA_ID=pa.PA_ID JOIN alert a ON a.VISIT_ID=v.VISIT_ID WHERE $fscope ORDER BY a.ALERT_ID DESC LIMIT 8") as $r)
    $ev[] = [$r['t'], true, 'alert', 'Needs Attention Alert', ' — Danger sign reported for ' . $nm($r) . '. ' . $bhw($r) . ' notified the RHU.', $r['BRGY_NAME'], $r['st'] === 'Open' ? 'CRITICAL ALERT' : strtoupper($r['st']), $r['st'] === 'Open' ? 'high' : 'low'];
foreach ($rows('v.VISIT_DUE_DATE due,pa.PA_ASSIGNED_AT asg,(SELECT MAX(v2.VISIT_DATE) FROM visit v2 WHERE v2.PA_ID=pa.PA_ID AND v2.VISIT_STATUS=\'Completed\') done', "JOIN visit v ON v.PA_ID=pa.PA_ID WHERE v.VISIT_STATUS='Scheduled' AND $fscope ORDER BY v.VISIT_ID DESC LIMIT 8") as $r)
    $ev[] = [$r['done'] ?: $r['asg'], !$r['done'], 'calendar', 'Next Visit Scheduled', ' — Follow-up visit set for ' . $nm($r) . ' on ' . date('M j, Y', strtotime($r['due'])) . '.', $r['BRGY_NAME'], ...$risk($r)];
foreach ($isBhw ? [] : $rows('m.READM_DATE AS t,m.READM_TYPE ty,m.READM_REASON rs', "JOIN readmission m ON m.DISCH_ID=d.DISCH_ID WHERE $fscope ORDER BY m.READM_ID DESC LIMIT 8") as $r)
    $ev[] = [$r['t'], false, 'warn', 'Readmission Recorded', ' — ' . $nm($r) . ' readmitted' . ($r['rs'] ? ': ' . $r['rs'] : '.'), $r['BRGY_NAME'], strtoupper($r['ty']), 'solid'];
foreach ($rows('tr.TRACE_DATE AS t,tr.TRACE_METHOD tm,tr.TRACE_REASON trs', "JOIN visit v ON v.PA_ID=pa.PA_ID JOIN tracing_attempt tr ON tr.VISIT_ID=v.VISIT_ID WHERE $fscope ORDER BY tr.TRACE_ID DESC LIMIT 8") as $r)
    $ev[] = [$r['t'], false, 'warn', 'Consult Missed', ' — Tracing attempt (' . strtolower($r['tm'] ?: 'visit') . ') for ' . $nm($r) . ': ' . $r['trs'], $r['BRGY_NAME'], 'TRACING', 'medium'];
usort($ev, fn($x, $y) => strcmp($y[0], $x[0]));
$ev = array_slice($ev, 0, 8);
$when = function (string $t, bool $hasTime): string {
    $d = date('Y-m-d', strtotime($t));
    $day = $d === date('Y-m-d') ? 'Today' : ($d === date('Y-m-d', strtotime('-1 day')) ? 'Yesterday' : date('M j', strtotime($t)));
    return $hasTime ? $day . ', ' . date('h:i A', strtotime($t)) : $day;
};
$allLink = $u['role'] === 'BHW' ? 'tasks.php' : ($u['role'] === 'RHU Nurse' ? 'alerts.php' : 'discharges.php');

$shortcuts = match ($u['role']) {
    'Hospital Staff' => [['patient_form.php', 'plus', 'Register Patient', 'Add a new patient admitted to the hospital'],
                         ['discharge_form.php', 'plus', 'New Discharge', 'Create discharge summary, medicine plan and risk assessment'],
                         ['patients.php', 'users', 'View Patients List', 'Search, edit, or start a discharge for registered patients'],
                         ['discharges.php', 'file', 'Discharges Directory', 'Track active follow-ups and export reports']],
    'BHW' => [['tasks.php', 'calendar', 'My Visits', 'Your list of home visits, sorted by risk and due date'],
              ['patients.php', 'users', 'My Patients', 'Patients assigned to you']],
    'RHU Nurse' => [['alerts.php', 'info', 'Needs Attention Alerts', 'Review alerts and record the action taken'],
                    ['discharges.php', 'file', 'Discharges', 'Follow-ups in your barangays'],
                    ['patients.php', 'users', 'Patients', 'Patients in your barangays']],
    default => [['admin_users.php', 'users', 'User Accounts', 'Approve or reject new accounts'],
                ['patients.php', 'users', 'Patients', 'All registered patients'],
                ['discharges.php', 'file', 'Discharges', 'All discharge records']],
};
page_header('Dashboard', 'dashboard.php');
?>
<div class="card welcome">
  <span class="avatar"><?= icon('user') ?></span>
  <div><h1 style="font-size:22px">Welcome back, <?= h($u['name']) ?> &bull; <?= h($u['role']) ?></h1>
  <span class="muted"><?= date('F j, Y') ?><?= !empty($u['fac_name']) ? ' &bull; ' . h($u['fac_name']) : '' ?></span></div>
</div>
<div class="cards">
  <?php foreach ($cards as $label => $n): $warn = (stripos($label, 'overdue') !== false || stripos($label, 'attention') !== false) && $n > 0; ?>
    <div class="stat <?= $warn ? 'warn' : '' ?>"><span><?= h($label) ?></span><b><?= $n ?></b></div>
  <?php endforeach; ?>
</div>
<div class="card">
  <h2>What you can do</h2>
  <div class="shortcuts">
    <?php foreach ($shortcuts as [$href, $ic, $t, $d]): ?>
      <a class="shortcut" href="<?= $href ?>"><span class="ic"><?= icon($ic) ?></span><span><b><?= h($t) ?></b><small><?= h($d) ?></small></span><span class="go"><?= icon('arrow') ?></span></a>
    <?php endforeach; ?>
  </div>
</div>
<div class="card">
  <div class="act-head">
    <div><h2>Recent Activity</h2><span class="muted">List and overview of recent patient follow-up events</span></div>
    <span class="muted">Showing latest <?= count($ev) ?> events &nbsp;&bull;&nbsp; <a href="<?= $allLink ?>">View All Activity</a></span>
  </div>
  <ul class="feed">
    <?php foreach ($ev as [$t, $ht, $ic, $title, $text, $brgy, $pill, $cls]): ?>
      <li>
        <span class="fi <?= $ic ?>"><?= icon($ic) ?></span>
        <span class="ftext"><b><?= h($title) ?></b><?= h($text) ?></span>
        <span class="fbrgy"><?= h($brgy) ?></span>
        <span class="ftime"><?= h($when($t, $ht)) ?></span>
        <span class="fpill"><span class="pill <?= h($cls) ?>"><?= h($pill) ?></span></span>
      </li>
    <?php endforeach; ?>
    <?php if (!$ev): ?><li class="muted" style="display:block">No follow-up events yet.</li><?php endif; ?>
  </ul>
</div>
<?php page_footer();
