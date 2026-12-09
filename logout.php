<?php
require __DIR__ . '/includes/bootstrap.php';
if (current_user()) log_action('DECONNEXION', current_user()['login']);
session_unset();
session_destroy();
redirect('login.php');
