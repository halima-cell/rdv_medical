<?php
define('BASE_PATH', dirname(__DIR__));
define('BASE_URL',  '/rdv_medical');
require_once BASE_PATH . '/includes/functions.php';
requireRole('admin');

$db = getDB();
$_SESSION['pending_doctors_count'] = (int)$db->query("SELECT COUNT(*) FROM doctors WHERE verification_status='pending'")->fetchColumn();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $name = sanitize($_POST['name'] ?? '');
        $desc = sanitize($_POST['description'] ?? '');
        if (empty($name)) { setFlash('danger','Le nom est requis.'); }
        else {
            $c=$db->prepare("SELECT id FROM specialties WHERE name=?"); $c->execute([$name]);
            if ($c->fetch()) { setFlash('danger','Cette spécialité existe déjà.'); }
            else { $db->prepare("INSERT INTO specialties (name,description) VALUES (?,?)")->execute([$name,$desc]); setFlash('success',"Spécialité «$name» ajoutée."); }
        }
    }
    if ($action === 'edit') {
        $id   = (int)($_POST['id']   ?? 0);
        $name = sanitize($_POST['name'] ?? '');
        $desc = sanitize($_POST['description'] ?? '');
        if (!$name) { setFlash('danger','Le nom est requis.'); }
        else { $db->prepare("UPDATE specialties SET name=?,description=? WHERE id=?")->execute([$name,$desc,$id]); setFlash('success','Spécialité mise à jour.'); }
    }
    if ($action === 'delete') {
        $id  = (int)($_POST['id'] ?? 0);
        $cnt = $db->prepare("SELECT COUNT(*) FROM doctors WHERE specialty_id=?"); $cnt->execute([$id]);
        if ((int)$cnt->fetchColumn() > 0) { setFlash('warning','Impossible : des médecins utilisent cette spécialité.'); }
        else { $db->prepare("DELETE FROM specialties WHERE id=?")->execute([$id]); setFlash('success','Spécialité supprimée.'); }
    }
    redirect('/admin/specialties.php');
}

$specialties = $db->query("
    SELECT s.*, COUNT(d.id) AS nb_doctors
    FROM specialties s LEFT JOIN doctors d ON d.specialty_id=s.id
    GROUP BY s.id ORDER BY s.name")->fetchAll();

$icons = ['Cardiologie'=>'❤️','Dentisterie'=>'🦷','Dermatologie'=>'🩹','Ophtalmologie'=>'👁️',
          'Pédiatrie'=>'👶','Médecine générale'=>'🩺','Neurologie'=>'🧠','Gynécologie'=>'🌸',
          'Orthopédie'=>'🦴','ORL'=>'👂'];

$pageTitle = 'Gestion des spécialités';
include BASE_PATH . '/includes/header.php';
include BASE_PATH . '/includes/sidebar.php';
?>
<div class="dashboard-layout">
  <header class="topbar">
    <div>
      <button id="sidebar-toggle" class="btn btn-ghost btn-icon me-3 d-lg-none"><i class="bi bi-list fs-5"></i></button>
      <div>
        <div class="topbar__title">Spécialités</div>
        <div class="topbar__subtitle"><?= count($specialties) ?> spécialité<?= count($specialties)>1?'s':'' ?></div>
      </div>
    </div>
    <button class="btn btn-primary-custom btn-sm" data-bs-toggle="modal" data-bs-target="#addModal">
      <i class="bi bi-plus-lg"></i> Ajouter
    </button>
  </header>

  <main class="dashboard-main">
    <?= renderFlash() ?>

    <div class="row g-3">
      <?php foreach ($specialties as $sp): ?>
      <div class="col-sm-6 col-lg-4">
        <div class="card-modern">
          <div class="card-body">
            <div style="display:flex;align-items:center;gap:.75rem;margin-bottom:.9rem;">
              <div style="font-size:2rem;line-height:1;"><?= $icons[$sp['name']] ?? '🏥' ?></div>
              <div style="flex:1;">
                <div style="font-weight:700;font-size:.95rem;"><?= e($sp['name']) ?></div>
                <span class="tag tag--blue" style="margin-top:3px;"><?= (int)$sp['nb_doctors'] ?> médecin<?= $sp['nb_doctors']>1?'s':'' ?></span>
              </div>
            </div>
            <?php if ($sp['description']): ?>
              <p style="font-size:.82rem;color:var(--text-secondary);margin:0 0 .9rem;line-height:1.5;"><?= e($sp['description']) ?></p>
            <?php endif; ?>
            <div class="d-flex gap-2">
              <button class="btn btn-ghost btn-sm" data-bs-toggle="modal" data-bs-target="#editModal"
                      data-id="<?= $sp['id'] ?>" data-name="<?= e($sp['name']) ?>" data-desc="<?= e($sp['description']??'') ?>">
                <i class="bi bi-pencil"></i> Modifier
              </button>
              <form method="POST" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= $sp['id'] ?>">
                <button type="submit" class="btn btn-ghost btn-sm" onclick="return confirm('Supprimer cette spécialité ?')">
                  <i class="bi bi-trash text-danger"></i>
                </button>
              </form>
            </div>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </main>
</div>

<!-- Modal Ajouter -->
<div class="modal fade modal-custom" id="addModal" tabindex="-1">
  <div class="modal-dialog"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title">Nouvelle spécialité</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <form method="POST"><input type="hidden" name="csrf_token" value="<?= csrfToken() ?>"><input type="hidden" name="action" value="add">
      <div class="modal-body">
        <div class="form-group"><label class="form-label-custom">Nom *</label><input type="text" name="name" class="form-control-custom" required></div>
        <div class="form-group"><label class="form-label-custom">Description</label><textarea name="description" class="form-control-custom" rows="3"></textarea></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-ghost" data-bs-dismiss="modal">Annuler</button><button type="submit" class="btn btn-primary-custom"><i class="bi bi-plus"></i> Ajouter</button></div>
    </form>
  </div></div>
</div>

<!-- Modal Modifier -->
<div class="modal fade modal-custom" id="editModal" tabindex="-1">
  <div class="modal-dialog"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title">Modifier</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <form method="POST"><input type="hidden" name="csrf_token" value="<?= csrfToken() ?>"><input type="hidden" name="action" value="edit"><input type="hidden" name="id" id="editId">
      <div class="modal-body">
        <div class="form-group"><label class="form-label-custom">Nom *</label><input type="text" name="name" id="editName" class="form-control-custom" required></div>
        <div class="form-group"><label class="form-label-custom">Description</label><textarea name="description" id="editDesc" class="form-control-custom" rows="3"></textarea></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-ghost" data-bs-dismiss="modal">Annuler</button><button type="submit" class="btn btn-primary-custom"><i class="bi bi-check-lg"></i> Enregistrer</button></div>
    </form>
  </div></div>
</div>

<script>
document.getElementById('editModal').addEventListener('show.bs.modal', function(e) {
  const b = e.relatedTarget;
  document.getElementById('editId').value   = b.dataset.id;
  document.getElementById('editName').value  = b.dataset.name;
  document.getElementById('editDesc').value  = b.dataset.desc;
});
</script>
<?php include BASE_PATH . '/includes/footer.php'; ?>
