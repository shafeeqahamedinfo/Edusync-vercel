<?php
/**
 * EduSync Authentication Middleware
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/DatabaseSessionHandler.php';
require_once __DIR__ . '/role.php';

if (session_status() === PHP_SESSION_NONE) {
    if (function_exists('registerVercelDatabaseSessionHandler')) {
        registerVercelDatabaseSessionHandler();
    }
    session_start();
}

/**
 * Check if the user is logged in
 */
function isLoggedIn(): bool {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Get the currently logged-in user array with role-specific details
 */
function getCurrentUser(): ?array {
    if (!isLoggedIn()) {
        return null;
    }

    static $currentUser = null;
    if ($currentUser !== null) {
        return $currentUser;
    }

    try {
        $db = getDBConnection();
        $stmt = $db->prepare("SELECT id, username, email, role_name, status, last_login FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch();

        if (!$user || $user['status'] !== 'active') {
            logoutUser();
            return null;
        }

        // Attach profile data
        if ($user['role_name'] === 'Student') {
            $sStmt = $db->prepare("SELECT s.*, d.name as department_name, sec.name as section_name 
                                  FROM students s 
                                  JOIN departments d ON s.department_id = d.id 
                                  JOIN sections sec ON s.section_id = sec.id 
                                  WHERE s.user_id = ?");
            $sStmt->execute([$user['id']]);
            $user['profile'] = $sStmt->fetch() ?: [];
            $user['student_id'] = $user['profile']['id'] ?? null;
        } elseif ($user['role_name'] === 'Faculty') {
            $fStmt = $db->prepare("SELECT f.*, d.name as department_name 
                                  FROM faculty f 
                                  JOIN departments d ON f.department_id = d.id 
                                  WHERE f.user_id = ?");
            $fStmt->execute([$user['id']]);
            $user['profile'] = $fStmt->fetch() ?: [];
            $user['faculty_id'] = $user['profile']['id'] ?? null;
        } else {
            $user['profile'] = ['name' => 'System Administrator'];
        }

        $currentUser = $user;
        return $currentUser;
    } catch (Exception $e) {
        return null;
    }
}

/**
 * Determine whether the current request expects a JSON API response
 */
function isApiRequest(): bool {
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    if ($script !== '' && strpos($script, '/api/') !== false && basename($script) !== 'index.php') {
        return true;
    }
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    if (strpos($uri, '/api/') !== false && strpos($uri, '/api/index.php') === false) {
        return true;
    }
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    return strpos($accept, 'application/json') !== false && strpos($accept, 'text/html') === false;
}

/**
 * Require user authentication. Redirects to login or yields 401 JSON.
 */
function requireAuth(): array {
    $user = getCurrentUser();
    if (!$user) {
        if (isApiRequest()) {
            jsonResponse(false, 'Unauthorized. Please log in to continue.', [], 401);
        } else {
            $currentUrl = urlencode($_SERVER['REQUEST_URI'] ?? '');
            $loginUrl = "/edu/login.php?redirect={$currentUrl}";
            if (headers_sent()) {
                $safeUrl = htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8');
                echo "<script>window.location.replace(" . json_encode($loginUrl) . ");</script>";
                echo "<noscript><meta http-equiv=\"refresh\" content=\"0;url={$safeUrl}\"></noscript>";
                exit;
            }
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            header("Location: {$loginUrl}");
            exit;
        }
    }
    return $user;
}

/**
 * Set user session on successful login
 */
function loginUser(array $user): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    session_regenerate_id(true);

    $_SESSION['user_id']   = $user['id'];
    $_SESSION['username']  = $user['username'];
    $_SESSION['role_name'] = $user['role_name'];
    $_SESSION['email']     = $user['email'];
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    // Update last login
    try {
        $db = getDBConnection();
        $db->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")->execute([$user['id']]);
        logAudit($user['id'], 'USER_LOGIN', 'users', $user['id'], "Logged in as {$user['role_name']}");
    } catch (Exception $e) {
        // Continue
    }
}

/**
 * Log out user safely
 */
function logoutUser(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (isset($_SESSION['user_id'])) {
        logAudit($_SESSION['user_id'], 'USER_LOGOUT', 'users', $_SESSION['user_id'], 'User logged out');
    }
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    session_destroy();
}
