<?php
// Shared patient record + timeline: the hospital sees the BHW's visit results here.
require_once 'includes/lib.php';
$u = require_login();
$pdo = db();
$id = (int)($_GET['id'] ?? 0);
[$scope, $sp] = patient_scope($u);
$st = $pdo->prepare("SELECT d.*, p.*, b.BRGY_NAME, hu.USER_FNAME hf, hu.USER_LNAME hl
   FROM discharge_record d JOIN patient p ON p.PAT_ID=d.PAT_ID JOIN barangay b ON b.BRGY_ID=p.BRGY_ID
   JOIN user hu ON hu.USER_ID=d.USER_ID WHERE d.DISCH_ID=? AND $scope");
$st->execute([$id, ...$sp]);
$d = $st->fetch();
if (!$d) { flash('err', 'Record not found or not available to your role.'); redirect('dashboard.php'); }
$q = fn($sql) => (function () use ($pdo, $sql, $id) { $s = $pdo->prepare($sql); $s->execute([$id]); return $s; });
$meds = $q('SELECT * FROM discharge_medicine WHERE DISCH_ID=?')()->fetchAll();
$plan = $q('SELECT * FROM home_care_plan WHERE DISCH_ID=?')()->fetch();
$risk = $q('SELECT * FROM risk_assessment WHERE DISCH_ID=?')()->fetch();
$visits = $q("SELECT v.*, CONCAT(bu.USER_FNAME,' ',bu.USER_LNAME) bhw FROM visit v JOIN patient_assignment pa ON pa.PA_ID=v.PA_ID JOIN user bu ON bu.USER_ID=pa.USER_ID WHERE pa.DISCH_ID=? ORDER BY v.VISIT_DUE_DATE")()->fetchAll();
$traces = $q('SELECT t.* FROM tracing_attempt t JOIN visit v ON v.VISIT_ID=t.VISIT_ID JOIN patient_assignment pa ON pa.PA_ID=v.PA_ID WHERE pa.DISCH_ID=? ORDER BY t.TRACE_DATE')()->fetchAll();
$readm = $q('SELECT * FROM readmission WHERE DISCH_ID=? ORDER BY READM_DATE')()->fetchAll();

// Readmission entry (Hospital Staff)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $u['role'] === 'Hospital Staff') {
    csrf_check();
    $rd = $_POST['date'] ?? '';
    $type = $_POST['type'] ?? '';
    $okDate = DateTime::createFromFormat('Y-m-d', $rd);
    if ($okDate && $okDate->format('Y-m-d') === $rd && $rd <= date('Y-m-d') && $rd >= $d['DISCH_DATE'] && in_array($type, ['Planned', 'Avoidable'], true)) {
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO readmission (DISCH_ID,READM_DATE,READM_TYPE,READM_REASON) VALUES (?,?,?,?)')->execute([$id, $rd, $type, trim($_POST['reason'] ?? '') ?: null]);
        $pdo->prepare("UPDATE discharge_record SET DISCH_STATUS='Readmitted' WHERE DISCH_ID=?")->execute([$id]);
        $pdo->commit();
        log_action('READMISSION', "Discharge #$id readmitted ($type)");
        flash('ok', 'Readmission recorded.');
    } else flash('err', 'Enter a valid readmission date (on or after discharge) and type.');
    redirect("discharge_view.php?id=$id");
}
page_header('Patient record', 'discharges.php');
$yn = fn($v) => $v === 'Y' ? 'Yes' : ($v === 'N' ? 'No' : '-');
$bhwName = $visits ? $visits[0]['bhw'] : '-';
?>
<div class="bar"><div><h1>Patient Record: <?= h($d['PAT_FNAME'] . ' ' . $d['PAT_LNAME']) ?></h1>
  <span class="muted"><?= age($d['PAT_BIRTHDATE']) ?> / <?= h($d['PAT_SEX']) ?> &bull; <?= h($d['BRGY_NAME']) ?></span></div>
  <button class="btn noprint" onclick="window.print()"><?= icon('print') ?>Print Patient Record</button></div>
