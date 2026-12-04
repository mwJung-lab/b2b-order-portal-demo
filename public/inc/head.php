<?php /** @var string $pageTitle */ defined('APP_ROOT') || exit; ?>
<!doctype html>
<html lang="ko">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <title><?= e(($pageTitle ?? '') . ' | B2B Order Portal') ?></title>
  <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
