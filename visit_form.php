<?php
/* TRANSACTION 2 (actor 2: Barangay Health Worker).
   Encoding a home visit updates and inserts across tables atomically:
   visit (completed) + alert (if danger signs) + tracing_attempt (if consult missed)
   + next visit (follow-up schedule) / discharge_record status + activity_log. */
require_once 'includes/lib.php';
$u = require_login(['BHW']);
$pdo = db();
$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare("SELECT v.*, pa.DISCH_ID, p.PAT_FNAME, p.PAT_LNAME, p.PAT_BIRTHDATE, p.PAT_SEX, b.BRGY_NAME, d.DISCH_DIAGNOSIS, ra.RISK_FINAL_LEVEL, hp.PLAN_WARNING_SIGNS
  FROM visit v JOIN patient_assignment pa ON pa.PA_ID=v.PA_ID JOIN discharge_record d ON d.DISCH_ID=pa.DISCH_ID
  JOIN patient p ON p.PAT_ID=d.PAT_ID JOIN barangay b ON b.BRGY_ID=p.BRGY_ID JOIN risk_assessment ra ON ra.DISCH_ID=d.DISCH_ID JOIN home_care_plan hp ON hp.DISCH_ID=d.DISCH_ID
  WHERE v.VISIT_ID=? AND pa.USER_ID=? AND pa.PA_IS_CURRENT='Y'");
$st->execute([$id, $u['id']]);
$v = $st->fetch();
if (!$v) { flash('err', 'Visit not found or not assigned to you.'); redirect('tasks.php'); }
if ($v['VISIT_STATUS'] !== 'Scheduled') { flash('err', 'This visit was already encoded.'); redirect('tasks.php'); }

$errors = [];
$in = ['date' => date('Y-m-d'), 'meds' => 'Y', 'diet' => 'Y', 'danger' => 'N', 'consult' => 'Y', 'notes' => '', 'method' => 'Home Visit', 'reason' => ''];
$maxVisits = 3;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($in as $k => $_) $in[$k] = trim((string)($_POST[$k] ?? ''));
    $yn = fn($x) => $x === 'Y' ? 'Y' : 'N';
    $d = DateTime::createFromFormat('Y-m-d', $in['date']);
    if (!$d || $d->format('Y-m-d') !== $in['date'] || $in['date'] > date('Y-m-d')) $errors[] = 'Visit date must be valid and not later than today.';
    if ($yn($in['consult']) === 'N') {
        if ($in['reason'] === '') $errors[] = 'Enter the reason the consult was missed.';
        if (!in_array($in['method'], ['Home Visit', 'Phone Call', 'Text Message'], true)) $errors[] = 'Choose how the patient was reached.';
    }
    if (!$errors) {
        try {
            $pdo->beginTransaction();
            // Lock the visit row so a double submit cannot encode it twice.
            $lk = $pdo->prepare("SELECT VISIT_STATUS FROM visit WHERE VISIT_ID=? FOR UPDATE");
            $lk->execute([$id]);
            if ($lk->fetchColumn() !== 'Scheduled') throw new RuntimeException('This visit was already encoded.');

            $pdo->prepare("UPDATE visit SET VISIT_DATE=?,VISIT_STATUS='Completed',VISIT_MEDICINES_OK=?,VISIT_DIET_OK=?,VISIT_DANGER_SIGNS=?,VISIT_CONSULT_ATTENDED=?,VISIT_NOTES=? WHERE VISIT_ID=?")
                ->execute([$in['date'], $yn($in['meds']), $yn($in['diet']), $yn($in['danger']), $yn($in['consult']), $in['notes'] ?: null, $id]);

            if ($yn($in['danger']) === 'Y')
                $pdo->prepare("INSERT INTO alert (VISIT_ID) VALUES (?)")->execute([$id]);

            if ($yn($in['consult']) === 'N')
                $pdo->prepare('INSERT INTO tracing_attempt (VISIT_ID,TRACE_DATE,TRACE_METHOD,TRACE_REASON) VALUES (?,?,?,?)')
                    ->execute([$id, $in['date'], $in['method'], $in['reason']]);

            $cnt = $pdo->prepare("SELECT COUNT(*) FROM visit WHERE PA_ID=? AND VISIT_STATUS='Completed'");
            $cnt->execute([$v['PA_ID']]);
            $done = (int)$cnt->fetchColumn();
            $needMore = $yn($in['danger']) === 'Y' || $yn($in['consult']) === 'N' || $done < $maxVisits;
            if ($needMore) {
                $iv = $pdo->prepare('SELECT RULE_VISIT_INTERVAL FROM risk_rule WHERE RULE_LEVEL=?');
                $iv->execute([$v['RISK_FINAL_LEVEL']]);
                $days = (int)$iv->fetchColumn() ?: 7;
                $pdo->prepare('INSERT INTO visit (PA_ID,VISIT_DUE_DATE) VALUES (?,DATE_ADD(?, INTERVAL ? DAY))')->execute([$v['PA_ID'], $in['date'], $days]);
            } else {
                $pdo->prepare("UPDATE discharge_record SET DISCH_STATUS='Completed' WHERE DISCH_ID=? AND DISCH_STATUS='Active'")->execute([$v['DISCH_ID']]);
            }
            $pdo->prepare('INSERT INTO activity_log (USER_ID,LOG_ACTION,LOG_DETAILS,LOG_IP_ADDRESS) VALUES (?,?,?,?)')
                ->execute([$u['id'], 'VISIT_ENCODED', "Visit #$id, danger={$yn($in['danger'])}", $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0']);
            $pdo->commit();
            flash('ok', $yn($in['danger']) === 'Y' ? 'Visit saved. The patient is flagged as Needs Attention.' : 'Visit saved.');
            redirect('tasks.php');
        } catch (RuntimeException $e) {
            $pdo->rollBack(); $errors[] = $e->getMessage();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
}
page_header('Encode visit', 'tasks.php');
$radio = function (string $name, string $label) use ($in) {
    echo '<div class="radio"><span>' . h($label) . ' <span class="req">*</span></span><div>';
    foreach (['Y' => 'Yes', 'N' => 'No'] as $val => $t)
        echo '<label><input type="radio" name="' . $name . '" value="' . $val . '"' . ($in[$name] === $val ? ' checked' : '') . '> ' . $t . '</label>';
    echo '</div></div>';
};
?>
<div class="crumbs"><a href="tasks.php">My Visits</a><span>/</span>Encode Visit</div>
<?php foreach ($errors as $e): ?><div class="msg err"><?= h($e) ?></div><?php endforeach; ?>
<div class="card">
  <div class="patient-head">
    <dl><div><dt>Patient</dt><dd><?= h($v['PAT_FNAME'] . ' ' . $v['PAT_LNAME']) ?></dd></div></dl>
    <dl><div><dt>Age/Sex</dt><dd><?= age($v['PAT_BIRTHDATE']) ?> / <?= h($v['PAT_SEX']) ?></dd></div><div><dt>Barangay</dt><dd><?= h($v['BRGY_NAME']) ?></dd></div></dl>
    <span class="pill <?= $v['RISK_FINAL_LEVEL'] === 'High' ? 'solid' : strtolower($v['RISK_FINAL_LEVEL']) ?>"><?= h($v['RISK_FINAL_LEVEL']) ?> risk</span>
  </div>
  <div class="warnbox"><b>Warning signs:</b> <?= nl2br(h($v['PLAN_WARNING_SIGNS'])) ?> &mdash; <?= h($v['DISCH_DIAGNOSIS']) ?>. If present, tick "danger signs" so an alert is raised.</div>
</div>
<div class="card">
  <h2>Encode Home Visit</h2>
  <form method="post" data-validate id="visitForm">
    <?= csrf_field() ?>
    <label>Visit Date <span class="req">*</span><input type="date" name="date" required max="<?= date('Y-m-d') ?>" value="<?= h($in['date']) ?>" style="max-width:220px"></label>
    <?php $radio('meds', 'Are prescribed medicines being taken regularly?'); $radio('diet', 'Is the recommended home diet being followed?'); $radio('danger', 'Are any danger signs present?'); $radio('consult', 'Was the scheduled health center/clinic consult attended?'); ?>
    <div id="traceBox" class="tracebox">
      <h3>Tracing Attempt - Missed Consultation Details</h3>
      <label>How was the patient reached? <select name="method">
        <?php foreach (['Home Visit', 'Phone Call', 'Text Message'] as $m): ?><option <?= $in['method'] === $m ? 'selected' : '' ?>><?= $m ?></option><?php endforeach; ?></select></label>
      <label>Reason the consult was missed <input name="reason" maxlength="255" placeholder="e.g. health condition, cost or transport" value="<?= h($in['reason']) ?>"></label>
    </div>
    <label>Notes <textarea name="notes" rows="3"><?= h($in['notes']) ?></textarea></label>
    <button class="btn" type="submit"><?= icon('check') ?>Save Visit</button>
    <a class="btn alt" href="tasks.php">Cancel</a>
  </form>
</div>
<?php page_footer();
