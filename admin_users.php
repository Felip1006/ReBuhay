<?php
// Administrator: approve/reject registrations, activate/deactivate accounts.
require_once 'includes/lib.php';
$u = require_login(['Admin']);
$pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $uid = (int)($_POST['user_id'] ?? 0);
    $act = $_POST['action'] ?? '';
    if ($uid === $u['id']) { flash('err', 'You cannot change your own account.'); redirect('admin_users.php'); }
    $pdo->beginTransaction();
    if ($act === 'approve') {
        $pdo->prepare("UPDATE user SET USER_STATUS='Active',USER_APPROVED_BY=?,USER_APPROVED_AT=NOW(),USER_REJECT_REASON=NULL WHERE USER_ID=? AND USER_STATUS IN ('Pending','Deactivated','Rejected')")->execute([$u['id'], $uid]);
        $pdo->prepare("UPDATE bhw_assignment SET BA_STATUS='Active' WHERE USER_ID=?")->execute([$uid]);
    } elseif ($act === 'reject') {
        $reason = trim($_POST['reason'] ?? '') ?: 'Not approved';
        $pdo->prepare("UPDATE user SET USER_STATUS='Rejected',USER_APPROVED_BY=?,USER_APPROVED_AT=NOW(),USER_REJECT_REASON=? WHERE USER_ID=? AND USER_STATUS='Pending'")->execute([$u['id'], $reason, $uid]);
    } elseif ($act === 'deactivate') {
        $pdo->prepare("UPDATE user SET USER_STATUS='Deactivated' WHERE USER_ID=? AND USER_STATUS='Active'")->execute([$uid]);
        $pdo->prepare("UPDATE bhw_assignment SET BA_STATUS='Inactive' WHERE USER_ID=?")->execute([$uid]);
    }
    $pdo->commit();
    log_action('USER_' . strtoupper($act), "User #$uid");
    flash('ok', 'Account updated.');
    redirect('admin_users.php');
}
$rows = $pdo->query("SELECT u.*, f.FAC_NAME, (SELECT GROUP_CONCAT(b.BRGY_NAME SEPARATOR ', ') FROM bhw_assignment ba JOIN barangay b ON b.BRGY_ID=ba.BRGY_ID WHERE ba.USER_ID=u.USER_ID) brgys
  FROM user u LEFT JOIN facility f ON f.FAC_ID=u.FAC_ID ORDER BY FIELD(u.USER_STATUS,'Pending','Active','Deactivated','Rejected'), u.USER_CREATED_AT DESC")->fetchAll();
$stats = ['Total Users' => count($rows), 'Pending Approval' => 0, 'Active' => 0, 'Deactivated' => 0];
foreach ($rows as $r) {
    if ($r['USER_STATUS'] === 'Pending') $stats['Pending Approval']++;
    if ($r['USER_STATUS'] === 'Active') $stats['Active']++;
    if ($r['USER_STATUS'] === 'Deactivated') $stats['Deactivated']++;
}
page_header('Users', 'admin_users.php');
?>
<h1>User Accounts Management</h1>
<p class="muted">Approve, reject, deactivate or reactivate healthcare provider accounts</p>
<div class="cards">
  <?php foreach ($stats as $label => $n): ?><div class="stat"><span><?= h($label) ?></span><b><?= $n ?></b></div><?php endforeach; ?>
</div>
<div class="filters"><label class="field" style="margin:0;max-width:none"><?= icon('search') ?><input data-filter="usersTable" placeholder="Search users by name, e-mail, role, facility..."></label></div>
<div class="tablewrap"><table id="usersTable">
  <thead><tr><th>Name</th><th>E-mail</th><th>Role</th><th>Facility / Barangay</th><th>Status</th><th>Actions</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><?= h($r['USER_FNAME'] . ' ' . $r['USER_LNAME']) ?></td><td><?= h($r['USER_EMAIL']) ?></td><td><?= h($r['USER_ROLE']) ?></td>
      <td><?= h(trim(($r['FAC_NAME'] ?? '') . ($r['brgys'] ? ' / ' . $r['brgys'] : ''))) ?></td>
      <td><span class="pill <?= $r['USER_STATUS'] === 'Active' ? 'low' : ($r['USER_STATUS'] === 'Pending' ? 'medium' : ($r['USER_STATUS'] === 'Rejected' ? 'high' : '')) ?>"><?= h($r['USER_STATUS']) ?></span></td>
      <td class="actions">
        <?php if ($r['USER_ID'] != $u['id']): ?>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= $r['USER_ID'] ?>">
          <?php if ($r['USER_STATUS'] === 'Pending'): ?>
            <button name="action" value="approve" class="btn small ok">Approve</button>
            <button name="action" value="reject" class="btn small danger">Reject</button>
          <?php elseif ($r['USER_STATUS'] === 'Active'): ?>
            <button name="action" value="deactivate" class="btn small alt">Deactivate</button>
          <?php else: ?>
            <button name="action" value="approve" class="btn small alt">Reactivate</button>
          <?php endif; ?>
        </form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php page_footer();
