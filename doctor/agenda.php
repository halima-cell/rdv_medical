<?php
define('BASE_PATH', dirname(__DIR__));
define('BASE_URL',  '/rdv_medical');
require_once BASE_PATH . '/includes/functions.php';
requireRole('doctor');

$db   = getDB();
$user = currentUser();

$ds = $db->prepare("SELECT id FROM doctors WHERE user_id = ?");
$ds->execute([$user['id']]);
$doctorId = $ds->fetch()['id'] ?? null;

$pc = $db->prepare("SELECT COUNT(*) FROM appointments WHERE doctor_id=? AND status='pending'");
$pc->execute([$doctorId]);
$_SESSION['pending_count'] = (int)$pc->fetchColumn();

$view         = $_GET['view']  ?? 'day';
$selectedDate = $_GET['date']  ?? date('Y-m-d');

$appts = [];
if ($view === 'day' && $doctorId) {
    $s = $db->prepare("
        SELECT a.id, a.start_time, a.end_time, a.status, a.reason,
               up.first_name AS pf, up.last_name AS pl, up.phone
        FROM appointments a
        JOIN patients p ON a.patient_id=p.id
        JOIN users up ON p.user_id=up.id
        WHERE a.doctor_id=? AND a.appointment_date=? AND a.status != 'cancelled'
        ORDER BY a.start_time");
    $s->execute([$doctorId, $selectedDate]);
    $appts = $s->fetchAll();
} elseif ($view === 'week' && $doctorId) {
    $weekStart = date('Y-m-d', strtotime('monday this week', strtotime($selectedDate)));
    $weekEnd   = date('Y-m-d', strtotime('+6 days', strtotime($weekStart)));
    $s = $db->prepare("
        SELECT a.id, a.appointment_date, a.start_time, a.status,
               up.first_name AS pf, up.last_name AS pl
        FROM appointments a
        JOIN patients p ON a.patient_id=p.id
        JOIN users up ON p.user_id=up.id
        WHERE a.doctor_id=? AND a.appointment_date BETWEEN ? AND ? AND a.status != 'cancelled'
        ORDER BY a.appointment_date, a.start_time");
    $s->execute([$doctorId, $weekStart, $weekEnd]);
    $allW = $s->fetchAll();
    $weekDays = [];
    for ($i=0; $i<7; $i++) {
        $d = date('Y-m-d', strtotime("+$i days", strtotime($weekStart)));
        $weekDays[$d] = [];
    }
    foreach ($allW as $a) $weekDays[$a['appointment_date']][] = $a;
}

$prevDate = date('Y-m-d', strtotime(($view==='week'?'-7 days':'-1 day'), strtotime($selectedDate)));
$nextDate = date('Y-m-d', strtotime(($view==='week'?'+7 days':'+1 day'), strtotime($selectedDate)));

$pageTitle = 'Mon agenda';
include BASE_PATH . '/includes/header.php';
include BASE_PATH . '/includes/sidebar.php';
?>
<div class="dashboard-layout">
  <header class="topbar">
    <div>
      <button id="sidebar-toggle" class="btn btn-ghost btn-icon me-3 d-lg-none"><i class="bi bi-list fs-5"></i></button>
      <div>
        <div class="topbar__title">Mon agenda</div>
        <div class="topbar__subtitle"><?= formatDate($selectedDate,'d F Y') ?></div>
      </div>
    </div>
    <div class="d-flex gap-2">
      <a href="?view=day&date=<?= $selectedDate ?>"  class="btn <?= $view==='day'  ?'btn-primary-custom':'btn-ghost' ?> btn-sm">Jour</a>
      <a href="?view=week&date=<?= $selectedDate ?>" class="btn <?= $view==='week' ?'btn-primary-custom':'btn-ghost' ?> btn-sm">Semaine</a>
    </div>
  </header>

  <main class="dashboard-main">
    <?= renderFlash() ?>

    <!-- Navigation date -->
    <div class="d-flex align-items-center justify-content-between mb-5">
      <a href="?view=<?= $view ?>&date=<?= $prevDate ?>" class="btn btn-ghost btn-icon"><i class="bi bi-chevron-left"></i></a>
      <div class="d-flex gap-2 align-items-center">
        <form method="GET" style="display:inline;">
          <input type="hidden" name="view" value="<?= $view ?>">
          <input type="date" name="date" value="<?= $selectedDate ?>" class="form-control-custom"
                 style="max-width:170px;" onchange="this.form.submit()">
        </form>
        <a href="?view=<?= $view ?>&date=<?= date('Y-m-d') ?>" class="btn btn-ghost btn-sm">Aujourd'hui</a>
      </div>
      <a href="?view=<?= $view ?>&date=<?= $nextDate ?>" class="btn btn-ghost btn-icon"><i class="bi bi-chevron-right"></i></a>
    </div>

    <?php if ($view === 'day'): ?>
    <div class="card-modern">
      <?php if (empty($appts)): ?>
        <div class="empty-state">
          <div class="empty-state__icon"><i class="bi bi-calendar3"></i></div>
          <div class="empty-state__title">Aucun rendez-vous ce jour</div>
          <p class="empty-state__text">Votre journée du <?= formatDate($selectedDate,'d F Y') ?> est libre.</p>
        </div>
      <?php else: ?>
        <?php foreach ($appts as $a): ?>
        <div style="display:flex;align-items:center;gap:1rem;padding:1rem 1.25rem;border-bottom:1px solid var(--border-light);">
          <div style="text-align:center;min-width:68px;">
            <div style="font-weight:700;color:var(--primary-600);"><?= formatTime($a['start_time']) ?></div>
            <div style="font-size:.72rem;color:var(--text-muted);"><?= formatTime($a['end_time']) ?></div>
          </div>
          <div class="avatar avatar--sm" style="background:var(--teal-100);color:var(--teal-600);">
            <?= avatarInitials($a['pf'],$a['pl']) ?>
          </div>
          <div style="flex:1;min-width:0;">
            <div style="font-weight:600;font-size:.9rem;"><?= e($a['pf'].' '.$a['pl']) ?></div>
            <div style="font-size:.78rem;color:var(--text-secondary);"><?= e($a['reason']?:'Consultation') ?></div>
          </div>
          <?= statusLabel($a['status']) ?>
          <div class="dropdown">
            <button class="btn btn-ghost btn-icon btn-sm" data-bs-toggle="dropdown"><i class="bi bi-three-dots-vertical"></i></button>
            <ul class="dropdown-menu dropdown-menu-end">
              <?php if ($a['status']==='pending'): ?>
                <li><a class="dropdown-item" href="<?= BASE_URL ?>/doctor/confirm.php?id=<?= $a['id'] ?>&action=confirm&redirect=/doctor/agenda.php?view=<?= $view ?>&date=<?= $selectedDate ?>"
                   onclick="return confirm('Confirmer ce RDV ?')"><i class="bi bi-check-lg me-2 text-success"></i>Confirmer</a></li>
              <?php endif; ?>
              <?php if ($a['status']==='confirmed'): ?>
                <li><a class="dropdown-item" href="<?= BASE_URL ?>/doctor/confirm.php?id=<?= $a['id'] ?>&action=complete&redirect=/doctor/agenda.php?view=<?= $view ?>&date=<?= $selectedDate ?>"
                   onclick="return confirm('Marquer comme terminé ?')"><i class="bi bi-check2-all me-2 text-success"></i>Terminer</a></li>
                <li><a class="dropdown-item" href="<?= BASE_URL ?>/doctor/confirm.php?id=<?= $a['id'] ?>&action=no_show&redirect=/doctor/agenda.php?view=<?= $view ?>&date=<?= $selectedDate ?>"
                   onclick="return confirm('Patient absent ?')"><i class="bi bi-person-x me-2 text-warning"></i>Absent</a></li>
              <?php endif; ?>
              <?php if (in_array($a['status'],['pending','confirmed'])): ?>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item text-danger" href="<?= BASE_URL ?>/doctor/confirm.php?id=<?= $a['id'] ?>&action=cancel&redirect=/doctor/agenda.php?view=<?= $view ?>&date=<?= $selectedDate ?>"
                   onclick="return confirm('Annuler ce RDV ?')"><i class="bi bi-x-lg me-2"></i>Annuler</a></li>
              <?php endif; ?>
            </ul>
          </div>
        </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <?php else: /* week view */ ?>
    <div class="row g-3">
      <?php foreach ($weekDays as $date => $dayAppts):
        $isToday = $date === date('Y-m-d');
        $dayNum  = date('d', strtotime($date));
        $dayName = formatDate($date, 'D'); ?>
      <div class="col">
        <div class="card-modern h-100">
          <div class="card-header text-center" style="<?= $isToday?'background:var(--primary-50);color:var(--primary-600);':'' ?>">
            <div style="font-size:.7rem;text-transform:uppercase;letter-spacing:.05em;"><?= $dayName ?></div>
            <div style="font-size:1.1rem;font-weight:700;"><?= $dayNum ?></div>
          </div>
          <div class="card-body p-2" style="min-height:180px;">
            <?php if (empty($dayAppts)): ?>
              <div style="text-align:center;padding:1.5rem 0;color:var(--text-muted);font-size:.75rem;">—</div>
            <?php else: ?>
              <?php foreach ($dayAppts as $a): ?>
              <a href="?view=day&date=<?= $date ?>" style="display:block;margin-bottom:6px;text-decoration:none;">
                <div style="background:var(--primary-50);border-left:3px solid var(--primary-500);border-radius:var(--radius-sm);padding:5px 8px;font-size:.73rem;">
                  <div style="font-weight:700;color:var(--primary-600);"><?= formatTime($a['start_time']) ?></div>
                  <div style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;color:var(--text-primary);"><?= e($a['pf'].' '.$a['pl']) ?></div>
                </div>
              </a>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

  </main>
</div>
<?php include BASE_PATH . '/includes/footer.php'; ?>
