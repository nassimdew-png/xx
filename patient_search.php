<?php
// /123/patient_search.php
header('Content-Type: application/json; charset=utf-8');

$cfg = __DIR__ . '/config.php';
if (file_exists($cfg)) { require_once $cfg; }
if (!function_exists('db')) {
  function db() {
    static $pdo;
    if ($pdo) return $pdo;
    $host     = "localhost";
    $dbname   = "nassvkwi_blood1";
    $username = "nassvkwi_blood1";
    $password = "u?L#I@)J[bNm";
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password, [
      PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC
    ]);
    return $pdo;
  }
}
if (!function_exists('e')) { function e($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); } }

$q = trim($_GET['q'] ?? '');
if ($q === '' || mb_strlen($q) < 2) { echo json_encode([]); exit; }

$pdo = db();
$sql = "SELECT Id_pat, Nom_Pat, Prenom_Pat, Telephone
        FROM patient
        WHERE Nom_Pat LIKE ? OR Prenom_Pat LIKE ? OR Telephone LIKE ?
        ORDER BY Nom_Pat, Prenom_Pat
        LIMIT 20";
$qq = "%$q%";
$st = $pdo->prepare($sql);
$st->execute([$qq,$qq,$qq]);
$rows = $st->fetchAll();

echo json_encode($rows, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
