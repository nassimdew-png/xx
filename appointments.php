<?php
/* ========== Rendez-vous robuste مع بحث مريض لحظي ========== */

/* 1) حمّل config.php إن وُجد (هو مسؤول عن الجلسة) */
$cfg = __DIR__ . '/config.php';
if (file_exists($cfg)) {
    require_once $cfg;
} else {
    if (session_status() === PHP_SESSION_NONE) session_start();
}

/* 2) Fallbacks لو الدوال غير متوفرة من config.php */
if (!function_exists('db')) {
    function db() {
        static $pdo;
        if ($pdo) return $pdo;
        $host     = "localhost";
        $dbname   = "nassvkwi_blood1";
        $username = "nassvkwi_blood1";
        $password = "u?L#I@)J[bNm";
        try {
            $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        } catch (PDOException $e) { die("Erreur connexion DB: ".$e->getMessage()); }
        return $pdo;
    }
}
if (!function_exists('require_login')) {
    function require_login() {
        if (empty($_SESSION['user_id'])) {
            $_SESSION['user_id'] = 1;
            $_SESSION['user_name'] = 'admin';
        }
    }
}
if (!function_exists('e')) { function e($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); } }

require_login();
$pdo    = db();
$action = $_GET['action'] ?? 'list';
$title  = 'Rendez-vous';

/* ===================== كشف أعمدة جدول rendezvous عبر DESCRIBE ===================== */
function rv_detect_columns(PDO $pdo): array {
    $cols = [];
    try {
        $desc = $pdo->query("DESCRIBE `rendezvous`")->fetchAll();
    } catch(Throwable $e) { $desc = []; }
    foreach ($desc as $row) {
        $cols[strtolower($row['Field'])] = [
            'orig' => $row['Field'],
            'type' => strtolower($row['Type'] ?? ''),
            'key'  => $row['Key'] ?? ''
        ];
    }
    $id_col = null;
    foreach ($cols as $lc => $meta) { if ($meta['key'] === 'PRI') { $id_col = $meta['orig']; break; } }
    if (!$id_col) { foreach (['Id_RV','id_rv','id','Id'] as $c) { if (isset($cols[strtolower($c)])) { $id_col = $cols[strtolower($c)]['orig']; break; } } }
    if (!$id_col) { $id_col = array_values($cols)[0]['orig'] ?? 'Id_RV'; }

    $pat_fk = null;
    foreach (['Id_Pat','id_pat','patient_id','patientId'] as $c) { if (isset($cols[strtolower($c)])) { $pat_fk = $cols[strtolower($c)]['orig']; break; } }
    if (!$pat_fk) { $pat_fk = 'Id_Pat'; }

    $date_col = null;
    foreach (['Date_RV','date_rv','DateRDV','daterdv','Date_Rdv','date_rdv','Date','date'] as $c) { if (isset($cols[strtolower($c)])) { $date_col = $cols[strtolower($c)]['orig']; break; } }
    if (!$date_col) {
        foreach ($cols as $meta) { if (strpos($meta['type'], 'date')!==false || strpos($meta['type'], 'timestamp')!==false) { $date_col = $meta['orig']; break; } }
    }

    $time_col = null;
    foreach (['Heure','heure','Time','time','Heure_RV','rv_time','hour'] as $c) { if (isset($cols[strtolower($c)])) { $time_col = $cols[strtolower($c)]['orig']; break; } }
    if (!$time_col) { foreach ($cols as $meta) { if (strpos($meta['type'], 'time')!==false) { $time_col=$meta['orig']; break; } } }

    $desc_col = null;
    foreach (['Description','description','Notes','notes','Remarques','remarques','detail','motif'] as $c) { if (isset($cols[strtolower($c)])) { $desc_col = $cols[strtolower($c)]['orig']; break; } }

    return compact('id_col','pat_fk','date_col','time_col','desc_col');
}
$rv = rv_detect_columns($pdo);

