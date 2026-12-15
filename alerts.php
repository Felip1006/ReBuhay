<?php
// RHU nurse reviews "Needs Attention" alerts and records the action taken.
require_once 'includes/lib.php';
$u = require_login(['RHU Nurse']);
$pdo = db();
[$scope, $sp] = patient_scope($u);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aid = (int)($_POST['alert_id'] ?? 0);
    $action = trim($_POST['action_taken'] ?? '');
    $status = ($_POST['status'] ?? '') === 'Resolved' ? 'Resolved' : 'Reviewed';
    if ($action === '') flash('err', 'Enter the action taken.');
    else {
        $st = $pdo->prepare("UPDATE alert a JOIN visit v ON v.VISIT_ID=a.VISIT_ID JOIN patient_assignment pa ON pa.PA_ID=v.PA_ID
            JOIN discharge_record d ON d.DISCH_ID=pa.DISCH_ID JOIN patient p ON p.PAT_ID=d.PAT_ID
            SET a.ALERT_STATUS=?,a.ALERT_ACTION_TAKEN=?,a.USER_ID=?,a.ALERT_REVIEWED_AT=NOW() WHERE a.ALERT_ID=? AND $scope");
        $st->execute([$status, $action, $u['id'], $aid, ...$sp]);
        log_action('ALERT_REVIEW', "Alert #$aid $status");
        flash('ok', 'Alert updated.');
    }
    redirect('alerts.php');
}
$st = $pdo->prepare("SELECT a.*, v.VISIT_DATE, v.VISIT_NOTES, p.PAT_FNAME, p.PAT_LNAME, b.BRGY_NAME, d.DISCH_ID
  FROM alert a JOIN visit v ON v.VISIT_ID=a.VISIT_ID JOIN patient_assignment pa ON pa.PA_ID=v.PA_ID
  JOIN discharge_record d ON d.DISCH_ID=pa.DISCH_ID JOIN patient p ON p.PAT_ID=d.PAT_ID JOIN barangay b ON b.BRGY_ID=p.BRGY_ID
  WHERE $scope ORDER BY FIELD(a.ALERT_STATUS,'Open','Reviewed','Resolved'), a.ALERT_CREATED_AT DESC");
$st->execute($sp);
$rows = $st->fetchAll();
$open = count(array_filter($rows, fn($r) => $r['ALERT_STATUS'] === 'Open'));
page_header('Alerts', 'alerts.php');
?>
<h1>Needs Attention Alerts <?= $open ? '<span class="pill medium">' . $open . ' Open Alerts</span>' : '' ?></h1>
<div class="tablewrap" style="margin-top:14px"><table>
  <thead><tr><th>Raised</th><th>Patient</th><th>Barangay</th><th>BHW Notes</th><th>Status</th><th>Action Taken / Update</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><?= h(substr($r['ALERT_CREATED_AT'], 0, 10)) ?></td>
      <td><a href="discharge_view.php?id=<?= $r['DISCH_ID'] ?>"><?= h($r['PAT_FNAME'] . ' ' . $r['PAT_LNAME']) ?></a></td>
      <td><?= h($r['BRGY_NAME']) ?></td>
      <td><?= h($r['VISIT_NOTES']) ?></td>
      <td><span class="pill <?= $r['ALERT_STATUS'] === 'Open' ? 'high' : ($r['ALERT_STATUS'] === 'Resolved' ? 'low' : 'medium') ?>"><?= h($r['ALERT_STATUS']) ?></span></td>
      <td>
        <?php if ($r['ALERT_STATUS'] !== 'Resolved'): ?>
        <form method="post" class="inline" data-validate><?= csrf_field() ?><input type="hidden" name="alert_id" value="<?= $r['ALERT_ID'] ?>">
          <textarea name="action_taken" required maxlength="255" rows="2" placeholder="Action taken"><?= h($r['ALERT_ACTION_TAKEN']) ?></textarea>
          <select name="status"><option>Reviewed</option><option>Resolved</option></select><button class="btn small">Save</button></form>
        <?php else: echo h($r['ALERT_ACTION_TAKEN']); endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="6" class="muted">No alerts.</td></tr><?php endif; ?>
  </tbody>
</table></div>
<?php page_footer();
