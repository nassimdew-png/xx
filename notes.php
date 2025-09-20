<?php
require_once __DIR__.'/config.php'; require_login();
$title='Notes'; $action=$_GET['action']??'list';

// Table notes minimal si absente
try{ $pdo->exec("CREATE TABLE IF NOT EXISTS notes (id INT AUTO_INCREMENT PRIMARY KEY, Id_Pat INT NOT NULL, date DATETIME NOT NULL, body TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"); }catch(Throwable $e){}

if($_SERVER['REQUEST_METHOD']==='POST'){
  if($action==='store'){
    $st=$pdo->prepare("INSERT INTO notes (Id_Pat, date, body) VALUES (?,?,?)");
    $st->execute([(int)$_POST['Id_Pat'], date('Y-m-d H:i:s'), trim($_POST['body'])]);
    header("Location: ".url('/notes.php?ok=1&Id_Pat='.(int)$_POST['Id_Pat'])); exit;
  }
}
if($action==='delete'){ $id=(int)$_GET['id']; $pdo->prepare("DELETE FROM notes WHERE id=?")->execute([$id]); header("Location: ".url('/notes.php?del=1')); exit; }

include __DIR__.'/inc/header.php';

if($action==='create'):
  $Id_Pat=(int)($_GET['Id_Pat'] ?? 0);
  $patients=$pdo->query("SELECT Id_pat, Nom_Pat, Prenom_Pat FROM patient ORDER BY Id_pat DESC LIMIT 500")->fetchAll();
?>
<div class="card shadow-sm p-3">
  <h5 class="mb-3">Ajouter une note</h5>
  <form method="post" action="<?= e(url('/notes.php?action=store')) ?>">
    <div class="row g-3">
      <div class="col-md-4"><label class="form-label">Patient</label>
        <select name="Id_Pat" class="form-select" required>
          <option value="">Choisir...</option>
          <?php foreach($patients as $p): ?>
          <option value="<?= e($p['Id_pat']) ?>" <?= $Id_Pat==$p['Id_pat']?'selected':'' ?>><?= e($p['Id_pat'].' - '.$p['Nom_Pat'].' '.$p['Prenom_Pat']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12"><label class="form-label">Note</label><textarea name="body" class="form-control" rows="6" required></textarea></div>
    </div>
    <div class="mt-3 d-flex gap-2"><button class="btn btn-primary">Enregistrer</button><a class="btn btn-outline-secondary" href="<?= e(url('/notes.php')) ?>">Retour</a></div>
  </form>
</div>
<?php else:
  $Id_Pat=(int)($_GET['Id_Pat'] ?? 0);
  $w=$Id_Pat>0 ? "WHERE n.Id_Pat=".$Id_Pat : "";
  $rows=$pdo->query("SELECT n.*, p.Nom_Pat, p.Prenom_Pat FROM notes n LEFT JOIN patient p ON p.Id_pat=n.Id_Pat $w ORDER BY n.id DESC LIMIT 500")->fetchAll();
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h3 class="m-0">Notes</h3>
  <a class="btn btn-primary" href="<?= e(url('/notes.php?action=create'.($Id_Pat>0?'&Id_Pat='.$Id_Pat:''))) ?>">Ajouter</a>
</div>
<?php if(!empty($_GET['ok'])): ?><div class="alert alert-success">Enregistré</div><?php endif; ?>
<?php if(!empty($_GET['del'])): ?><div class="alert alert-warning">Supprimé</div><?php endif; ?>
<div class="card shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover m-0 align-middle">
      <thead><tr><th>#</th><th>Patient</th><th>Date</th><th>Note</th><th>Actions</th></tr></thead>
      <tbody>
        <?php foreach($rows as $r): ?>
        <tr>
          <td><?= e($r['id']) ?></td>
          <td><?= e(($r['Nom_Pat']??'').' '.($r['Prenom_Pat']??'')) ?></td>
          <td><?= e($r['date']) ?></td>
          <td class="text-truncate" style="max-width:400px" title="<?= e($r['body']) ?>"><?= e($r['body']) ?></td>
          <td class="text-nowrap"><a class="btn btn-sm btn-outline-danger" href="<?= e(url('/notes.php?action=delete&id='.$r['id'])) ?>" onclick="return confirm('Supprimer cette note ?')">Supprimer</a></td>
        </tr>
        <?php endforeach; if(!$rows): ?><tr><td colspan="5" class="text-center py-4 text-muted">Aucune donnée</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>
<?php include __DIR__.'/inc/footer.php'; ?>
