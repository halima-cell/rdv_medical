<?php
// ─────────────────────────────────────────────
//  login.php
// ─────────────────────────────────────────────
define('BASE_PATH', __DIR__);
define('BASE_URL',  '/rdv_medical');

require_once 'includes/functions.php';
startSession();

if (isLoggedIn()) redirectByRole();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $email    = sanitize($_POST['email']    ?? '');
    $password = $_POST['password']          ?? '';

    if (!$email || !$password) {
        $error = 'Veuillez remplir tous les champs.';
    } else {
        $db   = getDB();
        $stmt = $db->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !verifyPassword($password, $user['password'])) {
            $error = 'Email ou mot de passe incorrect.';
        } elseif ($user['role'] === 'doctor') {
            // Vérifier le statut d'approbation du médecin
            $vs = $db->prepare("SELECT verification_status FROM doctors WHERE user_id = ?");
            $vs->execute([$user['id']]);
            $verification = $vs->fetchColumn();

            if ($verification === 'pending') {
                $error = 'Votre compte médecin est en attente d\'approbation par un administrateur.';
            } elseif ($verification === 'rejected') {
                $error = 'Votre demande d\'inscription a été refusée. Contactez l\'administrateur pour plus d\'informations.';
            } elseif ($user['status'] !== 'active') {
                $error = 'Votre compte est suspendu. Contactez l\'administrateur.';
            } else {
                session_regenerate_id(true);
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user']    = [
                    'id' => $user['id'], 'first_name' => $user['first_name'],
                    'last_name' => $user['last_name'], 'email' => $user['email'], 'role' => $user['role'],
                ];
                unset($_SESSION['flash']);
                setFlash('success', 'Bienvenue, Dr. ' . $user['first_name'] . ' !');
                redirectByRole();
            }
        } elseif ($user['status'] !== 'active') {
            $error = 'Votre compte est suspendu. Contactez l\'administrateur.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user']    = [
                'id' => $user['id'], 'first_name' => $user['first_name'],
                'last_name' => $user['last_name'], 'email' => $user['email'], 'role' => $user['role'],
            ];
            unset($_SESSION['flash']);
            setFlash('success', 'Bienvenue, ' . $user['first_name'] . ' !');
            redirectByRole();
        }
    }
}

