<?php
require_once 'includes/lib.php';
$u = require_login();
$pdo = db();

// DELETE interface (Hospital Staff only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    csrf_check();
    require_login(['Hospital Staff']);
    $id = (int)($_POST['pat_id'] ?? 0);
    $c = $pdo->prepare('SELECT COUNT(*) FROM discharge_record WHERE PAT_ID = ?'); $c->execute([$id]);
    if ($c->fetchColumn() > 0) {
        flash('err', 'This patient has discharge records and cannot be deleted. Records of care must be kept.');
    } else {
        $pdo->prepare('DELETE FROM patient WHERE PAT_ID = ?')->execute([$id]);
        log_action('PATIENT_DELETE', "Patient #$id deleted");
        flash('ok', 'Patient deleted.');
    }
    redirect('patients.php');
}

// DISPLAY interface: read patients from MySQL and show them in a table (search, barangay filter, pages).
$q = trim($_GET['q'] ?? '');
$brgyFilter = (int)($_GET['brgy'] ?? 0);
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;
[$scope, $sp] = patient_scope($u);
$where = "$scope";
$params = $sp;
if ($q !== '') {
    $where .= ' AND (p.PAT_FNAME LIKE ? OR p.PAT_LNAME LIKE ? OR b.BRGY_NAME LIKE ?)';
    $params = array_merge($params, ["%$q%", "%$q%", "%$q%"]);
}
if ($brgyFilter) { $where .= ' AND p.BRGY_ID = ?'; $params[] = $brgyFilter; }

$cnt = $pdo->prepare("SELECT COUNT(*) FROM patient p JOIN barangay b ON b.BRGY_ID=p.BRGY_ID WHERE $where");
$cnt->execute($params);
$total = (int)$cnt->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);

$st = $pdo->prepare("SELECT p.*, b.BRGY_NAME,
          (SELECT COUNT(*) FROM discharge_record d WHERE d.PAT_ID=p.PAT_ID) AS n_disch,
          (SELECT MAX(d2.DISCH_ID) FROM discharge_record d2 WHERE d2.PAT_ID=p.PAT_ID) AS last_disch
        FROM patient p JOIN barangay b ON b.BRGY_ID=p.BRGY_ID WHERE $where
        ORDER BY p.PAT_LNAME, p.PAT_FNAME LIMIT $perPage OFFSET " . (($page - 1) * $perPage));
$st->execute($params);
$rows = $st->fetchAll();
$brgyList = $pdo->query('SELECT BRGY_ID,BRGY_NAME FROM barangay ORDER BY BRGY_NAME')->fetchAll();
$canEdit = $u['role'] === 'Hospital Staff';
$qs = fn(int $p) => '?' . http_build_query(['q' => $q, 'brgy' => $brgyFilter ?: '', 'page' => $p]);

page_header('Patients', 'patients.php');
?>
<div class="bar">
  <div><h1><?= $u['role'] === 'BHW' ? 'My Patients' : 'Patients Directory' ?></h1></div>
  <?php if ($canEdit): ?><a class="btn" href="patient_form.php"><?= icon('plus') ?>Register Patient</a><?php endif; ?>
</div>
<form class="filters" method="get">
  <label class="field" style="margin:0"><?= icon('search') ?><input name="q" placeholder="Search by patient name or barangay..." value="<?= h($q) ?>"></label>
  <select name="brgy" onchange="this.form.submit()">
    <option value="">All Barangays</option>
    <?php foreach ($brgyList as $b): ?><option value="<?= $b['BRGY_ID'] ?>" <?= $brgyFilter === (int)$b['BRGY_ID'] ? 'selected' : '' ?>><?= h($b['BRGY_NAME']) ?></option><?php endforeach; ?>
  </select>
  <button class="btn alt">Search</button>
</form>
<div class="tablewrap"><table>
  <thead><tr><th>Patient Name</th><th>Age / Sex</th><th>Barangay</th><th>Contact</th><th>Caregiver</th><th>Discharges</th><th>Actions</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><?= h($r['PAT_FNAME'] . ' ' . ($r['PAT_MNAME'] ? substr($r['PAT_MNAME'], 0, 1) . '. ' : '') . $r['PAT_LNAME']) ?></td>
      <td><?= age($r['PAT_BIRTHDATE']) ?> / <?= h($r['PAT_SEX']) ?></td>
      <td><?= h($r['BRGY_NAME']) ?></td>
      <td><?= h($r['PAT_CONTACT_NO']) ?></td>
      <td><?= h($r['PAT_CAREGIVER_NAME'] ?: '-') ?></td>
      <td><?= (int)$r['n_disch'] ?: '<span class="muted">None</span>' ?></td>
      <td class="actions">
        <?php if ($canEdit): ?>
          <a class="btn alt small" href="patient_form.php?id=<?= $r['PAT_ID'] ?>"><?= icon('pencil') ?>Edit</a>
          <a class="btn alt small" href="discharge_form.php?pat_id=<?= $r['PAT_ID'] ?>"><?= icon('logout') ?>Discharge</a>
          <form method="post" data-confirm="Delete <?= h($r['PAT_FNAME'] . ' ' . $r['PAT_LNAME']) ?>? This cannot be undone.">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="pat_id" value="<?= $r['PAT_ID'] ?>">
            <button class="link danger"><?= icon('trash') ?>Delete</button>
          </form>
        <?php elseif ($r['last_disch']): ?>
          <a class="btn alt small" href="discharge_view.php?id=<?= (int)$r['last_disch'] ?>"><?= icon('eye') ?>View Record</a>
        <?php else: ?><span class="muted">-</span>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="7" class="muted">No patients found.</td></tr><?php endif; ?>
  </tbody>
</table></div>
<div class="pager">
  <span>Showing <?= $total ? (($page - 1) * $perPage + 1) . '-' . min($total, $page * $perPage) : 0 ?> of <?= $total ?> patients</span>
  <?php if ($page > 1): ?><a href="<?= $qs($page - 1) ?>">Previous</a><?php endif; ?>
  <?php for ($i = 1; $i <= $pages; $i++): ?><?= $i === $page ? "<b>$i</b>" : '<a href="' . $qs($i) . "\">$i</a>" ?><?php endfor; ?>
  <?php if ($page < $pages): ?><a href="<?= $qs($page + 1) ?>">Next</a><?php endif; ?>
</div>
<?php page_footer();
