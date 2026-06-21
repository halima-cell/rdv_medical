<?php
define('BASE_PATH', dirname(__DIR__));
define('BASE_URL',  '/rdv_medical');
require_once BASE_PATH . '/includes/functions.php';
requireRole('doctor');

$db   = getDB();
$user = currentUser();

$id     = (int)($_GET['id']        ?? 0);
$action = sanitize($_GET['action'] ?? '');
$back   = sanitize($_GET['redirect']?? '/doctor/dashboard.php');

// Sécuriser la redirection — uniquement vers des pages du projet
if (!preg_match('#^/(?:rdv_medical/)?doctor/#', $back)) {
    $back = '/doctor/dashboard.php';
}

$ds = $db->prepare("SELECT id FROM doctors WHERE user_id=?");
$ds->execute([$user['id']]);
$doctorId = $ds->fetch()['id'] ?? null;

if ($doctorId && $id) {
    $stmt = $db->prepare("SELECT status FROM appointments WHERE id=? AND doctor_id=?");
    $stmt->execute([$id,$doctorId]);
    $appt = $stmt->fetch();

    if (!$appt) {
        setFlash('danger','Rendez-vous introuvable.');
    } elseif ($action==='confirm' && $appt['status']==='pending') {
        $db->prepare("UPDATE appointments SET status='confirmed', updated_at=NOW() WHERE id=?")->execute([$id]);
        setFlash('success','Rendez-vous confirmé. Le patient sera notifié.');
    } elseif ($action==='cancel' && in_array($appt['status'],['pending','confirmed'])) {
        $db->prepare("UPDATE appointments SET status='cancelled', cancelled_by='doctor', updated_at=NOW() WHERE id=?")->execute([$id]);
        setFlash('info','Rendez-vous annulé.');
    } elseif ($action==='complete' && $appt['status']==='confirmed') {
        $db->prepare("UPDATE appointments SET status='completed', updated_at=NOW() WHERE id=?")->execute([$id]);
        setFlash('success','Consultation marquée comme terminée.');
    } elseif ($action==='no_show' && $appt['status']==='confirmed') {
        $db->prepare("UPDATE appointments SET status='no_show', updated_at=NOW() WHERE id=?")->execute([$id]);
        setFlash('warning','Patient marqué comme absent.');
    } else {
        setFlash('warning','Action impossible sur ce rendez-vous.');
    }
} else {
    setFlash('danger','Requête invalide.');
}

redirect($back);
