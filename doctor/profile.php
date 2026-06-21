<?php
define('BASE_PATH', dirname(__DIR__));
define('BASE_URL',  '/rdv_medical');
require_once BASE_PATH . '/includes/functions.php';
requireRole('doctor');

$db   = getDB();
$user = currentUser();

$docStmt = $db->prepare("SELECT d.* FROM doctors d WHERE d.user_id=?");
$docStmt->execute([$user['id']]);
$doctor = $docStmt->fetch();

$pc = $db->prepare("SELECT COUNT(*) FROM appointments WHERE doctor_id=? AND status='pending'");
$pc->execute([$doctor['id']]);
$_SESSION['pending_count'] = (int)$pc->fetchColumn();

$specialties = $db->query("SELECT * FROM specialties ORDER BY name")->fetchAll();

$uStmt = $db->prepare("SELECT * FROM users WHERE id=?");
$uStmt->execute([$user['id']]);
$userData = $uStmt->fetch();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? 'profile';

    if ($action === 'profile') {
        $fn   = sanitize($_POST['first_name']        ?? '');
        $ln   = sanitize($_POST['last_name']         ?? '');
        $phone= sanitize($_POST['phone']             ?? '');
        $bio  = sanitize($_POST['biography']         ?? '');
        $fee  = (float)($_POST['consultation_fee']   ?? 0);
        $exp  = (int)($_POST['experience_years']     ?? 0);
        $spec = (int)($_POST['specialty_id']         ?? 0);

        if (empty($fn)) $errors[] = 'Le prénom est requis.';
        if (empty($ln)) $errors[] = 'Le nom est requis.';
        if ($fee <= 0)  $errors[] = 'Le tarif doit être supérieur à 0.';

        if (empty($errors)) {
            $db->prepare("UPDATE users SET first_name=?,last_name=?,phone=? WHERE id=?")
               ->execute([$fn,$ln,$phone,$user['id']]);
            $db->prepare("UPDATE doctors SET specialty_id=?,experience_years=?,consultation_fee=?,biography=? WHERE id=?")
               ->execute([$spec,$exp,$fee,$bio,$doctor['id']]);
            $_SESSION['user']['first_name'] = $fn;
            $_SESSION['user']['last_name']  = $ln;
            setFlash('success','Profil mis à jour avec succès.');
            redirect('/doctor/profile.php');
        }
    }

    if ($action === 'password') {
        $cur = $_POST['current_password']  ?? '';
        $new = $_POST['new_password']      ?? '';
        $cfm = $_POST['confirm_password']  ?? '';

        $h = $db->prepare("SELECT password FROM users WHERE id=?");
        $h->execute([$user['id']]);
        $hash = $h->fetchColumn();

        if (!verifyPassword($cur,$hash))  $errors[] = 'Mot de passe actuel incorrect.';
        elseif (strlen($new) < 8)         $errors[] = 'Le nouveau mot de passe doit contenir au moins 8 caractères.';
        elseif ($new !== $cfm)            $errors[] = 'Les deux mots de passe ne correspondent pas.';

        if (empty($errors)) {
            $db->prepare("UPDATE users SET password=? WHERE id=?")->execute([hashPassword($new),$user['id']]);
            setFlash('success','Mot de passe modifié avec succès.');
            redirect('/doctor/profile.php');
        }
    }

    // Recharger les données
    $docStmt->execute([$user['id']]);
    $doctor = $docStmt->fetch();
    $uStmt->execute([$user['id']]);
    $userData = $uStmt->fetch();
}

$specName = '';
foreach ($specialties as $sp) { if ($sp['id'] == $doctor['specialty_id']) { $specName=$sp['name']; break; } }

