<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();
$q = trim($_GET['q'] ?? '');
if ($q === '') redirect('personnel.php');
[$sql, $pr] = personnel_filtre(['q' => $q, 'etat' => 'tous']);
$res = rows($sql . ' LIMIT 2', $pr);
if (count($res) === 1) redirect('personnel_view.php?id=' . $res[0]['id']);
redirect('personnel.php?etat=tous&q=' . urlencode($q));
