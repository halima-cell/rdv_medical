<?php
define('BASE_PATH', dirname(__DIR__));
define('BASE_URL',  '/rdv_medical');
require_once BASE_PATH . '/includes/functions.php';
requireRole('admin');

$db = getDB();
$_SESSION['pending_doctors_count'] = (int)$db->query("SELECT COUNT(*) FROM doctors WHERE verification_status='pending'")->fetchColumn();

$status = sanitize($_GET['status'] ?? '');
$q      = sanitize($_GET['q']      ?? '');
$page   = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;

$where  = ['1=1'];
$params = [];
if ($status) { $where[] = 'a.status = ?'; $params[] = $status; }
if ($q) {
    $where[] = '(up.first_name LIKE ? OR up.last_name LIKE ? OR ud.first_name LIKE ? OR ud.last_name LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}
$whereStr = implode(' AND ', $where);

$countStmt = $db->prepare("
    SELECT COUNT(*) FROM appointments a
    JOIN patients p ON a.patient_id=p.id JOIN users up ON p.user_id=up.id
    JOIN doctors d  ON a.doctor_id=d.id  JOIN users ud ON d.user_id=ud.id
    WHERE $whereStr");
$countStmt->execute($params);
$pag = paginate((int)$countStmt->fetchColumn(), $page, $perPage);

$sql = "
    SELECT a.id, a.appointment_date, a.start_time, a.end_time, a.status, a.reason,
           up.first_name AS pf, up.last_name AS pl,
           ud.first_name AS df, ud.last_name AS dl,
           s.name AS specialty, d.consultation_fee
    FROM appointments a
    JOIN patients p  ON a.patient_id=p.id  JOIN users up ON p.user_id=up.id
    JOIN doctors  d  ON a.doctor_id=d.id   JOIN users ud ON d.user_id=ud.id
    JOIN specialties s ON d.specialty_id=s.id
    WHERE $whereStr
    ORDER BY a.appointment_date DESC, a.start_time DESC
    LIMIT {$pag['perPage']} OFFSET {$pag['offset']}";
$stmt = $db->prepare($sql);
$stmt->execute($params);
$appointments = $stmt->fetchAll();

$pageTitle = 'Tous les rendez-vous';
include BASE_PATH . '/includes/header.php';
include BASE_PATH . '/includes/sidebar.php';
?>
<div class="dashboard-layout">
  <header class="topbar">
    <div>
      <button id="sidebar-toggle" class="btn btn-ghost btn-icon me-3 d-lg-none"><i class="bi bi-list fs-5"></i></button>
      <div>
        <div class="topbar__title">Rendez-vous</div>
        <div class="topbar__subtitle"><?= $pag['total'] ?> au total</div>
      </div>
    </div>
  </header>

  <main class="dashboard-main">
    <?= renderFlash() ?>

    <!-- Filtres -->
    <form method="GET" class="mb-5">
      <div class="row g-3 align-items-end">
        <div class="col-md-5">
          <div class="input-icon-wrapper">
            <i class="bi bi-search input-icon"></i>
            <input type="text" name="q" class="form-control-custom" placeholder="Nom patient ou médecin..." value="<?= e($q) ?>">
          </div>
        </div>
        <div class="col-md-4">
          <select name="status" class="form-control-custom">
            <option value="">Tous les statuts</option>
            <?php foreach (['pending'=>'En attente','confirmed'=>'Confirmé','completed'=>'Terminé','cancelled'=>'Annulé','no_show'=>'Absent'] as $v=>$l): ?>
              <option value="<?= $v ?>" <?= $status===$v?'selected':'' ?>><?= $l ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
          <button type="submit" class="btn btn-primary-custom flex-fill">
            <i class="bi bi-funnel"></i> Filtrer
          </button>
          <?php if ($status || $q): ?>
            <a href="<?= BASE_URL ?>/admin/appointments.php" class="btn btn-ghost">
              <i class="bi bi-x-lg"></i>
            </a>
          <?php endif; ?>
        </div>
      </div>
    </form>

    <div class="card-modern">
      <div style="overflow-x:auto;">
        <table class="table-modern">
          <thead>
            <tr>
              <th>Patient</th><th>Médecin</th><th>Spécialité</th>
              <th>Date</th><th>Heure</th><th>Tarif</th><th>Statut</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($appointments)): ?>
              <tr><td colspan="7" style="text-align:center;padding:2.5rem;color:var(--text-muted);">
                Aucun rendez-vous trouvé.
              </td></tr>
            <?php endif; ?>
            <?php foreach ($appointments as $a): ?>
            <tr>
              <td>
                <div style="display:flex;align-items:center;gap:.6rem;">
                  <div class="avatar avatar--sm" style="background:var(--teal-100);color:var(--teal-600);font-size:.65rem;">
                    <?= avatarInitials($a['pf'],$a['pl']) ?>
                  </div>
                  <span style="font-weight:500;"><?= e($a['pf'].' '.$a['pl']) ?></span>
                </div>
              </td>
              <td>
                <div style="display:flex;align-items:center;gap:.6rem;">
                  <div class="avatar avatar--sm" style="background:var(--primary-100);color:var(--primary-600);font-size:.65rem;">
                    <?= avatarInitials($a['df'],$a['dl']) ?>
                  </div>
                  <span>Dr. <?= e($a['df'].' '.$a['dl']) ?></span>
                </div>
              </td>
              <td><span class="tag tag--blue"><?= e($a['specialty']) ?></span></td>
              <td><?= formatDate($a['appointment_date']) ?></td>
              <td><?= formatTime($a['start_time']) ?></td>
              <td style="font-weight:600;color:var(--primary-600);"><?= formatPrice((float)$a['consultation_fee']) ?></td>
              <td><?= statusLabel($a['status']) ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <?php if ($pag['pages'] > 1): ?>
      <div style="padding:1rem 1.25rem;border-top:1px solid var(--border-light);">
        <nav>
          <ul class="pagination pagination-custom justify-content-center mb-0">
            <?php if ($pag['page'] > 1): ?>
              <li class="page-item"><a class="page-link" href="?page=<?= $pag['page']-1 ?>&status=<?= e($status) ?>&q=<?= e($q) ?>">‹</a></li>
            <?php endif; ?>
            <?php for ($p=max(1,$pag['page']-2); $p<=min($pag['pages'],$pag['page']+2); $p++): ?>
              <li class="page-item <?= $p===$pag['page']?'active':'' ?>">
                <a class="page-link" href="?page=<?= $p ?>&status=<?= e($status) ?>&q=<?= e($q) ?>"><?= $p ?></a>
              </li>
            <?php endfor; ?>
            <?php if ($pag['page'] < $pag['pages']): ?>
              <li class="page-item"><a class="page-link" href="?page=<?= $pag['page']+1 ?>&status=<?= e($status) ?>&q=<?= e($q) ?>">›</a></li>
            <?php endif; ?>
          </ul>
        </nav>
      </div>
      <?php endif; ?>
    </div>
  </main>
</div>
<?php include BASE_PATH . '/includes/footer.php'; ?>
