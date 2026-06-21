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

$patientId = (int)($_GET['id'] ?? 0);

$pStmt = $db->prepare("
    SELECT p.id, up.first_name, up.last_name, up.email, up.phone,
           p.birth_date, p.gender, p.blood_group, p.address, p.emergency_contact
    FROM patients p
    JOIN users up ON p.user_id=up.id
    WHERE p.id=?
      AND EXISTS (SELECT 1 FROM appointments WHERE doctor_id=? AND patient_id=p.id)
");
$pStmt->execute([$patientId,$doctorId]);
$patient = $pStmt->fetch();

if (!$patient) {
    setFlash('danger','Patient introuvable ou accès non autorisé.');
    redirect('/doctor/patients.php');
}

$history = $db->prepare("
    SELECT * FROM appointments
    WHERE doctor_id=? AND patient_id=?
    ORDER BY appointment_date DESC, start_time DESC");
$history->execute([$doctorId,$patientId]);
$appointments = $history->fetchAll();

$genders     = ['male'=>'Homme','female'=>'Femme','other'=>'Autre'];
$completedNb = array_sum(array_map(fn($a)=>$a['status']==='completed'?1:0, $appointments));

$pageTitle = 'Dossier — '.$patient['first_name'].' '.$patient['last_name'];
include BASE_PATH . '/includes/header.php';
include BASE_PATH . '/includes/sidebar.php';
?>
<div class="dashboard-layout">
  <header class="topbar">
    <div>
      <button id="sidebar-toggle" class="btn btn-ghost btn-icon me-3 d-lg-none"><i class="bi bi-list fs-5"></i></button>
      <div>
        <div class="topbar__title">Dossier patient</div>
        <div class="topbar__subtitle"><?= e($patient['first_name'].' '.$patient['last_name']) ?></div>
      </div>
    </div>
    <a href="<?= BASE_URL ?>/doctor/patients.php" class="btn btn-ghost btn-sm">
      <i class="bi bi-arrow-left"></i> Retour à la liste
    </a>
  </header>

  <main class="dashboard-main">
    <?= renderFlash() ?>
    <div class="row g-4">

      <!-- Carte patient -->
      <div class="col-lg-4">
        <div class="card-modern">
          <div class="card-body text-center" style="padding:2rem;">
            <div class="avatar avatar--xl mx-auto mb-3" style="background:linear-gradient(135deg,var(--teal-500),var(--primary-500));">
              <?= avatarInitials($patient['first_name'],$patient['last_name']) ?>
            </div>
            <h4 style="margin-bottom:4px;"><?= e($patient['first_name'].' '.$patient['last_name']) ?></h4>
            <p style="font-size:.82rem;color:var(--text-secondary);margin-bottom:1rem;"><?= e($patient['email']) ?></p>
            <div class="d-flex justify-content-center gap-2 flex-wrap mb-3">
              <?php if ($patient['blood_group']): ?>
                <span class="tag tag--blue">🩸 <?= e($patient['blood_group']) ?></span>
              <?php endif; ?>
              <?php if ($patient['gender']): ?>
                <span class="tag tag--teal"><?= e($genders[$patient['gender']]??'') ?></span>
              <?php endif; ?>
            </div>
            <div style="display:flex;justify-content:center;gap:1.5rem;padding:1rem;background:var(--gray-50);border-radius:var(--radius-md);">
              <div style="text-align:center;">
                <div style="font-size:1.3rem;font-weight:700;color:var(--primary-600);"><?= count($appointments) ?></div>
                <div style="font-size:.72rem;color:var(--text-muted);">RDV total</div>
              </div>
              <div style="text-align:center;">
                <div style="font-size:1.3rem;font-weight:700;color:var(--success-600);"><?= $completedNb ?></div>
                <div style="font-size:.72rem;color:var(--text-muted);">Consultations</div>
              </div>
            </div>
          </div>
          <div class="card-body" style="padding-top:0;">
            <?php $rows=[
              ['bi-telephone','Téléphone',$patient['phone']],
              ['bi-calendar','Date de naissance',$patient['birth_date']?formatDate($patient['birth_date']):null],
              ['bi-geo-alt','Adresse',$patient['address']],
              ['bi-telephone-plus','Contact urgence',$patient['emergency_contact']],
            ]; ?>
            <?php foreach ($rows as [$ic,$lbl,$val]): ?>
              <?php if ($val): ?>
              <div style="display:flex;gap:.75rem;padding:.6rem 0;border-bottom:1px solid var(--border-light);font-size:.85rem;">
                <i class="bi <?= $ic ?>" style="color:var(--primary-400);margin-top:2px;width:16px;flex-shrink:0;"></i>
                <div>
                  <div style="font-size:.7rem;color:var(--text-muted);font-weight:700;text-transform:uppercase;letter-spacing:.05em;"><?= $lbl ?></div>
                  <div><?= e($val) ?></div>
                </div>
              </div>
              <?php endif; ?>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <!-- Historique RDV -->
      <div class="col-lg-8">
        <div class="card-modern">
          <div class="card-header">
            <i class="bi bi-clock-history me-2 text-primary"></i>Historique des consultations (<?= count($appointments) ?>)
          </div>
          <div class="card-body p-0">
            <?php if (empty($appointments)): ?>
              <div class="empty-state">
                <div class="empty-state__icon"><i class="bi bi-calendar-x"></i></div>
                <div class="empty-state__title">Aucune consultation enregistrée</div>
              </div>
            <?php else: ?>
              <?php foreach ($appointments as $i=>$a): ?>
              <div style="padding:1.1rem 1.25rem;<?= $i<count($appointments)-1?'border-bottom:1px solid var(--border-light)':'' ?>">
                <div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:.5rem;">
                  <div>
                    <div style="font-weight:600;font-size:.9rem;">
                      <i class="bi bi-calendar2 me-1" style="color:var(--primary-400);"></i>
                      <?= formatDate($a['appointment_date'],'d F Y') ?>
                      <span style="font-weight:400;color:var(--text-muted);"> · <?= formatTime($a['start_time']) ?></span>
                    </div>
                    <?php if ($a['reason']): ?>
                      <p style="margin:.4rem 0 0;font-size:.83rem;color:var(--text-secondary);">
                        <i class="bi bi-chat-text me-1"></i><?= e($a['reason']) ?>
                      </p>
                    <?php endif; ?>
                    <?php if ($a['notes']): ?>
                      <div style="margin-top:.5rem;padding:.6rem .9rem;background:var(--success-50);border-radius:var(--radius-md);font-size:.83rem;color:var(--success-600);">
                        <i class="bi bi-clipboard2-pulse me-1"></i><strong>Notes :</strong> <?= e($a['notes']) ?>
                      </div>
                    <?php endif; ?>
                  </div>
                  <?= statusLabel($a['status']) ?>
                </div>
                <?php if ($a['status']==='confirmed'): ?>
                <div class="d-flex gap-2 mt-2">
                  <a href="<?= BASE_URL ?>/doctor/confirm.php?id=<?= $a['id'] ?>&action=complete&redirect=/doctor/patient_record.php?id=<?= $patientId ?>"
                     class="btn btn-teal btn-sm" onclick="return confirm('Marquer comme terminé ?')">
                    <i class="bi bi-check2-all"></i> Terminer
                  </a>
                  <a href="<?= BASE_URL ?>/doctor/confirm.php?id=<?= $a['id'] ?>&action=no_show&redirect=/doctor/patient_record.php?id=<?= $patientId ?>"
                     class="btn btn-ghost btn-sm" onclick="return confirm('Patient absent ?')">
                    <i class="bi bi-person-x"></i> Absent
                  </a>
                </div>
                <?php endif; ?>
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
