<?php

declare(strict_types=1);

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/env.php';

env_load(dirname(__DIR__) . '/.env');

// Start the session if it has not already been started
app_start_session();


// Base path of the application inside the web root ('' when deployed at
// the root, '/subfolder' when deployed inside a folder). Central here so
// every redirect helper agrees on one prefix.
function app_base_path(): string
{
	$base = (string) env_value('APP_BASE_PATH', '');

	return ($base === '' || $base === '/') ? '' : rtrim($base, '/');
}


// Make sure the user is logged in
function require_login(): void
{
	if (empty($_SESSION['user_id'])) {

		header('Location: ' . app_base_path() . '/index.php');

		exit;
	}
}


// Make sure the user has permission to view the page
function require_role(array $roles): void
{
	require_login();

	$userType = $_SESSION['user_type'] ?? '';

	if (!in_array($userType, $roles, true)) {

		http_response_code(403);

		exit(
			'403 - You do not have permission to view this page.'
		);
	}

	// Admin authorization is tied to the current database records, not only
	// the role captured at login. This closes stale sessions after an account
	// is demoted, deactivated, or removed from the Admin role table, while
	// preserving read access for both Full-Access and Read-Only Admins.
	if ($userType === 'Admin' && in_array('Admin', $roles, true)) {
		global $pdo;
		if (!$pdo instanceof PDO) {
			http_response_code(403);
			exit('403 - Administrator access could not be verified.');
		}

		try {
			$stmt = $pdo->prepare(
				"SELECT u.user_Type, u.is_active, a.user_ID
				 FROM User u
				 JOIN Admin a ON a.user_ID = u.user_ID
				 WHERE u.user_ID = ?
				 LIMIT 1"
			);
			$stmt->execute([(int) ($_SESSION['user_id'] ?? 0)]);
			$adminIdentity = $stmt->fetch(PDO::FETCH_ASSOC);
		} catch (Throwable $error) {
			$adminIdentity = false;
		}

		if (
			!is_array($adminIdentity)
			|| $adminIdentity['user_Type'] !== 'Admin'
			|| !(bool) $adminIdentity['is_active']
		) {
			http_response_code(403);
			exit('403 - Administrator access is no longer active.');
		}
	}
}


// Safely display information on a page
function e($value): string
{
	return htmlspecialchars(
		(string) $value,
		ENT_QUOTES,
		'UTF-8'
	);
}


// The role-based portals this system ships: student, faculty,
// administrator, and statistics staff. Referenced by public pages instead
// of hardcoding the number in the markup.
const ASHFORD_PORTAL_COUNT = 4;


// Send each type of user to the correct dashboard
function role_home(string $role): string
{
	switch ($role) {

		case 'Student':
			return app_base_path() . '/student/dashboard.php';

		case 'Faculty':
			return app_base_path() . '/faculty/dashboard.php';

		case 'Admin':
			return app_base_path() . '/admin/dashboard.php';

		case 'StatStaff':
			return app_base_path() . '/statstaff/dashboard.php';

		default:
			return app_base_path() . '/index.php';
	}
}

// Returns true if the logged-in user has read-only access (StatStaff).
function is_read_only(): bool
{
	return ($_SESSION['user_type'] ?? '') === 'StatStaff';
}

// Block state-changing operations unless the authenticated account is a
// Full-Access Admin. This is the server-side boundary shared by Admin pages
// and action handlers; UI visibility is not an authorization check.
function require_write_access(): void
{
	if (($_SESSION['user_type'] ?? '') !== 'Admin') {
		http_response_code(403);
		exit('403 - Administrator write access is required.');
	}

	global $pdo;
	if (!$pdo instanceof PDO) {
		http_response_code(403);
		exit('403 - Administrator write access could not be verified.');
	}

	require_once __DIR__ . '/admin_security.php';
	ashford_admin_require_level($pdo, 2);
}