/* ===================== Header / Footer (مع Fallback) ===================== */
function include_header_local($title){
    $hdr = __DIR__.'/inc/header.php';
    if (file_exists($hdr)) { include $hdr; return; }
    ?>
    <!DOCTYPE html><html lang="fr"><head>
      <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
      <title><?= e($title) ?></title>
      <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
      <style>body{background:#f8f9fa}.navbar-brand{font-weight:700}</style>
    </head><body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
      <div class="container-fluid">
        <a class="navbar-brand" href="/123/patients.php">Clinic PRO</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#topnav">
          <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="topnav">
          <ul class="navbar-nav me-auto mb-2 mb-lg-0">
            <li class="nav-item"><a class="nav-link" href="/123/patients.php">Patients</a></li>
            <li class="nav-item"><a class="nav-link active" href="/123/appointments.php">Rendez-vous</a></li>
            <li class="nav-item"><a class="nav-link" href="/123/prescriptions.php">Ordonnances</a></li>
            <li class="nav-item"><a class="nav-link" href="/123/notes.php">Notes</a></li>
          </ul>
          <span class="navbar-text text-white">Bonjour, <?= e($_SESSION['user_name'] ?? 'admin') ?></span>
        </div>
      </div>
    </nav>
    <div class="container py-4">
    <?php
}
function include_footer_local(){
    $ftr = __DIR__.'/inc/footer.php';
    if (file_exists($ftr)) { include $ftr; return; }
    ?>
      </div>
      <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    </body></html>
    <?php
}

/* ===================== POST: إنشاء موعد ===================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'create') {
    $Id_Pat  = (int)($_POST['Id_Pat'] ?? 0);
    if ($Id_Pat <= 0) { die('<div class="alert alert-danger m-3">Sélectionnez un patient.</div>'); }

    $Date_in = trim($_POST['Date_RV'] ?? '');  if (!$Date_in) $Date_in = date('Y-m-d');
    $Time_in = trim($_POST['Heure']   ?? '');  if (!$Time_in) $Time_in = date('H:i');
    $Desc_in = trim($_POST['Description'] ?? '');

    $cols   = [ $rv['pat_fk'] ];
    $params = [ $Id_Pat ];
    if (!empty($rv['date_col'])) { $cols[] = $rv['date_col']; $params[] = $Date_in; }
    if (!empty($rv['time_col'])) { $cols[] = $rv['time_col']; $params[] = $Time_in; }
    if (!empty($rv['desc_col'])) { $cols[] = $rv['desc_col']; $params[] = $Desc_in; }

    $place   = implode(',', array_fill(0, count($cols), '?'));
    $cols_sql= implode(',', array_map(fn($c)=>"`$c`", $cols));
    $sql_ins = "INSERT INTO `rendezvous` ($cols_sql) VALUES ($place)";
    $pdo->prepare($sql_ins)->execute($params);

    $redir = '/123/appointments.php';
    if (!empty($Id_Pat)) { $redir .= '?Id_Pat=' . urlencode($Id_Pat); }
    header("Location: $redir"); exit;
}

/* ===================== حذف ===================== */
if ($action === 'delete') {
    $id = (int)($_GET['id'] ?? 0);
    $pdo->prepare("DELETE FROM `rendezvous` WHERE `{$rv['id_col']}`=?")->execute([$id]);
    $redir = '/123/appointments.php';
    if (!empty($_GET['Id_Pat'])) { $redir .= '?Id_Pat=' . urlencode((int)$_GET['Id_Pat']); }
    header("Location: $redir"); exit;
}

/* ===================== Header ===================== */
include_header_local($title);

/* ===================== LIST ===================== */
if ($action === 'list' || isset($_GET['Id_Pat'])):
  $Id_Pat_filter = isset($_GET['Id_Pat']) ? (int)$_GET['Id_Pat'] : null;
  $where  = ''; $params = [];
  if ($Id_Pat_filter) { $where = " WHERE r.`{$rv['pat_fk']}` = ? "; $params[] = $Id_Pat_filter; }

  if (!empty($rv['date_col'])) {
      $order = " ORDER BY r.`{$rv['date_col']}` DESC" . (!empty($rv['time_col']) ? ", r.`{$rv['time_col']}` DESC" : "");
  } else {
      $order = " ORDER BY r.`{$rv['id_col']}` DESC";
  }

  $sql = "SELECT r.*, p.Nom_Pat, p.Prenom_Pat
          FROM `rendezvous` r
          JOIN `patient` p ON p.`Id_pat` = r.`{$rv['pat_fk']}`
          $where
          $order";
  $st = $pdo->prepare($sql);
  $st->execute($params);
  $rows = $st->fetchAll();
?>
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h3 class="m-0">Rendez-vous</h3>
    <a class="btn btn-primary" href="/123/appointments.php?action=create<?= $Id_Pat_filter ? '&Id_Pat=' . e($Id_Pat_filter) : '' ?>">
      Nouveau rendez-vous
    </a>
  </div>

  <?php if ($Id_Pat_filter):
    $ps = $pdo->prepare("SELECT Nom_Pat, Prenom_Pat FROM `patient` WHERE `Id_pat`=?");
    $ps->execute([$Id_Pat_filter]);
    if ($pat = $ps->fetch()): ?>
      <div class="alert alert-info py-2">
        <strong>Patient filtré :</strong> <?= e($pat['Nom_Pat'].' '.$pat['Prenom_Pat']) ?>
        <a class="ms-2" href="/123/appointments.php">(effacer le filtre)</a>
      </div>
    <?php endif; endif; ?>

  <div class="card shadow-sm">
    <div class="table-responsive">
      <table class="table table-hover align-middle m-0">
        <thead>
          <tr>
            <?php if (!empty($rv['date_col'])): ?><th>Date</th><?php endif; ?>
            <?php if (!empty($rv['time_col'])): ?><th>Heure</th><?php endif; ?>
            <th>Patient</th>
            <?php if (!empty($rv['desc_col'])): ?><th>Description</th><?php endif; ?>
            <th class="text-nowrap">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach($rows as $r): ?>
          <tr>
            <?php if (!empty($rv['date_col'])): ?><td><?= e($r[$rv['date_col']] ?? '') ?></td><?php endif; ?>
            <?php if (!empty($rv['time_col'])): ?><td><?= e($r[$rv['time_col']] ?? '') ?></td><?php endif; ?>
            <td><?= e(($r['Nom_Pat'] ?? '').' '.($r['Prenom_Pat'] ?? '')) ?></td>
            <?php if (!empty($rv['desc_col'])): ?><td><?= e($r[$rv['desc_col']] ?? '') ?></td><?php endif; ?>
            <td class="text-nowrap">
              <a class="btn btn-sm btn-danger"
                 href="/123/appointments.php?action=delete&id=<?= e($r[$rv['id_col']] ?? 0) ?><?= $Id_Pat_filter ? '&Id_Pat='.e($Id_Pat_filter) : '' ?>"
                 onclick="return confirm('Supprimer ce rendez-vous ?')">Supprimer</a>
            </td>
          </tr>
          <?php endforeach; if(empty($rows)): ?>
          <tr><td colspan="5" class="text-center py-4 text-muted">Aucun rendez-vous</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php
/* ===================== CREATE (بحث مريض لحظي) ===================== */
if ($action === 'create'):
  $Id_Pat_get = isset($_GET['Id_Pat']) ? (int)$_GET['Id_Pat'] : null;
?>
  <h3 class="mb-3">Nouveau rendez-vous</h3>
  <form id="rvForm" method="post" action="/123/appointments.php?action=create<?= $Id_Pat_get ? '&Id_Pat=' . e($Id_Pat_get) : '' ?>">
    <div class="row g-3">
      <div class="col-12">
        <?php if ($Id_Pat_get):
            $st = $pdo->prepare("SELECT Nom_Pat, Prenom_Pat FROM `patient` WHERE `Id_pat`=?");
            $st->execute([$Id_Pat_get]);
            $pat = $st->fetch();
        ?>
          <input type="hidden" name="Id_Pat" value="<?= e($Id_Pat_get) ?>">
          <p class="form-control-plaintext">
            <strong>Patient :</strong> <?= $pat ? e($pat['Nom_Pat'].' '.$pat['Prenom_Pat']) : ('#'.e($Id_Pat_get)) ?>
          </p>
        <?php else: ?>
          <label class="form-label">Patient</label>
          <input type="hidden" name="Id_Pat" id="Id_Pat" value="">
          <div class="position-relative">
            <input id="patSearch" class="form-control" type="text" placeholder="Tapez nom / prénom / téléphone..." autocomplete="off">
            <div id="patResults" class="list-group position-absolute w-100" style="z-index:1000; max-height:260px; overflow:auto; display:none;"></div>
          </div>
          <div id="patChosen" class="form-text mt-1" style="display:none;"></div>
        <?php endif; ?>
      </div>

      <?php if (!empty($rv['date_col'])): ?>
      <div class="col-md-4">
        <label class="form-label">Date</label>
        <input type="date" name="Date_RV" class="form-control" value="<?= e(date('Y-m-d')) ?>">
      </div>
      <?php endif; ?>

      <?php if (!empty($rv['time_col'])): ?>
      <div class="col-md-4">
        <label class="form-label">Heure</label>
        <input type="time" name="Heure" class="form-control" value="<?= e(date('H:i')) ?>">
      </div>
      <?php endif; ?>

      <?php if (!empty($rv['desc_col'])): ?>
      <div class="col-12">
        <label class="form-label">Description</label>
        <textarea name="Description" class="form-control" rows="3" placeholder="Motif / détail"></textarea>
      </div>
      <?php endif; ?>
    </div>

    <div class="mt-3 d-flex gap-2">
      <button class="btn btn-primary">Enregistrer</button>
      <a class="btn btn-outline-secondary" href="/123/appointments.php<?= $Id_Pat_get ? '?Id_Pat=' . e($Id_Pat_get) : '' ?>">Retour</a>
    </div>
  </form>

  <script>
  (function(){
    const q    = document.getElementById('patSearch');
    const box  = document.getElementById('patResults');
    const hid  = document.getElementById('Id_Pat');
    const chosen = document.getElementById('patChosen');
    if (!q) return;

    let timer = null;

    function render(items){
      box.innerHTML = '';
      if (!items || !items.length) { box.style.display='none'; return; }
      items.forEach(it=>{
        const a = document.createElement('a');
        a.href = '#';
        a.className = 'list-group-item list-group-item-action';
        a.textContent = `${it.Id_pat} — ${it.Nom_Pat ?? ''} ${it.Prenom_Pat ?? ''}`.trim();
        a.onclick = (e)=>{ e.preventDefault();
          hid.value = it.Id_pat;
          q.value = `${it.Nom_Pat ?? ''} ${it.Prenom_Pat ?? ''}`.trim();
          chosen.innerHTML = `<strong>Sélectionné:</strong> ${q.value} <button type="button" class="btn btn-link p-0 ms-2" id="patChange">Changer</button>`;
          chosen.style.display = 'block';
          box.style.display='none';
          q.setAttribute('disabled','disabled');
          document.getElementById('patChange').onclick = ()=>{
             hid.value=''; q.removeAttribute('disabled'); q.focus(); chosen.style.display='none';
          };
        };
        box.appendChild(a);
      });
      box.style.display='block';
    }

    function searchNow(){
      const val = q.value.trim();
      if (val.length < 2) { box.style.display='none'; return; }
      fetch('/123/patient_search.php?q=' + encodeURIComponent(val))
        .then(r=>r.ok ? r.json() : [])
        .then(render)
        .catch(()=>{ box.style.display='none'; });
    }

    q.addEventListener('input', ()=>{
      clearTimeout(timer); timer = setTimeout(searchNow, 250);
    });
    q.addEventListener('focus', ()=>{ if (q.value.trim().length>=2) searchNow(); });

    document.getElementById('rvForm').addEventListener('submit', (e)=>{
      if (!hid || !hid.value) {
        e.preventDefault();
        alert('Sélectionnez un patient via la recherche.');
        q.focus();
      }
    });

    document.addEventListener('click', (e)=>{
      if (!box.contains(e.target) && e.target!==q) { box.style.display='none'; }
    });
  })();
  </script>
<?php endif; ?>

<?php include_footer_local(); ?>
