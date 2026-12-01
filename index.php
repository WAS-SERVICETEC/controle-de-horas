<?php
require __DIR__ . '/inc/bootstrap.php';
$u = exigir_login();
redirect(pode_aprovar($u) ? 'aprovacao.php' : 'nova.php');
