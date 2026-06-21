<?php
// ─────────────────────────────────────────────
//  register.php — Inscription patient OU médecin
// ─────────────────────────────────────────────
define('BASE_PATH', __DIR__);
define('BASE_URL',  '/rdv_medical');

require_once 'includes/functions.php';
startSession();

if (isLoggedIn()) redirectByRole();

$db = getDB();
$specialties = $db->query("SELECT * FROM specialties ORDER BY name")->fetchAll();

$errors = [];
$old    = [];
$role   = $_POST['role'] ?? ($_GET['role'] ?? 'patient');
if (!in_array($role, ['patient','doctor'])) $role = 'patient';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $old  = $_POST;
    $role = $_POST['role'] ?? 'patient';

    $firstName = sanitize($_POST['first_name'] ?? '');
    $lastName  = sanitize($_POST['last_name']  ?? '');
    $email     = sanitize($_POST['email']      ?? '');
    $phone     = sanitize($_POST['phone']      ?? '');
    $password  = $_POST['password']            ?? '';
    $confirm   = $_POST['confirm_password']    ?? '';

    // ── Validation commune ──
    if (empty($firstName)) $errors['first_name'] = 'Le prénom est requis.';
    if (empty($lastName))  $errors['last_name']  = 'Le nom est requis.';
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Email invalide.';
    }
    if (empty($phone)) $errors['phone'] = 'Le téléphone est requis.';
    if (strlen($password) < 8) $errors['password'] = 'Le mot de passe doit contenir au moins 8 caractères.';
    if ($password !== $confirm) $errors['confirm_password'] = 'Les mots de passe ne correspondent pas.';

    if (empty($errors)) {
        $check = $db->prepare("SELECT id FROM users WHERE email = ?");
        $check->execute([$email]);
        if ($check->fetch()) $errors['email'] = 'Cet email est déjà utilisé.';
    }

    // ── Validation spécifique PATIENT ──
    if ($role === 'patient' && empty($errors)) {
        $birthDate  = $_POST['birth_date']        ?? null;
        $gender     = $_POST['gender']            ?? null;
        $bloodGroup = $_POST['blood_group']       ?? null;
        $emergency  = sanitize($_POST['emergency_contact'] ?? '');
        $address    = sanitize($_POST['address']           ?? '');

        if (empty($birthDate)) $errors['birth_date'] = 'La date de naissance est requise.';
        if (empty($gender))    $errors['gender']     = 'Le genre est requis.';

        if (empty($errors)) {
            $db->beginTransaction();
            try {
                $db->prepare("INSERT INTO users (first_name,last_name,email,phone,password,role,status) VALUES (?,?,?,?,?,'patient','active')")
                   ->execute([$firstName,$lastName,$email,$phone,hashPassword($password)]);
                $userId = $db->lastInsertId();

                $db->prepare("INSERT INTO patients (user_id,birth_date,gender,blood_group,emergency_contact,address) VALUES (?,?,?,?,?,?)")
                   ->execute([$userId,$birthDate,$gender,$bloodGroup ?: null,$emergency,$address]);

                $db->commit();
                setFlash('success', 'Compte patient créé avec succès ! Vous pouvez vous connecter.');
                redirect('/login.php');
            } catch (Exception $ex) {
                $db->rollBack();
                $errors['general'] = 'Une erreur est survenue. Veuillez réessayer.';
            }
        }
    }

    // ── Validation spécifique MÉDECIN ──
    if ($role === 'doctor' && empty($errors)) {
        $specialtyId = (int)($_POST['specialty_id']        ?? 0);
        $license     = sanitize($_POST['license_number']   ?? '');
        $experience  = (int)($_POST['experience_years']    ?? 0);
        $fee         = (float)($_POST['consultation_fee']  ?? 0);
        $bio         = sanitize($_POST['biography']        ?? '');

        if (!$specialtyId)      $errors['specialty_id']   = 'La spécialité est requise.';
        if (empty($license))    $errors['license_number'] = 'Le numéro de licence est requis.';
        if ($fee <= 0)          $errors['consultation_fee'] = 'Le tarif doit être supérieur à 0.';

        if (empty($errors)) {
            $checkLic = $db->prepare("SELECT id FROM doctors WHERE license_number = ?");
            $checkLic->execute([$license]);
            if ($checkLic->fetch()) $errors['license_number'] = 'Ce numéro de licence est déjà enregistré.';
        }

        if (empty($errors)) {
            $db->beginTransaction();
            try {
                // Le compte médecin démarre INACTIF tant qu'il n'est pas approuvé par l'admin
                $db->prepare("INSERT INTO users (first_name,last_name,email,phone,password,role,status) VALUES (?,?,?,?,?,'doctor','inactive')")
                   ->execute([$firstName,$lastName,$email,$phone,hashPassword($password)]);
                $userId = $db->lastInsertId();

                $db->prepare("INSERT INTO doctors (user_id,specialty_id,license_number,experience_years,consultation_fee,biography,verification_status) VALUES (?,?,?,?,?,?,'pending')")
                   ->execute([$userId,$specialtyId,$license,$experience,$fee,$bio]);

                $db->commit();
                setFlash('info', 'Votre demande d\'inscription a été envoyée. Un administrateur doit approuver votre compte avant que vous puissiez vous connecter.');
                redirect('/login.php');
            } catch (Exception $ex) {
                $db->rollBack();
                $errors['general'] = 'Une erreur est survenue. Veuillez réessayer.';
            }
        }
    }
}

