<?php
// ─────────────────────────────────────────────
//  admin/doctors.php — CRUD + validation médecins
// ─────────────────────────────────────────────
define('BASE_PATH', dirname(__DIR__));
define('BASE_URL',  '/rdv_medical');

require_once BASE_PATH . '/includes/functions.php';
requireRole('admin');
$_SESSION['pending_doctors_count'] = (int)getDB()->query("SELECT COUNT(*) FROM doctors WHERE verification_status='pending'")->fetchColumn();

$db = getDB();

// ── Actions POST ──────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $fn=sanitize($_POST['first_name']??''); $ln=sanitize($_POST['last_name']??'');
        $email=sanitize($_POST['email']??'');   $phone=sanitize($_POST['phone']??'');
        $pwd=$_POST['password']??'';            $spec=(int)($_POST['specialty_id']??0);
        $lic=sanitize($_POST['license_number']??''); $exp=(int)($_POST['experience_years']??0);
        $fee=(float)($_POST['consultation_fee']??0); $bio=sanitize($_POST['biography']??'');

        if (empty($fn)||empty($ln)||empty($email)||empty($pwd)||empty($lic)) {
            setFlash('danger', 'Tous les champs obligatoires doivent être remplis.');
        } else {
            $chk = $db->prepare("SELECT id FROM users WHERE email = ?"); $chk->execute([$email]);
            if ($chk->fetch()) { setFlash('danger', 'Cet email est déjà utilisé.'); }
            else {
                $db->beginTransaction();
                try {
                    // Ajouté par l'admin → directement actif et approuvé
                    $db->prepare("INSERT INTO users (first_name,last_name,email,phone,password,role,status) VALUES (?,?,?,?,?,'doctor','active')")
                       ->execute([$fn,$ln,$email,$phone,hashPassword($pwd)]);
                    $uid = $db->lastInsertId();
                    $db->prepare("INSERT INTO doctors (user_id,specialty_id,license_number,experience_years,consultation_fee,biography,verification_status) VALUES (?,?,?,?,?,?,'approved')")
                       ->execute([$uid,$spec,$lic,$exp,$fee,$bio]);
                    $db->commit();
                    setFlash('success', "Dr. $fn $ln ajouté et approuvé directement.");
                } catch (Exception $ex) { $db->rollBack(); setFlash('danger', 'Erreur : '.$ex->getMessage()); }
            }
        }
        redirect('/admin/doctors.php');
    }

    if ($action === 'approve') {
        $docId = (int)($_POST['doctor_id'] ?? 0);
        $db->prepare("UPDATE doctors SET verification_status='approved', rejection_reason=NULL WHERE id=?")->execute([$docId]);
        $uid = $db->prepare("SELECT user_id FROM doctors WHERE id=?"); $uid->execute([$docId]);
        $db->prepare("UPDATE users SET status='active' WHERE id=?")->execute([$uid->fetchColumn()]);
        setFlash('success', 'Médecin approuvé. Son compte est maintenant actif.');
        redirect('/admin/doctors.php');
    }

    if ($action === 'reject') {
        $docId  = (int)($_POST['doctor_id'] ?? 0);
        $reason = sanitize($_POST['rejection_reason'] ?? '');
        $db->prepare("UPDATE doctors SET verification_status='rejected', rejection_reason=? WHERE id=?")->execute([$reason,$docId]);
        $uid = $db->prepare("SELECT user_id FROM doctors WHERE id=?"); $uid->execute([$docId]);
        $db->prepare("UPDATE users SET status='inactive' WHERE id=?")->execute([$uid->fetchColumn()]);
        setFlash('warning', 'Médecin rejeté.');
        redirect('/admin/doctors.php');
    }

    if ($action === 'toggle_status') {
        $uid=(int)($_POST['user_id']??0); $cur=$_POST['current_status']??'';
        $new = $cur==='active' ? 'inactive' : 'active';
        $db->prepare("UPDATE users SET status=? WHERE id=? AND role='doctor'")->execute([$new,$uid]);
        setFlash('success', 'Statut du médecin mis à jour.');
        redirect('/admin/doctors.php');
    }

    if ($action === 'delete') {
        $uid=(int)($_POST['user_id']??0);
        $a = $db->prepare("SELECT COUNT(*) FROM appointments a JOIN doctors d ON a.doctor_id=d.id WHERE d.user_id=?");
        $a->execute([$uid]);
        if ((int)$a->fetchColumn() > 0) {
            setFlash('warning', 'Impossible de supprimer : ce médecin a des rendez-vous enregistrés. Suspendez-le plutôt.');
        } else {
            $db->prepare("DELETE FROM users WHERE id=? AND role='doctor'")->execute([$uid]);
            setFlash('success', 'Médecin supprimé.');
        }
        redirect('/admin/doctors.php');
    }
}

