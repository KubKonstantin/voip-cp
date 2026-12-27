<?php
// All authentication remains at the canonical /cp path.
session_start();
header('Cache-Control: no-store');
header('Location: ' . (isset($_SESSION['user_login']) ? '/cp-next/main.php' : '/cp/index.php'));
exit;
