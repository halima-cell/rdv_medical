<?php
define('BASE_PATH', __DIR__);
define('BASE_URL',  '/rdv_medical');
require_once 'includes/functions.php';
startSession();

$db = getDB();

$topDoctors = $db->query("
    SELECT d.id, d.consultation_fee, d.experience_years, d.photo,
           u.first_name, u.last_name, s.name AS specialty,
           COUNT(a.id) AS nb_rdv
    FROM doctors d
    JOIN users u ON d.user_id=u.id
    JOIN specialties s ON d.specialty_id=s.id
    LEFT JOIN appointments a ON a.doctor_id=d.id AND a.status='completed'
    WHERE u.status='active' AND d.verification_status='approved'
    GROUP BY d.id
    ORDER BY nb_rdv DESC LIMIT 6")->fetchAll();

$specialties = $db->query("
    SELECT s.id, s.name, COUNT(d.id) AS nb_doctors
    FROM specialties s
    LEFT JOIN doctors d ON d.specialty_id=s.id AND d.verification_status='approved'
    GROUP BY s.id ORDER BY nb_doctors DESC LIMIT 10")->fetchAll();

$stats = $db->query("
    SELECT
        (SELECT COUNT(*) FROM doctors d JOIN users u ON d.user_id=u.id
         WHERE u.status='active' AND d.verification_status='approved') AS doctors,
        (SELECT COUNT(*) FROM patients)                                 AS patients,
        (SELECT COUNT(*) FROM appointments WHERE status='completed')    AS rdv,
        (SELECT COUNT(*) FROM specialties)                              AS specialties
")->fetch();

$specialtyIcons = [
    'Cardiologie'=>'❤️','Dentisterie'=>'🦷','Dermatologie'=>'🩹','Ophtalmologie'=>'👁️',
    'Pédiatrie'=>'👶','Médecine générale'=>'🩺','Neurologie'=>'🧠','Gynécologie'=>'🌸',
    'Orthopédie'=>'🦴','ORL'=>'👂',
];

$pageTitle = 'Accueil';
$bodyClass = 'page-home';
include 'includes/header.php';
include 'includes/navbar.php';
?>
<?= renderFlash() ?>

<!-- ══ HERO ══ -->
<section class="hero-section">
  <div class="container hero-content">
    <div class="row align-items-center g-5">
      <div class="col-lg-6">
        <h1 class="hero-title animate-fade-in-up">
          Votre santé,<br>
          <span style="color:#7ee8f8;">simplifiée.</span>
        </h1>
        <p class="hero-subtitle animate-fade-in-up delay-1">
          Trouvez le médecin qu'il vous faut et réservez en ligne en quelques clics.
          Confirmation rapide, rappels automatiques.
        </p>
        <form action="<?= BASE_URL ?>/doctors.php" method="GET"
              class="hero-search-box animate-fade-in-up delay-2">
          <input type="text" name="q" placeholder="Médecin, spécialité..."
                 class="hero-search-input" value="<?= e($_GET['q'] ?? '') ?>">
          <button type="submit" class="btn btn-primary-custom">
            <i class="bi bi-search"></i> Rechercher
          </button>
        </form>
        <div class="hero-stats animate-fade-in-up delay-3">
          <div class="hero-stat">
            <div class="hero-stat__value"><span data-counter data-target="<?= (int)$stats['doctors'] ?>">0</span>+</div>
            <div class="hero-stat__label">Médecins</div>
          </div>
          <div class="hero-stat">
            <div class="hero-stat__value"><span data-counter data-target="<?= (int)$stats['rdv'] ?>">0</span>+</div>
            <div class="hero-stat__label">Consultations</div>
          </div>
          <div class="hero-stat">
            <div class="hero-stat__value"><span data-counter data-target="<?= (int)$stats['specialties'] ?>">0</span></div>
            <div class="hero-stat__label">Spécialités</div>
          </div>
        </div>
      </div>
      <div class="col-lg-6 d-none d-lg-flex justify-content-end animate-fade-in-up delay-2">
        <div style="position:relative;width:320px;height:320px;">
          <div style="position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);
                      background:rgba(255,255,255,.12);backdrop-filter:blur(16px);
                      border:1px solid rgba(255,255,255,.2);border-radius:20px;
                      padding:24px;width:230px;color:white;box-shadow:0 20px 40px rgba(0,0,0,.2);">
            <div style="display:flex;align-items:center;gap:12px;margin-bottom:16px;">
              <div style="width:44px;height:44px;background:rgba(255,255,255,.2);border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:1.3rem;">🩺</div>
              <div><div style="font-weight:700;font-size:.9rem;">Dr. Ben Ali</div><div style="font-size:.75rem;opacity:.75;">Cardiologue</div></div>
            </div>
            <div style="background:rgba(255,255,255,.1);border-radius:10px;padding:12px;font-size:.8rem;margin-bottom:12px;">
              <div style="opacity:.75;margin-bottom:4px;">Prochain créneau</div>
              <div style="font-weight:700;">Demain · 09h00</div>
            </div>
            <a href="<?= BASE_URL ?>/doctors.php" style="display:block;text-align:center;background:white;color:var(--primary-600);border-radius:10px;padding:10px;font-weight:700;font-size:.85rem;text-decoration:none;">
              Réserver →
            </a>
          </div>
          <div style="position:absolute;top:10px;right:-10px;background:rgba(255,255,255,.15);backdrop-filter:blur(8px);border:1px solid rgba(255,255,255,.2);border-radius:12px;padding:8px 14px;color:white;font-size:.78rem;font-weight:600;">✓ Confirmé</div>
          <div style="position:absolute;bottom:20px;left:-10px;background:rgba(255,255,255,.15);backdrop-filter:blur(8px);border:1px solid rgba(255,255,255,.2);border-radius:12px;padding:8px 14px;color:white;font-size:.78rem;font-weight:600;">🔔 Rappel dans 1h</div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- ══ SPÉCIALITÉS ══ -->
<section class="py-5" style="background:var(--bg-page);">
  <div class="container">
    <div class="text-center mb-5" data-animate>
      <h2>Nos spécialités</h2>
      <p style="color:var(--text-secondary);margin-top:.5rem;">Trouvez le spécialiste adapté à vos besoins</p>
    </div>
    <div class="row g-3" data-animate>
      <?php foreach ($specialties as $i=>$sp): ?>
      <div class="col-6 col-sm-4 col-md-3 col-lg-2" style="animation-delay:<?= $i*.05 ?>s">
        <a href="<?= BASE_URL ?>/doctors.php?specialty=<?= urlencode($sp['name']) ?>" class="text-decoration-none">
          <div class="card-modern p-3 text-center">
            <div style="font-size:2rem;margin-bottom:.4rem;"><?= $specialtyIcons[$sp['name']] ?? '🏥' ?></div>
            <div style="font-weight:600;font-size:.82rem;margin-bottom:4px;"><?= e($sp['name']) ?></div>
            <span class="tag tag--gray" style="font-size:.7rem;"><?= (int)$sp['nb_doctors'] ?> médecin<?= $sp['nb_doctors']>1?'s':'' ?></span>
          </div>
        </a>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ══ MÉDECINS POPULAIRES ══ -->
<section class="py-5" style="background:white;">
  <div class="container">
    <div class="section-header mb-5" data-animate>
      <div>
        <h2 class="section-title">Médecins les plus consultés</h2>
        <p class="section-subtitle">Les spécialistes les plus appréciés de notre plateforme</p>
      </div>
      <a href="<?= BASE_URL ?>/doctors.php" class="btn btn-ghost">
        Voir tous <i class="bi bi-arrow-right"></i>
      </a>
    </div>
    <div class="row g-4">
      <?php if (empty($topDoctors)): ?>
        <div class="col-12">
          <div class="empty-state">
            <div class="empty-state__icon"><i class="bi bi-person-badge"></i></div>
            <div class="empty-state__title">Aucun médecin disponible</div>
          </div>
        </div>
      <?php else: ?>
        <?php foreach ($topDoctors as $i=>$doc): ?>
        <div class="col-sm-6 col-lg-4" data-animate style="animation-delay:<?= $i*.08 ?>s">
          <a href="<?= BASE_URL ?>/doctor_profile.php?id=<?= (int)$doc['id'] ?>" class="text-decoration-none">
            <article class="doctor-card">
              <div class="doctor-card__cover"></div>
              <div class="doctor-card__avatar">
                <?php if ($doc['photo']): ?>
                  <img src="<?= BASE_URL ?>/uploads/photos/<?= e($doc['photo']) ?>" alt="">
                <?php else: ?>
                  <?= avatarInitials($doc['first_name'],$doc['last_name']) ?>
                <?php endif; ?>
              </div>
              <div class="doctor-card__body">
                <h3 class="doctor-card__name">Dr. <?= e($doc['first_name'].' '.$doc['last_name']) ?></h3>
                <span class="doctor-card__specialty">
                  <?= $specialtyIcons[$doc['specialty']] ?? '' ?> <?= e($doc['specialty']) ?>
                </span>
                <div class="doctor-card__meta mt-2">
                  <span><i class="bi bi-briefcase"></i> <?= (int)$doc['experience_years'] ?> ans</span>
                  <span><i class="bi bi-calendar-check"></i> <?= (int)$doc['nb_rdv'] ?> consultations</span>
                </div>
                <div class="doctor-card__price">
                  <span class="doctor-card__price-value"><?= formatPrice((float)$doc['consultation_fee']) ?></span>
                  <span class="btn btn-primary-custom btn-sm">Réserver</span>
                </div>
              </div>
            </article>
          </a>
        </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</section>

<!-- ══ COMMENT ÇA MARCHE ══ -->
<section class="py-5" style="background:var(--bg-page);">
  <div class="container">
    <div class="text-center mb-5" data-animate>
      <h2>Comment ça marche ?</h2>
      <p style="color:var(--text-secondary);margin-top:.5rem;">Réservez votre consultation en 3 étapes simples</p>
    </div>
    <div class="row g-4 justify-content-center">
      <?php foreach ([
        ['bi-search','01','Cherchez','Trouvez un médecin par spécialité ou par nom.','var(--primary-600)'],
        ['bi-calendar-plus','02','Réservez','Choisissez une date et un créneau libre.','var(--teal-600)'],
        ['bi-check-circle','03','Consultez','Recevez la confirmation et présentez-vous.','var(--success-600)'],
      ] as $i=>[$ic,$n,$t,$d,$c]): ?>
      <div class="col-md-4 text-center" data-animate style="animation-delay:<?= $i*.1 ?>s">
        <div class="card-modern p-5">
          <div style="width:60px;height:60px;border-radius:50%;background:<?= $c ?>22;margin:0 auto 1rem;display:flex;align-items:center;justify-content:center;font-size:1.5rem;color:<?= $c ?>;">
            <i class="bi <?= $ic ?>"></i>
          </div>
          <div style="font-size:.72rem;font-weight:700;letter-spacing:.1em;color:<?= $c ?>;margin-bottom:.4rem;"><?= $n ?></div>
          <h3 style="font-size:1.1rem;margin-bottom:.4rem;"><?= $t ?></h3>
          <p style="font-size:.875rem;color:var(--text-secondary);line-height:1.7;margin:0;"><?= $d ?></p>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="text-center mt-5" data-animate>
      <a href="<?= BASE_URL ?>/register.php" class="btn btn-primary-custom btn-lg me-3">
        <i class="bi bi-person-plus"></i> Créer un compte patient
      </a>
      <a href="<?= BASE_URL ?>/register.php?role=doctor" class="btn btn-ghost btn-lg">
        <i class="bi bi-clipboard2-pulse"></i> Je suis médecin
      </a>
    </div>
  </div>
</section>

<!-- ══ FOOTER ══ -->
<footer style="background:var(--gray-900);color:var(--gray-400);padding:3rem 0 1.5rem;">
  <div class="container">
    <div class="row g-4 mb-4">
      <div class="col-lg-4">
        <div style="display:flex;align-items:center;gap:10px;margin-bottom:1rem;">
          <div style="width:32px;height:32px;background:linear-gradient(135deg,var(--primary-500),var(--teal-500));border-radius:8px;display:flex;align-items:center;justify-content:center;color:white;font-size:.85rem;">
            <i class="bi bi-heart-pulse-fill"></i>
          </div>
          <span style="color:white;font-weight:700;font-size:1.1rem;">MediRDV</span>
        </div>
        <p style="font-size:.875rem;line-height:1.7;margin:0;">Plateforme de réservation de rendez-vous médicaux en ligne. Simple, rapide et sécurisée.</p>
      </div>
      <div class="col-sm-6 col-lg-4">
        <h6 style="color:white;font-weight:600;margin-bottom:1rem;">Navigation</h6>
        <div style="display:flex;flex-direction:column;gap:.5rem;font-size:.875rem;">
          <a href="<?= BASE_URL ?>/index.php"    style="color:var(--gray-400);text-decoration:none;" onmouseover="this.style.color='white'" onmouseout="this.style.color='var(--gray-400)'">Accueil</a>
          <a href="<?= BASE_URL ?>/doctors.php"  style="color:var(--gray-400);text-decoration:none;" onmouseover="this.style.color='white'" onmouseout="this.style.color='var(--gray-400)'">Médecins</a>
          <a href="<?= BASE_URL ?>/register.php" style="color:var(--gray-400);text-decoration:none;" onmouseover="this.style.color='white'" onmouseout="this.style.color='var(--gray-400)'">S'inscrire</a>
          <a href="<?= BASE_URL ?>/login.php"    style="color:var(--gray-400);text-decoration:none;" onmouseover="this.style.color='white'" onmouseout="this.style.color='var(--gray-400)'">Connexion</a>
        </div>
      </div>
      <div class="col-sm-6 col-lg-4">
        <h6 style="color:white;font-weight:600;margin-bottom:1rem;">Contact</h6>
        <div style="display:flex;flex-direction:column;gap:.5rem;font-size:.875rem;">
          <span><i class="bi bi-envelope me-2"></i> contact@medirdv.tn</span>
          <span><i class="bi bi-telephone me-2"></i> +216 12 345 678</span>
          <span><i class="bi bi-geo-alt me-2"></i> Tunis, Tunisie</span>
        </div>
      </div>
    </div>
    <div style="border-top:1px solid rgba(255,255,255,.08);padding-top:1.25rem;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.75rem;font-size:.8rem;">
      <span>© <?= date('Y') ?> MediRDV. Tous droits réservés.</span>
      <span style="color:var(--gray-600);">Fait avec <span style="color:#e53935;">♥</span> pour la santé en Tunisie</span>
    </div>
  </div>
</footer>

<?php include 'includes/footer.php'; ?>
