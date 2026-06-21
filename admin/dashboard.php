<?php
define('BASE_PATH', dirname(__DIR__));
define('BASE_URL',  '/rdv_medical');
require_once BASE_PATH . '/includes/functions.php';
requireRole('admin');

$db = getDB();

// Compteur médecins en attente pour sidebar
$pc = $db->query("SELECT COUNT(*) FROM doctors WHERE verification_status='pending'")->fetchColumn();
$_SESSION['pending_doctors_count'] = (int)$pc;

$kpis = $db->query("SELECT
    (SELECT COUNT(*) FROM users WHERE role='doctor' AND status='active')            AS doctors,
    (SELECT COUNT(*) FROM users WHERE role='patient' AND status='active')           AS patients,
    (SELECT COUNT(*) FROM appointments
     WHERE MONTH(appointment_date)=MONTH(CURDATE())
       AND YEAR(appointment_date)=YEAR(CURDATE()))                                  AS rdv_mois,
    (SELECT COUNT(*) FROM appointments WHERE status='pending')                      AS rdv_pending,
    (SELECT COUNT(*) FROM doctors WHERE verification_status='pending')              AS doc_pending,
    ROUND((SELECT SUM(status='cancelled')/NULLIF(COUNT(*),0)*100
           FROM appointments),1)                                                    AS taux_annulation,
    (SELECT COALESCE(SUM(d.consultation_fee),0)
       FROM appointments a
       JOIN doctors d ON a.doctor_id=d.id
      WHERE a.status='completed'
        AND MONTH(a.appointment_date)=MONTH(CURDATE())
        AND YEAR(a.appointment_date)=YEAR(CURDATE()))                               AS revenus_mois
")->fetch();

$rdvMois = $db->query("
    SELECT DATE_FORMAT(appointment_date,'%b') AS mois,
           COUNT(*) AS total,
           SUM(status='completed') AS completes
    FROM appointments
    WHERE appointment_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY MONTH(appointment_date), mois
    ORDER BY MIN(appointment_date)")->fetchAll();

$latest = $db->query("
    SELECT a.appointment_date, a.start_time, a.status,
           up.first_name AS pf, up.last_name AS pl,
           ud.first_name AS df, ud.last_name AS dl,
           s.name AS specialty
    FROM appointments a
    JOIN patients p  ON a.patient_id=p.id  JOIN users up ON p.user_id=up.id
    JOIN doctors  d  ON a.doctor_id=d.id   JOIN users ud ON d.user_id=ud.id
    JOIN specialties s ON d.specialty_id=s.id
    ORDER BY a.created_at DESC LIMIT 8")->fetchAll();

$topDocs = $db->query("
    SELECT ud.first_name, ud.last_name, s.name AS specialty,
           SUM(a.status='completed') AS nb
    FROM doctors d
    JOIN users ud ON d.user_id=ud.id
    JOIN specialties s ON d.specialty_id=s.id
    LEFT JOIN appointments a ON a.doctor_id=d.id
    WHERE d.verification_status='approved'
    GROUP BY d.id ORDER BY nb DESC LIMIT 5")->fetchAll();

// Médecins récents en attente de validation
$pendingDocs = $db->query("
    SELECT d.id AS doctor_id, ud.first_name, ud.last_name, s.name AS specialty,
           d.license_number, d.experience_years, ud.created_at
    FROM doctors d
    JOIN users ud ON d.user_id=ud.id
    JOIN specialties s ON d.specialty_id=s.id
    WHERE d.verification_status='pending'
    ORDER BY ud.created_at ASC LIMIT 5")->fetchAll();

$pageTitle = 'Tableau de bord';
include BASE_PATH . '/includes/header.php';
include BASE_PATH . '/includes/sidebar.php';
?>
<div class="dashboard-layout">
  <header class="topbar">
    <div>
      <button id="sidebar-toggle" class="btn btn-ghost btn-icon me-3 d-lg-none">
        <i class="bi bi-list fs-5"></i>
      </button>
      <div>
        <div class="topbar__title">Tableau de bord Admin</div>
        <div class="topbar__subtitle"><?= formatDate(date('Y-m-d'),'d F Y') ?></div>
      </div>
    </div>
    <a href="<?= BASE_URL ?>/admin/reports.php" class="btn btn-ghost btn-sm">
      <i class="bi bi-bar-chart-line"></i> Rapports
    </a>
  </header>

  <main class="dashboard-main">
    <?= renderFlash() ?>

    <?php if ((int)$kpis['doc_pending'] > 0): ?>
    <div style="background:#fff8e1;border:1.5px solid #ffd54f;border-radius:var(--radius-md);
                padding:1rem 1.4rem;margin-bottom:1.5rem;display:flex;align-items:center;gap:.75rem;">
      <i class="bi bi-exclamation-circle-fill" style="color:#f57f17;font-size:1.3rem;"></i>
      <span style="flex:1;font-size:.9rem;color:#7a4a00;">
        <strong><?= (int)$kpis['doc_pending'] ?></strong>
        médecin<?= $kpis['doc_pending']>1?'s':'' ?> en attente de validation.
      </span>
      <a href="<?= BASE_URL ?>/admin/doctors.php?filter=pending"
         class="btn btn-sm" style="background:#f57f17;color:white;border-radius:var(--radius-full);">
        <i class="bi bi-person-check"></i> Examiner maintenant
      </a>
    </div>
    <?php endif; ?>

    <!-- KPIs -->
    <div class="row g-3 mb-5">
      <?php foreach ([
        ['Médecins actifs',  $kpis['doctors'],       'bi-person-badge',   'blue'],
        ['Patients inscrits',$kpis['patients'],       'bi-people',         'teal'],
        ['RDV ce mois',      $kpis['rdv_mois'],       'bi-calendar-check', 'green'],
        ['RDV en attente',   $kpis['rdv_pending'],    'bi-clock',          'orange'],
        ['Taux annulation',  ($kpis['taux_annulation']??0).'%','bi-x-circle','purple'],
        ['Revenus mois',     formatPrice((float)$kpis['revenus_mois']),'bi-cash-stack','green'],
      ] as [$lbl,$val,$ico,$col]): ?>
      <div class="col-6 col-md-4 col-xl-2">
        <div class="stat-card stat-card--<?= $col ?>">
          <div class="stat-card__icon"><i class="bi <?= $ico ?>"></i></div>
          <div class="stat-card__value" style="font-size:1.3rem;"><?= is_string($val)?$val:(int)$val ?></div>
          <div class="stat-card__label"><?= $lbl ?></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <div class="row g-4">

      <!-- Graphique 6 mois -->
      <div class="col-lg-8">
        <div class="card-modern">
          <div class="card-header">
            <i class="bi bi-bar-chart-line me-2 text-primary"></i>Activité — 6 derniers mois
          </div>
          <div class="card-body">
            <?php if (!empty($rdvMois)):
              $maxV = max(array_column($rdvMois,'total')) ?: 1; ?>
            <div style="display:flex;align-items:flex-end;gap:10px;height:160px;padding-bottom:28px;position:relative;">
              <?php foreach ($rdvMois as $m):
                $h  = round(($m['total']    / $maxV) * 130);
                $hc = round(($m['completes']/ $maxV) * 130); ?>
              <div style="flex:1;display:flex;flex-direction:column;align-items:center;position:relative;">
                <div style="font-size:.68rem;font-weight:600;color:var(--text-secondary);margin-bottom:4px;"><?= $m['total'] ?></div>
                <div style="width:100%;height:<?= max($h,4) ?>px;border-radius:6px 6px 0 0;background:var(--primary-100);position:relative;overflow:hidden;">
                  <div style="position:absolute;bottom:0;width:100%;height:<?= max($hc,0) ?>px;background:var(--primary-500);border-radius:4px 4px 0 0;"></div>
                </div>
                <div style="font-size:.68rem;color:var(--text-muted);position:absolute;bottom:-20px;"><?= $m['mois'] ?></div>
              </div>
              <?php endforeach; ?>
            </div>
            <div style="display:flex;gap:1.5rem;margin-top:1rem;font-size:.78rem;">
              <span style="display:flex;align-items:center;gap:6px;">
                <span style="width:12px;height:12px;background:var(--primary-100);border-radius:3px;display:inline-block;"></span>Total RDV
              </span>
              <span style="display:flex;align-items:center;gap:6px;">
                <span style="width:12px;height:12px;background:var(--primary-500);border-radius:3px;display:inline-block;"></span>Complétés
              </span>
            </div>
            <?php else: ?>
              <div class="empty-state"><div class="empty-state__icon"><i class="bi bi-bar-chart"></i></div><div class="empty-state__title">Aucune donnée</div></div>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- Top médecins -->
      <div class="col-lg-4">
        <div class="card-modern">
          <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="bi bi-trophy me-2" style="color:var(--warning-500);"></i>Top médecins</span>
            <a href="<?= BASE_URL ?>/admin/doctors.php" class="btn btn-ghost btn-sm">Tous</a>
          </div>
          <div class="card-body p-0">
            <?php if (empty($topDocs)): ?>
              <div class="empty-state" style="padding:2rem;"><div class="empty-state__icon"><i class="bi bi-person-badge"></i></div><div class="empty-state__title">Aucune donnée</div></div>
            <?php else: ?>
              <?php foreach ($topDocs as $i=>$d): ?>
              <div style="display:flex;align-items:center;gap:.75rem;padding:.75rem 1.25rem;<?= $i<count($topDocs)-1?'border-bottom:1px solid var(--border-light)':'' ?>">
                <span style="font-size:.85rem;font-weight:700;color:var(--primary-400);min-width:20px;"><?= $i+1 ?></span>
                <div class="avatar avatar--sm" style="background:var(--primary-100);color:var(--primary-600);font-size:.68rem;">
                  <?= avatarInitials($d['first_name'],$d['last_name']) ?>
                </div>
                <div style="flex:1;min-width:0;">
                  <div style="font-weight:600;font-size:.83rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                    Dr. <?= e($d['first_name'].' '.$d['last_name']) ?>
                  </div>
                  <div style="font-size:.73rem;color:var(--text-secondary);"><?= e($d['specialty']) ?></div>
                </div>
                <div style="text-align:right;flex-shrink:0;">
                  <div style="font-weight:700;color:var(--primary-600);"><?= (int)$d['nb'] ?></div>
                  <div style="font-size:.7rem;color:var(--text-muted);">consult.</div>
                </div>
              </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- Médecins en attente de validation -->
      <?php if (!empty($pendingDocs)): ?>
      <div class="col-12">
        <div class="card-modern" style="border-color:#ffd54f;">
          <div class="card-header" style="background:#fffde7;" >
            <i class="bi bi-person-check me-2" style="color:#f57f17;"></i>
            Médecins en attente de validation (<?= count($pendingDocs) ?>)
            <a href="<?= BASE_URL ?>/admin/doctors.php?filter=pending" class="btn btn-sm ms-auto" style="background:#f57f17;color:white;border-radius:var(--radius-full);font-size:.75rem;">Voir tout</a>
          </div>
          <div style="overflow-x:auto;">
            <table class="table-modern">
              <thead>
                <tr><th>Médecin</th><th>Spécialité</th><th>Licence</th><th>Expérience</th><th>Inscrit le</th><th>Actions rapides</th></tr>
              </thead>
              <tbody>
                <?php foreach ($pendingDocs as $pd): ?>
                <tr>
                  <td style="font-weight:600;">Dr. <?= e($pd['first_name'].' '.$pd['last_name']) ?></td>
                  <td><span class="tag tag--blue"><?= e($pd['specialty']) ?></span></td>
                  <td style="font-size:.85rem;"><?= e($pd['license_number']) ?></td>
                  <td><?= (int)$pd['experience_years'] ?> ans</td>
                  <td><?= formatDate($pd['created_at'],'d/m/Y') ?></td>
                  <td>
                    <div style="display:flex;gap:.5rem;">
                      <form method="POST" action="<?= BASE_URL ?>/admin/doctors.php" style="display:inline;">
                        <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
                        <input type="hidden" name="action" value="approve">
                        <input type="hidden" name="doctor_id" value="<?= $pd['doctor_id'] ?>">
                        <button type="submit" class="btn btn-teal btn-sm" onclick="return confirm('Approuver ce médecin ?')">
                          <i class="bi bi-check-lg"></i> Approuver
                        </button>
                      </form>
                      <a href="<?= BASE_URL ?>/admin/doctors.php?filter=pending" class="btn btn-ghost btn-sm">
                        <i class="bi bi-eye"></i> Détails
                      </a>
                    </div>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
      <?php endif; ?>

      <!-- Derniers RDV -->
      <div class="col-12">
        <div class="card-modern">
          <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="bi bi-calendar-check me-2 text-primary"></i>Derniers rendez-vous</span>
            <a href="<?= BASE_URL ?>/admin/appointments.php" class="btn btn-ghost btn-sm">Voir tout</a>
          </div>
          <div style="overflow-x:auto;">
            <table class="table-modern">
              <thead>
                <tr><th>Patient</th><th>Médecin</th><th>Spécialité</th><th>Date</th><th>Heure</th><th>Statut</th></tr>
              </thead>
              <tbody>
                <?php if (empty($latest)): ?>
                  <tr><td colspan="6" style="text-align:center;padding:2rem;color:var(--text-muted);">Aucun rendez-vous.</td></tr>
                <?php endif; ?>
                <?php foreach ($latest as $a): ?>
                <tr>
                  <td style="font-weight:500;"><?= e($a['pf'].' '.$a['pl']) ?></td>
                  <td>Dr. <?= e($a['df'].' '.$a['dl']) ?></td>
                  <td><span class="tag tag--blue"><?= e($a['specialty']) ?></span></td>
                  <td><?= formatDate($a['appointment_date']) ?></td>
                  <td><?= formatTime($a['start_time']) ?></td>
                  <td><?= statusLabel($a['status']) ?></td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

    </div>
  </main>
</div>
<?php include BASE_PATH . '/includes/footer.php'; ?>
