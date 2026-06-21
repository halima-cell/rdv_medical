<?php
define('BASE_PATH', dirname(__DIR__));
define('BASE_URL',  '/rdv_medical');
require_once BASE_PATH . '/includes/functions.php';
requireRole('doctor');

$db   = getDB();
$user = currentUser();

$ds = $db->prepare("SELECT id FROM doctors WHERE user_id=?");
$ds->execute([$user['id']]);
$doctorId = $ds->fetch()['id'] ?? null;

$pc = $db->prepare("SELECT COUNT(*) FROM appointments WHERE doctor_id=? AND status='pending'");
$pc->execute([$doctorId]);
$_SESSION['pending_count'] = (int)$pc->fetchColumn();

$stmt = $db->prepare("
    SELECT p.id AS patient_id,
           up.first_name, up.last_name, up.phone, up.email,
           pat.blood_group, pat.gender,
           COUNT(a.id)             AS nb_rdv,
           SUM(a.status='completed') AS nb_done,
           MAX(a.appointment_date)   AS last_visit
    FROM appointments a
    JOIN patients pat ON a.patient_id=pat.id
    JOIN patients p   ON p.id=pat.id
    JOIN users up     ON p.user_id=up.id
    WHERE a.doctor_id=?
    GROUP BY p.id
    ORDER BY last_visit DESC");
$stmt->execute([$doctorId]);
$patients = $stmt->fetchAll();

$genders = ['male'=>'Homme','female'=>'Femme','other'=>'Autre'];

$pageTitle = 'Mes patients';
include BASE_PATH . '/includes/header.php';
include BASE_PATH . '/includes/sidebar.php';
?>
<div class="dashboard-layout">
  <header class="topbar">
    <div>
      <button id="sidebar-toggle" class="btn btn-ghost btn-icon me-3 d-lg-none"><i class="bi bi-list fs-5"></i></button>
      <div>
        <div class="topbar__title">Mes patients</div>
        <div class="topbar__subtitle"><?= count($patients) ?> patient<?= count($patients)>1?'s':'' ?> suivi<?= count($patients)>1?'s':'' ?></div>
      </div>
    </div>
    <div class="input-icon-wrapper" style="max-width:280px;">
      <i class="bi bi-search input-icon"></i>
      <input type="text" id="live-search" class="form-control-custom" placeholder="Rechercher un patient...">
    </div>
  </header>

  <main class="dashboard-main">
    <?= renderFlash() ?>

    <?php if (empty($patients)): ?>
      <div class="card-modern">
        <div class="empty-state">
          <div class="empty-state__icon"><i class="bi bi-people"></i></div>
          <div class="empty-state__title">Aucun patient pour le moment</div>
          <p class="empty-state__text">Vos patients apparaîtront ici après leurs premiers rendez-vous.</p>
        </div>
      </div>
    <?php else: ?>
      <div class="card-modern">
        <div style="overflow-x:auto;">
          <table class="table-modern">
            <thead>
              <tr><th>Patient</th><th>Téléphone</th><th>Groupe sanguin</th><th>Genre</th><th>Consultations</th><th>Dernière visite</th><th></th></tr>
            </thead>
            <tbody>
              <?php foreach ($patients as $pat): ?>
              <tr data-search-row>
                <td data-searchable>
                  <div style="display:flex;align-items:center;gap:.75rem;">
                    <div class="avatar avatar--sm" style="background:var(--teal-100);color:var(--teal-600);">
                      <?= avatarInitials($pat['first_name'],$pat['last_name']) ?>
                    </div>
                    <div>
                      <div style="font-weight:600;"><?= e($pat['first_name'].' '.$pat['last_name']) ?></div>
                      <div style="font-size:.75rem;color:var(--text-muted);"><?= e($pat['email']) ?></div>
                    </div>
                  </div>
                </td>
                <td><?= e($pat['phone']?:'—') ?></td>
                <td><?= $pat['blood_group'] ? '<span class="tag tag--blue">🩸 '.e($pat['blood_group']).'</span>' : '—' ?></td>
                <td><?= e($genders[$pat['gender']] ?? '—') ?></td>
                <td><span class="tag tag--teal"><?= (int)$pat['nb_done'] ?> / <?= (int)$pat['nb_rdv'] ?></span></td>
                <td><?= $pat['last_visit'] ? formatDate($pat['last_visit']) : '—' ?></td>
                <td>
                  <a href="<?= BASE_URL ?>/doctor/patient_record.php?id=<?= (int)$pat['patient_id'] ?>"
                     class="btn btn-ghost btn-sm">
                    <i class="bi bi-folder2-open"></i> Dossier
                  </a>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>
  </main>
</div>
<?php include BASE_PATH . '/includes/footer.php'; ?>
