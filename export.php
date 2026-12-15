<?php
// CSV export of the discharge/follow-up list (RHU reports). Scoped by role.
require_once 'includes/lib.php';
$u = require_login(['Hospital Staff', 'RHU Nurse', 'Admin']);
[$scope, $sp] = patient_scope($u);
$st = db()->prepare("SELECT d.DISCH_ID,d.DISCH_DATE,p.PAT_LNAME,p.PAT_FNAME,b.BRGY_NAME,d.DISCH_DIAGNOSIS,ra.RISK_FINAL_LEVEL,d.DISCH_STATUS,
    (SELECT COUNT(*) FROM visit v JOIN patient_assignment x ON x.PA_ID=v.PA_ID WHERE x.DISCH_ID=d.DISCH_ID AND v.VISIT_STATUS='Completed') visits_done,
    (SELECT COUNT(*) FROM readmission r WHERE r.DISCH_ID=d.DISCH_ID) readmissions
  FROM discharge_record d JOIN patient p ON p.PAT_ID=d.PAT_ID JOIN barangay b ON b.BRGY_ID=p.BRGY_ID
  LEFT JOIN risk_assessment ra ON ra.DISCH_ID=d.DISCH_ID WHERE $scope ORDER BY d.DISCH_DATE DESC");
$st->execute($sp);
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="rebuhay_discharges_' . date('Ymd') . '.csv"');
$out = fopen('php://output', 'w');
fputcsv($out, ['Discharge ID', 'Discharge date', 'Last name', 'First name', 'Barangay', 'Diagnosis', 'Risk level', 'Status', 'Visits done', 'Readmissions']);
foreach ($st as $r) {
    // Prefix cells that could be read as spreadsheet formulas.
    foreach ($r as $k => $v) if (is_string($v) && preg_match('/^[=+\-@]/', $v)) $r[$k] = "'" . $v;
    fputcsv($out, array_values($r));
}
log_action('CSV_EXPORT', 'Discharge list exported');