$pageTitle = 'Mon profil';
include BASE_PATH . '/includes/header.php';
include BASE_PATH . '/includes/sidebar.php';
?>
<div class="dashboard-layout">
  <header class="topbar">
    <div>
      <button id="sidebar-toggle" class="btn btn-ghost btn-icon me-3 d-lg-none"><i class="bi bi-list fs-5"></i></button>
      <div>
        <div class="topbar__title">Mon profil</div>
        <div class="topbar__subtitle">Gérez vos informations professionnelles</div>
      </div>
    </div>
  </header>

  <main class="dashboard-main">
    <?= renderFlash() ?>

    <?php if (!empty($errors)): ?>
    <div style="background:var(--danger-100);color:var(--danger-600);border-radius:var(--radius-md);padding:1rem;margin-bottom:1.5rem;font-size:.875rem;">
      <ul style="margin:0;padding-left:1.2rem;"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul>
    </div>
    <?php endif; ?>

    <?php if ($doctor['verification_status'] === 'pending'): ?>
    <div style="background:#fff8e1;border:1.5px solid #ffd54f;border-radius:var(--radius-md);padding:1rem 1.2rem;margin-bottom:1.5rem;display:flex;gap:.75rem;align-items:center;">
      <i class="bi bi-hourglass-split" style="color:#f57f17;font-size:1.2rem;"></i>
      <span style="font-size:.875rem;color:#7a4a00;">Votre compte est <strong>en attente de validation</strong> par un administrateur. Vous pouvez mettre à jour votre profil en attendant.</span>
    </div>
    <?php elseif ($doctor['verification_status'] === 'rejected'): ?>
    <div style="background:var(--danger-100);border:1.5px solid #fca5a5;border-radius:var(--radius-md);padding:1rem 1.2rem;margin-bottom:1.5rem;display:flex;gap:.75rem;align-items:flex-start;">
      <i class="bi bi-x-circle-fill" style="color:var(--danger-600);font-size:1.2rem;margin-top:2px;"></i>
      <div>
        <div style="font-weight:700;color:var(--danger-600);margin-bottom:4px;">Votre candidature a été refusée</div>
        <?php if ($doctor['rejection_reason']): ?>
          <div style="font-size:.875rem;color:var(--danger-600);"><?= e($doctor['rejection_reason']) ?></div>
        <?php endif; ?>
        <div style="font-size:.8rem;color:var(--text-secondary);margin-top:.5rem;">Contactez l'administrateur pour plus d'informations.</div>
      </div>
    </div>
    <?php endif; ?>

    <div class="row g-4">
      <div class="col-lg-4">
        <div class="card-modern text-center" style="padding:2rem;">
          <div class="avatar avatar--xl mx-auto mb-4" style="background:linear-gradient(135deg,var(--primary-600),var(--teal-500));">
            <?= avatarInitials($userData['first_name'],$userData['last_name']) ?>
          </div>
          <h4 style="margin-bottom:4px;">Dr. <?= e($userData['first_name'].' '.$userData['last_name']) ?></h4>
          <p style="color:var(--primary-600);font-weight:600;font-size:.9rem;margin-bottom:.5rem;"><?= e($specName) ?></p>
          <p style="font-size:.82rem;color:var(--text-secondary);margin-bottom:1rem;"><?= e($userData['email']) ?></p>
          <div class="d-flex justify-content-center gap-2 flex-wrap">
            <?= verificationLabel($doctor['verification_status']) ?>
            <div style="background:var(--primary-50);border-radius:var(--radius-full);padding:3px 12px;font-size:.78rem;color:var(--primary-700);font-weight:600;">
              <?= formatPrice((float)$doctor['consultation_fee']) ?>
            </div>
          </div>
          <div style="margin-top:1rem;padding:1rem;background:var(--gray-50);border-radius:var(--radius-md);font-size:.82rem;color:var(--text-secondary);">
            <?= (int)$doctor['experience_years'] ?> ans d'expérience · Licence <?= e($doctor['license_number']) ?>
          </div>
        </div>
      </div>

      <div class="col-lg-8">
        <!-- Informations générales -->
        <div class="card-modern mb-4">
          <div class="card-header"><i class="bi bi-person me-2 text-primary"></i>Informations professionnelles</div>
          <div class="card-body">
            <form method="POST">
              <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
              <input type="hidden" name="action" value="profile">
              <div class="row g-3">
                <div class="col-md-6 form-group">
                  <label class="form-label-custom">Prénom *</label>
                  <input type="text" name="first_name" class="form-control-custom" value="<?= e($userData['first_name']) ?>" required>
                </div>
                <div class="col-md-6 form-group">
                  <label class="form-label-custom">Nom *</label>
                  <input type="text" name="last_name" class="form-control-custom" value="<?= e($userData['last_name']) ?>" required>
                </div>
                <div class="col-md-6 form-group">
                  <label class="form-label-custom">Téléphone</label>
                  <input type="tel" name="phone" class="form-control-custom" value="<?= e($userData['phone']) ?>">
                </div>
                <div class="col-md-6 form-group">
                  <label class="form-label-custom">Email</label>
                  <input type="email" class="form-control-custom" value="<?= e($userData['email']) ?>" disabled style="opacity:.6;">
                </div>
                <div class="col-md-6 form-group">
                  <label class="form-label-custom">Spécialité *</label>
                  <select name="specialty_id" class="form-control-custom" required>
                    <?php foreach ($specialties as $sp): ?>
                      <option value="<?= $sp['id'] ?>" <?= $doctor['specialty_id']==$sp['id']?'selected':'' ?>><?= e($sp['name']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-3 form-group">
                  <label class="form-label-custom">Expérience (ans)</label>
                  <input type="number" name="experience_years" class="form-control-custom" value="<?= (int)$doctor['experience_years'] ?>" min="0">
                </div>
                <div class="col-md-3 form-group">
                  <label class="form-label-custom">Tarif (DT) *</label>
                  <input type="number" name="consultation_fee" class="form-control-custom" value="<?= (float)$doctor['consultation_fee'] ?>" min="0" step="0.5" required>
                </div>
                <div class="col-12 form-group">
                  <label class="form-label-custom">Biographie</label>
                  <textarea name="biography" class="form-control-custom" rows="4"><?= e($doctor['biography'] ?? '') ?></textarea>
                </div>
              </div>
              <button type="submit" class="btn btn-primary-custom mt-3">
                <i class="bi bi-check-lg"></i> Enregistrer les modifications
              </button>
            </form>
          </div>
        </div>

        <!-- Changer mot de passe -->
        <div class="card-modern">
          <div class="card-header"><i class="bi bi-shield-lock me-2 text-primary"></i>Sécurité — Changer le mot de passe</div>
          <div class="card-body">
            <form method="POST">
              <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
              <input type="hidden" name="action" value="password">
              <div class="row g-3">
                <div class="col-md-4 form-group">
                  <label class="form-label-custom">Mot de passe actuel</label>
                  <input type="password" name="current_password" class="form-control-custom" required>
                </div>
                <div class="col-md-4 form-group">
                  <label class="form-label-custom">Nouveau (min. 8 car.)</label>
                  <input type="password" name="new_password" class="form-control-custom" minlength="8" required>
                </div>
                <div class="col-md-4 form-group">
                  <label class="form-label-custom">Confirmer</label>
                  <input type="password" name="confirm_password" class="form-control-custom" required>
                </div>
              </div>
              <button type="submit" class="btn btn-primary-custom mt-3">
                <i class="bi bi-lock"></i> Modifier le mot de passe
              </button>
            </form>
          </div>
        </div>
      </div>
    </div>
  </main>
</div>
<?php include BASE_PATH . '/includes/footer.php'; ?>
