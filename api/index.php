<?php

// Vercel terminates HTTPS before invoking the PHP function.
$_SERVER['HTTPS'] = 'on';

require __DIR__.'/../public/index.php';
