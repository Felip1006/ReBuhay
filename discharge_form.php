<?php
/* TRANSACTION 1 (actor 1: Hospital Staff).
   One discharge touches 7 tables; all of them succeed together or none are saved:
   discharge_record, discharge_medicine, home_care_plan, risk_assessment,
   patient_assignment (auto-assigns the BHW of the patient's barangay), visit, activity_log. */
require_once 'includes/lib.php';
$u = require_login(['Hospital Staff']);
$pdo = db();
$patients = $pdo->query('SELECT p.PAT_ID,p.PAT_FNAME,p.PAT_LNAME,b.BRGY_NAME FROM patient p JOIN barangay b ON b.BRGY_ID=p.BRGY_ID ORDER BY p.PAT_LNAME')->fetchAll();
$rules = $pdo->query('SELECT * FROM risk_rule ORDER BY RULE_MIN_FACTORS')->fetchAll();
$errors = [];
$in = ['pat_id' => $_GET['pat_id'] ?? '', 'date' => date('Y-m-d'), 'diagnosis' => '', 'plan' => '', 'diet' => '', 'warn' => '', 'teach' => '',
       'teach_done' => '', 'prior' => '', 'emerg' => '', 'override' => '', 'override_reason' => ''];
$meds = [['name' => '', 'dose' => '', 'freq' => '', 'dur' => '', 'ins' => '']];

