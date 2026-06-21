<?php
define('BASE_PATH', dirname(__DIR__));
define('BASE_URL',  '/rdv_medical');
require_once BASE_PATH . '/includes/functions.php';
requireRole('patient');

$db   = getDB();
$user = currentUser();
$id   = (int)($_GET['id'] ?? 0);

if ($id) {
    $ps = $db->prepare("SELECT id FROM patients WHERE user_id=?");
    $ps->execute([$user['id']]);
    $patientId = $ps->fetch()['id'] ?? null;

    if ($patientId) {
        $stmt = $db->prepare("SELECT status FROM appointments WHERE id=? AND patient_id=?");
        $stmt->execute([$id,$patientId]);
        $appt = $stmt->fetch();

        if (!$appt) {
            setFlash('danger','Rendez-vous introuvable.');
        } elseif (!in_array($appt['status'],['pending','confirmed'])) {
            setFlash('warning','Ce rendez-vous ne peut plus être annulé (statut : '.$appt['status'].').');
        } else {
            $db->prepare("UPDATE appointments SET status='cancelled', cancelled_by='patient', updated_at=NOW() WHERE id=?")
               ->execute([$id]);
            setFlash('success','Votre rendez-vous a bien été annulé.');
        }
    } else {
        setFlash('danger','Profil patient introuvable.');
    }
} else {
    setFlash('danger','Requête invalide.');
}

redirect('/patient/appointments.php');
