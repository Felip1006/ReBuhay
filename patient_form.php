<?php
// DATA ENTRY (create) and UPDATE (edit) of a patient record.
require_once 'includes/lib.php';
$u = require_login(['Hospital Staff']);
$pdo = db();
$id = (int)($_GET['id'] ?? 0);
$f = ['PAT_FNAME' => '', 'PAT_MNAME' => '', 'PAT_LNAME' => '', 'PAT_BIRTHDATE' => '', 'PAT_SEX' => '', 'BRGY_ID' => '',
      'PAT_ADDRESS' => '', 'PAT_CONTACT_NO' => '', 'PAT_CAREGIVER_NAME' => '', 'PAT_CAREGIVER_CONTACT' => ''];
if ($id) {
    $st = $pdo->prepare('SELECT * FROM patient WHERE PAT_ID = ?'); $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) { flash('err', 'Patient not found.'); redirect('patients.php'); }
    foreach ($f as $k => $_) $f[$k] = (string)($row[$k] ?? '');
}
$brgys = $pdo->query('SELECT BRGY_ID,BRGY_NAME FROM barangay ORDER BY BRGY_NAME')->fetchAll();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($f as $k => $_) $f[$k] = trim($_POST[$k] ?? '');
    if ($f['PAT_FNAME'] === '' || $f['PAT_LNAME'] === '') $errors[] = 'First and last name are required.';
    $bd = DateTime::createFromFormat('Y-m-d', $f['PAT_BIRTHDATE']);
    if (!$bd || $bd->format('Y-m-d') !== $f['PAT_BIRTHDATE'] || $bd > new DateTime()) $errors[] = 'Birthdate must be a valid date, not later than today.';
    if (!in_array($f['PAT_SEX'], ['M', 'F'], true)) $errors[] = 'Choose the sex.';
    if (!array_filter($brgys, fn($b) => (string)$b['BRGY_ID'] === $f['BRGY_ID'])) $errors[] = 'Choose the barangay.';
    if (!preg_match('/^09\d{9}$/', $f['PAT_CONTACT_NO'])) $errors[] = 'Contact number must look like 09XXXXXXXXX.';
    if ($f['PAT_CAREGIVER_CONTACT'] !== '' && !preg_match('/^09\d{9}$/', $f['PAT_CAREGIVER_CONTACT'])) $errors[] = 'Caregiver number must look like 09XXXXXXXXX.';
    if (!$errors) {
        $vals = array_values(array_map(fn($v) => $v === '' ? null : $v, $f));
        if ($id) {
            $pdo->prepare('UPDATE patient SET PAT_FNAME=?,PAT_MNAME=?,PAT_LNAME=?,PAT_BIRTHDATE=?,PAT_SEX=?,BRGY_ID=?,PAT_ADDRESS=?,PAT_CONTACT_NO=?,PAT_CAREGIVER_NAME=?,PAT_CAREGIVER_CONTACT=? WHERE PAT_ID=?')
                ->execute([...$vals, $id]);
            log_action('PATIENT_UPDATE', "Patient #$id updated");
            flash('ok', 'Patient updated.');
        } else {
            $pdo->prepare('INSERT INTO patient (PAT_FNAME,PAT_MNAME,PAT_LNAME,PAT_BIRTHDATE,PAT_SEX,BRGY_ID,PAT_ADDRESS,PAT_CONTACT_NO,PAT_CAREGIVER_NAME,PAT_CAREGIVER_CONTACT) VALUES (?,?,?,?,?,?,?,?,?,?)')
                ->execute($vals);
            log_action('PATIENT_CREATE', 'Patient #' . $pdo->lastInsertId() . ' registered');
            flash('ok', 'Patient registered.');
        }
        redirect('patients.php');
    }
}
page_header($id ? 'Edit patient' : 'Register patient', 'patients.php');
?>
<div class="crumbs"><a href="patients.php">Patients</a><span>/</span><?= $id ? 'Edit Patient' : 'Register Patient' ?></div>
<h1><?= $id ? 'Edit Patient' : 'Register New Patient' ?></h1>
<p class="muted" data-stepline></p>
<?php foreach ($errors as $e): ?><div class="msg err"><?= h($e) ?></div><?php endforeach; ?>
<form method="post" class="card" data-validate data-wizard>
  <?= csrf_field() ?>
  <div class="stepper"><div class="step"><i>1</i>1. Basic Info</div><div class="step"><i>2</i>2. Barangay &amp; Address</div><div class="step"><i>3</i>3. Contact &amp; Caregiver</div></div>

  <section data-step data-title="Step 1 of 3: Patient Personal Information">
    <h2>Patient Personal Information</h2>
    <label>First Name <span class="req">*</span><input name="PAT_FNAME" required maxlength="50" placeholder="e.g., Juan" value="<?= h($f['PAT_FNAME']) ?>"></label>
    <label>Middle Name<input name="PAT_MNAME" maxlength="50" placeholder="e.g., Reyes" value="<?= h($f['PAT_MNAME']) ?>"></label>
    <label>Last Name <span class="req">*</span><input name="PAT_LNAME" required maxlength="50" placeholder="e.g., Dela Cruz" value="<?= h($f['PAT_LNAME']) ?>"></label>
    <div class="row2">
      <label>Birthdate <span class="req">*</span><input type="date" name="PAT_BIRTHDATE" required max="<?= date('Y-m-d') ?>" value="<?= h($f['PAT_BIRTHDATE']) ?>"></label>
      <label>Sex <span class="req">*</span><select name="PAT_SEX" required><option value="">--</option>
        <option value="M" <?= $f['PAT_SEX'] === 'M' ? 'selected' : '' ?>>Male</option>
        <option value="F" <?= $f['PAT_SEX'] === 'F' ? 'selected' : '' ?>>Female</option></select></label>
    </div>
    <p class="hint"><span class="req">*</span> Indicates required field. Please make sure details match the patient's official hospital record.</p>
  </section>

  <section data-step data-title="Step 2 of 3: Barangay &amp; Residential Address">
    <h2>Location &amp; Residential Address</h2>
    <div class="row2">
      <label>Barangay <span class="req">*</span><select name="BRGY_ID" required><option value="">-- choose --</option>
        <?php foreach ($brgys as $b): ?><option value="<?= $b['BRGY_ID'] ?>" <?= (string)$f['BRGY_ID'] === (string)$b['BRGY_ID'] ? 'selected' : '' ?>><?= h($b['BRGY_NAME']) ?></option><?php endforeach; ?>
      </select></label>
      <label>Full Address<textarea name="PAT_ADDRESS" rows="4" maxlength="150" placeholder="House No., Street, Purok/Sitio"><?= h($f['PAT_ADDRESS']) ?></textarea></label>
    </div>
    <p class="hint"><span class="req">*</span> Required. The barangay selected decides which Barangay Health Worker (BHW) is assigned for follow-up care.</p>
  </section>

  <section data-step data-title="Step 3 of 3: Contact &amp; Caregiver Information">
    <h2>Contact &amp; Caregiver Details</h2>
    <label>Patient Mobile <span class="req">*</span><span class="field"><?= icon('user') ?><input name="PAT_CONTACT_NO" required pattern="09[0-9]{9}" placeholder="09XXXXXXXXX" value="<?= h($f['PAT_CONTACT_NO']) ?>"></span></label>
    <label>Caregiver Name<span class="field"><?= icon('user') ?><input name="PAT_CAREGIVER_NAME" maxlength="100" placeholder="e.g., Sarah Dela Cruz" value="<?= h($f['PAT_CAREGIVER_NAME']) ?>"></span></label>
    <label>Caregiver Mobile<span class="field"><?= icon('user') ?><input name="PAT_CAREGIVER_CONTACT" pattern="09[0-9]{9}" placeholder="09XXXXXXXXX" value="<?= h($f['PAT_CAREGIVER_CONTACT']) ?>"></span></label>
    <label class="check"><input type="checkbox" required> I confirm all entered information is accurate and complete.</label>
    <p class="hint"><span class="req">*</span> Required. This contact information is used by the BHW to arrange home follow-up visits.</p>
  </section>

  <div class="step-actions">
    <a class="btn alt" href="patients.php" data-cancel>Cancel</a>
    <span data-nav>
      <button type="button" class="btn alt" data-back><?= icon('back') ?>Back</button>
      <button type="button" class="btn" data-next>Continue <?= icon('arrow') ?></button>
      <button type="submit" class="btn" data-submit><?= $id ? 'Save Changes' : 'Save Patient' ?> <?= icon('check') ?></button>
    </span>
  </div>
</form>
<?php page_footer();
