<?php
// includes/navbar.php — Navigation publique
$currentUser = currentUser();
?>
<nav class="navbar-main navbar navbar-expand-lg">
  <div class="container">
    <a href="<?= BASE_URL ?>/index.php" class="navbar-brand-logo">
      <div class="logo-icon"><i class="bi bi-heart-pulse-fill"></i></div>
      <span>Medi<strong>RDV</strong></span>
    </a>

    <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navMain" aria-label="Menu">
      <i class="bi bi-list fs-4 text-primary"></i>
    </button>

    <div class="collapse navbar-collapse" id="navMain">
      <ul class="navbar-nav mx-auto gap-1">
        <li class="nav-item">
          <a href="<?= BASE_URL ?>/index.php" class="nav-link-custom nav-link">Accueil</a>
        </li>
        <li class="nav-item">
          <a href="<?= BASE_URL ?>/doctors.php" class="nav-link-custom nav-link">Médecins</a>
        </li>
      </ul>

      <div class="d-flex align-items-center gap-2">
        <?php if ($currentUser):
          $dash = match($currentUser['role']) {
            'doctor' => BASE_URL.'/doctor/dashboard.php',
            'admin'  => BASE_URL.'/admin/dashboard.php',
            default  => BASE_URL.'/patient/dashboard.php',
          }; ?>
          <span style="font-size:.82rem;color:var(--text-secondary);">
            <?= e($currentUser['first_name']) ?>
          </span>
          <a href="<?= $dash ?>" class="btn btn-primary-custom btn-sm">
            <i class="bi bi-grid-1x2-fill"></i> Mon espace
          </a>
        <?php else: ?>
          <a href="<?= BASE_URL ?>/login.php"    class="btn btn-ghost btn-sm">Connexion</a>
          <a href="<?= BASE_URL ?>/register.php" class="btn btn-primary-custom btn-sm">
            <i class="bi bi-person-plus"></i> S'inscrire
          </a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</nav>
