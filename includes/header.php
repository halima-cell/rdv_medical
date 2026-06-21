<?php
// includes/header.php
if (!defined('BASE_PATH')) define('BASE_PATH', dirname(__DIR__));
if (!defined('BASE_URL'))  define('BASE_URL',  '/rdv_medical');
require_once BASE_PATH . '/includes/functions.php';
startSession();
$pageTitle = $pageTitle ?? 'MediRDV';
$bodyClass = $bodyClass ?? '';
?><!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?> — MediRDV</title>
  <meta name="description" content="Réservez votre rendez-vous médical en ligne facilement.">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="<?= BASE_URL ?>/assets/css/style.css" rel="stylesheet">
</head>
<body class="<?= e($bodyClass) ?>">
