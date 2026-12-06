<?php

// The wishlist as a read-only page to hand around or print (#27): the same script in share mode.

declare(strict_types=1);

$_GET['share'] = '1';
require __DIR__ . '/wishlist.php';
