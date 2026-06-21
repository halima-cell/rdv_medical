<?php
$user = currentUser();
if (!$user) return;

$role     = $user['role'];
$initials = avatarInitials($user['first_name'], $user['last_name']);
$badge    = (int)($_SESSION['pending_count']        ?? 0);
$docBadge = (int)($_SESSION['pending_doctors_count'] ?? 0);

$navLinks = match($role) {
    'patient' => [
        ['/patient/dashboard.php',    'bi-grid-1x2',       'Tableau de bord',    0],
        ['/patient/appointments.php', 'bi-calendar-check', 'Mes rendez-vous',    0],
        ['/patient/book.php',         'bi-plus-circle',    'Nouveau RDV',        0],
        ['/doctors.php',              'bi-search',         'Trouver un médecin', 0],
        ['/patient/profile.php',      'bi-person',         'Mon profil',         0],
    ],
    'doctor' => [
        ['/doctor/dashboard.php',    'bi-grid-1x2',       'Tableau de bord',      0],
        ['/doctor/agenda.php',       'bi-calendar3',      'Mon agenda',           0],
        ['/doctor/appointments.php', 'bi-clock-history',  'Demandes en attente',  $badge],
        ['/doctor/patients.php',     'bi-people',         'Mes patients',         0],
        ['/doctor/profile.php',      'bi-person-badge',   'Mon profil',           0],
    ],
    'admin' => [
        ['/admin/dashboard.php',    'bi-speedometer2',   'Tableau de bord', 0],
        ['/admin/doctors.php',      'bi-person-badge',   'Médecins',        $docBadge],
        ['/admin/patients.php',     'bi-people',         'Patients',        0],
        ['/admin/specialties.php',  'bi-tag',            'Spécialités',     0],
        ['/admin/appointments.php', 'bi-calendar-check', 'Rendez-vous',     0],
        ['/admin/reports.php',      'bi-bar-chart-line', 'Rapports',        0],
    ],
    default => [],
};

$roleLabel = ['patient'=>'Patient','doctor'=>'Médecin','admin'=>'Administrateur'][$role] ?? $role;
?>

<!-- Overlay mobile -->
<div id="sidebar-overlay"
     style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:98;"
     onclick="closeSidebar()"></div>

<aside id="sidebar" class="sidebar">

  <!-- Logo + fermeture mobile -->
  <div class="sidebar__logo">
    <div class="sidebar__logo-icon"><i class="bi bi-heart-pulse-fill"></i></div>
    <span>Medi<strong>RDV</strong></span>
    <button class="d-lg-none ms-auto"
            style="background:none;border:none;color:rgba(255,255,255,.5);font-size:1.2rem;cursor:pointer;padding:0;"
            onclick="closeSidebar()" aria-label="Fermer le menu">
      <i class="bi bi-x-lg"></i>
    </button>
  </div>

  <nav class="sidebar__nav">
    <!-- Retour accueil -->
    <a href="<?= BASE_URL ?>/index.php" class="sidebar__link" style="margin-bottom:.5rem;border:1px solid rgba(255,255,255,.08);border-radius:var(--radius-md);">
      <i class="bi bi-house-door sidebar__link-icon"></i>
      <span>Retour à l'accueil</span>
    </a>

    <div class="sidebar__section-label">Navigation</div>

    <?php foreach ($navLinks as [$url,$icon,$label,$b]): ?>
      <a href="<?= BASE_URL . $url ?>" class="sidebar__link">
        <i class="bi <?= $icon ?> sidebar__link-icon"></i>
        <span><?= e($label) ?></span>
        <?php if ($b > 0): ?>
          <span class="sidebar__link-badge"><?= $b ?></span>
        <?php endif; ?>
      </a>
    <?php endforeach; ?>
  </nav>

  <!-- Utilisateur + déconnexion -->
  <div class="sidebar__footer">
    <div class="sidebar__user">
      <div class="sidebar__avatar"><?= e($initials) ?></div>
      <div class="sidebar__user-info">
        <div class="sidebar__user-name"><?= e($user['first_name'].' '.$user['last_name']) ?></div>
        <div class="sidebar__user-role"><?= e($roleLabel) ?></div>
      </div>
    </div>
    <a href="<?= BASE_URL ?>/logout.php" class="sidebar__link mt-1"
       onclick="return confirm('Voulez-vous vous déconnecter ?')">
      <i class="bi bi-box-arrow-left sidebar__link-icon" style="color:#f87171;"></i>
      <span style="color:#f87171;">Déconnexion</span>
    </a>
  </div>

</aside>

<script>
function closeSidebar() {
  document.getElementById('sidebar').classList.remove('open');
  document.getElementById('sidebar-overlay').style.display = 'none';
}
document.getElementById('sidebar-overlay').addEventListener('click', closeSidebar);
</script>