$pageTitle = 'Connexion';
$bodyClass = 'page-auth';
include 'includes/header.php';
?>
<div style="min-height:100vh;display:flex;align-items:stretch;background:var(--gray-50);">

  <!-- Colonne décorative (desktop) -->
  <div class="d-none d-lg-flex flex-column align-items-center justify-content-center"
       style="width:42%;background:linear-gradient(160deg,var(--primary-900),var(--primary-700) 55%,var(--teal-600));padding:4rem;color:white;">
    <div style="max-width:340px;text-align:center;">
      <div style="font-size:3.5rem;margin-bottom:1.5rem;">🏥</div>
      <h2 style="color:white;margin-bottom:1rem;">Bon retour sur MediRDV</h2>
      <p style="opacity:.75;line-height:1.8;font-size:.95rem;">
        Gérez vos rendez-vous médicaux en toute simplicité. Accédez à votre espace personnel.
      </p>
      <div style="margin-top:2.5rem;display:flex;flex-direction:column;gap:.75rem;">
        <?php foreach ([['🩺','Patient','Réservez et suivez vos RDV'],
                        ['👨‍⚕️','Médecin','Gérez votre agenda facilement'],
                        ['⚙️','Administrateur','Pilotez toute la plateforme']] as [$ic,$lbl,$sub]): ?>
        <div style="background:rgba(255,255,255,.1);border-radius:12px;padding:14px 18px;text-align:left;display:flex;gap:14px;align-items:center;">
          <span style="font-size:1.4rem;"><?= $ic ?></span>
          <div><div style="font-weight:600;font-size:.9rem;"><?= $lbl ?></div><div style="opacity:.7;font-size:.8rem;"><?= $sub ?></div></div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <!-- Formulaire -->
  <div style="flex:1;display:flex;align-items:center;justify-content:center;padding:2rem;position:relative;">
    <div style="position:absolute;top:1.5rem;right:1.5rem;">
      <?= backHomeButton() ?>
    </div>
    <div style="width:100%;max-width:420px;" class="animate-fade-in-up">

      <div class="d-lg-none text-center mb-5">
        <a href="/rdv_medical/index.php" style="display:inline-flex;align-items:center;gap:10px;font-size:1.2rem;font-weight:700;color:var(--primary-600);text-decoration:none;">
          <div style="width:38px;height:38px;background:linear-gradient(135deg,var(--primary-600),var(--teal-500));border-radius:10px;display:flex;align-items:center;justify-content:center;color:white;">
            <i class="bi bi-heart-pulse-fill"></i>
          </div>
          Medi<strong>RDV</strong>
        </a>
      </div>

      <h1 style="font-size:1.8rem;margin-bottom:.5rem;">Se connecter</h1>
      <p style="color:var(--text-secondary);margin-bottom:2rem;">
        Pas encore inscrit ?
        <a href="/rdv_medical/register.php" style="color:var(--primary-600);font-weight:600;">Créer un compte</a>
      </p>

      <?php if ($error): ?>
        <div style="background:var(--danger-100);border:1.5px solid #fca5a5;color:var(--danger-600);border-radius:var(--radius-md);padding:1rem 1.2rem;margin-bottom:1.5rem;display:flex;align-items:center;gap:.75rem;font-size:.875rem;font-weight:500;">
          <i class="bi bi-exclamation-triangle-fill"></i><?= e($error) ?>
        </div>
      <?php endif; ?>

      <form method="POST" novalidate>
        <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">

        <div class="form-group">
          <label class="form-label-custom" for="email">Adresse email</label>
          <div class="input-icon-wrapper">
            <i class="bi bi-envelope input-icon"></i>
            <input type="email" id="email" name="email" class="form-control-custom"
                   placeholder="votre@email.com"
                   value="<?= e($_POST['email'] ?? '') ?>" required autocomplete="email">
          </div>
        </div>

        <div class="form-group">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.5rem;">
            <label class="form-label-custom" style="margin:0;" for="password">Mot de passe</label>
          </div>
          <div class="input-icon-wrapper">
            <i class="bi bi-lock input-icon"></i>
            <input type="password" id="password" name="password" class="form-control-custom"
                   placeholder="••••••••" required autocomplete="current-password"
                   style="padding-right:3rem;">
            <button type="button" style="position:absolute;right:.9rem;top:50%;transform:translateY(-50%);background:none;border:none;color:var(--text-muted);cursor:pointer;padding:0;"
                    onclick="const i=document.getElementById('password');const c=this.querySelector('i');i.type=i.type==='password'?'text':'password';c.className='bi '+(i.type==='text'?'bi-eye-slash':'bi-eye');">
              <i class="bi bi-eye"></i>
            </button>
          </div>
        </div>

        <button type="submit" class="btn btn-primary-custom w-100 btn-lg" style="margin-top:.5rem;">
          <i class="bi bi-box-arrow-in-right"></i> Se connecter
        </button>
      </form>

      <!-- Comptes démo -->
      <div style="margin-top:2rem;padding:1rem 1.2rem;background:var(--gray-100);border-radius:var(--radius-md);">
        <p style="font-size:.75rem;font-weight:700;color:var(--gray-500);margin-bottom:.75rem;text-transform:uppercase;letter-spacing:.06em;">
          Comptes de démonstration
        </p>
        <?php foreach ([
          ['🧑 Patient',       'patient@test.com',     'Test@1234'],
          ['👨‍⚕️ Médecin',     'doctor@test.com',      'Test@1234'],
          ['⚙️ Administrateur','admin@rdvmedical.tn',  'Admin@1234'],
        ] as [$label,$mail,$pwd]): ?>
        <button type="button"
                onclick="document.getElementById('email').value='<?= $mail ?>';document.getElementById('password').value='<?= $pwd ?>';"
                style="width:100%;text-align:left;background:white;border:1px solid var(--border-light);border-radius:var(--radius-sm);padding:.5rem .9rem;cursor:pointer;font-size:.82rem;color:var(--gray-700);margin-bottom:6px;transition:border-color .15s;"
                onmouseover="this.style.borderColor='var(--primary-400)'"
                onmouseout="this.style.borderColor='var(--border-light)'">
          <strong><?= $label ?></strong>
          <span style="color:var(--text-muted);margin-left:8px;"><?= $mail ?></span>
        </button>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>
<?php include 'includes/footer.php'; ?>
