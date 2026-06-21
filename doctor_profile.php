<?php
define('BASE_PATH', __DIR__);
define('BASE_URL',  '/rdv_medical');
require_once 'includes/functions.php';
startSession();

$db = getDB();
$id = (int)($_GET['id'] ?? 0);

$stmt = $db->prepare("
    SELECT d.*, u.first_name, u.last_name, u.email, u.phone, u.status,
           s.name AS specialty
    FROM doctors d
    JOIN users u ON d.user_id=u.id
    JOIN specialties s ON d.specialty_id=s.id
    WHERE d.id=?");
$stmt->execute([$id]);
$doctor = $stmt->fetch();

if (!$doctor || $doctor['verification_status'] !== 'approved' || $doctor['status'] !== 'active') {
    setFlash('danger','Médecin introuvable ou profil non disponible.');
    redirect('/doctors.php');
}

$statsStmt = $db->prepare("SELECT COUNT(*) AS total, SUM(status='completed') AS completes FROM appointments WHERE doctor_id=?");
$statsStmt->execute([$id]);
$docStats = $statsStmt->fetch();

$specialtyIcons = [
    'Cardiologie'=>'❤️','Dentisterie'=>'🦷','Dermatologie'=>'🩹','Ophtalmologie'=>'👁️',
    'Pédiatrie'=>'👶','Médecine générale'=>'🩺','Neurologie'=>'🧠','Gynécologie'=>'🌸',
    'Orthopédie'=>'🦴','ORL'=>'👂',
];

$pageTitle = 'Dr. '.$doctor['first_name'].' '.$doctor['last_name'];
include 'includes/header.php';
include 'includes/navbar.php';
?>
<?= renderFlash() ?>

<!-- Hero profil -->
<section style="background:linear-gradient(135deg,var(--primary-900),var(--primary-700) 55%,var(--teal-600));padding:3rem 0 4rem;color:white;">
  <div class="container">
    <a href="<?= BASE_URL ?>/doctors.php" style="color:rgba(255,255,255,.7);font-size:.85rem;text-decoration:none;display:inline-flex;align-items:center;gap:6px;margin-bottom:1.5rem;">
      <i class="bi bi-arrow-left"></i> Retour à la liste
    </a>
    <div class="row align-items-center g-4">
      <div class="col-auto">
        <div class="avatar avatar--xl" style="background:rgba(255,255,255,.15);border:3px solid rgba(255,255,255,.3);color:white;">
          <?php if ($doctor['photo']): ?>
            <img src="<?= BASE_URL ?>/uploads/photos/<?= e($doctor['photo']) ?>" style="width:100%;height:100%;border-radius:50%;object-fit:cover;">
          <?php else: ?>
            <?= avatarInitials($doctor['first_name'],$doctor['last_name']) ?>
          <?php endif; ?>
        </div>
      </div>
      <div class="col">
        <h1 style="color:white;margin-bottom:.5rem;">Dr. <?= e($doctor['first_name'].' '.$doctor['last_name']) ?></h1>
        <div class="d-flex align-items-center gap-3 flex-wrap" style="opacity:.85;font-size:.9rem;">
          <span class="tag" style="background:rgba(255,255,255,.15);color:white;">
            <?= $specialtyIcons[$doctor['specialty']] ?? '' ?> <?= e($doctor['specialty']) ?>
          </span>
          <span><i class="bi bi-briefcase me-1"></i><?= (int)$doctor['experience_years'] ?> ans d'expérience</span>
          <span><i class="bi bi-calendar-check me-1"></i><?= (int)($docStats['completes']??0) ?> consultations</span>
        </div>
      </div>
      <div class="col-12 col-md-auto">
        <div style="background:rgba(255,255,255,.12);backdrop-filter:blur(10px);border-radius:var(--radius-lg);padding:1.2rem 1.8rem;text-align:center;min-width:160px;">
          <div style="font-size:.78rem;opacity:.75;margin-bottom:4px;">Tarif consultation</div>
          <div style="font-size:1.6rem;font-weight:700;"><?= formatPrice((float)$doctor['consultation_fee']) ?></div>
        </div>
      </div>
    </div>
  </div>
</section>

<div class="container" style="margin-top:-3rem;position:relative;z-index:5;padding-bottom:4rem;">
  <div class="row g-4">

    <!-- Colonne gauche -->
    <div class="col-lg-7">
      <!-- À propos -->
      <div class="card-modern mb-4 animate-fade-in-up">
        <div class="card-header"><i class="bi bi-info-circle me-2 text-primary"></i>À propos</div>
        <div class="card-body">
          <p style="line-height:1.8;color:var(--text-secondary);margin:0;">
            <?= nl2br(e($doctor['biography'] ?: "Le Dr. {$doctor['first_name']} {$doctor['last_name']} est un(e) spécialiste en {$doctor['specialty']} avec {$doctor['experience_years']} ans d'expérience, dédié(e) à offrir des soins de qualité.")) ?>
          </p>
        </div>
      </div>

      <!-- Informations -->
      <div class="card-modern mb-4 animate-fade-in-up delay-1">
        <div class="card-header"><i class="bi bi-card-checklist me-2 text-primary"></i>Informations</div>
        <div class="card-body">
          <div class="row g-3">
            <?php foreach ([
              ['Spécialité',   $doctor['specialty']],
              ['N° Licence',   $doctor['license_number']],
              ['Expérience',   $doctor['experience_years'].' ans'],
              ['Tarif',        formatPrice((float)$doctor['consultation_fee'])],
            ] as [$lbl,$val]): ?>
            <div class="col-sm-6">
              <div style="font-size:.72rem;color:var(--text-muted);text-transform:uppercase;font-weight:700;letter-spacing:.05em;margin-bottom:4px;"><?= $lbl ?></div>
              <div style="font-weight:600;"><?= e($val) ?></div>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <!-- Horaires -->
      <div class="card-modern animate-fade-in-up delay-2">
        <div class="card-header"><i class="bi bi-clock me-2 text-primary"></i>Horaires de consultation</div>
        <div class="card-body p-0">
          <?php
          $jours = ['Lundi','Mardi','Mercredi','Jeudi','Vendredi','Samedi','Dimanche'];
          foreach ($jours as $i=>$j): $open = $i < 5; ?>
          <div style="display:flex;justify-content:space-between;padding:.7rem 1.25rem;<?= $i<6?'border-bottom:1px solid var(--border-light)':'' ?>">
            <span style="font-weight:500;font-size:.875rem;"><?= $j ?></span>
            <span style="font-size:.875rem;color:<?= $open?'var(--success-600)':'var(--text-muted)' ?>;font-weight:600;">
              <?= $open ? '08:00 – 17:00' : 'Fermé' ?>
            </span>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <!-- Colonne droite : réservation -->
    <div class="col-lg-5">
      <div class="card-modern animate-fade-in-up delay-1" style="position:sticky;top:90px;">
        <div class="card-header"><i class="bi bi-calendar-plus me-2 text-primary"></i>Réserver un rendez-vous</div>
        <div class="card-body">
          <?php if (!isLoggedIn()): ?>
            <div class="empty-state" style="padding:2rem 0;">
              <div class="empty-state__icon"><i class="bi bi-lock"></i></div>
              <div class="empty-state__title">Connexion requise</div>
              <p class="empty-state__text">Connectez-vous pour réserver avec ce médecin.</p>
              <div class="d-flex gap-2 justify-content-center mt-3">
                <a href="<?= BASE_URL ?>/login.php" class="btn btn-primary-custom btn-sm">
                  <i class="bi bi-box-arrow-in-right"></i> Connexion
                </a>
                <a href="<?= BASE_URL ?>/register.php" class="btn btn-ghost btn-sm">S'inscrire</a>
              </div>
            </div>
          <?php elseif (!isRole('patient')): ?>
            <div class="empty-state" style="padding:2rem 0;">
              <div class="empty-state__icon"><i class="bi bi-info-circle"></i></div>
              <div class="empty-state__title">Réservation patients uniquement</div>
            </div>
          <?php else: ?>
            <p style="font-size:.875rem;color:var(--text-secondary);margin-bottom:1.25rem;">
              Sélectionnez un créneau disponible pour Dr. <?= e($doctor['first_name']) ?>.
            </p>
            <a href="<?= BASE_URL ?>/patient/book.php?doctor_id=<?= (int)$doctor['id'] ?>" class="btn btn-primary-custom w-100 btn-lg">
              <i class="bi bi-calendar-plus"></i> Choisir un créneau
            </a>
            <div class="divider"></div>
            <div style="display:flex;flex-direction:column;gap:.65rem;font-size:.83rem;color:var(--text-secondary);">
              <div style="display:flex;gap:.6rem;align-items:flex-start;">
                <i class="bi bi-check-circle-fill text-success" style="margin-top:2px;flex-shrink:0;"></i>
                Confirmation rapide par le médecin
              </div>
              <div style="display:flex;gap:.6rem;align-items:flex-start;">
                <i class="bi bi-check-circle-fill text-success" style="margin-top:2px;flex-shrink:0;"></i>
                Rappel automatique avant le RDV
              </div>
              <div style="display:flex;gap:.6rem;align-items:flex-start;">
                <i class="bi bi-check-circle-fill text-success" style="margin-top:2px;flex-shrink:0;"></i>
                Annulation gratuite avant la consultation
              </div>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<?php include 'includes/footer.php'; ?>
