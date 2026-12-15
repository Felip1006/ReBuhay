<?php
require_once 'includes/lib.php';
if (user()) redirect('dashboard.php');
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim($_POST['email'] ?? '');
    // 1. Find the user by e-mail. The ? is a placeholder (prepared statement) so typed text can never act as SQL.
    $st = db()->prepare('SELECT u.*, f.FAC_NAME FROM user u LEFT JOIN facility f ON f.FAC_ID = u.FAC_ID WHERE u.USER_EMAIL = ?');
    $st->execute([$email]);
    $row = $st->fetch();
    // 2. Compare the typed password with the stored bcrypt hash, then check the account is approved.
    if (!$row || !password_verify($_POST['password'] ?? '', $row['USER_PASSWORD'])) {
        $error = 'Wrong e-mail or password.';
    } elseif ($row['USER_STATUS'] === 'Pending') {
        $error = 'Your account is still waiting for the administrator\'s approval.';
    } elseif ($row['USER_STATUS'] !== 'Active') {
        $error = 'This account is ' . strtolower($row['USER_STATUS']) . '. Contact the administrator.';
    } else {
        // 3. Remember the user in the session so the other pages know who is logged in.
        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => (int)$row['USER_ID'], 'name' => $row['USER_FNAME'] . ' ' . $row['USER_LNAME'],
            'role' => $row['USER_ROLE'], 'fac_name' => $row['FAC_NAME'], 'fac_id' => $row['FAC_ID'] ? (int)$row['FAC_ID'] : null];
        db()->prepare('UPDATE user SET USER_LAST_LOGIN = NOW() WHERE USER_ID = ?')->execute([$row['USER_ID']]);
        log_action('LOGIN', 'User logged in');
        redirect('dashboard.php');
    }
}
page_header('Login', '', true);
?>
<div class="auth-card">
  <div class="auth-logo"><img src="assets/img/logo.png" alt="ReBuhay"></div>
  <h1>Sign In</h1>
  <p class="auth-sub">Access your ReBuhay account</p>
  <?php if ($error): ?><div class="msg err"><?= h($error) ?></div><?php endif; ?>
  <form method="post" data-validate>
    <?= csrf_field() ?>
    <label>E-mail
      <span class="field"><?= icon('mail') ?><input type="email" name="email" required placeholder="name@example.com" value="<?= h($_POST['email'] ?? '') ?>"></span></label>
    <label>Password
      <span class="field"><?= icon('lock') ?><input type="password" name="password" required placeholder="Your password">
        <button type="button" class="eye" data-eye aria-label="Show password"><?= icon('eye') ?></button></span></label>
    <button class="btn block" type="submit">Sign In</button>
  </form>
  <p class="auth-links">Don't have an account? <a href="register.php">Register</a></p>
</div>
<?php page_footer();
