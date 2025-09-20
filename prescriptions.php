<?php
require_once __DIR__.'/config.php'; require_login();
$title='Ordonnances';

function detect_prescriptions_fk(PDO $pdo) {
  try{ $pdo->exec("CREATE TABLE IF NOT EXISTS prescriptions(id INT AUTO_INCREMENT PRIMARY KEY, Id_Pat INT NOT NULL, date DATE NOT NULL, body TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"); }catch(Throwable $e){}
  $c=['Id_Pat','id_pat','patient_id','patientId']; foreach($c as $x){ $q=$pdo->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='prescriptions' AND COLUMN_NAME=?"); $q->execute([$x]); if($q->fetchColumn()) return $x; } return 'Id_Pat';
}
$fk = detect_prescriptions_fk($pdo);

$action=$_GET['action']??'list';

if($_SERVER['REQUEST_METHOD']==='POST' && $action==='store'){
  $pid=(int)($_POST['Id_Pat'] ?? $_POST['id_pat'] ?? $_POST['patient_id'] ?? $_POST['patientId'] ?? 0);
  $date=$_POST['date'] ?? date('Y-m-d');
  $body=trim($_POST['body'] ?? '');
  if($pid<=0 || $body===''){ header("Location: ".url('/prescriptions.php?err=1')); exit; }
  $st=$pdo->prepare("INSERT INTO prescriptions (`$fk`,`date`,`body`) VALUES (?,?,?)");
  $st->execute([$pid,$date,$body]);
  header("Location: ".url('/prescriptions.php?ok=1&Id_Pat='.$pid)); exit;
}

include __DIR__.'/inc/header.php';

if($action==='create'):
  $Id_Pat=(int)($_GET['Id_Pat'] ?? 0);
  $patients=$pdo->query("SELECT Id_pat, Nom_Pat, Prenom_Pat FROM patient ORDER BY Id_pat DESC LIMIT 500")->fetchAll();
?>
<div class="card shadow-sm p-3">
  <h5 class="mb-3">Nouvelle ordonnance</h5>
  <form method="post" action="<?= e(url('/prescriptions.php?action=store')) ?>">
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
      <div class="col-md-3">
        <label class="form-label">Date</label>
        <input type="date" name="date" class="form-control" value="<?= e(date('Y-m-d')) ?>" required>
      </div>
      <div class="col-12">
        <label class="form-label">Contenu de l’ordonnance</label>
        <textarea name="body" class="form-control" rows="8" required></textarea>
      </div>
    </div>
    <div class="mt-3 d-flex gap-2">
      <button class="btn btn-primary">Enregistrer</button>
      <a class="btn btn-outline-secondary" href="<?= e(url('/prescriptions.php')) ?>">Retour</a>
    </div>
  </form>
</div>
<?php else:
  $q=trim($_GET['q']??''); $Id_Pat=(int)($_GET['Id_Pat'] ?? 0);
  $date_from=$_GET['date_from'] ?? ''; $date_to=$_GET['date_to'] ?? ''; $contains=trim($_GET['contains'] ?? '');
  $sql="SELECT pr.*, p.Nom_Pat, p.Prenom_Pat FROM prescriptions pr LEFT JOIN patient p ON p.Id_pat = pr.`$fk`";
  $w=[]; $par=[];
  if($Id_Pat>0){ $w[]="pr.`$fk`=?"; $par[]=$Id_Pat; }
  if($q!==''){ $w[]="(p.Nom_Pat LIKE ? OR p.Prenom_Pat LIKE ? OR CONCAT(p.Nom_Pat,' ',p.Prenom_Pat) LIKE ?)"; $par+=["%$q%","%$q%","%$q%"]; }
  if($date_from!==''){ $w[]="pr.`date` >= ?"; $par[]=$date_from; }
  if($date_to!==''){ $w[]="pr.`date` <= ?"; $par[]=$date_to; }
  if($contains!==''){ $w[]="pr.`body` LIKE ?"; $par[]="%$contains%"; }
  if($w){ $sql.=" WHERE ".implode(" AND ",$w); }
  $sql.=" ORDER BY pr.id DESC LIMIT 500"; $st=$pdo->prepare($sql); $st->execute($par); $rows=$st->fetchAll();
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h3 class="m-0">Ordonnances</h3>
  <div class="d-flex gap-2">
    <a class="btn btn-primary" href="<?= e(url('/prescriptions.php?action=create'.($Id_Pat>0?'&Id_Pat='.$Id_Pat:''))) ?>">Nouvelle ordonnance</a>
  </div>
</div>
<?php if(!empty($_GET['ok'])): ?><div class="alert alert-success">Enregistré</div><?php endif; ?>
<?php if(!empty($_GET['err'])): ?><div class="alert alert-warning">Veuillez choisir le patient et saisir le contenu</div><?php endif; ?>

<div class="card shadow-sm p-3 mb-3">
  <form class="row g-2">
    <input type="hidden" name="action" value="list">
    <div class="col-md-3"><label class="form-label">Recherche par nom</label><input class="form-control" name="q" value="<?= e($q) ?>"></div>
    <div class="col-md-2"><label class="form-label">De date</label><input type="date" class="form-control" name="date_from" value="<?= e($date_from) ?>"></div>
    <div class="col-md-2"><label class="form-label">À date</label><input type="date" class="form-control" name="date_to" value="<?= e($date_to) ?>"></div>
    <div class="col-md-3"><label class="form-label">Contient</label><input class="form-control" name="contains" value="<?= e($contains) ?>"></div>
    <div class="col-md-2 d-flex align-items-end"><button class="btn btn-outline-secondary w-100">Rechercher</button></div>
  </form>
</div>

<div class="card shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover m-0 align-middle">
      <thead><tr><th>#</th><th>Patient</th><th>Date</th><th>Afficher</th></tr></thead>
      <tbody>
        <?php foreach($rows as $r): ?>
        <tr>
          <td><?= e($r['id']) ?></td>
          <td><?= e(($r['Nom_Pat']??'').' '.($r['Prenom_Pat']??'')) ?></td>
          <td><?= e($r['date']) ?></td>
          <td><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('/prescription_view.php?id='.$r['id'])) ?>" target="_blank">Imprimer</a></td>
        </tr>
        <?php endforeach; if(!$rows): ?>
        <tr><td colspan="4" class="text-center py-4 text-muted">Aucun résultat</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>
<?php include __DIR__.'/inc/footer.php'; ?>
