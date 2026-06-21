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

$stats    = ['a_venir'=>0,'termines'=>0,'annules'=>0,'medecins'=>0];
$upcoming = [];
$history  = [];

if ($patientId) {
    $st = $db->prepare("SELECT
        SUM(status IN ('confirmed','pending')) AS a_venir,
        SUM(status='completed')               AS termines,
        SUM(status='cancelled')               AS annules,
        COUNT(DISTINCT doctor_id)             AS medecins
        FROM appointments WHERE patient_id = ?");
    $st->execute([$patientId]);
    $stats = $st->fetch() ?: $stats;

    $up = $db->prepare("
        SELECT a.id, a.appointment_date, a.start_time, a.end_time, a.status, a.reason,
               ud.first_name AS doc_first, ud.last_name AS doc_last,
               s.name AS specialty, d.consultation_fee
        FROM appointments a
        JOIN doctors d ON a.doctor_id=d.id
        JOIN users ud ON d.user_id=ud.id
        JOIN specialties s ON d.specialty_id=s.id
        WHERE a.patient_id=? AND a.status IN ('pending','confirmed') AND a.appointment_date>=CURDATE()
        ORDER BY a.appointment_date ASC, a.start_time ASC LIMIT 5");
    $up->execute([$patientId]);
    $upcoming = $up->fetchAll();

    $hi = $db->prepare("
        SELECT a.id, a.appointment_date, a.start_time, a.status,
               ud.first_name AS doc_first, ud.last_name AS doc_last, s.name AS specialty
        FROM appointments a
        JOIN doctors d ON a.doctor_id=d.id
        JOIN users ud ON d.user_id=ud.id
        JOIN specialties s ON d.specialty_id=s.id
        WHERE a.patient_id=? AND a.status IN ('completed','cancelled','no_show')
        ORDER BY a.appointment_date DESC LIMIT 5");
    $hi->execute([$patientId]);
    $history = $hi->fetchAll();
}

$pageTitle = 'Tableau de bord';
include BASE_PATH . '/includes/header.php';
include BASE_PATH . '/includes/sidebar.php';
?>
<div class="dashboard-layout">
  <header class="topbar">
    <div>
      <button id="sidebar-toggle" class="btn btn-ghost btn-icon me-3 d-lg-none"><i class="bi bi-list fs-5"></i></button>
      <div>
        <div class="topbar__title">Tableau de bord</div>
        <div class="topbar__subtitle">Bonjour <?= e($user['first_name']) ?> 👋 — <?= formatDate(date('Y-m-d'),'d F Y') ?></div>
      </div>
    </div>
    <a href="<?= BASE_URL ?>/patient/book.php" class="btn btn-primary-custom btn-sm">
      <i class="bi bi-plus-circle"></i> Nouveau RDV
    </a>
  </header>

  <main class="dashboard-main">
    <?= renderFlash() ?>

    <!-- Stats -->
    <div class="row g-3 mb-5">
      <?php foreach ([
        ['RDV à venir',  $stats['a_venir'],  'bi-calendar-check', 'blue'],
        ['Terminés',     $stats['termines'], 'bi-check-circle',   'green'],
        ['Annulés',      $stats['annules'],  'bi-x-circle',       'orange'],
        ['Médecins vus', $stats['medecins'], 'bi-person-badge',   'teal'],
      ] as $i => [$lbl,$val,$ico,$col]): ?>
      <div class="col-6 col-lg-3">
        <div class="stat-card stat-card--<?= $col ?>">
          <div class="stat-card__icon"><i class="bi <?= $ico ?>"></i></div>
          <div class="stat-card__value"><?= (int)$val ?></div>
          <div class="stat-card__label"><?= $lbl ?></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <div class="row g-4">
      <!-- Prochains RDV -->
      <div class="col-lg-7">
        <div class="card-modern">
          <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="bi bi-calendar-event me-2 text-primary"></i>Prochains rendez-vous</span>
            <a href="<?= BASE_URL ?>/patient/appointments.php" class="btn btn-ghost btn-sm">Voir tout</a>
          </div>
          <div class="card-body p-0">
            <?php if (empty($upcoming)): ?>
              <div class="empty-state">
                <div class="empty-state__icon"><i class="bi bi-calendar-x"></i></div>
                <div class="empty-state__title">Aucun rendez-vous à venir</div>
                <a href="<?= BASE_URL ?>/patient/book.php" class="btn btn-primary-custom btn-sm mt-3">
                  <i class="bi bi-plus-circle"></i> Réserver
                </a>
              </div>
            <?php else: ?>
              <div style="padding:1rem;display:flex;flex-direction:column;gap:.75rem;">
                <?php foreach ($upcoming as $a): ?>
                <div class="appt-card appt-card--<?= $a['status'] ?>">
                  <div class="appt-card__date">
                    <div class="appt-card__day"><?= date('d', strtotime($a['appointment_date'])) ?></div>
                    <div class="appt-card__month"><?= date('M', strtotime($a['appointment_date'])) ?></div>
                  </div>
                  <div style="flex:1;min-width:0;">
                    <div style="font-weight:700;font-size:.9rem;">Dr. <?= e($a['doc_first'].' '.$a['doc_last']) ?></div>
                    <div style="font-size:.8rem;color:var(--text-secondary);">
                      <?= e($a['specialty']) ?> · <?= formatTime($a['start_time']) ?>
                    </div>
                    <?php if ($a['reason']): ?>
                      <div style="font-size:.78rem;color:var(--text-muted);margin-top:4px;"><?= e($a['reason']) ?></div>
                    <?php endif; ?>
                  </div>
                  <div style="display:flex;flex-direction:column;align-items:flex-end;gap:.5rem;">
                    <?= statusLabel($a['status']) ?>
                    <?php if (in_array($a['status'],['pending','confirmed'])): ?>
                      <a href="<?= BASE_URL ?>/patient/cancel.php?id=<?= $a['id'] ?>"
                         class="btn btn-ghost btn-sm" style="font-size:.75rem;padding:.3rem .7rem;"
                         onclick="return confirm('Annuler ce rendez-vous ?')">
                        <i class="bi bi-x-circle text-danger"></i> Annuler
                      </a>
                    <?php endif; ?>
                  </div>
                </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- Colonne droite -->
      <div class="col-lg-5" style="display:flex;flex-direction:column;gap:1rem;">
        <!-- Accès rapide -->
        <div class="card-modern">
          <div class="card-header"><i class="bi bi-lightning-charge me-2 text-warning"></i>Accès rapide</div>
          <div class="card-body" style="display:flex;flex-direction:column;gap:.5rem;">
            <?php foreach ([
              [BASE_URL.'/patient/book.php',        'bi-plus-circle',   'Nouveau rendez-vous'],
              [BASE_URL.'/doctors.php',              'bi-search',        'Chercher un médecin'],
              [BASE_URL.'/patient/appointments.php', 'bi-clock-history', 'Mes rendez-vous'],
              [BASE_URL.'/patient/profile.php',      'bi-person',        'Mon profil'],
            ] as [$url,$ico,$lbl]): ?>
            <a href="<?= $url ?>"
               style="display:flex;align-items:center;gap:.75rem;padding:.7rem 1rem;border:1px solid var(--border-light);border-radius:var(--radius-md);text-decoration:none;color:var(--text-primary);transition:all .15s;"
               onmouseover="this.style.background='var(--primary-50)';this.style.borderColor='var(--primary-300)'"
               onmouseout="this.style.background='';this.style.borderColor='var(--border-light)'">
              <i class="bi <?= $ico ?>" style="color:var(--primary-500);font-size:1.1rem;width:20px;"></i>
              <span style="font-weight:500;font-size:.875rem;"><?= $lbl ?></span>
              <i class="bi bi-chevron-right ms-auto" style="color:var(--text-muted);font-size:.75rem;"></i>
            </a>
            <?php endforeach; ?>
          </div>
        </div>

        <!-- Historique récent -->
        <?php if (!empty($history)): ?>
        <div class="card-modern" style="flex:1;">
          <div class="card-header"><i class="bi bi-clock-history me-2"></i>Historique</div>
          <div class="card-body p-0">
            <?php foreach ($history as $i => $h): ?>
            <div style="padding:.75rem 1.25rem;display:flex;align-items:center;gap:.75rem;<?= $i<count($history)-1?'border-bottom:1px solid var(--border-light)':'' ?>">
              <div class="avatar avatar--sm" style="background:var(--gray-100);color:var(--gray-600);font-size:.7rem;">
                <?= avatarInitials($h['doc_first'],$h['doc_last']) ?>
              </div>
              <div style="flex:1;min-width:0;">
                <div style="font-weight:600;font-size:.82rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                  Dr. <?= e($h['doc_first'].' '.$h['doc_last']) ?>
                </div>
                <div style="font-size:.75rem;color:var(--text-secondary);"><?= formatDate($h['appointment_date']) ?></div>
              </div>
              <?= statusLabel($h['status']) ?>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </main>
</div>
<?php include BASE_PATH . '/includes/footer.php'; ?>
