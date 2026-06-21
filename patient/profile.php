<?php
define('BASE_PATH', dirname(__DIR__));
define('BASE_URL',  '/rdv_medical');
require_once BASE_PATH . '/includes/functions.php';
requireRole('patient');

$db   = getDB();
$user = currentUser();

$uStmt = $db->prepare("SELECT * FROM users WHERE id=?");
$uStmt->execute([$user['id']]);
$userData = $uStmt->fetch();

$pStmt = $db->prepare("SELECT * FROM patients WHERE user_id=?");
$pStmt->execute([$user['id']]);
$patient = $pStmt->fetch();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? 'profile';

    if ($action === 'profile') {
        $fn        = sanitize($_POST['first_name']       ?? '');
        $ln        = sanitize($_POST['last_name']        ?? '');
        $phone     = sanitize($_POST['phone']            ?? '');
        $birth     = $_POST['birth_date']                ?? null;
        $gender    = $_POST['gender']                    ?? null;
        $blood     = $_POST['blood_group']               ?? null;
        $emergency = sanitize($_POST['emergency_contact']?? '');
        $address   = sanitize($_POST['address']          ?? '');

        if (empty($fn)) $errors[] = 'Le prénom est requis.';
        if (empty($ln)) $errors[] = 'Le nom est requis.';

        if (empty($errors)) {
            $db->prepare("UPDATE users SET first_name=?,last_name=?,phone=? WHERE id=?")
               ->execute([$fn,$ln,$phone,$user['id']]);
            $db->prepare("UPDATE patients SET birth_date=?,gender=?,blood_group=?,emergency_contact=?,address=? WHERE id=?")
               ->execute([$birth?:null,$gender?:null,$blood?:null,$emergency,$address,$patient['id']]);
            $_SESSION['user']['first_name'] = $fn;
            $_SESSION['user']['last_name']  = $ln;
            setFlash('success','Profil mis à jour.');
            redirect('/patient/profile.php');
        }
    }

    if ($action === 'password') {
        $cur = $_POST['current_password'] ?? '';
        $new = $_POST['new_password']     ?? '';
        $cfm = $_POST['confirm_password'] ?? '';
        $h   = $db->prepare("SELECT password FROM users WHERE id=?"); $h->execute([$user['id']]);
        $hash = $h->fetchColumn();

        if (!verifyPassword($cur,$hash))  $errors[] = 'Mot de passe actuel incorrect.';
        elseif (strlen($new)<8)           $errors[] = 'Le nouveau mot de passe doit contenir au moins 8 caractères.';
        elseif ($new !== $cfm)            $errors[] = 'Les mots de passe ne correspondent pas.';

        if (empty($errors)) {
            $db->prepare("UPDATE users SET password=? WHERE id=?")->execute([hashPassword($new),$user['id']]);
            setFlash('success','Mot de passe modifié.');
            redirect('/patient/profile.php');
        }
    }

    $uStmt->execute([$user['id']]); $userData = $uStmt->fetch();
    $pStmt->execute([$user['id']]); $patient  = $pStmt->fetch();
}

$bloodGroups = ['A+','A-','B+','B-','AB+','AB-','O+','O-'];
$genders     = ['male'=>'Homme','female'=>'Femme','other'=>'Autre'];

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
        <div class="topbar__subtitle">Gérez vos informations personnelles et médicales</div>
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

    <div class="row g-4">
      <!-- Carte avatar -->
      <div class="col-lg-4">
        <div class="card-modern text-center" style="padding:2rem;">
          <div class="avatar avatar--xl mx-auto mb-4" style="background:linear-gradient(135deg,var(--teal-500),var(--primary-500));">
            <?= avatarInitials($userData['first_name'],$userData['last_name']) ?>
          </div>
          <h4 style="margin-bottom:4px;"><?= e($userData['first_name'].' '.$userData['last_name']) ?></h4>
          <p style="color:var(--text-secondary);font-size:.85rem;margin-bottom:1rem;"><?= e($userData['email']) ?></p>
          <div class="d-flex justify-content-center gap-2 flex-wrap">
            <?php if ($patient['blood_group']): ?>
              <span class="tag tag--blue" style="font-size:.9rem;">🩸 <?= e($patient['blood_group']) ?></span>
            <?php endif; ?>
            <?php if ($patient['gender']): ?>
              <span class="tag tag--teal"><?= e($genders[$patient['gender']]??'') ?></span>
            <?php endif; ?>
          </div>
          <?php if ($patient['birth_date']): ?>
          <div style="margin-top:1rem;font-size:.82rem;color:var(--text-secondary);">
            <i class="bi bi-calendar me-1"></i>Né(e) le <?= formatDate($patient['birth_date']) ?>
          </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Formulaires -->
      <div class="col-lg-8">
        <div class="card-modern mb-4">
          <div class="card-header"><i class="bi bi-person me-2 text-primary"></i>Informations personnelles</div>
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

                <div class="divider col-12"></div>
                <div class="col-12"><h6 style="color:var(--text-secondary);font-size:.8rem;text-transform:uppercase;letter-spacing:.06em;">Informations médicales</h6></div>

                <div class="col-md-6 form-group">
                  <label class="form-label-custom">Date de naissance</label>
                  <input type="date" name="birth_date" class="form-control-custom" value="<?= e($patient['birth_date']??'') ?>" max="<?= date('Y-m-d') ?>">
                </div>
                <div class="col-md-6 form-group">
                  <label class="form-label-custom">Genre</label>
                  <select name="gender" class="form-control-custom">
                    <option value="">Sélectionner...</option>
                    <?php foreach ($genders as $k=>$v): ?>
                      <option value="<?= $k ?>" <?= ($patient['gender']??'')===$k?'selected':'' ?>><?= $v ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-6 form-group">
                  <label class="form-label-custom">Groupe sanguin</label>
                  <select name="blood_group" class="form-control-custom">
                    <option value="">Non renseigné</option>
                    <?php foreach ($bloodGroups as $bg): ?>
                      <option value="<?= $bg ?>" <?= ($patient['blood_group']??'')===$bg?'selected':'' ?>>🩸 <?= $bg ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-6 form-group">
                  <label class="form-label-custom">Contact d'urgence</label>
                  <input type="text" name="emergency_contact" class="form-control-custom" placeholder="Nom + téléphone" value="<?= e($patient['emergency_contact']??'') ?>">
                </div>
                <div class="col-12 form-group">
                  <label class="form-label-custom">Adresse</label>
                  <textarea name="address" class="form-control-custom" rows="2"><?= e($patient['address']??'') ?></textarea>
                </div>
              </div>
              <button type="submit" class="btn btn-primary-custom mt-3">
                <i class="bi bi-check-lg"></i> Enregistrer les modifications
              </button>
            </form>
          </div>
        </div>

        <div class="card-modern">
          <div class="card-header"><i class="bi bi-shield-lock me-2 text-primary"></i>Changer le mot de passe</div>
          <div class="card-body">
            <form method="POST">
              <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
              <input type="hidden" name="action" value="password">
              <div class="row g-3">
                <div class="col-md-4 form-group">
                  <label class="form-label-custom">Actuel</label>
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
