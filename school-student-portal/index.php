<?php
/**
 * Login page — default entry point for unauthenticated users.
 *
 * Requirements: 1.1, 1.2, 1.3, 1.4, 1.5, 11.5
 */

// Configure session cookie with HttpOnly and Secure flags before session_start().
// Requirement 11.5
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'domain'   => '',
    'secure'   => false,  // set to true in production (HTTPS only)
    'httponly' => true,
    'samesite' => 'Lax',
]);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';

// If already authenticated, redirect to the appropriate dashboard. Requirement 1.5
if (!empty($_SESSION['user_id'])) {
    $role = current_role();
    $destinations = [
        'student' => 'student/dashboard.php',
        'teacher' => 'teacher/dashboard.php',
        'admin'   => 'admin/dashboard.php',
    ];
    $redirect = $destinations[$role] ?? 'student/dashboard.php';
    header('Location: ' . $redirect);
    exit();
}

$error = '';

// Process login form submission. Requirements 1.2, 1.3, 1.4
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = 'Please enter your username and password.';
    } elseif (login($username, $password)) {
        // Successful login — redirect to role-specific dashboard. Requirement 1.3
        $role = current_role();
        $destinations = [
            'student' => 'student/dashboard.php',
            'teacher' => 'teacher/dashboard.php',
            'admin'   => 'admin/dashboard.php',
        ];
        $redirect = $destinations[$role] ?? 'student/dashboard.php';
        header('Location: ' . $redirect);
        exit();
    } else {
        // Generic error — do not reveal which field is wrong. Requirement 1.4
        $error = 'Invalid username or password.';
    }
}

// Generate CSRF token for the form. Requirement 11.3
$csrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — School Student Portal</title>
    <style>
        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, sans-serif;
            background-color: #1a1a2e;
            background-image: url('../img/login-bg.jpg');
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            background-attachment: fixed;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #333;
        }

        .login-card {
            background: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 16px rgba(0, 0, 0, 0.12);
            padding: 2.5rem 2rem;
            width: 100%;
            max-width: 400px;
            opacity: 0.70;
        }

        .login-logo {
            display: block;
            margin: 0 auto 1.25rem;
            width: 80px;
            height: 80px;
            object-fit: contain;
        }

        .login-card h1 {
            font-size: 1.5rem;
            font-weight: 600;
            margin-bottom: 0.25rem;
            color: #1a1a2e;
            text-align: center;
        }

        .login-card .subtitle {
            font-size: 0.875rem;
            color: #666;
            margin-bottom: 1.75rem;
            text-align: center;
        }

        .form-group {
            margin-bottom: 1.25rem;
        }

        label {
            display: block;
            font-size: 0.875rem;
            font-weight: 500;
            margin-bottom: 0.4rem;
            color: #444;
        }

        input[type="text"],
        input[type="password"] {
            width: 100%;
            padding: 0.6rem 0.75rem;
            border: 1px solid #ccc;
            border-radius: 5px;
            font-size: 1rem;
            transition: border-color 0.15s;
            outline: none;
        }

        input[type="text"]:focus,
        input[type="password"]:focus {
            border-color: #4a6cf7;
            box-shadow: 0 0 0 3px rgba(74, 108, 247, 0.15);
        }

        .error-message {
            background: #fff0f0;
            border: 1px solid #f5c6c6;
            color: #c0392b;
            border-radius: 5px;
            padding: 0.65rem 0.9rem;
            font-size: 0.875rem;
            margin-bottom: 1.25rem;
        }

        .btn-login {
            width: 100%;
            padding: 0.7rem;
            background: #4a6cf7;
            color: #fff;
            border: none;
            border-radius: 5px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.15s;
        }

        .btn-login:hover {
            background: #3a5ce5;
        }

        .btn-login:active {
            background: #2a4cd3;
        }
    </style>
</head>
<body>
    <main class="login-card">
        <img src="img/logo.png" alt="School Logo" class="login-logo">
        <h1>School Student Portal</h1>
        <p class="subtitle">Sign in to access your dashboard</p>

        <?php if ($error !== ''): ?>
            <div class="error-message" role="alert">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="index.php" novalidate>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">

            <div class="form-group">
                <label for="username">Username</label>
                <input
                    type="text"
                    id="username"
                    name="username"
                    autocomplete="username"
                    required
                    value="<?= htmlspecialchars($_POST['username'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                >
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    autocomplete="current-password"
                    required
                >
            </div>

            <button type="submit" class="btn-login">Sign In</button>
        </form>
    </main>
</body>
</html>