// ── Chargement ────────────────────────────────
$filter = $_GET['filter'] ?? 'all';
$q      = sanitize($_GET['q'] ?? '');

$sql = "
    SELECT d.id AS doctor_id, d.consultation_fee, d.experience_years, d.license_number,
           d.verification_status, d.rejection_reason,
           u.id AS user_id, u.first_name, u.last_name, u.email, u.phone, u.status, u.created_at,
           s.name AS specialty, COUNT(a.id) AS nb_rdv
    FROM doctors d
    JOIN users u ON d.user_id = u.id
    JOIN specialties s ON d.specialty_id = s.id
    LEFT JOIN appointments a ON a.doctor_id = d.id
    WHERE 1=1
";
$params = [];
if ($filter !== 'all') { $sql .= " AND d.verification_status = ?"; $params[] = $filter; }
if ($q) { $sql .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR s.name LIKE ? OR d.license_number LIKE ?)";
          $params = array_merge($params, ["%$q%","%$q%","%$q%","%$q%"]); }
$sql .= " GROUP BY d.id ORDER BY (d.verification_status='pending') DESC, u.created_at DESC";

$stmt = $db->prepare($sql); $stmt->execute($params);
$doctors = $stmt->fetchAll();

$pendingCount = $db->query("SELECT COUNT(*) FROM doctors WHERE verification_status='pending'")->fetchColumn();
$specialties  = $db->query("SELECT * FROM specialties ORDER BY name")->fetchAll();

