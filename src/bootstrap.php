<?php

// Loads the Studstash classes from src/ (no Composer at runtime).

declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    if (strncmp($class, 'Studstash\\', 10) !== 0) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, 10)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
