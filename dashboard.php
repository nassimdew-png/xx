<?php
require_once __DIR__.'/config.php';
require_login();
$pdo = db();

$title = "Tableau de bord";
include __DIR__.'/inc/header.php';

/* ---------- Nombre total patients ---------- */
$total_patients = 0;
try {
  $total_patients = $pdo->query("SELECT COUNT(*) AS c FROM patient")->fetch()['c'] ?? 0;
} catch (Throwable $e) {}

/* ---------- Détection du champ date dans rendezvous ---------- */
function rv_date_col(PDO $pdo): ?string {
    try {
        $desc = $pdo->query("DESCRIBE rendezvous")->fetchAll();
        foreach ($desc as $row) {
            $f = strtolower($row['Field']);
            if (in_array($f, ['date_rv','daterdv','date','jour'])) return $row['Field'];
            if (str_contains(strtolower($row['Type'] ?? ''), 'date')) return $row['Field'];
        }
    } catch (Throwable $e) {}
    return null;
}
$rv_date_col = rv_date_col($pdo);

/* ---------- Rendez-vous aujourd'hui ---------- */
$total_rdv_today = 0;
if ($rv_date_col) {
    try {
        $today = date('Y-m-d');
        $st = $pdo->prepare("SELECT COUNT(*) AS c FROM rendezvous WHERE DATE(`$rv_date_col`)=?");
        $st->execute([$today]);
        $total_rdv_today = $st->fetch()['c'] ?? 0;
    } catch (Throwable $e) {}
}

/* ---------- Détection prescriptions (table/colonnes) ---------- */
function pres_detect(PDO $pdo): array {
    $table = null; foreach (['prescriptions','ordonnances'] as $t) {
        try { $pdo->query("DESCRIBE `$t`"); $table=$t; break; } catch(Throwable $e){}
    }
    if (!$table) return ['table'=>null];

    $cols=[]; foreach($pdo->query("DESCRIBE `$table`") as $r){ $cols[strtolower($r['Field'])]=$r['Field']; }
    $id_col = null;
    try {
        foreach($pdo->query("DESCRIBE `$table`") as $r){ if(($r['Key']??'')==='PRI'){ $id_col=$r['Field']; break; } }
    } catch(Throwable $e){}
    if (!$id_col) foreach(['id','Id'] as $c){ if(isset($cols[strtolower($c)])) { $id_col = $cols[strtolower($c)]; break; } }

    $pat_fk = null; foreach(['Id_Pat','id_pat','patient_id','patientId'] as $c){ if(isset($cols[strtolower($c)])) { $pat_fk=$cols[strtolower($c)]; break; } }
    if (!$pat_fk) $pat_fk = 'Id_Pat';

    $date_col = null;
    foreach(['DatePre','Date_Prescription','date_prescription','created_at','Date','date'] as $c){
        if(isset($cols[strtolower($c)])) { $date_col=$cols[strtolower($c)];
 break; }
    }
    if (!$date_col) {
        foreach ($pdo->query("DESCRIBE `$table`") as $r) {
            $t=strtolower($r['Type']??''); if (str_contains($t,'date')||str_contains($t,'timestamp')||str_contains($t,'datetime')) { $date_col=$r['Field']; break; }
        }
    }

    return ['table'=>$table,'id_col'=>$id_col,'pat_fk'=>$pat_fk,'date_col'=>$date_col];
}
$pres = pres_detect($pdo);

/* ---------- Ordonnances aujourd'hui + dernières ---------- */
$pres_today = 0; $last_pres = [];
if (!empty($pres['table'])) {
    if (!empty($pres['date_col'])) {
        $today = date('Y-m-d');
        try {
            $st = $pdo->prepare("SELECT COUNT(*) AS c FROM `{$pres['table']}` WHERE DATE(`{$pres['date_col']}`)=?");
            $st->execute([$today]); $pres_today = $st->fetch()['c'] ?? 0;
        } catch(Throwable $e){}
        try {
            $order = "`{$pres['date_col']}` DESC";
            $sql = "SELECT pr.*, p.Nom_Pat, p.Prenom_Pat
                    FROM `{$pres['table']}` pr
                    LEFT JOIN patient p ON p.Id_pat = pr.`{$pres['pat_fk']}`
                    ORDER BY $order
                    LIMIT 5";
            $last_pres = $pdo->query($sql)->fetchAll();
        } catch(Throwable $e){}
    } else {
        if (!empty($pres['id_col'])) {
            try {
                $sql = "SELECT pr.*, p.Nom_Pat, p.Prenom_Pat
                        FROM `{$pres['table']}` pr
                        LEFT JOIN patient p ON p.Id_pat = pr.`{$pres['pat_fk']}`
                        ORDER BY pr.`{$pres['id_col']}` DESC
                        LIMIT 5";
                $last_pres = $pdo->query($sql)->fetchAll();
            } catch(Throwable $e){}
        }
    }
}

