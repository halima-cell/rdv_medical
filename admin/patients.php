<?php
define('BASE_PATH', dirname(__DIR__));
define('BASE_URL',  '/rdv_medical');
require_once BASE_PATH . '/includes/functions.php';
requireRole('admin');

$db = getDB();
$_SESSION['pending_doctors_count'] = (int)$db->query("SELECT COUNT(*) FROM doctors WHERE verification_status='pending'")->fetchColumn();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $uid = (int)($_POST['user_id'] ?? 0);
    if ($_POST['action'] === 'toggle_status') {
        $cur = $_POST['current_status'] ?? '';
        $new = $cur === 'active' ? 'inactive' : 'active';
        $db->prepare("UPDATE users SET status=? WHERE id=? AND role='patient'")->execute([$new, $uid]);
        setFlash('success', 'Statut du patient mis à jour.');
    }
    redirect('/admin/patients.php');
}

$q    = sanitize($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;

$where  = ["u.role='patient'"];
$params = [];
if ($q) {
    $where[] = '(u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}
$whereStr = implode(' AND ', $where);

$total = $db->prepare("SELECT COUNT(*) FROM users u WHERE $whereStr");
$total->execute($params);
$pag = paginate((int)$total->fetchColumn(), $page, $perPage);

$sql = "
    SELECT u.id, u.first_name, u.last_name, u.email, u.phone, u.status, u.created_at,
           p.birth_date, p.blood_group, p.gender,
           COUNT(a.id)                AS nb_rdv,
           SUM(a.status='completed')  AS nb_done
    FROM users u
    JOIN patients p ON p.user_id=u.id
    LEFT JOIN appointments a ON a.patient_id=p.id
    WHERE $whereStr
    GROUP BY u.id ORDER BY u.created_at DESC
    LIMIT {$pag['perPage']} OFFSET {$pag['offset']}";
$stmt = $db->prepare($sql);
$stmt->execute($params);
$patients = $stmt->fetchAll();

$genders = ['male'=>'Homme','female'=>'Femme','other'=>'Autre'];

$pageTitle = 'Gestion des patients';
include BASE_PATH . '/includes/header.php';
include BASE_PATH . '/includes/sidebar.php';
?>
<div class="dashboard-layout">
  <header class="topbar">
    <div>
      <button id="sidebar-toggle" class="btn btn-ghost btn-icon me-3 d-lg-none"><i class="bi bi-list fs-5"></i></button>
      <div>
        <div class="topbar__title">Patients</div>
        <div class="topbar__subtitle"><?= $pag['total'] ?> patient<?= $pag['total']>1?'s':'' ?> inscrits</div>
      </div>
    </div>
  </header>

  <main class="dashboard-main">
    <?= renderFlash() ?>

    <form method="GET" class="mb-5">
      <div class="row g-3 align-items-end">
        <div class="col-md-6">
          <div class="input-icon-wrapper">
            <i class="bi bi-search input-icon"></i>
            <input type="text" name="q" class="form-control-custom" placeholder="Nom, email ou téléphone..." value="<?= e($q) ?>">
          </div>
        </div>
        <div class="col-md-3 d-flex gap-2">
          <button type="submit" class="btn btn-primary-custom flex-fill"><i class="bi bi-funnel"></i> Filtrer</button>
          <?php if ($q): ?><a href="?" class="btn btn-ghost"><i class="bi bi-x-lg"></i></a><?php endif; ?>
        </div>
      </div>
    </form>

    <div class="card-modern">
      <div style="overflow-x:auto;">
        <table class="table-modern">
          <thead>
            <tr><th>Patient</th><th>Téléphone</th><th>Genre</th><th>Groupe sanguin</th><th>RDV</th><th>Inscription</th><th>Statut</th><th></th></tr>
          </thead>
          <tbody>
            <?php if (empty($patients)): ?>
              <tr><td colspan="8" style="text-align:center;padding:2.5rem;color:var(--text-muted);">Aucun patient trouvé.</td></tr>
            <?php endif; ?>
            <?php foreach ($patients as $pat): ?>
            <tr>
              <td>
                <div style="display:flex;align-items:center;gap:.75rem;">
                  <div class="avatar avatar--sm" style="background:var(--teal-100);color:var(--teal-600);">
                    <?= avatarInitials($pat['first_name'],$pat['last_name']) ?>
                  </div>
                  <div>
                    <div style="font-weight:600;"><?= e($pat['first_name'].' '.$pat['last_name']) ?></div>
                    <div style="font-size:.75rem;color:var(--text-muted);"><?= e($pat['email']) ?></div>
                  </div>
                </div>
              </td>
              <td><?= e($pat['phone'] ?: '—') ?></td>
              <td><?= e($genders[$pat['gender']] ?? '—') ?></td>
              <td>
                <?php if ($pat['blood_group']): ?>
                  <span class="tag tag--blue">🩸 <?= e($pat['blood_group']) ?></span>
                <?php else: ?>—<?php endif; ?>
              </td>
              <td><span class="tag tag--teal"><?= (int)$pat['nb_done'] ?> / <?= (int)$pat['nb_rdv'] ?></span></td>
              <td style="font-size:.82rem;"><?= formatDate($pat['created_at'],'d/m/Y') ?></td>
              <td>
                <?= $pat['status']==='active'
                    ? '<span class="status-badge status-badge--confirmed">Actif</span>'
                    : '<span class="status-badge status-badge--cancelled">Bloqué</span>' ?>
              </td>
              <td>
                <form method="POST" style="display:inline;">
                  <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
                  <input type="hidden" name="action" value="toggle_status">
                  <input type="hidden" name="user_id" value="<?= $pat['id'] ?>">
                  <input type="hidden" name="current_status" value="<?= $pat['status'] ?>">
                  <button type="submit" class="btn btn-ghost btn-sm"
                          onclick="return confirm('<?= $pat['status']==='active'?'Bloquer ce patient ?':'Débloquer ce patient ?' ?>')">
                    <i class="bi bi-<?= $pat['status']==='active'?'slash-circle text-warning':'check-circle text-success' ?>"></i>
                    <?= $pat['status']==='active'?'Bloquer':'Débloquer' ?>
                  </button>
                </form>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <?php if ($pag['pages'] > 1): ?>
      <div style="padding:1rem 1.25rem;border-top:1px solid var(--border-light);">
        <nav><ul class="pagination pagination-custom justify-content-center mb-0">
          <?php if ($pag['page']>1): ?><li class="page-item"><a class="page-link" href="?page=<?= $pag['page']-1 ?>&q=<?= e($q) ?>">‹</a></li><?php endif; ?>
          <?php for ($p=max(1,$pag['page']-2); $p<=min($pag['pages'],$pag['page']+2); $p++): ?>
            <li class="page-item <?= $p===$pag['page']?'active':'' ?>"><a class="page-link" href="?page=<?= $p ?>&q=<?= e($q) ?>"><?= $p ?></a></li>
          <?php endfor; ?>
          <?php if ($pag['page']<$pag['pages']): ?><li class="page-item"><a class="page-link" href="?page=<?= $pag['page']+1 ?>&q=<?= e($q) ?>">›</a></li><?php endif; ?>
        </ul></nav>
      </div>
      <?php endif; ?>
    </div>
  </main>
</div>
<?php include BASE_PATH . '/includes/footer.php'; ?>
