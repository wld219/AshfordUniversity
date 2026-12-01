<?php

declare(strict_types=1);
require_once __DIR__ . '/../internal_access_guard.php';
admin_block_direct_include(__FILE__);


// Unlock a locked user account. Uses $pdo, $adminID, $error from the entry
// point. Resets lock_var and no_Of_Tries so the user can log in again.
// Full-Access administrators only.
//
// Read-only users (StatStaff) are blocked from all write operations.
require_write_access();

$userID = post_int('user_id') ?? 0;

// Defense in depth: only the lock manager may reach this action.
if (!isset($isLockManager) || !$isLockManager) {
	$error = 'Only the lock manager can unlock accounts.';
	return;
}

$target = one(
    $pdo,
    'SELECT user_ID, user_Type FROM User WHERE user_ID = ?',
    [$userID]
);

if (!$target) {
    $error = 'User not found.';
    return;
}

try {

    $pdo->beginTransaction();

    $pdo->prepare(
        'UPDATE Login
        SET lock_var = 0, no_Of_Tries = 0
        WHERE user_ID = ?'
    )->execute([$userID]);

    audit_log(
        $pdo,
        'Unlock',
        'Login',
        (string) $userID,
        "Account unlocked by administrator {$adminID}"
    );

    $pdo->commit();

    $_SESSION['flash'] = [
        'type' => 'success',
        'message' => "Account {$userID} ({$target['user_Type']}) has been unlocked.",
    ];

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Account unlock failed: ' . $e->getMessage());

    $_SESSION['flash'] = [
        'type' => 'error',
        'message' => 'The account could not be unlocked.',
    ];

}
