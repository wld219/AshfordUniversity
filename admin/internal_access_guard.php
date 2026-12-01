<?php

declare(strict_types=1);

$adminGuardEntryScript = (string) ($_SERVER['SCRIPT_FILENAME'] ?? '');
if (
    $adminGuardEntryScript !== ''
    && realpath($adminGuardEntryScript) === realpath(__FILE__)
) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Not Found');
}

/** Prevent include-only Admin PHP files from being executed as standalone routes. */
function admin_block_direct_include(string $includedFile): void
{
    $entryScript = (string) ($_SERVER['SCRIPT_FILENAME'] ?? '');
    $entryPath = $entryScript !== '' ? realpath($entryScript) : false;
    $includedPath = realpath($includedFile);

    if ($entryPath !== false && $includedPath !== false && $entryPath === $includedPath) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Not Found');
    }
}