$pageTitle = 'Gestion des médecins';
include BASE_PATH . '/includes/header.php';
include BASE_PATH . '/includes/sidebar.php';
?>
<div class="dashboard-layout">
  <header class="topbar">
    <div>
      <button id="sidebar-toggle" class="btn btn-ghost btn-icon me-3 d-lg-none"><i class="bi bi-list fs-5"></i></button>
      <div>
        <div class="topbar__title">Médecins</div>
        <div class="topbar__subtitle"><?= count($doctors) ?> résultat<?= count($doctors)>1?'s':'' ?></div>
      </div>
    </div>
    <button class="btn btn-primary-custom btn-sm" data-bs-toggle="modal" data-bs-target="#addDoctorModal">
      <i class="bi bi-plus-lg"></i> Ajouter un médecin
    </button>
  </header>

  <main class="dashboard-main">
    <?= renderFlash() ?>

    <?php if ($pendingCount > 0): ?>
    <div style="background:#fff8e1;border:1px solid #ffd54f;border-radius:var(--radius-md);padding:1rem 1.2rem;margin-bottom:1.5rem;display:flex;align-items:center;gap:.75rem;">
      <i class="bi bi-exclamation-circle-fill" style="color:#f57f17;font-size:1.2rem;"></i>
      <span style="font-size:.875rem;color:#7a4a00;flex:1;"><strong><?= $pendingCount ?></strong> médecin<?= $pendingCount>1?'s':'' ?> en attente de validation.</span>
      <a href="?filter=pending" class="btn btn-sm" style="background:#f57f17;color:white;">Examiner</a>
    </div>
    <?php endif; ?>

    <!-- Filtres -->
    <div class="d-flex gap-2 mb-4 flex-wrap">
      <a href="?filter=all"      class="filter-chip <?= $filter==='all'?'active':'' ?>">Tous</a>
      <a href="?filter=pending"  class="filter-chip <?= $filter==='pending'?'active':'' ?>">
        <i class="bi bi-hourglass-split"></i> En attente <?= $pendingCount>0 ? "($pendingCount)" : '' ?>
      </a>
      <a href="?filter=approved" class="filter-chip <?= $filter==='approved'?'active':'' ?>">Approuvés</a>
      <a href="?filter=rejected" class="filter-chip <?= $filter==='rejected'?'active':'' ?>">Rejetés</a>
    </div>

    <form method="GET" class="mb-4">
      <input type="hidden" name="filter" value="<?= e($filter) ?>">
      <div class="input-icon-wrapper" style="max-width:360px;">
        <i class="bi bi-search input-icon"></i>
        <input type="text" name="q" class="form-control-custom" placeholder="Nom, spécialité, licence..." value="<?= e($q) ?>">
      </div>
    </form>

    <div class="card-modern">
      <div style="overflow-x:auto;">
        <table class="table-modern">
          <thead>
            <tr><th>Médecin</th><th>Spécialité</th><th>Licence</th><th>Tarif</th><th>RDV</th><th>Validation</th><th>Compte</th><th>Actions</th></tr>
          </thead>
          <tbody>
            <?php if (empty($doctors)): ?>
              <tr><td colspan="8" style="text-align:center;padding:2rem;color:var(--text-muted);">Aucun médecin trouvé.</td></tr>
            <?php endif; ?>
            <?php foreach ($doctors as $doc): ?>
            <tr>
              <td>
                <div style="display:flex;align-items:center;gap:.75rem;">
                  <div class="avatar avatar--sm" style="background:var(--primary-100);color:var(--primary-600);">
                    <?= avatarInitials($doc['first_name'],$doc['last_name']) ?>
                  </div>
                  <div>
                    <div style="font-weight:600;">Dr. <?= e($doc['first_name'].' '.$doc['last_name']) ?></div>
                    <div style="font-size:.78rem;color:var(--text-muted);"><?= e($doc['email']) ?></div>
                  </div>
                </div>
              </td>
              <td><span class="tag tag--blue"><?= e($doc['specialty']) ?></span></td>
              <td style="font-size:.85rem;"><?= e($doc['license_number']) ?></td>
              <td style="font-weight:600;color:var(--primary-600);"><?= formatPrice((float)$doc['consultation_fee']) ?></td>
              <td><?= (int)$doc['nb_rdv'] ?></td>
              <td>
                <?= verificationLabel($doc['verification_status']) ?>
                <?php if ($doc['verification_status']==='rejected' && $doc['rejection_reason']): ?>
                  <div style="font-size:.7rem;color:var(--text-muted);margin-top:3px;" title="<?= e($doc['rejection_reason']) ?>">
                    <i class="bi bi-chat-left-text"></i> <?= e(mb_strimwidth($doc['rejection_reason'],0,30,'…')) ?>
                  </div>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($doc['status']==='active'): ?>
                  <span class="status-badge status-badge--confirmed">Actif</span>
                <?php else: ?>
                  <span class="status-badge status-badge--cancelled">Inactif</span>
                <?php endif; ?>
              </td>
              <td>
                <div class="d-flex gap-1 flex-wrap">
                  <?php if ($doc['verification_status']==='pending'): ?>
                    <form method="POST" style="display:inline;">
                      <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
                      <input type="hidden" name="action" value="approve">
                      <input type="hidden" name="doctor_id" value="<?= $doc['doctor_id'] ?>">
                      <button type="submit" class="btn btn-teal btn-sm" onclick="return confirm('Approuver ce médecin ?')">
                        <i class="bi bi-check-lg"></i> Approuver
                      </button>
                    </form>
                    <button type="button" class="btn btn-ghost btn-sm" data-bs-toggle="modal" data-bs-target="#rejectModal" data-id="<?= $doc['doctor_id'] ?>">
                      <i class="bi bi-x-lg text-danger"></i> Rejeter
                    </button>
                  <?php else: ?>
                    <form method="POST" style="display:inline;">
                      <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
                      <input type="hidden" name="action" value="toggle_status">
                      <input type="hidden" name="user_id" value="<?= $doc['user_id'] ?>">
                      <input type="hidden" name="current_status" value="<?= $doc['status'] ?>">
                      <button type="submit" class="btn btn-ghost btn-sm btn-icon" data-bs-toggle="tooltip"
                              title="<?= $doc['status']==='active'?'Suspendre':'Activer' ?>"
                              onclick="return confirm('<?= $doc['status']==='active'?'Suspendre ce médecin ?':'Réactiver ce médecin ?' ?>')">
                        <i class="bi bi-<?= $doc['status']==='active'?'pause-circle text-warning':'play-circle text-success' ?>"></i>
                      </button>
                    </form>
                  <?php endif; ?>
                  <form method="POST" style="display:inline;">
                    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="user_id" value="<?= $doc['user_id'] ?>">
                    <button type="submit" class="btn btn-ghost btn-sm btn-icon" data-bs-toggle="tooltip" title="Supprimer"
                            onclick="return confirm('Supprimer définitivement ce médecin ?')">
                      <i class="bi bi-trash text-danger"></i>
                    </button>
                  </form>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </main>
