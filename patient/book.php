<?php
define('BASE_PATH', dirname(__DIR__));
define('BASE_URL',  '/rdv_medical');
require_once BASE_PATH . '/includes/functions.php';
requireRole('patient');

$db   = getDB();
$user = currentUser();

$ps = $db->prepare("SELECT id FROM patients WHERE user_id = ?");
$ps->execute([$user['id']]);
$patientId = $ps->fetch()['id'] ?? null;

if (!$patientId) {
    setFlash('danger', 'Profil patient introuvable. Veuillez compléter votre profil.');
    redirect('/patient/profile.php');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $doctorId = (int)($_POST['doctor_id']       ?? 0);
    $date     = $_POST['appointment_date']       ?? '';
    $time     = $_POST['start_time']             ?? '';
    $reason   = sanitize($_POST['reason']        ?? '');

    if (!$doctorId) $errors[] = 'Veuillez choisir un médecin.';
    if (!$date)     $errors[] = 'Veuillez choisir une date.';
    if (!$time)     $errors[] = 'Veuillez choisir un créneau.';
    if (!$reason)   $errors[] = 'Veuillez indiquer le motif de consultation.';

    if (empty($errors) && strtotime($date) < strtotime(date('Y-m-d'))) {
        $errors[] = 'La date ne peut pas être dans le passé.';
    }

    // Vérifier que le médecin est approuvé
    if (empty($errors)) {
        $chkDoc = $db->prepare("SELECT d.id FROM doctors d JOIN users u ON d.user_id=u.id
                                WHERE d.id=? AND d.verification_status='approved' AND u.status='active'");
        $chkDoc->execute([$doctorId]);
        if (!$chkDoc->fetch()) $errors[] = 'Ce médecin n\'est pas disponible.';
    }

    // Vérifier la disponibilité du créneau
    if (empty($errors)) {
        $chk = $db->prepare("SELECT COUNT(*) FROM appointments
                             WHERE doctor_id=? AND appointment_date=? AND start_time=?
                               AND status NOT IN ('cancelled')");
        $chk->execute([$doctorId, $date, $time]);
        if ((int)$chk->fetchColumn() > 0) {
            $errors[] = 'Ce créneau est déjà pris. Veuillez en choisir un autre.';
        }
    }

    if (empty($errors)) {
        $endTime = date('H:i:s', strtotime($time . ' +30 minutes'));
        $db->prepare("INSERT INTO appointments (doctor_id,patient_id,appointment_date,start_time,end_time,reason,status)
                      VALUES (?,?,?,?,?,?,'pending')")
           ->execute([$doctorId, $patientId, $date, $time, $endTime, $reason]);
        setFlash('success', 'Votre demande de rendez-vous a été envoyée ! Le médecin va la confirmer prochainement.');
        redirect('/patient/appointments.php');
    }
}

$doctors = $db->query("
    SELECT d.id, d.consultation_fee, d.experience_years,
           u.first_name, u.last_name,
           s.name AS specialty
    FROM doctors d
    JOIN users u ON d.user_id=u.id
    JOIN specialties s ON d.specialty_id=s.id
    WHERE u.status='active' AND d.verification_status='approved'
    ORDER BY s.name, u.first_name")->fetchAll();

// Grouper par spécialité
$bySpecialty = [];
foreach ($doctors as $doc) {
    $bySpecialty[$doc['specialty']][] = $doc;
}

$preselect = (int)($_GET['doctor_id'] ?? 0);

$specialtyIcons = [
    'Cardiologie'=>'❤️','Dentisterie'=>'🦷','Dermatologie'=>'🩹','Ophtalmologie'=>'👁️',
    'Pédiatrie'=>'👶','Médecine générale'=>'🩺','Neurologie'=>'🧠','Gynécologie'=>'🌸',
    'Orthopédie'=>'🦴','ORL'=>'👂',
];

$pageTitle = 'Prendre un rendez-vous';
include BASE_PATH . '/includes/header.php';
include BASE_PATH . '/includes/sidebar.php';
?>
<div class="dashboard-layout">
  <header class="topbar">
    <div>
      <button id="sidebar-toggle" class="btn btn-ghost btn-icon me-3 d-lg-none">
        <i class="bi bi-list fs-5"></i>
      </button>
      <div>
        <div class="topbar__title">Nouveau rendez-vous</div>
        <div class="topbar__subtitle">Réservation en 4 étapes simples</div>
      </div>
    </div>
    <a href="<?= BASE_URL ?>/patient/dashboard.php" class="btn btn-ghost btn-sm">
      <i class="bi bi-x-lg"></i> Annuler
    </a>
  </header>

  <main class="dashboard-main">
    <?= renderFlash() ?>

    <?php if (!empty($errors)): ?>
    <div style="background:var(--danger-100);color:var(--danger-600);border-radius:var(--radius-md);padding:1rem 1.2rem;margin-bottom:1.5rem;font-size:.875rem;">
      <ul style="margin:0;padding-left:1.2rem;">
        <?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>

    <div class="row justify-content-center">
      <div class="col-lg-9">
        <div class="card-modern">
          <div class="card-body" style="padding:2rem;">

            <!-- Wizard steps -->
            <div class="wizard-steps mb-5">
              <?php foreach ([1=>'Médecin',2=>'Date & heure',3=>'Motif',4=>'Confirmation'] as $n=>$lbl): ?>
              <div class="wizard-step" id="step-indicator-<?= $n ?>">
                <div class="wizard-step__num"><?= $n ?></div>
                <span class="wizard-step__label"><?= $lbl ?></span>
              </div>
              <?php endforeach; ?>
            </div>

            <form method="POST" id="bookForm" novalidate>
              <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
              <input type="hidden" name="doctor_id" id="selectedDoctorId" value="<?= $preselect ?: '' ?>">

              <!-- ── Étape 1 : Médecin ── -->
              <div class="wizard-content" id="wc1">
                <h4 style="margin-bottom:1.5rem;">Choisissez un médecin</h4>

                <?php if (empty($doctors)): ?>
                  <div class="empty-state">
                    <div class="empty-state__icon"><i class="bi bi-person-badge"></i></div>
                    <div class="empty-state__title">Aucun médecin disponible</div>
                  </div>
                <?php else: ?>

                <!-- Filtre par spécialité -->
                <div class="d-flex gap-2 flex-wrap mb-4">
                  <button type="button" class="filter-chip active" onclick="filterSpec('')">Toutes</button>
                  <?php foreach (array_keys($bySpecialty) as $sp): ?>
                    <button type="button" class="filter-chip" onclick="filterSpec('<?= e($sp) ?>')">
                      <?= $specialtyIcons[$sp] ?? '' ?> <?= e($sp) ?>
                    </button>
                  <?php endforeach; ?>
                </div>

                <div class="row g-3" id="doctorList">
                  <?php foreach ($doctors as $doc): ?>
                  <div class="col-md-6 doctor-item" data-specialty="<?= e($doc['specialty']) ?>">
                    <label class="doc-card <?= $preselect===$doc['id']?'doc-card--selected':'' ?>"
                           data-id="<?= $doc['id'] ?>"
                           style="display:flex;align-items:center;gap:.9rem;padding:1rem;border:2px solid var(--border-light);border-radius:var(--radius-md);cursor:pointer;transition:all .15s;<?= $preselect===$doc['id']?'border-color:var(--primary-500);background:var(--primary-50);':'' ?>">
                      <div class="avatar avatar--md" style="background:var(--primary-100);color:var(--primary-600);flex-shrink:0;">
                        <?= avatarInitials($doc['first_name'],$doc['last_name']) ?>
                      </div>
                      <div style="flex:1;min-width:0;">
                        <div style="font-weight:700;font-size:.9rem;">Dr. <?= e($doc['first_name'].' '.$doc['last_name']) ?></div>
                        <div style="font-size:.78rem;color:var(--text-secondary);"><?= $specialtyIcons[$doc['specialty']]??'' ?> <?= e($doc['specialty']) ?></div>
                        <div style="font-size:.78rem;margin-top:3px;">
                          <span style="color:var(--primary-600);font-weight:700;"><?= formatPrice((float)$doc['consultation_fee']) ?></span>
                          &nbsp;·&nbsp;<?= $doc['experience_years'] ?> ans d'exp.
                        </div>
                      </div>
                      <i class="bi bi-check-circle-fill text-primary" style="font-size:1.2rem;opacity:<?= $preselect===$doc['id']?'1':'0' ?>;flex-shrink:0;"></i>
                    </label>
                  </div>
                  <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <div class="d-flex justify-content-end mt-4">
                  <button type="button" class="btn btn-primary-custom" onclick="nextStep(1)">
                    Continuer <i class="bi bi-arrow-right"></i>
                  </button>
                </div>
              </div>

              <!-- ── Étape 2 : Date & heure ── -->
              <div class="wizard-content d-none" id="wc2">
                <h4 style="margin-bottom:1.5rem;">Choisissez une date et un créneau</h4>
                <div class="row g-4">
                  <div class="col-md-5">
                    <label class="form-label-custom">Date du rendez-vous</label>
                    <input type="date" name="appointment_date" id="apptDate" class="form-control-custom"
                           min="<?= date('Y-m-d',strtotime('+1 day')) ?>"
                           max="<?= date('Y-m-d',strtotime('+60 days')) ?>"
                           value="<?= date('Y-m-d',strtotime('+1 day')) ?>" required>
                    <p style="font-size:.78rem;color:var(--text-muted);margin-top:.5rem;">
                      <i class="bi bi-info-circle"></i> Réservation possible jusqu'à 60 jours.
                    </p>
                  </div>
                  <div class="col-md-7">
                    <label class="form-label-custom">Créneaux disponibles (durée 30 min)</label>
                    <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:8px;" id="slotsGrid">
                      <?php
                      $slots = [];
                      for ($h = 8; $h < 17; $h++) {
                          foreach (['00','30'] as $m) $slots[] = sprintf('%02d:%s', $h, $m);
                      }
                      foreach ($slots as $sl): ?>
                      <label class="slot-opt" style="text-align:center;padding:.55rem .5rem;border:1.5px solid var(--border-light);border-radius:var(--radius-md);cursor:pointer;font-size:.82rem;font-weight:600;transition:all .13s;">
                        <input type="radio" name="start_time" value="<?= $sl ?>:00" style="display:none;" required>
                        <?= $sl ?>
                      </label>
                      <?php endforeach; ?>
                    </div>
                  </div>
                </div>
                <div class="d-flex justify-content-between mt-4">
                  <button type="button" class="btn btn-ghost" onclick="prevStep(2)"><i class="bi bi-arrow-left"></i> Retour</button>
                  <button type="button" class="btn btn-primary-custom" onclick="nextStep(2)">Continuer <i class="bi bi-arrow-right"></i></button>
                </div>
              </div>

              <!-- ── Étape 3 : Motif ── -->
              <div class="wizard-content d-none" id="wc3">
                <h4 style="margin-bottom:1.5rem;">Motif de la consultation</h4>
                <div class="form-group">
                  <label class="form-label-custom">Décrivez brièvement votre motif de visite *</label>
                  <textarea name="reason" class="form-control-custom" rows="5"
                    placeholder="Ex : Douleurs thoraciques depuis 3 jours, contrôle annuel, renouvellement d'ordonnance, vaccination..." required></textarea>
                </div>
                <div class="d-flex justify-content-between mt-4">
                  <button type="button" class="btn btn-ghost" onclick="prevStep(3)"><i class="bi bi-arrow-left"></i> Retour</button>
                  <button type="button" class="btn btn-primary-custom" onclick="nextStep(3)">Continuer <i class="bi bi-arrow-right"></i></button>
                </div>
              </div>

              <!-- ── Étape 4 : Confirmation ── -->
              <div class="wizard-content d-none" id="wc4">
                <h4 style="margin-bottom:1.5rem;">Confirmez votre rendez-vous</h4>
                <div style="background:var(--primary-50);border:1px solid #93c5fd;border-radius:var(--radius-lg);padding:1.5rem;" id="summary"></div>
                <p style="font-size:.8rem;color:var(--text-muted);margin-top:1rem;">
                  <i class="bi bi-info-circle me-1"></i>
                  Votre demande sera envoyée au médecin pour confirmation. Vous recevrez une notification dès qu'il l'aura acceptée.
                </p>
                <div class="d-flex justify-content-between mt-4">
                  <button type="button" class="btn btn-ghost" onclick="prevStep(4)"><i class="bi bi-arrow-left"></i> Retour</button>
                  <button type="submit" class="btn btn-primary-custom btn-lg">
                    <i class="bi bi-check-circle"></i> Confirmer le rendez-vous
                  </button>
                </div>
              </div>

            </form>
          </div>
        </div>
      </div>
    </div>
  </main>
</div>

<style>
.doc-card:hover { border-color:var(--primary-300) !important; }
.doc-card--selected { border-color:var(--primary-500) !important; background:var(--primary-50) !important; }
.slot-opt:hover { border-color:var(--primary-400); background:var(--primary-50); }
.slot-opt.selected { border-color:var(--primary-600); background:var(--primary-600); color:white; }
.slot-opt.taken { opacity:.35; cursor:not-allowed; background:var(--gray-100); }
</style>

<script>
const doctorsData = <?= json_encode(array_map(fn($d)=>[
    'id'=>$d['id'],
    'name'=>'Dr. '.$d['first_name'].' '.$d['last_name'],
    'specialty'=>$d['specialty'],
    'fee'=>$d['consultation_fee'],
], $doctors)) ?>;

let curStep = 1;

// Sélection médecin
document.querySelectorAll('.doc-card').forEach(card => {
    card.addEventListener('click', () => {
        document.querySelectorAll('.doc-card').forEach(c => {
            c.classList.remove('doc-card--selected');
            c.querySelector('.bi-check-circle-fill').style.opacity = '0';
        });
        card.classList.add('doc-card--selected');
        card.querySelector('.bi-check-circle-fill').style.opacity = '1';
        document.getElementById('selectedDoctorId').value = card.dataset.id;
    });
});

// Filtre spécialité
function filterSpec(sp) {
    document.querySelectorAll('.filter-chip').forEach(c => c.classList.remove('active'));
    event.target.classList.add('active');
    document.querySelectorAll('.doctor-item').forEach(item => {
        item.style.display = (!sp || item.dataset.specialty === sp) ? '' : 'none';
    });
}

// Sélection créneau
document.querySelectorAll('.slot-opt').forEach(sl => {
    sl.addEventListener('click', () => {
        document.querySelectorAll('.slot-opt').forEach(s => s.classList.remove('selected'));
        sl.classList.add('selected');
        sl.querySelector('input').checked = true;
    });
});

function showStep(n) {
    document.querySelectorAll('.wizard-content').forEach(el => el.classList.add('d-none'));
    document.getElementById('wc'+n).classList.remove('d-none');
    document.querySelectorAll('[id^="step-indicator-"]').forEach((el,i) => {
        el.classList.remove('active','completed');
        if (i+1 < n) el.classList.add('completed');
        if (i+1 === n) el.classList.add('active');
    });
    curStep = n;
    if (n === 4) buildSummary();
}

function nextStep(from) {
    if (from === 1 && !document.getElementById('selectedDoctorId').value) {
        alert('Veuillez sélectionner un médecin.'); return;
    }
    if (from === 2 && !document.querySelector('input[name="start_time"]:checked')) {
        alert('Veuillez choisir un créneau horaire.'); return;
    }
    if (from === 3 && !document.querySelector('textarea[name="reason"]').value.trim()) {
        alert('Veuillez indiquer le motif de la consultation.'); return;
    }
    showStep(from + 1);
}
function prevStep(from) { showStep(from - 1); }

function buildSummary() {
    const docId = document.getElementById('selectedDoctorId').value;
    const doc   = doctorsData.find(d => d.id == docId);
    const date  = document.getElementById('apptDate').value;
    const time  = (document.querySelector('input[name="start_time"]:checked')?.value || '').substring(0,5);
    const reason= document.querySelector('textarea[name="reason"]').value;
    const dateStr = date ? new Date(date+'T00:00:00').toLocaleDateString('fr-FR',{weekday:'long',day:'numeric',month:'long',year:'numeric'}) : '—';

    document.getElementById('summary').innerHTML = `
        <div style="display:flex;flex-direction:column;gap:.6rem;font-size:.9rem;">
            <div style="display:flex;justify-content:space-between;padding:.5rem 0;border-bottom:1px solid var(--border-light);">
                <span style="color:var(--text-secondary);">Médecin</span>
                <strong>${doc?.name||'—'}</strong>
            </div>
            <div style="display:flex;justify-content:space-between;padding:.5rem 0;border-bottom:1px solid var(--border-light);">
                <span style="color:var(--text-secondary);">Spécialité</span>
                <span>${doc?.specialty||'—'}</span>
            </div>
            <div style="display:flex;justify-content:space-between;padding:.5rem 0;border-bottom:1px solid var(--border-light);">
                <span style="color:var(--text-secondary);">Date</span>
                <strong>${dateStr}</strong>
            </div>
            <div style="display:flex;justify-content:space-between;padding:.5rem 0;border-bottom:1px solid var(--border-light);">
                <span style="color:var(--text-secondary);">Heure</span>
                <strong>${time||'—'}</strong>
            </div>
            <div style="display:flex;justify-content:space-between;padding:.5rem 0;border-bottom:1px solid var(--border-light);">
                <span style="color:var(--text-secondary);">Tarif</span>
                <strong style="color:var(--primary-600);">${doc?.fee||0} DT</strong>
            </div>
            <div style="padding:.5rem 0;">
                <span style="color:var(--text-secondary);">Motif :</span>
                <p style="margin:.4rem 0 0;font-size:.88rem;">${reason}</p>
            </div>
        </div>`;
}

// Init
showStep(1);
<?php if ($preselect): ?>
document.querySelectorAll('.doc-card').forEach(c => {
    if (c.dataset.id === '<?= $preselect ?>') { c.click(); }
});
<?php endif; ?>
</script>
<?php include BASE_PATH . '/includes/footer.php'; ?>