/* ---------- Dernières consultations ---------- */
$last_consults = [];
try {
    $has = $pdo->query("DESCRIBE consultations")->fetchAll();
    $dateC = 'Date_Cons';
    $names = array_map(fn($r)=>strtolower($r['Field']), $has);
    foreach (['date_cons','date_consult','date_consultation','date'] as $cand) {
        if (in_array($cand, $names)) { foreach($has as $r){ if(strtolower($r['Field'])===$cand){ $dateC=$r['Field']; break 2; } } }
    }
    $q = $pdo->query("SELECT * FROM consultations ORDER BY `$dateC` DESC LIMIT 5");
    $last_consults = $q->fetchAll();
} catch (Throwable $e) { /* table absente */ }

/* ---------- Sujets statiques (FR) ---------- */
$mh_topics = [
  "Dépression (trouble dépressif majeur)",
  "Troubles anxieux (anxiété généralisée/panique/phobies)",
  "Trouble bipolaire",
  "Schizophrénie et autres troubles psychotiques",
  "Trouble de stress post-traumatique (TSPT)",
  "Trouble obsessionnel-compulsif (TOC)",
  "Troubles des conduites alimentaires (anorexie, boulimie, hyperphagie)",
  "Troubles liés à l’usage de substances (alcool, drogues)",
  "TDAH (chez l’enfant et l’adulte)",
  "Démences (Alzheimer et apparentées)"
];
?>
<h3 class="mb-4">📊 Tableau de bord</h3>

