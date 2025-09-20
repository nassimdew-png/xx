<?php
// ===================== Patients (tri par DERNIÈRE VISITE + limite d'affichage) =====================
require_once __DIR__.'/config.php'; // إن وُجد
if (!function_exists('e')) { function e($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); } }
if (!function_exists('require_login')) { function require_login(){ if (session_status()===PHP_SESSION_NONE) session_start(); if (empty($_SESSION['user_id'])) { $_SESSION['user_id']=1; $_SESSION['user_name']='admin'; } } }
if (!function_exists('db')) {
  function db() {
    static $pdo;
    if ($pdo) return $pdo;
    $host='localhost'; $dbname='nassvkwi_blood1'; $username='nassvkwi_blood1'; $password='u?L#I@)J[bNm';
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4",$username,$password,[
      PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC
    ]);
    return $pdo;
  }
}
require_login();
$pdo = db();

$action = $_GET['action'] ?? 'list';
$q      = trim($_GET['q'] ?? '');
$LIMIT  = max(5, (int)($_GET['n'] ?? 25)); // عدد المرضى المعروضين (افتراضي 25)

// ===================== Helpers: كشف الجداول والأعمدة =====================
function table_exists(PDO $pdo, string $name): bool {
  try { $pdo->query("DESCRIBE `$name`"); return true; } catch(Throwable $e){ return false; }
}
function describe_cols(PDO $pdo, string $table): array {
  $cols=[]; foreach($pdo->query("DESCRIBE `$table`") as $r){
    $cols[strtolower($r['Field'])]=['orig'=>$r['Field'],'type'=>strtolower($r['Type']??''),'key'=>$r['Key']??''];
  } return $cols;
}
function pick_fk(array $cols): ?string {
  foreach (['Id_Pat','id_pat','patient_id','patientId'] as $c){ $lc=strtolower($c); if(isset($cols[$lc])) return $cols[$lc]['orig']; }
  return null;
}
function pick_pk(array $cols): ?string {
  foreach($cols as $c){ if(($c['key']??'')==='PRI') return $c['orig']; }
  foreach(['id','Id','Id_RV','id_rv'] as $c){ $lc=strtolower($c); if(isset($cols[$lc])) return $cols[$lc]['orig']; }
  return null;
}
function pick_date_col(array $cols, array $names=[]): ?string {
  foreach ($names as $n){ $lc=strtolower($n); if(isset($cols[$lc])) return $cols[$lc]['orig']; }
  foreach ($cols as $meta){ if (strpos($meta['type'],'date')!==false || strpos($meta['type'],'timestamp')!==false || strpos($meta['type'],'datetime')!==false) return $meta['orig']; }
  return null;
}
function pick_time_col(array $cols, array $names=[]): ?string {
  foreach ($names as $n){ $lc=strtolower($n); if(isset($cols[$lc])) return $cols[$lc]['orig']; }
  foreach ($cols as $meta){ if (strpos($meta['type'],'time')!==false) return $meta['orig']; }
  return null;
}

/**
 * يبني خريطة: patient_id => آخر تاريخ/وقت (Y-m-d H:i:s) لجدول معين
 * - يفضّل (date + time)، ثم date، وفي غيابهما يحاول max(PK) ونحوّله إلى "score" بالتاريخ الحالي ناقص فرق.
 */
function last_map_for_table(PDO $pdo, string $table, array $prefer_date_names=[], array $prefer_time_names=[]): array {
  if (!table_exists($pdo, $table)) return [];
  $cols = describe_cols($pdo, $table);
  $fk   = pick_fk($cols); if (!$fk) return [];
  $pk   = pick_pk($cols);
  $dcol = pick_date_col($cols, $prefer_date_names);
  $tcol = pick_time_col($cols, $prefer_time_names);

  $map = [];
  if ($dcol) {
    // لو فيه date (وممكن time)
    $sql = "SELECT `$fk` AS pid, MAX(CONCAT(`$dcol`,' ', ".($tcol ? "COALESCE(`$tcol`,'00:00:00')" : "'00:00:00'").")) AS mx
            FROM `$table` GROUP BY `$fk`";
    foreach($pdo->query($sql) as $r){
      $mx = trim($r['mx']);
      if ($mx && $mx!=='0000-00-00 00:00:00') $map[(string)$r['pid']] = $mx;
    }
  } elseif ($pk) {
    // لا تاريخ → استعمل max(id) كبديل (نحوّله إلى score زمني تقريبي)
    $sql = "SELECT `$fk` AS pid, MAX(`$pk`) AS mid FROM `$table` GROUP BY `$fk`";
    foreach($pdo->query($sql) as $r){
      // نحاول تحويل id إلى درجة زمنية تقريبية: الآن - (فرق id modulo كبير)
      $fake = date('Y-m-d H:i:s', time() - ((int)$r['mid'] % 100000)); // تقريبي فقط
      $map[(string)$r['pid']] = $fake;
    }
  }
  return $map;
}

