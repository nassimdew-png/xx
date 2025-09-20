<?php
require_once __DIR__.'/config.php';

if (!function_exists('db')) {
    die("<p style='color:red'>❌ La fonction <b>db()</b> n'est pas définie. Vérifiez config.php</p>");
}

// override env
if (!empty($_GET['env'])) {
    $env = strtolower($_GET['env']);
    if (in_array($env, ['dev','prod'])) {
        define('APP_ENV_OVERRIDE', $env);
    }
}
function current_env() {
    return defined('APP_ENV_OVERRIDE') ? APP_ENV_OVERRIDE : APP_ENV;
}

$pdo = db();

try {
    $pdo->query("SELECT * FROM patientsss");
    echo "<p>✅ La requête a réussi.</p>";
} catch (Throwable $e) {
    if (current_env()==='dev') {
        echo "<pre style='color:red'>Erreur détaillée (mode DEV):\n".$e."</pre>";
    } else {
        echo "<p style='color:red'>❌ Erreur connexion DB. (mode PROD)</p>";
    }
}
?>

<hr>
<p>Mode actuel: <b><?= e(current_env()) ?></b></p>
<div style="margin:1rem 0">
  <a href="?env=dev" class="btn">🔧 Basculer en mode DEV</a> | 
  <a href="?env=prod" class="btn">🚀 Basculer en mode PROD</a>
</div>

<style>
  body { font-family: Arial, sans-serif; background:#f9f9f9; padding:2rem; }
  .btn { padding:0.5rem 1rem; background:#007bff; color:#fff; text-decoration:none; border-radius:5px; }
  .btn:hover { background:#0056b3; }
</style>
