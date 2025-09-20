<?php
require_once __DIR__.'/config.php'; require_login();
$title='Médicaments'; $action=$_GET['action']??'list';

if($_SERVER['REQUEST_METHOD']==='POST'){
  if($action==='store'){
    $st=$pdo->prepare("INSERT INTO medicament (Nom_Med, Description) VALUES (?,?)");
    $st->execute([trim($_POST['Nom_Med']), trim($_POST['Description'])]);
    header("Location: ".url('/medicines.php?ok=1')); exit;
  }
  if($action==='update'){
    $id=(int)$_GET['id']; $st=$pdo->prepare("UPDATE medicament SET Nom_Med=?, Description=? WHERE Id_Med=?");
    $st->execute([trim($_POST['Nom_Med']), trim($_POST['Description']), $id]);
    header("Location: ".url('/medicines.php?ok=1')); exit;
  }
}
if($action==='delete'){ $id=(int)$_GET['id']; $pdo->prepare("DELETE FROM medicament WHERE Id_Med=?")->execute([$id]); header("Location: ".url('/medicines.php?del=1')); exit; }

include __DIR__.'/inc/header.php';

if(in_array($action,['create','edit'])):
  $row=['Nom_Med'=>'','Description'=>'']; if($action==='edit'){ $id=(int)$_GET['id']; $st=$pdo->prepare("SELECT * FROM medicament WHERE Id_Med=?"); $st->execute([$id]); $row=$st->fetch(); }
?>
<div class="card shadow-sm p-3">
  <h5 class="mb-3"><?= $action==='create'?'Ajouter un médicament':'Modifier le médicament' ?></h5>
  <form method="post" action="<?= e(url('/medicines.php?action='.($action==='create'?'store':'update').($action==='edit'?'&id='.$_GET['id']:''))) ?>">
    <div class="row g-3">
      <div class="col-md-5"><label class="form-label">Nom du médicament</label><input name="Nom_Med" class="form-control" value="<?= e($row['Nom_Med']) ?>" required></div>
      <div class="col-12"><label class="form-label">Description</label><textarea name="Description" class="form-control" rows="5"><?= e($row['Description']) ?></textarea></div>
    </div>
    <div class="mt-3 d-flex gap-2"><button class="btn btn-primary"><?= $action==='create'?'Enregistrer':'Mettre à jour' ?></button><a class="btn btn-outline-secondary" href="<?= e(url('/medicines.php')) ?>">Retour</a></div>
  </form>
</div>
<?php else:
  $rows=$pdo->query("SELECT * FROM medicament ORDER BY Id_Med DESC LIMIT 500")->fetchAll();
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h3 class="m-0">Médicaments</h3>
  <a class="btn btn-primary" href="<?= e(url('/medicines.php?action=create')) ?>">Ajouter</a>
</div>
<?php if(!empty($_GET['ok'])): ?><div class="alert alert-success">Enregistré</div><?php endif; ?>
<?php if(!empty($_GET['del'])): ?><div class="alert alert-warning">Supprimé</div><?php endif; ?>
<div class="card shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover m-0 align-middle">
      <thead><tr><th>#</th><th>Nom</th><th>Description</th><th>Actions</th></tr></thead>
      <tbody>
        <?php foreach($rows as $r): ?>
        <tr>
          <td><?= e($r['Id_Med']) ?></td><td><?= e($r['Nom_Med']) ?></td><td class="text-truncate" style="max-width:400px"><?= e($r['Description']) ?></td>
          <td class="text-nowrap">
            <a class="btn btn-sm btn-outline-primary" href="<?= e(url('/medicines.php?action=edit&id='.$r['Id_Med'])) ?>">Modifier</a>
            <a class="btn btn-sm btn-outline-danger" href="<?= e(url('/medicines.php?action=delete&id='.$r['Id_Med'])) ?>" onclick="return confirm('Supprimer ce médicament ?')">Supprimer</a>
          </td>
        </tr>
        <?php endforeach; if(!$rows): ?><tr><td colspan="4" class="text-center py-4 text-muted">Aucune donnée</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>
<?php include __DIR__.'/inc/footer.php'; ?>