// ======== خرائط "آخر زيارة" من عدة جداول (consultations / rendezvous / prescriptions) ========
$maps = [];
// consultations: أسماء محتملة للتاريخ/الوقت
$maps[] = last_map_for_table($pdo, 'consultations', ['Date_Cons','Date_Consult','date_consultation','Date','date'], ['Heure','Time','time']);
$maps[] = last_map_for_table($pdo, 'consultation',  ['Date_Cons','Date_Consult','date_consultation','Date','date'], ['Heure','Time','time']);
// rendezvous: كما ضبطنا في appointments
$maps[] = last_map_for_table($pdo, 'rendezvous',     ['Date_RV','date_rdv','DateRDV','Date','date'], ['Heure','time']);
// prescriptions: أسماء محتملة
$maps[] = last_map_for_table($pdo, 'prescriptions',  ['DatePre','Date_Prescription','DatePres','Date','date'], ['Heure','time']);

// اجمع أفضل تاريخ لكل مريض
$last_visit = []; // pid => 'Y-m-d H:i:s'
foreach($maps as $m){
  foreach($m as $pid=>$dt){
    if (!isset($last_visit[$pid]) || strtotime($dt) > strtotime($last_visit[$pid])) {
      $last_visit[$pid] = $dt;
    }
  }
}

// ======== خريطة لأحدث وصفة (لطباعة "Imprimer") ========
function detect_prescriptions_fk(PDO $pdo){
  try {
    $cols = describe_cols($pdo, 'prescriptions');
  } catch(Throwable $e){ return 'Id_Pat'; }
  foreach(['Id_Pat','id_pat','patient_id','patientId'] as $c){ $lc=strtolower($c); if(isset($cols[$lc])) return $cols[$lc]['orig']; }
  return 'Id_Pat';
}
$pres_fk = detect_prescriptions_fk($pdo);
$last_pres_map = [];
try{
  $sqlLast="SELECT pr.id, pr.`$pres_fk` AS pid
            FROM `prescriptions` pr
            JOIN (SELECT `$pres_fk` AS pid, MAX(id) mid FROM `prescriptions` GROUP BY `$pres_fk`) t
              ON pr.`$pres_fk`=t.pid AND pr.id=t.mid";
  foreach($pdo->query($sqlLast) as $r){ $last_pres_map[(string)$r['pid']]=(int)$r['id']; }
}catch(Throwable $e){ /* تجاهل */ }

// ===================== معالجة POST (إنشاء/تعديل/حذف) =====================
if ($_SERVER['REQUEST_METHOD']==='POST') {
  if ($action==='create') {
    $st=$pdo->prepare("INSERT INTO `patient` (`Nom_Pat`,`Prenom_Pat`,`DateNaissance`,`Telephone`,`Sexe`) VALUES (?,?,?,?,?)");
    $st->execute([
      trim($_POST['Nom_Pat']),
      trim($_POST['Prenom_Pat']),
      $_POST['DateNaissance'] ?: '0000-00-00',
      trim($_POST['Telephone']),
      trim($_POST['Sexe'])
    ]);
    header('Location: /123/patients.php?ok=1'); exit;
  }
  if ($action==='edit') {
    $id=(int)($_GET['id'] ?? 0);
    $st=$pdo->prepare("UPDATE `patient` SET `Nom_Pat`=?,`Prenom_Pat`=?,`DateNaissance`=?,`Telephone`=?,`Sexe`=? WHERE `Id_pat`=?");
    $st->execute([
      trim($_POST['Nom_Pat']),
      trim($_POST['Prenom_Pat']),
      $_POST['DateNaissance'] ?: '0000-00-00',
      trim($_POST['Telephone']),
      trim($_POST['Sexe']),
      $id
    ]);
    header('Location: /123/patients.php?ok=1'); exit;
  }
}
if ($action==='delete') {
  $id=(int)($_GET['id'] ?? 0);
  $pdo->prepare("DELETE FROM `patient` WHERE `Id_pat`=?")->execute([$id]);
  header('Location: /123/patients.php?del=1'); exit;
}

