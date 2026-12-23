<?php
$base   = $base   ?? '';
$title  = $title  ?? 'Vaahan';
$portal = $portal ?? 'agency';   // 'superadmin' or 'agency'
$active = $active ?? '';
$public = $public ?? false;
$extraCss = $extraCss ?? array();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= htmlspecialchars($title) ?> · Vaahan</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<link rel="stylesheet" href="<?= $base ?>frontend/assets/css/style.css?v=20261223a">
<link rel="stylesheet" href="<?= $base ?>frontend/assets/css/web.css?v=20261223a">
<link rel="stylesheet" href="<?= $base ?>frontend/assets/css/app-extra.css?v=20261223b">
<?php foreach ($extraCss as $cssPath): ?>
<link rel="stylesheet" href="<?= $base . htmlspecialchars($cssPath) ?>">
<?php endforeach; ?>
<script src="<?= $base ?>frontend/assets/js/auth.js" data-base="<?= $base ?>" data-public="<?= $public ? '1' : '0' ?>" data-portal="<?= htmlspecialchars($portal) ?>"></script>
</head>
<body data-base="<?= $base ?>" data-portal="<?= htmlspecialchars($portal) ?>" data-active="<?= htmlspecialchars($active) ?>"<?= $public ? ' class="login-mode"' : '' ?>>
<?php if (!$public): ?>
<header>
  <a class="brand" href="<?= $base ?>index.php">
    <span class="mark"><img src="<?= $base ?>frontend/assets/images/logo.svg" alt="Vaahan" width="22" height="22"></span>
    <span>Vaahan</span>
  </a>
<?php endif; ?>

