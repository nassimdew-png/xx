<?php
require_once __DIR__.'/config.php'; require_login();
$id=(int)($_GET['id'] ?? 0);
function detect_fk(PDO $pdo){ $c=['Id_Pat','id_pat','patient_id','patientId']; foreach($c as $x){ $q=$pdo->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='prescriptions' AND COLUMN_NAME=?"); $q->execute([$x]); if($q->fetchColumn()) return $x; } return 'Id_Pat'; }
$fk = detect_fk($pdo);
$st=$pdo->prepare("SELECT pr.*, p.Nom_Pat, p.Prenom_Pat FROM prescriptions pr LEFT JOIN patient p ON p.Id_pat=pr.`$fk` WHERE pr.id=?"); $st->execute([$id]); $r=$st->fetch();
if(!$r){ die('Non trouvé'); }
?>
<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><title>Ordonnance #<?= e($r['id']) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>@media print { @page{margin:10mm} .no-print{display:none} }</style></head>
<body class="p-4">
<div class="no-print mb-3">
  <a class="btn btn-secondary" href="<?= e(url('/prescriptions.php?Id_Pat='.$r['$fk']??'')) ?>">Retour</a>
  <button class="btn btn-primary" onclick="window.print()">Imprimer</button>
</div>
<div class="border rounded p-4 bg-white">
  <div class="d-flex justify-content-between">
    <div><h4>Ordonnance</h4><div class="text-muted small">Date : <?= e($r['date']) ?></div></div>
    <div>Patient : <strong><?= e(($r['Nom_Pat']??'').' '.($r['Prenom_Pat']??'')) ?></strong></div>
  </div><hr>
  <pre style="white-space:pre-wrap; font-size:1.1rem; line-height:1.8;"><?= e($r['body']) ?></pre>
</div>
</body></html>
