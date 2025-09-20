<?php
/* /123/top_consult_patient.php
 * يعرض المريض/المرضى الأكثر استشارات مع عدد الاستشارات.
 * يدعم limit عبر GET: ?limit=1 (الافتراضي 1)
 */

$cfg = __DIR__ . '/config.php';
if (file_exists($cfg)) { require_once $cfg; }
if (session_status() === PHP_SESSION_NONE) session_start();

if (!function_exists('db')) {
  function db() {
    static $pdo; if ($pdo) return $pdo;
    $host='localhost'; $dbname='nassvkwi_blood1'; $username='nassvkwi_blood1'; $password='u?L#I@)J[bNm';
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4",$username,$password,[
      PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC
    ]);
    return $pdo;
  }
}
if (!function_exists('e')) { function e($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); } }

$pdo   = db();
$limit = max(1, (int)($_GET['limit'] ?? 1));

/* --- اكتشاف جدول الاستشارات وعمود FK للمريض --- */
function table_exists(PDO $pdo, $name){
  try { $pdo->query("DESCRIBE `$name`"); return true; } catch(Throwable $e){ return false; }
}
function describe_cols(PDO $pdo, $table){
  $cols=[]; foreach($pdo->query("DESCRIBE `$table`") as $r){ $cols[strtolower($r['Field'])]=$r['Field']; } return $cols;
}
$cons_table = null;
foreach (['consultations','consultation'] as $t) {
  if (table_exists($pdo,$t)) { $cons_table = $t; break; }
}
if (!$cons_table) { die('<div style="padding:1rem;color:#b00;">Table des consultations introuvable.</div>'); }

$cols = describe_cols($pdo, $cons_table);
$fk   = null;
foreach (['Id_Pat','id_pat','patient_id','patientId'] as $c) {
  if (isset($cols[strtolower($c)])) { $fk = $cols[strtolower($c)]; break; }
}
if (!$fk) { $fk = 'Id_Pat'; } // افتراضي

/* --- الاستعلام: أعلى المرضى عددًا --- */
$sql = "SELECT p.Id_pat, p.Nom_Pat, p.Prenom_Pat, COUNT(c.`$fk`) AS nb_consultations
        FROM `patient` p
        JOIN `$cons_table` c ON p.`Id_pat` = c.`$fk`
        GROUP BY p.Id_pat, p.Nom_Pat, p.Prenom_Pat
        ORDER BY nb_consultations DESC
        LIMIT $limit";

$rows = [];
try { $rows = $pdo->query($sql)->fetchAll(); }
catch(Throwable $e){ die('<div style="padding:1rem;color:#b00;">Erreur SQL: '.e($e->getMessage()).'</div>'); }

/* --- واجهة بسيطة (تستعمل هيدر/فوتر إن وُجدا) --- */
$use_header = file_exists(__DIR__.'/inc/header.php');
$use_footer = file_exists(__DIR__.'/inc/footer.php');
$title = 'Top patients par consultations';
if ($use_header) include __DIR__.'/inc/header.php';
else {
  echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
  echo '<title>'.e($title).'</title>';
  echo '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head><body><div class="container py-4">';
}
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h3 class="m-0">Top patients — consultations</h3>
  <form class="d-flex" method="get" action="">
    <input type="number" name="limit" class="form-control me-2" value="<?= e($limit) ?>" min="1" max="100">
    <button class="btn btn-outline-secondary">OK</button>
  </form>
</div>

<div class="card shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle m-0">
      <thead>
        <tr>
          <th>#</th>
          <th>Nom</th>
          <th>Prénom</th>
          <th class="text-end">Consultations</th>
          <th class="text-nowrap">Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach($rows as $r): ?>
        <tr>
          <td><?= e($r['Id_pat']) ?></td>
          <td><?= e($r['Nom_Pat']) ?></td>
          <td><?= e($r['Prenom_Pat']) ?></td>
          <td class="text-end"><span class="badge bg-info text-dark"><?= e($r['nb_consultations']) ?></span></td>
          <td class="text-nowrap">
            <a class="btn btn-sm btn-outline-success" href="/123/consultations.php?Id_Pat=<?= e($r['Id_pat']) ?>">Voir consultations</a>
            <a class="btn btn-sm btn-outline-dark" href="/123/prescriptions.php?Id_Pat=<?= e($r['Id_pat']) ?>">Ordonnances</a>
            <a class="btn btn-sm btn-outline-secondary" href="/123/appointments.php?Id_Pat=<?= e($r['Id_pat']) ?>">Rendez-vous</a>
          </td>
        </tr>
      <?php endforeach; if(empty($rows)): ?>
        <tr><td colspan="5" class="text-center py-4 text-muted">Aucun résultat</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php
if ($use_footer) include __DIR__.'/inc/footer.php';
else {
  echo '</div><script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script></body></html>';
}
