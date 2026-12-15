<?php
// DISPLAY: discharge list with search, date range, risk filter and pages.
require_once 'includes/lib.php';
$u = require_login(['Hospital Staff', 'RHU Nurse', 'Admin']);
[$scope, $sp] = patient_scope($u);

$q = trim($_GET['q'] ?? '');
$risk = in_array($_GET['risk'] ?? '', ['Low', 'Medium', 'High'], true) ? $_GET['risk'] : '';
$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : '';
$to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '') ? $_GET['to'] : '';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;

$from_sql = "FROM discharge_record d JOIN patient p ON p.PAT_ID=d.PAT_ID JOIN barangay b ON b.BRGY_ID=p.BRGY_ID
  LEFT JOIN risk_assessment ra ON ra.DISCH_ID=d.DISCH_ID
  LEFT JOIN patient_assignment pa ON pa.DISCH_ID=d.DISCH_ID AND pa.PA_IS_CURRENT='Y'
  LEFT JOIN user bu ON bu.USER_ID=pa.USER_ID";
$where = $scope; $params = $sp;
if ($q !== '') {
    $where .= " AND (p.PAT_FNAME LIKE ? OR p.PAT_LNAME LIKE ? OR b.BRGY_NAME LIKE ? OR bu.USER_FNAME LIKE ? OR bu.USER_LNAME LIKE ?)";
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%", "%$q%");
}
if ($risk) { $where .= ' AND ra.RISK_FINAL_LEVEL = ?'; $params[] = $risk; }
if ($from) { $where .= ' AND d.DISCH_DATE >= ?'; $params[] = $from; }
if ($to) { $where .= ' AND d.DISCH_DATE <= ?'; $params[] = $to; }

$cnt = db()->prepare("SELECT COUNT(*) $from_sql WHERE $where"); $cnt->execute($params);
$total = (int)$cnt->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);

$st = db()->prepare("SELECT d.DISCH_ID,d.DISCH_DATE,d.DISCH_DIAGNOSIS,d.DISCH_STATUS,p.PAT_FNAME,p.PAT_LNAME,b.BRGY_NAME,ra.RISK_FINAL_LEVEL,
    CONCAT(bu.USER_FNAME,' ',bu.USER_LNAME) AS bhw,
    (SELECT MIN(v.VISIT_DUE_DATE) FROM visit v WHERE v.PA_ID=pa.PA_ID AND v.VISIT_STATUS='Scheduled') AS next_due
  $from_sql WHERE $where ORDER BY d.DISCH_DATE DESC, d.DISCH_ID DESC LIMIT $perPage OFFSET " . (($page - 1) * $perPage));
$st->execute($params);
$rows = $st->fetchAll();
$qs = fn(int $p) => '?' . http_build_query(['q' => $q, 'risk' => $risk, 'from' => $from, 'to' => $to, 'page' => $p]);

page_header('Discharges', 'discharges.php');
?>
<div class="bar"><h1>Discharges Directory</h1>
  <div><a class="btn outline" href="export.php"><?= icon('download') ?>Export CSV</a>
  <?php if ($u['role'] === 'Hospital Staff'): ?><a class="btn" href="discharge_form.php"><?= icon('plus') ?>New Discharge</a><?php endif; ?></div></div>
<form class="filters" method="get">
  <label class="grow">Search <span class="field"><?= icon('search') ?><input name="q" placeholder="Search patient, barangay, or BHW..." value="<?= h($q) ?>"></span></label>
  <label>From <input type="date" name="from" value="<?= h($from) ?>"></label>
  <label>To <input type="date" name="to" value="<?= h($to) ?>"></label>
  <label>Risk Level <select name="risk"><option value="">All Risks</option>
    <?php foreach (['High', 'Medium', 'Low'] as $l): ?><option <?= $risk === $l ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
  <button class="btn alt">Apply</button>
</form>
<div class="tablewrap"><table>
  <thead><tr><th>Date</th><th>Patient</th><th>Barangay</th><th>Diagnosis</th><th>Risk</th><th>BHW</th><th>Next Visit</th><th>Status</th><th>Actions</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): $overdue = $r['next_due'] && $r['next_due'] < date('Y-m-d'); ?>
    <tr>
      <td><?= h($r['DISCH_DATE']) ?></td>
      <td><?= h($r['PAT_FNAME'] . ' ' . $r['PAT_LNAME']) ?></td>
      <td><?= h($r['BRGY_NAME']) ?></td>
      <td><?= h($r['DISCH_DIAGNOSIS']) ?></td>
      <td><span class="pill <?= strtolower($r['RISK_FINAL_LEVEL'] ?? '') ?>"><?= h($r['RISK_FINAL_LEVEL']) ?></span></td>
      <td><?= h($r['bhw'] ?: '-') ?></td>
      <td><?= h($r['next_due'] ?: '-') ?> <?= $overdue ? '<br><span class="pill solid">Overdue</span>' : '' ?></td>
      <td><?= h($r['DISCH_STATUS']) ?></td>
      <td class="actions"><a class="btn outline small" href="discharge_view.php?id=<?= $r['DISCH_ID'] ?>">Open</a></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="9" class="muted">No discharge records found.</td></tr><?php endif; ?>
  </tbody>
</table></div>
<div class="pager">
  <span>Showing <?= $total ? (($page - 1) * $perPage + 1) . '-' . min($total, $page * $perPage) : 0 ?> of <?= $total ?> discharges</span>
  <?php if ($page > 1): ?><a href="<?= $qs($page - 1) ?>">Previous</a><?php endif; ?>
  <?php for ($i = 1; $i <= $pages; $i++): ?><?= $i === $page ? "<b>$i</b>" : '<a href="' . $qs($i) . "\">$i</a>" ?><?php endfor; ?>
  <?php if ($page < $pages): ?><a href="<?= $qs($page + 1) ?>">Next</a><?php endif; ?>
</div>
<?php page_footer();