<div class="row mb-4 g-3">
  <div class="col-md-3">
    <div class="card shadow-sm text-center">
      <div class="card-body">
        <h6 class="card-title">👥 Patients</h6>
        <p class="display-6 m-0"><?= e($total_patients) ?></p>
      </div>
    </div>
  </div>
  <div class="col-md-3">
    <div class="card shadow-sm text-center">
      <div class="card-body">
        <h6 class="card-title">📅 Rendez-vous (Aujourd'hui)</h6>
        <p class="display-6 m-0"><?= e($total_rdv_today) ?></p>
      </div>
    </div>
  </div>
  <div class="col-md-3">
    <div class="card shadow-sm text-center">
      <div class="card-body">
        <h6 class="card-title">💊 Ordonnances (Aujourd'hui)</h6>
        <p class="display-6 m-0"><?= e($pres_today) ?></p>
      </div>
    </div>
  </div>
  <div class="col-md-3">
    <div class="card shadow-sm text-center">
      <div class="card-body">
        <h6 class="card-title">🕒 Heure actuelle</h6>
        <p id="liveClock" class="fs-4 m-0">--:--:--</p>
        <div id="liveDate" class="small text-muted"></div>
      </div>
    </div>
  </div>
</div>

<div class="row g-3">
  <div class="col-md-6">
    <?php if ($last_consults): ?>
      <div class="card shadow-sm">
        <div class="card-header">🩺 Dernières consultations</div>
        <ul class="list-group list-group-flush">
          <?php foreach ($last_consults as $c): ?>
            <li class="list-group-item d-flex justify-content-between">
              <span>Consultation #<?= e($c['Id_Cons'] ?? '') ?> — Patient <?= e($c['Id_Pat'] ?? '') ?></span>
              <span class="text-muted"><?= e($c['Date_Cons'] ?? ($c['date_cons'] ?? '')) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>
  </div>

  <div class="col-md-6">
    <?php if ($last_pres): ?>
      <div class="card shadow-sm">
        <div class="card-header">💊 Dernières ordonnances</div>
        <ul class="list-group list-group-flush">
          <?php foreach ($last_pres as $p): ?>
            <li class="list-group-item d-flex justify-content-between">
              <span><?= e(($p['Nom_Pat'] ?? '').' '.($p['Prenom_Pat'] ?? '')) ?></span>
              <span class="text-muted"><?= e($pres['date_col'] ? ($p[$pres['date_col']] ?? '') : ('#'.($p[$pres['id_col']] ?? ''))) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="row g-3 mt-4">
  <div class="col-md-7">
    <div class="card shadow-sm">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span>🧠 Santé mentale — Dernières actualités (FR)</span>
        <button id="mhRefresh" class="btn btn-sm btn-outline-secondary">Rafraîchir</button>
      </div>
      <div class="card-body">
        <div id="mhFeed" class="list-group small"></div>
        <div id="mhMsg" class="text-muted small mt-2"></div>
      </div>
    </div>
  </div>

  <div class="col-md-5">
    <div class="card shadow-sm">
      <div class="card-header">🧩 Top 10 sujets (statique)</div>
      <ul class="list-group list-group-flush">
        <?php foreach ($mh_topics as $t): ?>
          <li class="list-group-item"><?= e($t) ?></li>
        <?php endforeach; ?>
      </ul>
      <div class="card-body small text-muted">
        Liste indicative pour orientation clinique générale (non exhaustive, non hiérarchisée).
      </div>
    </div>
  </div>
</div>

<div class="row g-3 mt-3">
  <div class="col-md-6">
    <div class="card shadow-sm">
      <div class="card-header">⚡ Actions rapides</div>
      <div class="card-body d-flex flex-wrap gap-2">
        <a class="btn btn-primary" href="<?= e(base_url('patients.php?action=create')) ?>">+ Nouveau patient</a>
        <a class="btn btn-secondary" href="<?= e(base_url('appointments.php?action=create')) ?>">+ Nouveau rendez-vous</a>
        <a class="btn btn-dark" href="<?= e(base_url('prescriptions.php?action=create')) ?>">+ Nouvelle ordonnance</a>
      </div>
    </div>
  </div>
</div>

<!-- Assistant IA (modal) -->
<div class="mt-4">
  <button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#aiModal">🤖 Assistant IA (Bêta)</button>
</div>

<div class="modal fade" id="aiModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Assistant IA — Support clinique</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
      </div>
      <div class="modal-body">
        <div id="aiChat" class="border rounded p-3" style="height:320px; overflow:auto; background:#fafafa"></div>
        <div class="input-group mt-3">
          <input id="aiInput" class="form-control" placeholder="Posez une question (sans données nominatives du patient)..." />
          <button id="aiSend" class="btn btn-primary">Envoyer</button>
        </div>
        <div class="form-text mt-2">
          ⚠️ Aide à la décision uniquement — pas de diagnostic/prescription automatique. Évitez d'envoyer des données nominatives.
        </div>
      </div>
    </div>
  </div>
</div>

<script>
// Horloge
function updateClock(){
  const now = new Date();
  const pad = n=>String(n).padStart(2,'0');
  const h = pad(now.getHours()), m = pad(now.getMinutes()), s = pad(now.getSeconds());
  const d = now.toLocaleDateString('fr-FR', {weekday:'long', year:'numeric', month:'long', day:'numeric'});
  document.getElementById('liveClock').textContent = `${h}:${m}:${s}`;
  document.getElementById('liveDate').textContent  = d;
}
setInterval(updateClock, 1000); updateClock();

// Flux santé mentale (FR) من mh_feed.php
async function loadMH(refresh=false){
  const msg = document.getElementById('mhMsg');
  const box = document.getElementById('mhFeed');
  msg.textContent = refresh ? 'Mise à jour...' : 'Chargement...';
  box.innerHTML = '';
  try {
    const res = await fetch('<?= e(base_url('mh_feed.php')) ?>' + (refresh ? '?refresh=1':''), {cache:'no-store'});
    const data = await res.json();
    if (!Array.isArray(data) || data.length===0){ msg.textContent='Aucune actualité disponible (hors-ligne ?)'; return; }
    data.slice(0,10).forEach(item=>{
      const a = document.createElement('a');
      a.className='list-group-item list-group-item-action';
      a.href=item.link; a.target='_blank'; a.rel='noopener';
      const date = item.pubDate ? new Date(item.pubDate).toLocaleString('fr-FR') : '';
      a.innerHTML = `<div class="d-flex justify-content-between"><strong>${item.title||'Sans titre'}</strong><span class="text-muted">${date}</span></div><div class="small text-muted">${item.source||''}</div>`;
      box.appendChild(a);
    });
    msg.textContent = 'Sources: flux RSS FR (cache ≤24h).';
  } catch(e){
    msg.textContent = 'Impossible de charger les actualités.';
  }
}
document.getElementById('mhRefresh').addEventListener('click', ()=>loadMH(true));
loadMH();

// Assistant IA (واجهة فقط؛ يحتاج ai_chat.php + تفعيل في config)
(function(){
  const box = document.getElementById('aiChat');
  const input = document.getElementById('aiInput');
  const btn = document.getElementById('aiSend');

  function addBubble(text, who){
    const div = document.createElement('div');
    div.className = 'mb-2';
    div.innerHTML = `<div class="p-2 rounded ${who==='me'?'bg-primary text-white':'bg-light'}" style="max-width:90%">${text.replace(/</g,'&lt;')}</div>`;
    div.style.textAlign = (who==='me') ? 'right' : 'left';
    box.appendChild(div); box.scrollTop = box.scrollHeight;
  }

  async function send(){
    const msg = input.value.trim();
    if(!msg) return;
    addBubble(msg,'me'); input.value=''; input.focus();

    try{
      const res = await fetch('<?= e(base_url('ai_chat.php')) ?>', {
        method:'POST',
        headers:{'Content-Type':'application/json'},
        body: JSON.stringify({message: msg})
      });
      const data = await res.json();
      addBubble(data.reply || 'Réponse vide','bot');
    }catch(e){
      addBubble("Erreur réseau.",'bot');
    }
  }
  btn.addEventListener('click', send);
  input.addEventListener('keydown', e=>{ if(e.key==='Enter'){ send(); } });
})();
</script>

<?php include __DIR__.'/inc/footer.php'; ?>
