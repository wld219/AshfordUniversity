<?php
declare(strict_types=1);

// Retired legacy drop endpoint. Current drops are posted through
// registration.php, which applies the shared registration, CSRF, ownership,
// withdrawal-window, and protected-record checks.
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/helpers.php';
require_role(['Student']);

http_response_code(410);
exit('This drop endpoint is retired. Use Student Registration to manage enrollment.');
