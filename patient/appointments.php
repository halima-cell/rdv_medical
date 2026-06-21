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

$tab = $_GET['tab'] ?? 'upcoming';

$appointments = [];
if ($patientId) {
    if ($tab === 'upcoming') {
        $stmt = $db->prepare("
            SELECT a.id, a.appointment_date, a.start_time, a.end_time, a.status, a.reason,
                   ud.first_name AS doc_first, ud.last_name AS doc_last,
                   s.name AS specialty, d.consultation_fee
            FROM appointments a
            JOIN doctors d  ON a.doctor_id=d.id
            JOIN users ud   ON d.user_id=ud.id
            JOIN specialties s ON d.specialty_id=s.id
            WHERE a.patient_id=? AND a.status IN ('pending','confirmed')
              AND a.appointment_date >= CURDATE()
            ORDER BY a.appointment_date ASC, a.start_time ASC");
    } else {
        $stmt = $db->prepare("
            SELECT a.id, a.appointment_date, a.start_time, a.end_time, a.status, a.reason, a.notes,
                   ud.first_name AS doc_first, ud.last_name AS doc_last,
                   s.name AS specialty, d.consultation_fee
            FROM appointments a
            JOIN doctors d  ON a.doctor_id=d.id
            JOIN users ud   ON d.user_id=ud.id
            JOIN specialties s ON d.specialty_id=s.id
            WHERE a.patient_id=? AND a.status IN ('completed','cancelled','no_show')
            ORDER BY a.appointment_date DESC");
    }
    $stmt->execute([$patientId]);
    $appointments = $stmt->fetchAll();
}

$pageTitle = 'Mes rendez-vous';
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
        <div class="topbar__title">Mes rendez-vous</div>
        <div class="topbar__subtitle">Gérez vos consultations médicales</div>
      </div>
    </div>
    <a href="<?= BASE_URL ?>/patient/book.php" class="btn btn-primary-custom btn-sm">
      <i class="bi bi-plus-circle"></i> Nouveau RDV
    </a>
  </header>

  <main class="dashboard-main">
    <?= renderFlash() ?>

    <!-- Onglets -->
    <div class="d-flex gap-2 mb-5">
      <a href="?tab=upcoming" class="filter-chip <?= $tab==='upcoming'?'active':'' ?>">
        <i class="bi bi-calendar-event"></i> À venir
      </a>
      <a href="?tab=history" class="filter-chip <?= $tab==='history'?'active':'' ?>">
        <i class="bi bi-clock-history"></i> Historique
      </a>
    </div>

    <?php if (empty($appointments)): ?>
      <div class="card-modern">
        <div class="empty-state">
          <div class="empty-state__icon"><i class="bi bi-calendar-x"></i></div>
          <div class="empty-state__title">
            <?= $tab==='upcoming' ? 'Aucun rendez-vous à venir' : 'Aucun historique' ?>
          </div>
          <p class="empty-state__text">
            <?= $tab==='upcoming' ? 'Prenez votre prochaine consultation maintenant.' : 'Vos consultations passées apparaîtront ici.' ?>
          </p>
          <?php if ($tab==='upcoming'): ?>
            <a href="<?= BASE_URL ?>/patient/book.php" class="btn btn-primary-custom btn-sm mt-3">
              <i class="bi bi-plus-circle"></i> Réserver
            </a>
          <?php endif; ?>
        </div>
      </div>
    <?php else: ?>
      <div style="display:flex;flex-direction:column;gap:.75rem;">
        <?php foreach ($appointments as $a): ?>
        <div class="appt-card appt-card--<?= $a['status'] ?> animate-fade-in-up">
          <div class="appt-card__date">
            <div class="appt-card__day"><?= date('d',strtotime($a['appointment_date'])) ?></div>
            <div class="appt-card__month"><?= date('M',strtotime($a['appointment_date'])) ?></div>
          </div>
          <div style="flex:1;min-width:0;">
            <div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:.5rem;">
              <div>
                <div style="font-weight:700;font-size:.95rem;">Dr. <?= e($a['doc_first'].' '.$a['doc_last']) ?></div>
                <div style="font-size:.82rem;color:var(--text-secondary);margin-top:2px;">
                  <span class="tag tag--blue" style="font-size:.72rem;"><?= e($a['specialty']) ?></span>
                  &nbsp;<i class="bi bi-clock"></i> <?= formatTime($a['start_time']) ?> – <?= formatTime($a['end_time']) ?>
                  &nbsp;<i class="bi bi-cash"></i> <?= formatPrice((float)$a['consultation_fee']) ?>
                </div>
              </div>
              <?= statusLabel($a['status']) ?>
            </div>
            <?php if ($a['reason']): ?>
            <div style="margin-top:.6rem;padding:.6rem .9rem;background:var(--gray-50);border-radius:var(--radius-md);font-size:.82rem;color:var(--text-secondary);">
              <i class="bi bi-chat-text me-1"></i><?= e($a['reason']) ?>
            </div>
            <?php endif; ?>
            <?php if (!empty($a['notes'])): ?>
            <div style="margin-top:.4rem;padding:.6rem .9rem;background:var(--success-50);border-radius:var(--radius-md);font-size:.82rem;color:var(--success-600);">
              <i class="bi bi-clipboard2-pulse me-1"></i><strong>Notes médecin :</strong> <?= e($a['notes']) ?>
            </div>
            <?php endif; ?>
          </div>
          <?php if (in_array($a['status'],['pending','confirmed'])): ?>
          <a href="<?= BASE_URL ?>/patient/cancel.php?id=<?= $a['id'] ?>"
             class="btn btn-ghost btn-sm align-self-start"
             onclick="return confirm('Annuler ce rendez-vous ?')">
            <i class="bi bi-x-circle text-danger"></i> Annuler
          </a>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>
</div>
<?php include BASE_PATH . '/includes/footer.php'; ?>
