<?php
require_once __DIR__.'/config.php'; require_login();
$title='Consultations';
$action=$_GET['action']??'list';

if($_SERVER['REQUEST_METHOD']==='POST' && $action==='store'){
  // Table consultation existe déjà dans ta base: Id_con (PK), Id_Pat, Date_Cons (varchar), Heure, Type_Cons, poids, Prix, Observation
  // On calcule un Id_con si besoin (MAX+1) pour éviter soucis d'AUTO_INCREMENT
  $row=$pdo->query("SELECT COALESCE(MAX(Id_con),0)+1 nxt FROM consultation")->fetch(); $idc=(int)$row['nxt'];
  $st=$pdo->prepare("INSERT INTO consultation (Id_con, Id_Pat, Date_Cons, Heure, Type_Cons, poids, Prix, Observation) VALUES (?,?,?,?,?,?,?,?)");
  $st->execute([$idc,(int)$_POST['Id_Pat'], $_POST['Date_Cons'], $_POST['Heure'], $_POST['Type_Cons'], $_POST['poids'], $_POST['Prix'], $_POST['Observation']]);
  header("Location: ".url('/consultations.php?ok=1&Id_Pat='.(int)$_POST['Id_Pat'])); exit;
}

include __DIR__.'/inc/header.php';

if($action==='create'):
  $Id_Pat=(int)($_GET['Id_Pat'] ?? 0);
  $patients=$pdo->query("SELECT Id_pat, Nom_Pat, Prenom_Pat FROM patient ORDER BY Id_pat DESC LIMIT 500")->fetchAll();
?>
<div class="card shadow-sm p-3">
  <h5 class="mb-3">Ajouter une consultation</h5>
  <form method="post" action="<?= e(url('/consultations.php?action=store')) ?>">
    <div class="row g-3">
      <div class="col-md-4">
        <label class="form-label">Patient</label>
        <select name="Id_Pat" class="form-select" required>
          <option value="">Choisir...</option>
          <?php foreach($patients as $p): ?>
          <option value="<?= e($p['Id_pat']) ?>" <?= $Id_Pat==$p['Id_pat']?'selected':'' ?>><?= e($p['Id_pat'].' - '.$p['Nom_Pat'].' '.$p['Prenom_Pat']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3"><label class="form-label">Date de consultation</label><input name="Date_Cons" class="form-control" placeholder="YYYY-MM-DD" value="<?= e(date('Y-m-d')) ?>"></div>
      <div class="col-md-2"><label class="form-label">Heure</label><input name="Heure" class="form-control" placeholder="HH:MM"></div>
      <div class="col-md-3"><label class="form-label">Type</label><input name="Type_Cons" class="form-control"></div>
      <div class="col-md-2"><label class="form-label">Poids</label><input name="poids" class="form-control"></div>
      <div class="col-md-2"><label class="form-label">Prix</label><input name="Prix" class="form-control"></div>
      <div class="col-12"><label class="form-label">Remarques</label><textarea name="Observation" class="form-control" rows="5"></textarea></div>
    </div>
    <div class="mt-3 d-flex gap-2">
      <button class="btn btn-primary">Enregistrer</button>
      <a class="btn btn-outline-secondary" href="<?= e(url('/consultations.php')) ?>">Retour</a>
    </div>
  </form>
</div>
<?php else:
  $Id_Pat=(int)($_GET['Id_Pat'] ?? 0);
  $w=$Id_Pat>0 ? "WHERE c.Id_Pat=".$Id_Pat : "";
  $rows=$pdo->query("SELECT c.*, p.Nom_Pat, p.Prenom_Pat FROM consultation c LEFT JOIN patient p ON p.Id_pat=c.Id_Pat $w ORDER BY c.Id_con DESC LIMIT 500")->fetchAll();
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h3 class="m-0">Consultations</h3>
  <a class="btn btn-primary" href="<?= e(url('/consultations.php?action=create'.($Id_Pat>0?'&Id_Pat='.$Id_Pat:''))) ?>">Ajouter</a>
</div>
<?php if(!empty($_GET['ok'])): ?><div class="alert alert-success">Enregistré</div><?php endif; ?>
<div class="card shadow-sm">
  <div class="table-responsive">
    <table class="table table-striped m-0">
      <thead><tr><th>#</th><th>Date</th><th>Heure</th><th>Type</th><th>Poids</th><th>Prix</th><th>Remarques</th><th>Patient</th></tr></thead>
      <tbody>
        <?php foreach($rows as $r): ?>
        <tr>
          <td><?= e($r['Id_con']) ?></td><td><?= e($r['Date_Cons']) ?></td><td><?= e($r['Heure']) ?></td>
          <td><?= e($r['Type_Cons']) ?></td><td><?= e($r['poids']) ?></td><td><?= e($r['Prix']) ?></td>
          <td class="text-truncate" style="max-width:400px" title="<?= e($r['Observation']) ?>"><?= e($r['Observation']) ?></td>
          <td><?= e(($r['Nom_Pat']??'').' '.($r['Prenom_Pat']??'')) ?></td>
        </tr>
        <?php endforeach; if(!$rows): ?><tr><td colspan="8" class="text-center py-4 text-muted">Aucune donnée</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>
<?php include __DIR__.'/inc/footer.php'; ?>
