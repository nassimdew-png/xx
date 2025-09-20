<?php require_once __DIR__.'/config.php';
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
  $u=trim($_POST['username']??''); $p=$_POST['password']??'';
  if($u==='admin' && $p==='admin'){
    $_SESSION['user_id']=1; $_SESSION['username']='admin';
    header("Location: ".url("/dashboard.php")); exit;
  } else { $error="Nom d'utilisateur ou mot de passe incorrect."; }
}
?>
<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><title>Connexion</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body class="bg-light d-flex justify-content-center align-items-center vh-100">
<div class="card shadow p-4" style="min-width:350px;">
<h3 class="text-center mb-3">Connexion</h3>
<?php if($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<form method="post">
<div class="mb-3"><label class="form-label">Nom d'utilisateur</label><input type="text" name="username" class="form-control" required></div>
<div class="mb-3"><label class="form-label">Mot de passe</label><input type="password" name="password" class="form-control" required></div>
<button class="btn btn-primary w-100">Se connecter</button>
</form>
<div class="mt-3 text-center text-muted small">Utilisateur: <b>admin</b> / <b>admin</b></div>
</div></body></html>
