<?php
define('BASE_PATH', __DIR__);
define('BASE_URL',  '/rdv_medical');
require_once 'includes/functions.php';
startSession();

$db = getDB();

$q         = sanitize($_GET['q']         ?? '');
$specialty = sanitize($_GET['specialty'] ?? '');
$maxPrice  = is_numeric($_GET['max_price'] ?? '') ? (float)$_GET['max_price'] : null;
$sort      = $_GET['sort'] ?? 'popular';

$specialties = $db->query("SELECT name FROM specialties ORDER BY name")->fetchAll();

$sql = "
    SELECT d.id, d.consultation_fee, d.experience_years, d.photo, d.biography,
           u.first_name, u.last_name, s.name AS specialty,
           COUNT(a.id) AS nb_rdv
    FROM doctors d
    JOIN users u ON d.user_id=u.id
    JOIN specialties s ON d.specialty_id=s.id
    LEFT JOIN appointments a ON a.doctor_id=d.id AND a.status='completed'
    WHERE u.status='active' AND d.verification_status='approved'
";
$params = [];
if ($q) {
    $sql .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR s.name LIKE ?)";
    array_push($params, "%$q%", "%$q%", "%$q%");
}
if ($specialty) { $sql .= " AND s.name=?"; $params[] = $specialty; }
if ($maxPrice !== null) { $sql .= " AND d.consultation_fee<=?"; $params[] = $maxPrice; }
$sql .= " GROUP BY d.id";
$sql .= match($sort) {
    'price_asc'  => " ORDER BY d.consultation_fee ASC",
    'price_desc' => " ORDER BY d.consultation_fee DESC",
    'experience' => " ORDER BY d.experience_years DESC",
    'name'       => " ORDER BY u.first_name ASC",
    default      => " ORDER BY nb_rdv DESC, u.first_name ASC",
};

$stmt = $db->prepare($sql);
$stmt->execute($params);
$doctors = $stmt->fetchAll();

$specialtyIcons = [
    'Cardiologie'=>'❤️','Dentisterie'=>'🦷','Dermatologie'=>'🩹','Ophtalmologie'=>'👁️',
    'Pédiatrie'=>'👶','Médecine générale'=>'🩺','Neurologie'=>'🧠','Gynécologie'=>'🌸',
    'Orthopédie'=>'🦴','ORL'=>'👂',
];

$pageTitle = 'Trouver un médecin';
include 'includes/header.php';
include 'includes/navbar.php';
?>
<?= renderFlash() ?>

<!-- Header de page -->
<section style="background:linear-gradient(135deg,var(--primary-900) 0%,var(--primary-700) 60%,var(--teal-600) 100%);padding:3rem 0 4rem;color:white;">
  <div class="container">
    <h1 style="color:white;margin-bottom:.5rem;">Trouver un médecin</h1>
    <p style="opacity:.75;margin:0;"><?= count($doctors) ?> médecin<?= count($doctors)>1?'s':'' ?> disponible<?= count($doctors)>1?'s':'' ?></p>
  </div>
</section>

<div class="container" style="margin-top:-2rem;position:relative;z-index:5;padding-bottom:4rem;">

  <!-- Filtres -->
  <div class="filter-bar mb-5 animate-fade-in-up">
    <form method="GET">
      <div class="row g-3 align-items-end mb-3">
        <div class="col-md-4">
          <label class="form-label-custom">Recherche</label>
          <div class="input-icon-wrapper">
            <i class="bi bi-search input-icon"></i>
            <input type="text" name="q" class="form-control-custom" placeholder="Nom ou spécialité..." value="<?= e($q) ?>">
          </div>
        </div>
        <div class="col-md-3">
          <label class="form-label-custom">Spécialité</label>
          <select name="specialty" class="form-control-custom">
            <option value="">Toutes</option>
            <?php foreach ($specialties as $sp): ?>
              <option value="<?= e($sp['name']) ?>" <?= $specialty===$sp['name']?'selected':'' ?>>
                <?= $specialtyIcons[$sp['name']] ?? '' ?> <?= e($sp['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-2">
          <label class="form-label-custom">Prix max (DT)</label>
          <input type="number" name="max_price" class="form-control-custom" placeholder="∞" value="<?= $maxPrice !== null ? $maxPrice : '' ?>" min="0">
        </div>
        <div class="col-md-2">
          <label class="form-label-custom">Trier par</label>
          <select name="sort" class="form-control-custom">
            <option value="popular"    <?= $sort==='popular'?'selected':'' ?>>Popularité</option>
            <option value="price_asc"  <?= $sort==='price_asc'?'selected':'' ?>>Prix ↑</option>
            <option value="price_desc" <?= $sort==='price_desc'?'selected':'' ?>>Prix ↓</option>
            <option value="experience" <?= $sort==='experience'?'selected':'' ?>>Expérience</option>
            <option value="name"       <?= $sort==='name'?'selected':'' ?>>Nom</option>
          </select>
        </div>
        <div class="col-md-1">
          <button type="submit" class="btn btn-primary-custom w-100" style="border-radius:var(--radius-md);">
            <i class="bi bi-funnel"></i>
          </button>
        </div>
      </div>

      <!-- Chips spécialités rapides -->
      <div class="d-flex gap-2 flex-wrap">
        <a href="?sort=<?= e($sort) ?>" class="filter-chip <?= !$specialty?'active':'' ?>">Toutes</a>
        <?php foreach (array_slice($specialties,0,8) as $sp): ?>
          <a href="?specialty=<?= urlencode($sp['name']) ?>&sort=<?= e($sort) ?>"
             class="filter-chip <?= $specialty===$sp['name']?'active':'' ?>">
            <?= $specialtyIcons[$sp['name']] ?? '' ?> <?= e($sp['name']) ?>
          </a>
        <?php endforeach; ?>
      </div>
    </form>
  </div>

  <!-- Résultats -->
  <?php if (empty($doctors)): ?>
    <div class="card-modern">
      <div class="empty-state">
        <div class="empty-state__icon"><i class="bi bi-emoji-frown"></i></div>
        <div class="empty-state__title">Aucun médecin trouvé</div>
        <p class="empty-state__text">Essayez de modifier vos critères de recherche.</p>
        <a href="<?= BASE_URL ?>/doctors.php" class="btn btn-primary-custom btn-sm mt-3">
          <i class="bi bi-arrow-left"></i> Réinitialiser
        </a>
      </div>
    </div>
  <?php else: ?>
    <div class="row g-4">
      <?php foreach ($doctors as $i=>$doc): ?>
      <div class="col-sm-6 col-lg-4" data-animate style="animation-delay:<?= ($i%6)*.06 ?>s">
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
              <?php if ($doc['biography']): ?>
              <p style="font-size:.78rem;color:var(--text-secondary);margin:.5rem 0 0;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;">
                <?= e($doc['biography']) ?>
              </p>
              <?php endif; ?>
              <div class="doctor-card__meta mt-3">
                <span><i class="bi bi-briefcase"></i> <?= (int)$doc['experience_years'] ?> ans</span>
                <span><i class="bi bi-calendar-check"></i> <?= (int)$doc['nb_rdv'] ?> consult.</span>
              </div>
              <div class="doctor-card__price">
                <span class="doctor-card__price-value"><?= formatPrice((float)$doc['consultation_fee']) ?></span>
                <span class="btn btn-primary-custom btn-sm">Voir profil</span>
              </div>
            </div>
          </article>
        </a>
      </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