function level_for(array $rules, int $n): ?array {
    foreach ($rules as $r) if ($n >= $r['RULE_MIN_FACTORS'] && $n <= $r['RULE_MAX_FACTORS']) return $r;
    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($in as $k => $_) $in[$k] = trim((string)($_POST[$k] ?? ''));
    $meds = [];
    foreach ($_POST['med_name'] ?? [] as $i => $name) {
        $row = ['name' => trim($name), 'dose' => trim($_POST['med_dose'][$i] ?? ''), 'freq' => trim($_POST['med_freq'][$i] ?? ''),
                'dur' => trim($_POST['med_dur'][$i] ?? ''), 'ins' => trim($_POST['med_ins'][$i] ?? '')];
        if (implode('', $row) !== '') $meds[] = $row;
    }
    $pat = null;
    foreach ($patients as $p) if ((string)$p['PAT_ID'] === $in['pat_id']) $pat = $p;
    if (!$pat) $errors[] = 'Choose a patient.';
    $d = DateTime::createFromFormat('Y-m-d', $in['date']);
    if (!$d || $d->format('Y-m-d') !== $in['date'] || $d > new DateTime()) $errors[] = 'Discharge date must be valid and not later than today.';
    foreach (['diagnosis' => 'Diagnosis', 'plan' => 'Follow-up plan', 'diet' => 'Diet advice', 'warn' => 'Warning signs', 'teach' => 'Teach-back items'] as $k => $label)
        if ($in[$k] === '') $errors[] = "$label is required.";
    if (!$meds) $errors[] = 'Add at least one discharge medicine.';
    foreach ($meds as $m) if ($m['name'] === '' || $m['dose'] === '' || $m['freq'] === '') { $errors[] = 'Each medicine needs a name, dose and frequency.'; break; }
    if ($in['override'] !== '' && !in_array($in['override'], ['Low', 'Medium', 'High'], true)) $errors[] = 'Invalid override level.';

    $prior = $in['prior'] === 'Y' ? 'Y' : 'N';
    $emerg = $in['emerg'] === 'Y' ? 'Y' : 'N';
    $five = count($meds) >= 5 ? 'Y' : 'N';
    $factors = ($prior === 'Y') + ($emerg === 'Y') + ($five === 'Y');
    $rule = level_for($rules, $factors);
    $computed = $rule['RULE_LEVEL'] ?? 'Low';
    $final = $in['override'] !== '' ? $in['override'] : $computed;
    if ($final !== $computed && $in['override_reason'] === '') $errors[] = 'Enter the reason for overriding the risk level.';
    if (!$rule) $errors[] = 'No risk rule matches. Ask the administrator to check the risk rules.';

    if (!$errors) {
        $finalRule = null;
        foreach ($rules as $r) if ($r['RULE_LEVEL'] === $final) $finalRule = $r;
        try {
            $pdo->beginTransaction();

            $pdo->prepare('INSERT INTO discharge_record (PAT_ID,USER_ID,DISCH_DATE,DISCH_DIAGNOSIS,DISCH_FOLLOWUP_PLAN) VALUES (?,?,?,?,?)')
                ->execute([$pat['PAT_ID'], $u['id'], $in['date'], $in['diagnosis'], $in['plan']]);
            $dischId = (int)$pdo->lastInsertId();

            $im = $pdo->prepare('INSERT INTO discharge_medicine (DISCH_ID,DMED_NAME,DMED_DOSAGE,DMED_FREQUENCY,DMED_DURATION,DMED_INSTRUCTIONS) VALUES (?,?,?,?,?,?)');
            foreach ($meds as $m) $im->execute([$dischId, $m['name'], $m['dose'], $m['freq'], $m['dur'] ?: null, $m['ins'] ?: null]);

            $pdo->prepare('INSERT INTO home_care_plan (DISCH_ID,PLAN_DIET_ADVICE,PLAN_WARNING_SIGNS,PLAN_TEACHBACK_ITEMS,PLAN_TEACHBACK_DONE) VALUES (?,?,?,?,?)')
                ->execute([$dischId, $in['diet'], $in['warn'], $in['teach'], $in['teach_done'] === 'Y' ? 'Y' : 'N']);

            $pdo->prepare('INSERT INTO risk_assessment (DISCH_ID,RULE_ID,RISK_PRIOR_ADMISSION,RISK_EMERGENCY_ADMIT,RISK_FIVE_PLUS_MEDS,RISK_COMPUTED_LEVEL,RISK_FINAL_LEVEL,RISK_OVERRIDE_REASON) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$dischId, $finalRule['RULE_ID'], $prior, $emerg, $five, $computed, $final, $final !== $computed ? $in['override_reason'] : null]);

            // Assign the active BHW of the patient's barangay who has the fewest current patients.
            $bq = $pdo->prepare("SELECT u.USER_ID FROM bhw_assignment ba JOIN user u ON u.USER_ID=ba.USER_ID
                JOIN patient p ON p.BRGY_ID=ba.BRGY_ID
                WHERE p.PAT_ID=? AND ba.BA_STATUS='Active' AND u.USER_STATUS='Active' AND u.USER_ROLE='BHW'
                ORDER BY (SELECT COUNT(*) FROM patient_assignment x WHERE x.USER_ID=u.USER_ID AND x.PA_IS_CURRENT='Y') ASC, u.USER_ID ASC LIMIT 1");
            $bq->execute([$pat['PAT_ID']]);
            $bhw = $bq->fetchColumn();
            if (!$bhw) throw new RuntimeException('No active BHW is assigned to ' . $pat['BRGY_NAME'] . '. Ask the administrator to assign one. Nothing was saved.');
            $pdo->prepare('INSERT INTO patient_assignment (DISCH_ID,USER_ID) VALUES (?,?)')->execute([$dischId, $bhw]);
            $paId = (int)$pdo->lastInsertId();

            $pdo->prepare('INSERT INTO visit (PA_ID,VISIT_DUE_DATE) VALUES (?,DATE_ADD(?, INTERVAL ? DAY))')
                ->execute([$paId, $in['date'], $finalRule['RULE_VISIT_INTERVAL']]);

            $pdo->prepare('INSERT INTO activity_log (USER_ID,LOG_ACTION,LOG_DETAILS,LOG_IP_ADDRESS) VALUES (?,?,?,?)')
                ->execute([$u['id'], 'DISCHARGE_CREATE', "Discharge #$dischId, risk $final, BHW #$bhw", $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0']);

            $pdo->commit();
            flash('ok', "Discharge saved. Risk level: $final. A BHW was assigned and the first visit is scheduled.");
            redirect("discharge_view.php?id=$dischId");
        } catch (RuntimeException $e) {
            $pdo->rollBack();
            $errors[] = $e->getMessage();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
    if (!$meds) $meds = [['name' => '', 'dose' => '', 'freq' => '', 'dur' => '', 'ins' => '']];
}
page_header('New discharge', 'discharge_form.php');
?>
<h1>New Discharge</h1>
<p class="muted">Create the discharge summary, medicine plan and risk assessment. Saving writes everything, assigns the BHW and schedules the first visit in one transaction.</p>
<?php foreach ($errors as $e): ?><div class="msg err"><?= h($e) ?></div><?php endforeach; ?>
<form method="post" data-validate id="dischForm" data-rules='<?= h(json_encode(array_map(fn($r) => ['level' => $r['RULE_LEVEL'], 'min' => (int)$r['RULE_MIN_FACTORS'], 'max' => (int)$r['RULE_MAX_FACTORS']], $rules))) ?>'>
  <?= csrf_field() ?>
  <div class="grid2 dgrid">
  <div class="card">
    <h2>Discharge Details</h2>
    <div class="row2">
      <label>Patient <select name="pat_id" required><option value="">-- choose --</option>
        <?php foreach ($patients as $p): ?><option value="<?= $p['PAT_ID'] ?>" <?= (string)$in['pat_id'] === (string)$p['PAT_ID'] ? 'selected' : '' ?>><?= h($p['PAT_LNAME'] . ', ' . $p['PAT_FNAME'] . ' (' . $p['BRGY_NAME'] . ')') ?></option><?php endforeach; ?>
      </select></label>
      <label>Discharge date <input type="date" name="date" required max="<?= date('Y-m-d') ?>" value="<?= h($in['date']) ?>"></label>
    </div>
    <label>Diagnosis <input name="diagnosis" required maxlength="255" value="<?= h($in['diagnosis']) ?>"></label>
    <label>Follow-up plan (date, clinic, purpose) <textarea name="plan" required rows="2"><?= h($in['plan']) ?></textarea></label>
  </div>

  <div class="card">
    <h2>Medicines</h2>
    <div id="meds">
      <?php foreach ($meds as $m): ?>
      <div class="med">
        <input name="med_name[]" placeholder="Medicine" value="<?= h($m['name']) ?>">
        <input name="med_dose[]" placeholder="Dose" value="<?= h($m['dose']) ?>">
        <input name="med_freq[]" placeholder="How often" value="<?= h($m['freq']) ?>">
        <input name="med_dur[]" placeholder="How long" value="<?= h($m['dur']) ?>">
        <input name="med_ins[]" placeholder="Instructions" value="<?= h($m['ins']) ?>">
        <button type="button" class="link danger rm">Remove</button>
      </div>
      <?php endforeach; ?>
    </div>
    <button type="button" class="btn alt" id="addMed">+ Add medicine</button>
  </div>

  <div class="card">
    <h2>Home-Care Plan</h2>
    <label>Diet advice <textarea name="diet" required rows="2"><?= h($in['diet']) ?></textarea></label>
    <label>Warning signs to watch for <textarea name="warn" required rows="2"><?= h($in['warn']) ?></textarea></label>
    <label>Teach-back checklist items <textarea name="teach" required rows="2"><?= h($in['teach']) ?></textarea></label>
    <label class="check"><input type="checkbox" name="teach_done" value="Y" <?= $in['teach_done'] === 'Y' ? 'checked' : '' ?>> Patient or caregiver repeated the instructions correctly</label>
  </div>

  <div class="card">
    <h2>Risk Checklist &amp; Assessment</h2>
    <label class="check"><input type="checkbox" name="prior" value="Y" <?= $in['prior'] === 'Y' ? 'checked' : '' ?>> Admission in the past 30 days</label>
    <label class="check"><input type="checkbox" name="emerg" value="Y" <?= $in['emerg'] === 'Y' ? 'checked' : '' ?>> Emergency admission</label>
    <p class="muted">"Five or more medicines" is ticked automatically from the medicine list.</p>
    <p>Risk Level: <b id="riskOut" class="pill">Low</b></p>
    <div class="row2">
      <label>Override level (optional) <select name="override"><option value="">Keep computed</option>
        <?php foreach (['Low', 'Medium', 'High'] as $l): ?><option <?= $in['override'] === $l ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
      <label>Reason for override <input name="override_reason" maxlength="255" value="<?= h($in['override_reason']) ?>"></label>
    </div>
    <div class="msg info"><?= icon('info') ?>A BHW is assigned automatically from the patient's barangay when you save.</div>
  </div>
  </div>
  <p><button class="btn" type="submit">Save Discharge</button>
  <a class="btn alt" href="discharges.php">Cancel</a></p>
</form>
<?php page_footer();