// ===================== واجهة =====================
$title = 'Gestion des patients';
include __DIR__.'/inc/header.php';

try {

if ($action==='list'):
  // اجلب كل المرضى (نرتّب في PHP حسب "آخر زيارة")
  $params=[]; $sql="SELECT * FROM `patient`";
  if ($q!=='') {
    $sql.=" WHERE `Nom_Pat` LIKE ? OR `Prenom_Pat` LIKE ? OR `Telephone` LIKE ?";
    $qq="%$q%"; $params=[$qq,$qq,$qq];
  }
  $sql.=" ORDER BY `Id_pat` DESC"; // ترتيب أوّلي فقط
  $st=$pdo->prepare($sql); $st->execute($params); $rows=$st->fetchAll();

  // حوّل إلى مصفوفة مع حقل last_dt (آخر زيارة)
  foreach($rows as &$row){
    $pid=(string)$row['Id_pat'];
    $row['_last_dt'] = $last_visit[$pid] ?? null; // Y-m-d H:i:s أو null
  } unset($row);

  // رتب حسب آخر زيارة نزولًا، ثم بالمعرّف
  usort($rows, function($a,$b){
    $ad = $a['_last_dt'] ? strtotime($a['_last_dt']) : 0;
    $bd = $b['_last_dt'] ? strtotime($b['_last_dt']) : 0;
    if ($ad === $bd) return ($b['Id_pat'] <=> $a['Id_pat']);
    return $bd <=> $ad;
  });

  // قصّ النتيجة إلى LIMIT
  $total = count($rows);
  $rows = array_slice($rows, 0, $LIMIT);
  ?>
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h3 class="m-0">Patients</h3>
    <div class="d-flex gap-2">
      <form class="d-flex" method="get">
        <input type="hidden" name="action" value="list">
        <input name="q" class="form-control me-2" placeholder="Rechercher par nom ou téléphone" value="<?= e($q) ?>">
        <select name="n" class="form-select me-2">
          <?php foreach([10,25,50,100] as $n): ?>
            <option value="<?= $n ?>" <?= $LIMIT===$n?'selected':'' ?>><?= $n ?></option>
          <?php endforeach; ?>
        </select>
        <button class="btn btn-outline-secondary">OK</button>
      </form>
      <a class="btn btn-primary" href="/123/patients.php?action=create">Ajouter un patient</a>
    </div>
  </div>

  <?php if (!empty($_GET['ok'])): ?><div class="alert alert-success">Enregistré avec succès</div><?php endif; ?>
  <?php if (!empty($_GET['del'])): ?><div class="alert alert-warning">Supprimé</div><?php endif; ?>

  <div class="card shadow-sm">
    <div class="table-responsive">
      <table class="table table-hover align-middle m-0">
        <thead><tr>
          <th>#</th><th>Nom</th><th>Prénom</th><th>Téléphone</th><th>Sexe</th><th>Dernière visite</th><th>Actions</th>
        </tr></thead>
        <tbody>
          <?php foreach($rows as $r): ?>
          <tr>
            <td><?= e($r['Id_pat']) ?></td>
            <td><?= e($r['Nom_Pat']) ?></td>
            <td><?= e($r['Prenom_Pat']) ?></td>
            <td><?= e($r['Telephone']) ?></td>
            <td><?= e(($r['Sexe']==='M')?'Homme':'Femme') ?></td>
            <td>
              <?php if ($r['_last_dt']): ?>
                <span class="badge bg-info text-dark"><?= e($r['_last_dt']) ?></span>
              <?php else: ?>
                <span class="text-muted">—</span>
              <?php endif; ?>
            </td>
            <td class="text-nowrap d-flex flex-wrap gap-1">
              <a class="btn btn-sm btn-outline-primary" href="/123/patients.php?action=edit&id=<?= e($r['Id_pat']) ?>">Modifier</a>
              <a class="btn btn-sm btn-outline-danger" href="/123/patients.php?action=delete&id=<?= e($r['Id_pat']) ?>" onclick="return confirm('Supprimer ce patient ?')">Supprimer</a>

              <a class="btn btn-sm btn-outline-success" href="/123/consultations.php?Id_Pat=<?= e($r['Id_pat']) ?>">Consultations</a>
              <a class="btn btn-sm btn-success" href="/123/consultations.php?action=create&Id_Pat=<?= e($r['Id_pat']) ?>">Nouvelle consultation</a>

              <a class="btn btn-sm btn-outline-dark" href="/123/prescriptions.php?Id_Pat=<?= e($r['Id_pat']) ?>">Ordonnances</a>
              <a class="btn btn-sm btn-dark" href="/123/prescriptions.php?action=create&Id_Pat=<?= e($r['Id_pat']) ?>">Nouvelle ordonnance</a>

              <a class="btn btn-sm btn-outline-secondary" href="/123/appointments.php?action=create&Id_Pat=<?= e($r['Id_pat']) ?>">Rendez-vous</a>

              <?php $lp = $last_pres_map[(string)$r['Id_pat']] ?? null; ?>
              <?php if ($lp): ?>
                <a class="btn btn-sm btn-outline-dark" target="_blank" href="/123/prescription_view.php?id=<?= $lp ?>">Imprimer</a>
              <?php else: ?>
                <button class="btn btn-sm btn-outline-dark" disabled title="Aucune ordonnance">Imprimer</button>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; if(empty($rows)): ?>
          <tr><td colspan="7" class="text-center py-4 text-muted">Aucun résultat</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    <div class="p-2 text-muted small">
      Affichage: <?= e(min($LIMIT,$total)) ?> / <?= e($total) ?> patients
      <?= $q!=='' ? '(filtré)' : '' ?>
    </div>
  </div>

<?php
// ======== إنشاء / تعديل ========
elseif ($action==='create' || $action==='edit'):
  $row=['Nom_Pat'=>'','Prenom_Pat'=>'','DateNaissance'=>'','Telephone'=>'','Sexe'=>'M'];
  if ($action==='edit') {
    $id=(int)($_GET['id'] ?? 0);
    $st=$pdo->prepare("SELECT * FROM `patient` WHERE `Id_pat`=?");
    $st->execute([$id]); $row=$st->fetch();
    if(!$row){ echo '<div class="alert alert-danger">Patient introuvable</div>'; include __DIR__.'/inc/footer.php'; exit; }
  }
  ?>
  <div class="card shadow-sm p-3">
    <h5 class="mb-3"><?= $action==='create'?'Ajouter un patient':'Modifier le patient' ?></h5>
    <form method="post">
      <div class="row g-3">
        <div class="col-md-4">
          <label class="form-label">Nom</label>
          <input name="Nom_Pat" class="form-control" value="<?= e($row['Nom_Pat']) ?>" required>
        </div>
        <div class="col-md-4">
          <label class="form-label">Prénom</label>
          <input name="Prenom_Pat" class="form-control" value="<?= e($row['Prenom_Pat']) ?>" required>
        </div>
        <div class="col-md-4">
          <label class="form-label">Date de naissance</label>
          <input type="date" name="DateNaissance" class="form-control" value="<?= e($row['DateNaissance']) ?>">
        </div>
        <div class="col-md-4">
          <label class="form-label">Téléphone</label>
          <input name="Telephone" class="form-control" value="<?= e($row['Telephone']) ?>">
        </div>
        <div class="col-md-4">
          <label class="form-label">Sexe</label>
          <select name="Sexe" class="form-select">
            <?php foreach(['M'=>'Homme','F'=>'Femme'] as $k=>$v): ?>
              <option value="<?= e($k) ?>" <?= ($row['Sexe']??'')===$k?'selected':'' ?>><?= e($v) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="mt-3 d-flex gap-2">
        <button class="btn btn-primary">Enregistrer</button>
        <a class="btn btn-outline-secondary" href="/123/patients.php">Retour</a>
      </div>
    </form>
  </div>
<?php
endif;

} catch (Throwable $ex) {
  echo '<div class="alert alert-danger">Erreur: '.e($ex->getMessage()).'</div>';
}

include __DIR__.'/inc/footer.php';
