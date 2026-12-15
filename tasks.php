<?php
// BHW daily task list, sorted by risk level then due date. Printable.
require_once 'includes/lib.php';
$u = require_login(['BHW']);
$st = db()->prepare("SELECT v.VISIT_ID,v.VISIT_DUE_DATE,p.PAT_FNAME,p.PAT_LNAME,p.PAT_ADDRESS,p.PAT_CONTACT_NO,b.BRGY_NAME,d.DISCH_ID,d.DISCH_DIAGNOSIS,ra.RISK_FINAL_LEVEL
  FROM visit v JOIN patient_assignment pa ON pa.PA_ID=v.PA_ID JOIN discharge_record d ON d.DISCH_ID=pa.DISCH_ID
  JOIN patient p ON p.PAT_ID=d.PAT_ID JOIN barangay b ON b.BRGY_ID=p.BRGY_ID JOIN risk_assessment ra ON ra.DISCH_ID=d.DISCH_ID
  WHERE pa.USER_ID=? AND pa.PA_IS_CURRENT='Y' AND v.VISIT_STATUS='Scheduled'
  ORDER BY FIELD(ra.RISK_FINAL_LEVEL,'High','Medium','Low'), v.VISIT_DUE_DATE");
$st->execute([$u['id']]);
$rows = $st->fetchAll();
// Bucket each visit for the tabs: overdue, today, this week (next 7 days)
$today = date('Y-m-d'); $week = date('Y-m-d', strtotime('+7 days'));
$count = ['overdue' => 0, 'today' => 0, 'week' => 0];
foreach ($rows as &$r) {
    $d = $r['VISIT_DUE_DATE'];
    $r['buckets'] = ['all'];
    if ($d < $today) { $r['buckets'][] = 'overdue'; $count['overdue']++; }
    elseif ($d === $today) { $r['buckets'][] = 'today'; $count['today']++; }
    if ($d >= $today && $d <= $week) { $r['buckets'][] = 'week'; $count['week']++; }
}
unset($r);
page_header('My visits', 'tasks.php');
?>
<div class="bar"><div><h1>My Scheduled Visits</h1><span class="muted">Tasks sorted by risk level (High to Low), then by due date</span></div>
  <button class="btn outline noprint" onclick="window.print()"><?= icon('print') ?>Print Visit List</button></div>
<div class="tabs noprint" data-tabs>
  <button type="button" class="on" data-tab="all">All Due (<?= count($rows) ?>)</button>
  <button type="button" data-tab="overdue">Overdue (<?= $count['overdue'] ?>)</button>
  <button type="button" data-tab="today">Today (<?= $count['today'] ?>)</button>
  <button type="button" data-tab="week">This Week (<?= $count['week'] ?>)</button>
</div>
<div class="tablewrap"><table>
  <thead><tr><th>Risk</th><th>Due</th><th>Patient</th><th>Address</th><th>Contact</th><th>Diagnosis</th><th class="noprint">Plan</th><th class="noprint">Action</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): $late = $r['VISIT_DUE_DATE'] < $today; ?>
    <tr data-buckets="<?= h(implode(' ', $r['buckets'])) ?>">
      <td><span class="pill <?= strtolower($r['RISK_FINAL_LEVEL']) ?>"><?= h($r['RISK_FINAL_LEVEL']) ?></span></td>
      <td><?= h($r['VISIT_DUE_DATE']) ?> <?= $late ? '<br><span class="pill solid">Overdue</span>' : '' ?></td>
      <td><?= h($r['PAT_FNAME'] . ' ' . $r['PAT_LNAME']) ?></td>
      <td><?= h($r['PAT_ADDRESS'] ?: $r['BRGY_NAME']) ?></td>
      <td><?= h($r['PAT_CONTACT_NO']) ?></td>
      <td><?= h($r['DISCH_DIAGNOSIS']) ?></td>
      <td class="noprint"><a href="discharge_view.php?id=<?= $r['DISCH_ID'] ?>">View Plan</a></td>
      <td class="noprint"><a class="btn small" href="visit_form.php?id=<?= $r['VISIT_ID'] ?>">Encode Visit</a></td>
    </tr>
  <?php endforeach; ?>
  <tr data-empty class="<?= $rows ? 'hidden' : '' ?>"><td colspan="8" class="muted">No visits in this list.</td></tr>
  </tbody>
</table></div>
<?php page_footer();
