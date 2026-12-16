<?php

declare(strict_types=1);

// Resolve the very same PHAR that the CLI tests invoke, including extensionless Homebrew installs.
foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $directory) {
    $path = realpath($directory . DIRECTORY_SEPARATOR . 'terminus');
    if ($path !== false && is_file($path) && is_executable($path)) {
        Phar::loadPhar($path, 'terminus-batch-analysis.phar');
        require 'phar://terminus-batch-analysis.phar/vendor/autoload.php';
        return;
    }
}

throw new RuntimeException('Install the Terminus 4 PHAR as terminus on PATH.');