$pageTitle = 'Inscription';
$bodyClass = 'page-auth';
include 'includes/header.php';
?>
<div style="min-height:100vh;background:linear-gradient(135deg,var(--primary-50) 0%,var(--teal-50) 100%);padding:2rem 0;">
  <div class="container">

    <div class="text-center mb-4">
      <?= backHomeButton('btn btn-ghost btn-sm') ?>
    </div>

    <div class="row justify-content-center">
      <div class="col-lg-8">

        <div class="text-center mb-5">
          <a href="<?= BASE_URL ?>/index.php" style="display:inline-flex;align-items:center;gap:10px;font-size:1.3rem;font-weight:700;color:var(--primary-600);text-decoration:none;">
            <div style="width:42px;height:42px;background:linear-gradient(135deg,var(--primary-600),var(--teal-500));border-radius:12px;display:flex;align-items:center;justify-content:center;color:white;">
              <i class="bi bi-heart-pulse-fill"></i>
            </div>
            Medi<strong>RDV</strong>
          </a>
        </div>

        <div class="card-modern">
          <div class="card-body" style="padding:2.5rem;">

            <h1 style="font-size:1.6rem;text-align:center;margin-bottom:.4rem;">Créer un compte</h1>
            <p style="text-align:center;color:var(--text-secondary);margin-bottom:2rem;">
              Déjà inscrit ?
              <a href="<?= BASE_URL ?>/login.php" style="color:var(--primary-600);font-weight:600;">Se connecter</a>
            </p>

            <!-- Sélecteur de rôle -->
            <div style="display:flex;gap:1rem;margin-bottom:2rem;">
              <label class="role-card <?= $role==='patient' ? 'role-card--active' : '' ?>" style="flex:1;cursor:pointer;border:2px solid var(--border-light);border-radius:var(--radius-lg);padding:1.2rem;text-align:center;transition:all .15s;<?= $role==='patient' ? 'border-color:var(--primary-500);background:var(--primary-50);' : '' ?>">
                <input type="radio" name="role_selector" value="patient" <?= $role==='patient'?'checked':'' ?> style="display:none;" onclick="switchRole('patient')">
                <div style="font-size:2rem;margin-bottom:.5rem;">🧑</div>
                <div style="font-weight:700;">Je suis Patient</div>
                <div style="font-size:.78rem;color:var(--text-secondary);margin-top:4px;">Réserver des consultations</div>
              </label>
              <label class="role-card <?= $role==='doctor' ? 'role-card--active' : '' ?>" style="flex:1;cursor:pointer;border:2px solid var(--border-light);border-radius:var(--radius-lg);padding:1.2rem;text-align:center;transition:all .15s;<?= $role==='doctor' ? 'border-color:var(--primary-500);background:var(--primary-50);' : '' ?>">
                <input type="radio" name="role_selector" value="doctor" <?= $role==='doctor'?'checked':'' ?> style="display:none;" onclick="switchRole('doctor')">
                <div style="font-size:2rem;margin-bottom:.5rem;">👨‍⚕️</div>
                <div style="font-weight:700;">Je suis Médecin</div>
                <div style="font-size:.78rem;color:var(--text-secondary);margin-top:4px;">Gérer mon cabinet</div>
              </label>
            </div>

            <?php if ($role === 'doctor'): ?>
            <div style="background:var(--primary-50);border:1px solid #93c5fd;border-radius:var(--radius-md);padding:1rem 1.2rem;margin-bottom:1.5rem;font-size:.85rem;color:var(--primary-700);display:flex;gap:.75rem;align-items:flex-start;">
              <i class="bi bi-info-circle-fill" style="margin-top:2px;"></i>
              <span>Votre compte sera examiné par un administrateur avant activation. Vous recevrez l'accès une fois votre profil approuvé.</span>
            </div>
            <?php endif; ?>

            <?php if (!empty($errors['general'])): ?>
              <div style="background:var(--danger-100);color:var(--danger-600);border-radius:var(--radius-md);padding:1rem;margin-bottom:1rem;font-size:.875rem;">
                <i class="bi bi-exclamation-triangle-fill me-2"></i><?= e($errors['general']) ?>
              </div>
            <?php endif; ?>

            <form method="POST" id="registerForm" novalidate>
              <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
              <input type="hidden" name="role" id="roleField" value="<?= e($role) ?>">

              <!-- Champs communs -->
              <div class="row g-3">
                <div class="col-md-6 form-group">
                  <label class="form-label-custom">Prénom *</label>
                  <input type="text" name="first_name" class="form-control-custom <?= isset($errors['first_name'])?'is-invalid':'' ?>" value="<?= e($old['first_name'] ?? '') ?>" required>
                  <?php if (isset($errors['first_name'])): ?><div class="text-danger small mt-1"><?= $errors['first_name'] ?></div><?php endif; ?>
                </div>
                <div class="col-md-6 form-group">
                  <label class="form-label-custom">Nom *</label>
                  <input type="text" name="last_name" class="form-control-custom <?= isset($errors['last_name'])?'is-invalid':'' ?>" value="<?= e($old['last_name'] ?? '') ?>" required>
                  <?php if (isset($errors['last_name'])): ?><div class="text-danger small mt-1"><?= $errors['last_name'] ?></div><?php endif; ?>
                </div>
                <div class="col-md-6 form-group">
                  <label class="form-label-custom">Email *</label>
                  <input type="email" name="email" class="form-control-custom <?= isset($errors['email'])?'is-invalid':'' ?>" value="<?= e($old['email'] ?? '') ?>" required>
                  <?php if (isset($errors['email'])): ?><div class="text-danger small mt-1"><?= $errors['email'] ?></div><?php endif; ?>
                </div>
                <div class="col-md-6 form-group">
                  <label class="form-label-custom">Téléphone *</label>
                  <input type="tel" name="phone" class="form-control-custom <?= isset($errors['phone'])?'is-invalid':'' ?>" value="<?= e($old['phone'] ?? '') ?>" required>
                  <?php if (isset($errors['phone'])): ?><div class="text-danger small mt-1"><?= $errors['phone'] ?></div><?php endif; ?>
                </div>
                <div class="col-md-6 form-group">
                  <label class="form-label-custom">Mot de passe *</label>
                  <input type="password" name="password" class="form-control-custom <?= isset($errors['password'])?'is-invalid':'' ?>" minlength="8" required>
                  <?php if (isset($errors['password'])): ?><div class="text-danger small mt-1"><?= $errors['password'] ?></div><?php endif; ?>
                </div>
                <div class="col-md-6 form-group">
                  <label class="form-label-custom">Confirmer mot de passe *</label>
                  <input type="password" name="confirm_password" class="form-control-custom <?= isset($errors['confirm_password'])?'is-invalid':'' ?>" minlength="8" required>
                  <?php if (isset($errors['confirm_password'])): ?><div class="text-danger small mt-1"><?= $errors['confirm_password'] ?></div><?php endif; ?>
                </div>
              </div>

              <!-- ═══ Formulaire PATIENT ═══ -->
              <div id="patientFields" style="<?= $role==='patient' ? '' : 'display:none;' ?>">
                <div class="divider"></div>
                <h5 style="margin-bottom:1rem;"><i class="bi bi-person-heart me-2 text-primary"></i>Informations patient</h5>
                <div class="row g-3">
                  <div class="col-md-6 form-group">
                    <label class="form-label-custom">Date de naissance *</label>
                    <input type="date" name="birth_date" class="form-control-custom <?= isset($errors['birth_date'])?'is-invalid':'' ?>"
                           value="<?= e($old['birth_date'] ?? '') ?>" max="<?= date('Y-m-d') ?>" <?= $role==='patient'?'required':'' ?>>
                    <?php if (isset($errors['birth_date'])): ?><div class="text-danger small mt-1"><?= $errors['birth_date'] ?></div><?php endif; ?>
                  </div>
                  <div class="col-md-6 form-group">
                    <label class="form-label-custom">Genre *</label>
                    <select name="gender" class="form-control-custom <?= isset($errors['gender'])?'is-invalid':'' ?>" <?= $role==='patient'?'required':'' ?>>
                      <option value="">Sélectionner...</option>
                      <option value="male"   <?= ($old['gender']??'')==='male'?'selected':'' ?>>Homme</option>
                      <option value="female" <?= ($old['gender']??'')==='female'?'selected':'' ?>>Femme</option>
                      <option value="other"  <?= ($old['gender']??'')==='other'?'selected':'' ?>>Autre</option>
                    </select>
                    <?php if (isset($errors['gender'])): ?><div class="text-danger small mt-1"><?= $errors['gender'] ?></div><?php endif; ?>
                  </div>
                  <div class="col-md-6 form-group">
                    <label class="form-label-custom">Groupe sanguin</label>
                    <select name="blood_group" class="form-control-custom">
                      <option value="">Je ne sais pas / Préfère ne pas dire</option>
                      <?php foreach (['A+','A-','B+','B-','AB+','AB-','O+','O-'] as $bg): ?>
                        <option value="<?= $bg ?>" <?= ($old['blood_group']??'')===$bg?'selected':'' ?>>🩸 <?= $bg ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="col-md-6 form-group">
                    <label class="form-label-custom">Contact d'urgence</label>
                    <input type="text" name="emergency_contact" class="form-control-custom" placeholder="Nom + téléphone" value="<?= e($old['emergency_contact'] ?? '') ?>">
                  </div>
                  <div class="col-12 form-group">
                    <label class="form-label-custom">Adresse</label>
                    <textarea name="address" class="form-control-custom" rows="2"><?= e($old['address'] ?? '') ?></textarea>
                  </div>
                </div>
              </div>

              <!-- ═══ Formulaire MÉDECIN ═══ -->
              <div id="doctorFields" style="<?= $role==='doctor' ? '' : 'display:none;' ?>">
                <div class="divider"></div>
                <h5 style="margin-bottom:1rem;"><i class="bi bi-clipboard2-pulse me-2 text-primary"></i>Informations professionnelles</h5>
                <div class="row g-3">
                  <div class="col-md-6 form-group">
                    <label class="form-label-custom">Spécialité *</label>
                    <select name="specialty_id" class="form-control-custom <?= isset($errors['specialty_id'])?'is-invalid':'' ?>" <?= $role==='doctor'?'required':'' ?>>
                      <option value="">Sélectionner...</option>
                      <?php foreach ($specialties as $sp): ?>
                        <option value="<?= $sp['id'] ?>" <?= ($old['specialty_id']??'')==$sp['id']?'selected':'' ?>><?= e($sp['name']) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['specialty_id'])): ?><div class="text-danger small mt-1"><?= $errors['specialty_id'] ?></div><?php endif; ?>
                  </div>
                  <div class="col-md-6 form-group">
                    <label class="form-label-custom">N° de licence *</label>
                    <input type="text" name="license_number" class="form-control-custom <?= isset($errors['license_number'])?'is-invalid':'' ?>" value="<?= e($old['license_number'] ?? '') ?>" <?= $role==='doctor'?'required':'' ?>>
                    <?php if (isset($errors['license_number'])): ?><div class="text-danger small mt-1"><?= $errors['license_number'] ?></div><?php endif; ?>
                  </div>
                  <div class="col-md-6 form-group">
                    <label class="form-label-custom">Années d'expérience</label>
                    <input type="number" name="experience_years" class="form-control-custom" min="0" value="<?= e($old['experience_years'] ?? '0') ?>">
                  </div>
                  <div class="col-md-6 form-group">
                    <label class="form-label-custom">Tarif consultation (DT) *</label>
                    <input type="number" name="consultation_fee" class="form-control-custom <?= isset($errors['consultation_fee'])?'is-invalid':'' ?>" min="0" step="0.5" value="<?= e($old['consultation_fee'] ?? '50') ?>" <?= $role==='doctor'?'required':'' ?>>
                    <?php if (isset($errors['consultation_fee'])): ?><div class="text-danger small mt-1"><?= $errors['consultation_fee'] ?></div><?php endif; ?>
                  </div>
                  <div class="col-12 form-group">
                    <label class="form-label-custom">Biographie / présentation</label>
                    <textarea name="biography" class="form-control-custom" rows="3" placeholder="Décrivez votre parcours, vos spécialités..."><?= e($old['biography'] ?? '') ?></textarea>
                  </div>
                </div>
              </div>

              <div class="form-group mt-4">
                <label style="display:flex;align-items:flex-start;gap:.5rem;font-size:.85rem;color:var(--text-secondary);cursor:pointer;">
                  <input type="checkbox" required style="margin-top:3px;">
                  J'accepte les <a href="#" style="color:var(--primary-600);">conditions d'utilisation</a> et la politique de confidentialité.
                </label>
              </div>

              <button type="submit" class="btn btn-primary-custom w-100 btn-lg mt-2">
                <i class="bi bi-person-plus"></i>
                <span id="submitLabel"><?= $role==='doctor' ? 'Envoyer ma demande d\'inscription' : 'Créer mon compte' ?></span>
              </button>
            </form>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<style>
.role-card:hover { border-color: var(--primary-300) !important; }
</style>
<script>
function switchRole(role) {
  document.getElementById('roleField').value = role;
  document.getElementById('patientFields').style.display = role === 'patient' ? '' : 'none';
  document.getElementById('doctorFields').style.display   = role === 'doctor'  ? '' : 'none';

  document.querySelectorAll('.role-card').forEach(c => {
    c.style.borderColor = 'var(--border-light)';
    c.style.background   = '';
  });
  const active = document.querySelector(`input[value="${role}"]`).closest('.role-card');
  active.style.borderColor = 'var(--primary-500)';
  active.style.background  = 'var(--primary-50)';

  // Toggle required attributes
  document.querySelector('[name="birth_date"]').required = (role === 'patient');
  document.querySelector('[name="gender"]').required      = (role === 'patient');
  document.querySelector('[name="specialty_id"]').required        = (role === 'doctor');
  document.querySelector('[name="license_number"]').required      = (role === 'doctor');
  document.querySelector('[name="consultation_fee"]').required    = (role === 'doctor');

  document.getElementById('submitLabel').textContent =
    role === 'doctor' ? "Envoyer ma demande d'inscription" : 'Créer mon compte';
}
</script>

<?php include 'includes/footer.php'; ?>
