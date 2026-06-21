<?php
define('BASE_PATH', dirname(__DIR__));
define('BASE_URL',  '/rdv_medical');
require_once BASE_PATH . '/includes/functions.php';
requireRole('admin');

$db = getDB();

$_SESSION['pending_doctors_count'] = (int)$db->query("SELECT COUNT(*) FROM doctors WHERE verification_status='pending'")->fetchColumn();

$totaux = $db->query("
    SELECT COUNT(*)                  AS total,
           SUM(status='completed')   AS completes,
           SUM(status='cancelled')   AS annules,
           SUM(status='no_show')     AS absents,
           SUM(status='pending')     AS pending,
           SUM(status='confirmed')   AS confirmes
    FROM appointments")->fetch();

$revenueTotal = (float)$db->query("
    SELECT COALESCE(SUM(d.consultation_fee),0)
    FROM appointments a JOIN doctors d ON a.doctor_id=d.id
    WHERE a.status='completed'")->fetchColumn();

$rdvMois = $db->query("
    SELECT DATE_FORMAT(appointment_date,'%Y-%m') AS mois_key,
           DATE_FORMAT(appointment_date,'%b %Y') AS mois_label,
           COUNT(*)                               AS total,
           SUM(status='completed')               AS completes,
           SUM(status='cancelled')               AS annules
    FROM appointments
    WHERE appointment_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
    GROUP BY mois_key ORDER BY mois_key")->fetchAll();

$topDocs = $db->query("
    SELECT ud.first_name, ud.last_name, s.name AS specialty, d.consultation_fee,
           COUNT(a.id)                 AS nb_rdv,
           SUM(a.status='completed')   AS nb_done,
           SUM(a.status='completed') * d.consultation_fee AS revenu
    FROM doctors d
    JOIN users ud ON d.user_id=ud.id
    JOIN specialties s ON d.specialty_id=s.id
    LEFT JOIN appointments a ON a.doctor_id=d.id
    WHERE d.verification_status='approved'
    GROUP BY d.id ORDER BY nb_done DESC LIMIT 10")->fetchAll();

$bySpec = $db->query("
    SELECT s.name, COUNT(a.id) AS nb, SUM(a.status='completed') AS done
    FROM specialties s
    LEFT JOIN doctors d ON d.specialty_id=s.id
    LEFT JOIN appointments a ON a.doctor_id=d.id
    GROUP BY s.id ORDER BY nb DESC")->fetchAll();

$byMonth = [
    'labels'   => json_encode(array_column($rdvMois,'mois_label')),
    'totals'   => json_encode(array_map('intval',array_column($rdvMois,'total'))),
    'dones'    => json_encode(array_map('intval',array_column($rdvMois,'completes'))),
    'cancels'  => json_encode(array_map('intval',array_column($rdvMois,'annules'))),
];

$pageTitle = 'Rapports & Statistiques';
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
        <div class="topbar__title">Rapports & Statistiques</div>
        <div class="topbar__subtitle">Vue d'ensemble de la plateforme</div>
      </div>
    </div>
  </header>

  <main class="dashboard-main">
    <?= renderFlash() ?>

    <!-- KPIs globaux -->
    <div class="row g-3 mb-5">
      <?php foreach ([
        ['Total RDV',      $totaux['total'],     'bi-calendar-check','blue'],
        ['Complétés',      $totaux['completes'], 'bi-check2-all',    'green'],
        ['Confirmés',      $totaux['confirmes'], 'bi-check-circle',  'teal'],
        ['Annulés',        $totaux['annules'],   'bi-x-circle',      'orange'],
        ['Absents',        $totaux['absents'],   'bi-person-x',      'purple'],
        ['Revenus total',  formatPrice($revenueTotal), 'bi-cash-stack','green'],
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

    <div class="row g-4 mb-4">

      <!-- Graphique 12 mois -->
      <div class="col-lg-8">
        <div class="card-modern">
          <div class="card-header"><i class="bi bi-bar-chart-line me-2 text-primary"></i>Activité sur 12 mois</div>
          <div class="card-body">
            <canvas id="chartRdv" height="100"></canvas>
          </div>
        </div>
      </div>

      <!-- Par spécialité -->
      <div class="col-lg-4">
        <div class="card-modern">
          <div class="card-header"><i class="bi bi-pie-chart me-2 text-primary"></i>Par spécialité</div>
          <div class="card-body p-0" style="max-height:380px;overflow-y:auto;">
            <?php foreach ($bySpec as $i => $sp): ?>
            <div style="padding:.65rem 1.25rem;<?= $i < count($bySpec)-1 ? 'border-bottom:1px solid var(--border-light)' : '' ?>">
              <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">
                <span style="font-size:.83rem;font-weight:500;"><?= e($sp['name']) ?></span>
                <span style="font-size:.78rem;font-weight:700;color:var(--primary-600);"><?= (int)$sp['done'] ?> / <?= (int)$sp['nb'] ?></span>
              </div>
              <?php if ((int)$sp['nb'] > 0): ?>
              <div style="height:5px;background:var(--border-light);border-radius:3px;overflow:hidden;">
                <div style="height:100%;background:var(--primary-500);border-radius:3px;width:<?= min(100,round($sp['done']/max($sp['nb'],1)*100)) ?>%;"></div>
              </div>
              <?php endif; ?>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>

    <!-- Top 10 médecins -->
    <div class="card-modern">
      <div class="card-header"><i class="bi bi-trophy me-2" style="color:var(--warning-500);"></i>Top 10 médecins les plus consultés</div>
      <div style="overflow-x:auto;">
        <table class="table-modern">
          <thead>
            <tr>
              <th>#</th><th>Médecin</th><th>Spécialité</th>
              <th>RDV total</th><th>Consultations</th><th>Taux</th><th>Revenu estimé</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($topDocs)): ?>
              <tr><td colspan="7" style="text-align:center;padding:2rem;color:var(--text-muted);">Aucune donnée disponible.</td></tr>
            <?php endif; ?>
            <?php foreach ($topDocs as $i => $doc): ?>
            <tr>
              <td style="font-weight:700;color:var(--primary-600);"><?= $i+1 ?></td>
              <td style="font-weight:600;">Dr. <?= e($doc['first_name'].' '.$doc['last_name']) ?></td>
              <td><span class="tag tag--blue"><?= e($doc['specialty']) ?></span></td>
              <td><?= (int)$doc['nb_rdv'] ?></td>
              <td><?= (int)$doc['nb_done'] ?></td>
              <td>
                <?php $taux = $doc['nb_rdv']>0 ? round($doc['nb_done']/$doc['nb_rdv']*100) : 0; ?>
                <div style="display:flex;align-items:center;gap:8px;min-width:100px;">
                  <div style="flex:1;height:6px;background:var(--border-light);border-radius:3px;overflow:hidden;">
                    <div style="height:100%;background:var(--success-500);border-radius:3px;width:<?= $taux ?>%;"></div>
                  </div>
                  <span style="font-size:.8rem;font-weight:600;"><?= $taux ?>%</span>
                </div>
              </td>
              <td style="font-weight:600;color:var(--success-600);"><?= formatPrice((float)$doc['revenu']) ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

  </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
(function() {
  const dark  = matchMedia('(prefers-color-scheme: dark)').matches;
  const grid  = dark ? 'rgba(255,255,255,.06)' : 'rgba(0,0,0,.06)';
  const txt   = dark ? '#9c9b96' : '#64748b';

  const labels  = <?= $byMonth['labels'] ?>;
  const totals  = <?= $byMonth['totals'] ?>;
  const dones   = <?= $byMonth['dones'] ?>;
  const cancels = <?= $byMonth['cancels'] ?>;

  if (!labels.length) return;

  new Chart(document.getElementById('chartRdv'), {
    data: {
      labels,
      datasets: [
        { type:'bar',  label:'Total RDV',  data:totals,  backgroundColor:'rgba(21,101,192,.15)',
          borderColor:'#1565c0', borderWidth:2, borderRadius:4, order:2 },
        { type:'line', label:'Complétés',  data:dones,   borderColor:'#388e3c',
          backgroundColor:'rgba(56,142,60,.08)', borderWidth:2, fill:true, tension:.4, order:1, pointRadius:3 },
        { type:'line', label:'Annulés',    data:cancels, borderColor:'#e53935',
          backgroundColor:'rgba(229,57,53,.06)', borderWidth:2, fill:true, tension:.4, order:0, pointRadius:3 },
      ]
    },
    options: {
      responsive:true,
      plugins:{ legend:{ labels:{ color:txt, font:{size:12} } } },
      scales:{
        x:{ ticks:{color:txt,font:{size:11}}, grid:{color:grid} },
        y:{ ticks:{color:txt,font:{size:11}}, grid:{color:grid}, beginAtZero:true }
      }
    }
  });
})();
</script>
<?php include BASE_PATH . '/includes/footer.php'; ?>