</div>

<!-- Modal Ajouter -->
<div class="modal fade modal-custom" id="addDoctorModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title"><i class="bi bi-person-plus me-2 text-primary"></i>Nouveau médecin</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
        <input type="hidden" name="action" value="add">
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-md-6 form-group"><label class="form-label-custom">Prénom *</label><input type="text" name="first_name" class="form-control-custom" required></div>
            <div class="col-md-6 form-group"><label class="form-label-custom">Nom *</label><input type="text" name="last_name" class="form-control-custom" required></div>
            <div class="col-md-6 form-group"><label class="form-label-custom">Email *</label><input type="email" name="email" class="form-control-custom" required></div>
            <div class="col-md-6 form-group"><label class="form-label-custom">Téléphone</label><input type="tel" name="phone" class="form-control-custom"></div>
            <div class="col-md-6 form-group"><label class="form-label-custom">Mot de passe *</label><input type="password" name="password" class="form-control-custom" minlength="8" required></div>
            <div class="col-md-6 form-group">
              <label class="form-label-custom">Spécialité *</label>
              <select name="specialty_id" class="form-control-custom" required>
                <option value="">Choisir...</option>
                <?php foreach ($specialties as $sp): ?><option value="<?= $sp['id'] ?>"><?= e($sp['name']) ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6 form-group"><label class="form-label-custom">N° de licence *</label><input type="text" name="license_number" class="form-control-custom" required></div>
            <div class="col-md-3 form-group"><label class="form-label-custom">Expérience (ans)</label><input type="number" name="experience_years" class="form-control-custom" min="0" value="0"></div>
            <div class="col-md-3 form-group"><label class="form-label-custom">Tarif (DT) *</label><input type="number" name="consultation_fee" class="form-control-custom" min="0" step="0.5" value="50" required></div>
            <div class="col-12 form-group"><label class="form-label-custom">Biographie</label><textarea name="biography" class="form-control-custom" rows="3"></textarea></div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-ghost" data-bs-dismiss="modal">Annuler</button>
          <button type="submit" class="btn btn-primary-custom"><i class="bi bi-check-lg"></i> Ajouter</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal Rejeter -->
<div class="modal fade modal-custom" id="rejectModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title">Rejeter la candidature</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
        <input type="hidden" name="action" value="reject">
        <input type="hidden" name="doctor_id" id="rejectDoctorId">
        <div class="modal-body">
          <label class="form-label-custom">Motif du rejet (visible par le médecin)</label>
          <textarea name="rejection_reason" class="form-control-custom" rows="4" placeholder="Ex : Numéro de licence invalide, documents manquants..." required></textarea>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-ghost" data-bs-dismiss="modal">Annuler</button>
          <button type="submit" class="btn btn-danger-custom"><i class="bi bi-x-lg"></i> Rejeter</button>
        </div>
      </form>
    </div>
  </div>
</div>
<script>
document.getElementById('rejectModal').addEventListener('show.bs.modal', e => {
  document.getElementById('rejectDoctorId').value = e.relatedTarget.dataset.id;
});
</script>
<?php include BASE_PATH . '/includes/footer.php'; ?>
