<?php
require_once 'includes/lib.php';
if (user()) redirect('dashboard.php');
$errors = [];
$in = ['fname' => '', 'lname' => '', 'email' => '', 'role' => 'Hospital Staff', 'fac_id' => '', 'brgy_id' => ''];
$facs = db()->query("SELECT FAC_ID,FAC_NAME,FAC_TYPE FROM facility WHERE FAC_STATUS='Active' ORDER BY FAC_NAME")->fetchAll();
$brgys = db()->query('SELECT BRGY_ID,BRGY_NAME FROM barangay ORDER BY BRGY_NAME')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($in as $k => $_) $in[$k] = trim($_POST[$k] ?? '');
    $pw = $_POST['password'] ?? '';
    if ($in['fname'] === '' || $in['lname'] === '') $errors[] = 'First and last name are required.';
    if (!filter_var($in['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid e-mail address.';
    if (!in_array($in['role'], ['Hospital Staff', 'BHW', 'RHU Nurse'], true)) $errors[] = 'Choose a role.';
    if (strlen($pw) < 8) $errors[] = 'Password must be at least 8 characters.';
    if ($pw !== ($_POST['password2'] ?? '')) $errors[] = 'Passwords do not match.';
    $facType = $in['role'] === 'Hospital Staff' ? 'Hospital' : 'RHU';
    $fac = null;
    foreach ($facs as $f) if ((string)$f['FAC_ID'] === $in['fac_id'] && $f['FAC_TYPE'] === $facType) $fac = $f;
    if (!$fac) $errors[] = "Choose your $facType.";
    if ($in['role'] === 'BHW' && !array_filter($brgys, fn($b) => (string)$b['BRGY_ID'] === $in['brgy_id'])) $errors[] = 'Choose your barangay.';
    if (!$errors) {
        $st = db()->prepare('SELECT 1 FROM user WHERE USER_EMAIL = ?'); $st->execute([$in['email']]);
        if ($st->fetch()) $errors[] = 'That e-mail is already registered.';
    }
    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO user (FAC_ID,USER_FNAME,USER_LNAME,USER_EMAIL,USER_PASSWORD,USER_ROLE,USER_STATUS) VALUES (?,?,?,?,?,?,\'Pending\')')
                ->execute([$fac['FAC_ID'], $in['fname'], $in['lname'], $in['email'], password_hash($pw, PASSWORD_BCRYPT), $in['role']]);
            if ($in['role'] === 'BHW') {
                $pdo->prepare('INSERT INTO bhw_assignment (USER_ID,BRGY_ID,BA_STATUS) VALUES (?,?,\'Inactive\')')
                    ->execute([$pdo->lastInsertId(), $in['brgy_id']]);
            }
            $pdo->commit();
        } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
        flash('ok', 'Registration submitted. You can log in once the administrator approves your account.');
        redirect('index.php');
    }
}
page_header('Register', '', true);
?>
<div class="auth-card wide">
  <div class="auth-logo"><img src="assets/img/logo.png" alt="ReBuhay"></div>
  <p class="auth-sub">Create Provider Account</p>
  <div class="msg info"><?= icon('info') ?>All registrations require Admin approval before login.</div>
  <?php foreach ($errors as $e): ?><div class="msg err"><?= h($e) ?></div><?php endforeach; ?>
  <form method="post" data-validate data-wizard>
    <?= csrf_field() ?>
    <div class="stepper"><div class="step"><i>1</i>1. Personal Info</div><div class="step"><i>2</i>2. Role &amp; Facility</div><div class="step"><i>3</i>3. Security</div></div>

    <section data-step>
      <label>First Name <span class="req">*</span><input name="fname" required maxlength="50" placeholder="e.g., Juan" value="<?= h($in['fname']) ?>"></label>
      <label>Last Name <span class="req">*</span><input name="lname" required maxlength="50" placeholder="e.g., Dela Cruz" value="<?= h($in['lname']) ?>"></label>
      <label>E-mail Address <span class="req">*</span><input type="email" name="email" required maxlength="100" placeholder="e.g., name@rebuhay.test" value="<?= h($in['email']) ?>"></label>
    </section>

    <section data-step>
      <label>Role <span class="req">*</span>
        <select name="role" id="role" required>
          <?php foreach (['Hospital Staff', 'BHW', 'RHU Nurse'] as $r): ?>
            <option <?= $in['role'] === $r ? 'selected' : '' ?>><?= h($r) ?></option>
          <?php endforeach; ?>
        </select></label>
      <label>Facility <span class="req">*</span> <span class="hint">(hospital for staff, RHU for BHW and nurse)</span>
        <select name="fac_id" required>
          <option value="">-- choose --</option>
          <?php foreach ($facs as $f): ?>
            <option value="<?= $f['FAC_ID'] ?>" data-type="<?= h($f['FAC_TYPE']) ?>" <?= $in['fac_id'] == $f['FAC_ID'] ? 'selected' : '' ?>><?= h($f['FAC_NAME']) ?> (<?= h($f['FAC_TYPE']) ?>)</option>
          <?php endforeach; ?>
        </select></label>
      <label id="brgyWrap">Barangay <span class="hint">(shown only for BHW)</span> <span class="req">*</span>
        <select name="brgy_id">
          <option value="">-- choose --</option>
          <?php foreach ($brgys as $b): ?>
            <option value="<?= $b['BRGY_ID'] ?>" <?= $in['brgy_id'] == $b['BRGY_ID'] ? 'selected' : '' ?>><?= h($b['BRGY_NAME']) ?></option>
          <?php endforeach; ?>
        </select></label>
    </section>

    <section data-step>
      <label>Password <span class="req">*</span>
        <span class="field"><input style="padding-left:12px" type="password" name="password" required minlength="8"><button type="button" class="eye" data-eye aria-label="Show password"><?= icon('eye') ?></button></span></label>
      <label>Confirm Password <span class="req">*</span>
        <span class="field"><input style="padding-left:12px" type="password" name="password2" required minlength="8"><button type="button" class="eye" data-eye aria-label="Show password"><?= icon('eye') ?></button></span></label>
      <p class="hint">Password must be at least 8 characters long.</p>
      <label class="check"><input type="checkbox" name="agree" value="1" required> I agree to follow patient privacy guidelines and system terms of use.</label>
    </section>

    <div class="step-actions">
      <a class="btn alt" href="index.php" data-cancel>Cancel</a>
      <span data-nav>
        <button type="button" class="btn alt" data-back><?= icon('back') ?>Back</button>
        <button type="button" class="btn" data-next>Continue <?= icon('arrow') ?></button>
        <button type="submit" class="btn" data-submit>Submit Registration <?= icon('check') ?></button>
      </span>
    </div>
  </form>
  <p class="auth-links">Already have an account? <a href="index.php">Log in</a></p>
</div>
<?php page_footer();
