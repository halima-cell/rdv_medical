<?php
define('BASE_PATH', dirname(__DIR__));
define('BASE_URL',  '/rdv_medical');
require_once BASE_PATH . '/includes/functions.php';
requireRole('doctor');

$db   = getDB();
$user = currentUser();

$ds = $db->prepare("SELECT id, consultation_fee FROM doctors WHERE user_id = ?");
$ds->execute([$user['id']]);
$doc = $ds->fetch();
$doctorId = $doc['id'] ?? null;

$stats = ['today'=>0,'tomorrow'=>0,'patients'=>0,'pending'=>0,'completed_month'=>0];

if ($doctorId) {
    $st = $db->prepare("SELECT
        SUM(appointment_date=CURDATE() AND status IN ('confirmed','pending'))                               AS today,
        SUM(appointment_date=DATE_ADD(CURDATE(),INTERVAL 1 DAY) AND status IN ('confirmed','pending'))     AS tomorrow,
        COUNT(DISTINCT patient_id)                                                                         AS patients,
        SUM(status='pending')                                                                              AS pending,
        SUM(status='completed' AND MONTH(appointment_date)=MONTH(CURDATE()) AND YEAR(appointment_date)=YEAR(CURDATE())) AS completed_month
        FROM appointments WHERE doctor_id=?");
    $st->execute([$doctorId]);
    $stats = $st->fetch() ?: $stats;
}

$_SESSION['pending_count'] = (int)($stats['pending'] ?? 0);
$revenueMonth = (float)($stats['completed_month'] ?? 0) * (float)($doc['consultation_fee'] ?? 0);

// RDV du jour
$todayAppts = [];
if ($doctorId) {
    $td = $db->prepare("
        SELECT a.id, a.start_time, a.end_time, a.status, a.reason,
               up.first_name AS pat_first, up.last_name AS pat_last, up.phone
        FROM appointments a
        JOIN patients p ON a.patient_id=p.id
        JOIN users up ON p.user_id=up.id
        WHERE a.doctor_id=? AND a.appointment_date=CURDATE() AND a.status NOT IN ('cancelled')
        ORDER BY a.start_time ASC");
    $td->execute([$doctorId]);
    $todayAppts = $td->fetchAll();
}

// Demandes en attente
$pendingAppts = [];
if ($doctorId) {
    $pe = $db->prepare("
        SELECT a.id, a.appointment_date, a.start_time, a.reason,
               up.first_name AS pat_first, up.last_name AS pat_last
        FROM appointments a
        JOIN patients p ON a.patient_id=p.id
        JOIN users up ON p.user_id=up.id
        WHERE a.doctor_id=? AND a.status='pending'
        ORDER BY a.appointment_date ASC, a.start_time ASC LIMIT 5");
    $pe->execute([$doctorId]);
    $pendingAppts = $pe->fetchAll();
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
        <div class="topbar__subtitle">Bonjour Dr. <?= e($user['last_name']) ?> — <?= formatDate(date('Y-m-d'),'d F Y') ?></div>
      </div>
    </div>
    <a href="<?= BASE_URL ?>/doctor/agenda.php" class="btn btn-primary-custom btn-sm">
      <i class="bi bi-calendar3"></i> Agenda
    </a>
  </header>

  <main class="dashboard-main">
    <?= renderFlash() ?>

    <!-- Stats -->
    <div class="row g-3 mb-5">
      <?php foreach ([
        ["Aujourd'hui", $stats['today'],    'bi-calendar-day',    'blue'],
        ['Demain',      $stats['tomorrow'], 'bi-calendar-week',   'teal'],
        ['Patients',    $stats['patients'], 'bi-people',          'green'],
        ['En attente',  $stats['pending'],  'bi-hourglass-split', 'orange'],
      ] as [$lbl,$val,$ico,$col]): ?>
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
      <!-- RDV du jour -->
      <div class="col-lg-7">
        <div class="card-modern">
          <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="bi bi-calendar-day me-2 text-primary"></i>Aujourd'hui</span>
            <a href="<?= BASE_URL ?>/doctor/agenda.php" class="btn btn-ghost btn-sm">Agenda complet</a>
          </div>
          <div class="card-body p-0">
            <?php if (empty($todayAppts)): ?>
              <div class="empty-state">
                <div class="empty-state__icon"><i class="bi bi-cup-hot"></i></div>
                <div class="empty-state__title">Aucun rendez-vous aujourd'hui</div>
              </div>
            <?php else: ?>
              <?php foreach ($todayAppts as $a): ?>
              <div style="display:flex;align-items:center;gap:1rem;padding:1rem 1.25rem;border-bottom:1px solid var(--border-light);">
                <div style="text-align:center;min-width:55px;">
                  <div style="font-weight:700;color:var(--primary-600);"><?= formatTime($a['start_time']) ?></div>
                  <div style="font-size:.72rem;color:var(--text-muted);"><?= formatTime($a['end_time']) ?></div>
                </div>
                <div class="avatar avatar--sm" style="background:var(--teal-100);color:var(--teal-600);">
                  <?= avatarInitials($a['pat_first'],$a['pat_last']) ?>
                </div>
                <div style="flex:1;min-width:0;">
                  <div style="font-weight:600;font-size:.9rem;"><?= e($a['pat_first'].' '.$a['pat_last']) ?></div>
                  <div style="font-size:.78rem;color:var(--text-secondary);"><?= e($a['reason'] ?: 'Consultation') ?></div>
                </div>
                <?= statusLabel($a['status']) ?>
                <?php if ($a['status']==='confirmed'): ?>
                <a href="<?= BASE_URL ?>/doctor/confirm.php?id=<?= $a['id'] ?>&action=complete&redirect=/doctor/dashboard.php"
                   class="btn btn-teal btn-sm" onclick="return confirm('Marquer comme terminé ?')">
                  <i class="bi bi-check2-all"></i>
                </a>
                <?php elseif ($a['status']==='pending'): ?>
                <a href="<?= BASE_URL ?>/doctor/confirm.php?id=<?= $a['id'] ?>&action=confirm&redirect=/doctor/dashboard.php"
                   class="btn btn-teal btn-sm" onclick="return confirm('Confirmer ce RDV ?')">
                  <i class="bi bi-check-lg"></i>
                </a>
                <?php endif; ?>
              </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- Colonne droite -->
      <div class="col-lg-5" style="display:flex;flex-direction:column;gap:1rem;">
        <!-- Revenu -->
        <div class="card-modern">
          <div class="card-body" style="background:linear-gradient(135deg,var(--primary-600),var(--teal-500));color:white;border-radius:var(--radius-lg);">
            <div style="display:flex;align-items:center;gap:1rem;">
              <div style="width:48px;height:48px;background:rgba(255,255,255,.2);border-radius:var(--radius-md);display:flex;align-items:center;justify-content:center;font-size:1.3rem;">
                <i class="bi bi-cash-stack"></i>
              </div>
              <div>
                <div style="font-size:.82rem;opacity:.85;">Revenus ce mois</div>
                <div style="font-size:1.5rem;font-weight:700;"><?= formatPrice($revenueMonth) ?></div>
              </div>
            </div>
          </div>
        </div>

        <!-- Demandes en attente -->
        <div class="card-modern" style="flex:1;">
          <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="bi bi-hourglass-split me-2" style="color:var(--warning-500);"></i>En attente</span>
            <?php if ($_SESSION['pending_count'] > 0): ?>
              <span class="tag tag--orange"><?= $_SESSION['pending_count'] ?></span>
            <?php endif; ?>
          </div>
          <div class="card-body p-0">
            <?php if (empty($pendingAppts)): ?>
              <div class="empty-state" style="padding:2rem;">
                <div class="empty-state__icon" style="font-size:2rem;"><i class="bi bi-check2-circle"></i></div>
                <div class="empty-state__title" style="font-size:.9rem;">Tout est à jour !</div>
              </div>
            <?php else: ?>
              <?php foreach ($pendingAppts as $a): ?>
              <div style="padding:.85rem 1.25rem;border-bottom:1px solid var(--border-light);">
                <div style="font-weight:600;font-size:.875rem;"><?= e($a['pat_first'].' '.$a['pat_last']) ?></div>
                <div style="font-size:.78rem;color:var(--text-secondary);margin:.2rem 0 .6rem;">
                  <?= formatDate($a['appointment_date']) ?> à <?= formatTime($a['start_time']) ?>
                </div>
                <div class="d-flex gap-2">
                  <a href="<?= BASE_URL ?>/doctor/confirm.php?id=<?= $a['id'] ?>&action=confirm&redirect=/doctor/dashboard.php"
                     class="btn btn-teal btn-sm" style="flex:1;justify-content:center;" onclick="return confirm('Confirmer ce RDV ?')">
                    <i class="bi bi-check-lg"></i> Confirmer
                  </a>
                  <a href="<?= BASE_URL ?>/doctor/confirm.php?id=<?= $a['id'] ?>&action=cancel&redirect=/doctor/dashboard.php"
                     class="btn btn-ghost btn-sm" style="flex:1;justify-content:center;" onclick="return confirm('Refuser ce RDV ?')">
                    <i class="bi bi-x-lg"></i> Refuser
                  </a>
                </div>
              </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </main>
</div>
<?php include BASE_PATH . '/includes/footer.php'; ?>
