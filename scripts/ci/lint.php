<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$dirs = ['app', 'public', 'config', 'database', 'tests', 'scripts'];
$phpBinary = PHP_BINARY ?: 'php';

$checked = 0;
$errors = [];

foreach ($dirs as $dir) {
    $fullDir = $root . DIRECTORY_SEPARATOR . $dir;
    if (!is_dir($fullDir)) {
        continue;
    }

    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($fullDir, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($it as $file) {
        /** @var SplFileInfo $file */
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $path = $file->getPathname();
        $checked++;

        $cmd = escapeshellarg($phpBinary) . ' -l ' . escapeshellarg($path) . ' 2>&1';
        $output = [];
        $code = 0;
        exec($cmd, $output, $code);
        if ($code !== 0) {
            $errors[] = "{$path}: " . implode(' | ', $output);
        }
    }
}

$jsonFiles = [
    $root . DIRECTORY_SEPARATOR . 'composer.json',
    $root . DIRECTORY_SEPARATOR . 'postman' . DIRECTORY_SEPARATOR . 'SICGOV_API_Collection.postman_collection.json',
    $root . DIRECTORY_SEPARATOR . 'postman' . DIRECTORY_SEPARATOR . 'SICGOV_Environment.postman_environment.json',
];

foreach ($jsonFiles as $jf) {
    if (!file_exists($jf)) {
        $errors[] = "Missing required JSON file: {$jf}";
        continue;
    }
    json_decode((string)file_get_contents($jf), true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        $errors[] = "Invalid JSON ({$jf}): " . json_last_error_msg();
    }
}

echo "PHP Lint checked: {$checked} files | JSON checked: " . count($jsonFiles) . " files\n";

if ($errors !== []) {
    fwrite(STDERR, "Lint failures:\n - " . implode("\n - ", $errors) . "\n");
    exit(1);
}

echo "OK: 0 syntax or JSON errors found.\n";
