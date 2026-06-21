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

$status = $_GET['status'] ?? 'pending';
$valid  = ['pending','confirmed','completed','cancelled','no_show','all'];
if (!in_array($status, $valid)) $status = 'pending';

$sql = "
    SELECT a.id, a.appointment_date, a.start_time, a.end_time, a.status, a.reason, a.notes,
           up.first_name AS pf, up.last_name AS pl, up.phone
    FROM appointments a
    JOIN patients p ON a.patient_id=p.id
    JOIN users up ON p.user_id=up.id
    WHERE a.doctor_id=?";
$params = [$doctorId];
if ($status !== 'all') { $sql .= " AND a.status=?"; $params[] = $status; }
$sql .= " ORDER BY a.appointment_date ASC, a.start_time ASC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$appointments = $stmt->fetchAll();

$counts = $db->prepare("
    SELECT status, COUNT(*) AS n FROM appointments WHERE doctor_id=? GROUP BY status");
$counts->execute([$doctorId]);
$cMap = [];
foreach ($counts->fetchAll() as $r) $cMap[$r['status']] = (int)$r['n'];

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
        <div class="topbar__subtitle"><?= count($appointments) ?> résultat<?= count($appointments)>1?'s':'' ?></div>
      </div>
    </div>
  </header>

  <main class="dashboard-main">
    <?= renderFlash() ?>

    <!-- Onglets de filtre -->
    <div class="d-flex gap-2 flex-wrap mb-5">
      <?php foreach ([
        ['all','Tous',null,'bi-grid'],
        ['pending','En attente',$cMap['pending']??0,'bi-hourglass-split'],
        ['confirmed','Confirmés',$cMap['confirmed']??0,'bi-check-circle'],
        ['completed','Terminés',$cMap['completed']??0,'bi-check2-all'],
        ['cancelled','Annulés',$cMap['cancelled']??0,'bi-x-circle'],
        ['no_show','Absents',$cMap['no_show']??0,'bi-person-x'],
      ] as [$v,$l,$n,$ic]): ?>
      <a href="?status=<?= $v ?>" class="filter-chip <?= $status===$v?'active':'' ?>">
        <i class="bi <?= $ic ?>"></i> <?= $l ?>
        <?php if ($n !== null && $n > 0): ?>
          <span style="background:var(--primary-500);color:white;border-radius:var(--radius-full);font-size:.68rem;padding:1px 7px;margin-left:3px;"><?= $n ?></span>
        <?php endif; ?>
      </a>
      <?php endforeach; ?>
    </div>

    <?php if (empty($appointments)): ?>
      <div class="card-modern">
        <div class="empty-state">
          <div class="empty-state__icon"><i class="bi bi-calendar-x"></i></div>
          <div class="empty-state__title">Aucun rendez-vous dans cette catégorie</div>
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
            <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.5rem;">
              <div>
                <div style="font-weight:700;font-size:.95rem;"><?= e($a['pf'].' '.$a['pl']) ?></div>
                <div style="font-size:.8rem;color:var(--text-secondary);">
                  <i class="bi bi-clock"></i> <?= formatTime($a['start_time']) ?> – <?= formatTime($a['end_time']) ?>
                  <?php if ($a['phone']): ?>&nbsp;·&nbsp;<i class="bi bi-telephone"></i> <?= e($a['phone']) ?><?php endif; ?>
                </div>
              </div>
              <?= statusLabel($a['status']) ?>
            </div>
            <?php if ($a['reason']): ?>
            <div style="margin-top:.5rem;padding:.5rem .85rem;background:var(--gray-50);border-radius:var(--radius-md);font-size:.82rem;color:var(--text-secondary);">
              <i class="bi bi-chat-text me-1"></i><?= e($a['reason']) ?>
            </div>
            <?php endif; ?>
            <?php if ($a['notes']): ?>
            <div style="margin-top:.4rem;padding:.5rem .85rem;background:var(--success-50);border-radius:var(--radius-md);font-size:.82rem;color:var(--success-600);">
              <i class="bi bi-clipboard2-pulse me-1"></i><?= e($a['notes']) ?>
            </div>
            <?php endif; ?>
          </div>
          <?php if (in_array($a['status'],['pending','confirmed'])): ?>
          <div style="display:flex;flex-direction:column;gap:.4rem;flex-shrink:0;">
            <?php if ($a['status']==='pending'): ?>
              <a href="<?= BASE_URL ?>/doctor/confirm.php?id=<?= $a['id'] ?>&action=confirm&redirect=/doctor/appointments.php?status=<?= $status ?>"
                 class="btn btn-teal btn-sm" onclick="return confirm('Confirmer ce RDV ?')">
                <i class="bi bi-check-lg"></i> Confirmer
              </a>
            <?php endif; ?>
            <?php if ($a['status']==='confirmed'): ?>
              <a href="<?= BASE_URL ?>/doctor/confirm.php?id=<?= $a['id'] ?>&action=complete&redirect=/doctor/appointments.php?status=<?= $status ?>"
                 class="btn btn-teal btn-sm" onclick="return confirm('Marquer terminé ?')">
                <i class="bi bi-check2-all"></i> Terminer
              </a>
              <a href="<?= BASE_URL ?>/doctor/confirm.php?id=<?= $a['id'] ?>&action=no_show&redirect=/doctor/appointments.php?status=<?= $status ?>"
                 class="btn btn-ghost btn-sm" onclick="return confirm('Patient absent ?')">
                <i class="bi bi-person-x"></i> Absent
              </a>
            <?php endif; ?>
            <a href="<?= BASE_URL ?>/doctor/confirm.php?id=<?= $a['id'] ?>&action=cancel&redirect=/doctor/appointments.php?status=<?= $status ?>"
               class="btn btn-ghost btn-sm" onclick="return confirm('Annuler ce RDV ?')">
              <i class="bi bi-x-lg text-danger"></i>
            </a>
          </div>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>
</div>
<?php include BASE_PATH . '/includes/footer.php'; ?>