<div class="grid2">
  <div class="card"><h2>Patient &amp; Discharge Details</h2>
    <p><b>Discharged:</b> <?= h($d['DISCH_DATE']) ?> &nbsp;|&nbsp; <b>Status:</b> <?= h($d['DISCH_STATUS']) ?><br>
    <b>Diagnosis:</b> <?= h($d['DISCH_DIAGNOSIS']) ?><br>
    <b>Barangay:</b> <?= h($d['BRGY_NAME']) ?> &nbsp;|&nbsp; <b>Contact:</b> <?= h($d['PAT_CONTACT_NO']) ?><br>
    <b>Caregiver:</b> <?= h($d['PAT_CAREGIVER_NAME'] ?: '-') ?> <?= h($d['PAT_CAREGIVER_CONTACT']) ?><br>
    <b>Follow-up plan:</b> <?= nl2br(h($d['DISCH_FOLLOWUP_PLAN'])) ?><br>
    <b>Assigned BHW:</b> <?= h($bhwName) ?><br>
    <b>Entered by:</b> <?= h($d['hf'] . ' ' . $d['hl']) ?></p></div>
  <div class="card"><h2>Risk Assessment</h2>
    <p><span class="pill <?= strtolower($risk['RISK_FINAL_LEVEL']) ?>"><?= h($risk['RISK_FINAL_LEVEL']) ?> risk</span></p>
    <p><b>Factors:</b> Prior admission: <?= $yn($risk['RISK_PRIOR_ADMISSION']) ?> &middot; Emergency admission: <?= $yn($risk['RISK_EMERGENCY_ADMIT']) ?> &middot; 5+ medicines: <?= $yn($risk['RISK_FIVE_PLUS_MEDS']) ?><br>
    <b>Computed level:</b> <?= h($risk['RISK_COMPUTED_LEVEL']) ?> &nbsp;|&nbsp; <b>Override:</b> <?= $risk['RISK_OVERRIDE_REASON'] ? h($risk['RISK_FINAL_LEVEL']) . ' (' . h($risk['RISK_OVERRIDE_REASON']) . ')' : 'None' ?></p></div>
  <div class="card"><h2>Medicine Schedule</h2>
    <div class="tablewrap"><table><thead><tr><th>Medicine</th><th>Dose</th><th>How often</th><th>How long</th><th>Instructions</th></tr></thead><tbody>
    <?php foreach ($meds as $m): ?><tr><td><?= h($m['DMED_NAME']) ?></td><td><?= h($m['DMED_DOSAGE']) ?></td><td><?= h($m['DMED_FREQUENCY']) ?></td><td><?= h($m['DMED_DURATION']) ?></td><td><?= h($m['DMED_INSTRUCTIONS']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div></div>
  <div class="card"><h2>Home-Care Plan</h2>
    <p><b>Diet:</b> <?= nl2br(h($plan['PLAN_DIET_ADVICE'])) ?><br><b>Warning signs:</b> <?= nl2br(h($plan['PLAN_WARNING_SIGNS'])) ?><br>
    <b>Teach-back:</b> <?= nl2br(h($plan['PLAN_TEACHBACK_ITEMS'])) ?> (<?= $plan['PLAN_TEACHBACK_DONE'] === 'Y' ? 'done' : 'not yet done' ?>)</p></div>
</div>

<div class="grid3 noprint">
  <div class="card"><h2>Visit Timeline (BHW results)</h2>
    <?php foreach ($visits as $i => $v): ?>
      <p style="margin:0 0 10px"><b>Visit <?= $i + 1 ?></b> (due <?= h($v['VISIT_DUE_DATE']) ?>): <?= h($v['VISIT_STATUS']) ?>
      <?php if ($v['VISIT_STATUS'] === 'Scheduled' && $v['VISIT_DUE_DATE'] < date('Y-m-d')): ?><span class="pill solid">Overdue</span><?php endif; ?>
      <?php if ($v['VISIT_STATUS'] === 'Completed'): ?><br><span class="muted">Done <?= h($v['VISIT_DATE']) ?> by <?= h($v['bhw']) ?> &mdash; medicines OK: <?= $yn($v['VISIT_MEDICINES_OK']) ?>, diet OK: <?= $yn($v['VISIT_DIET_OK']) ?>, consult attended: <?= $yn($v['VISIT_CONSULT_ATTENDED']) ?></span>
        <?= $v['VISIT_DANGER_SIGNS'] === 'Y' ? '<br><span class="pill high">Needs attention</span>' : '' ?>
        <?= $v['VISIT_NOTES'] ? '<br>' . h($v['VISIT_NOTES']) : '' ?><?php endif; ?></p>
    <?php endforeach; ?>
  </div>
  <div class="card"><h2>Tracing List &amp; Readmissions</h2>
    <p><b>Tracing attempts:</b> <?= count($traces) ?> recorded</p>
    <?php foreach ($traces as $t): ?><p class="muted" style="margin:0 0 6px"><?= h($t['TRACE_DATE']) ?> &middot; <?= h($t['TRACE_METHOD']) ?>: <?= h($t['TRACE_REASON']) ?></p><?php endforeach; ?>
    <p><b>Readmissions:</b> <?= $readm ? '' : 'None recorded' ?></p>
    <?php foreach ($readm as $r): ?><p class="muted" style="margin:0 0 6px"><?= h($r['READM_DATE']) ?> &middot; <?= h($r['READM_TYPE']) ?> <?= h($r['READM_REASON']) ?></p><?php endforeach; ?>
  </div>
  <?php if ($u['role'] === 'Hospital Staff'): ?>
  <div class="card"><h2>Record a Readmission</h2>
    <form method="post" data-validate><?= csrf_field() ?>
      <div class="row2">
        <label>Readmission Date <input type="date" name="date" required min="<?= h($d['DISCH_DATE']) ?>" max="<?= date('Y-m-d') ?>"></label>
        <label>Type <select name="type" required><option>Planned</option><option>Avoidable</option></select></label>
      </div>
      <label>Reason <textarea name="reason" rows="2" maxlength="255"></textarea></label>
      <button class="btn">Submit Readmission</button></form></div>
  <?php endif; ?>
</div>
<?php page_footer();
