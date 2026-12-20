
<?php
require_once __DIR__ . '/app/bootstrap.php';

$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    $adminEmail = strtolower(trim($config['admin']['email'] ?? ''));
    $adminPassword = (string)($config['admin']['password'] ?? '');

    if (
        $adminEmail !== '' &&
        $adminPassword !== '' &&
        hash_equals($adminEmail, $email) &&
        hash_equals($adminPassword, $password)
    ) {
        session_regenerate_id(true);
        $_SESSION['is_admin'] = true;

        header('Location: admin.php');
        exit;
    }

    $err = 'Invalid admin email or password.';
}
?>

<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin Login - SajhiloEntry</title>
    <link rel="stylesheet" href="assets/style.css">

    <style>
        .password-wrap {
            position: relative;
            display: flex;
            align-items: center;
        }

        .password-wrap input {
            width: 100%;
            padding-right: 48px;
        }

        .toggle-password {
            position: absolute;
            right: 10px;
            border: none;
            background: transparent;
            cursor: pointer;
            font-size: 19px;
        }
    </style>
</head>

<body>

<div class="auth">
    <h1>Admin Login</h1>
    <p>Sign in to manage SajhiloEntry.</p>

    <?php if ($err): ?>
        <div class="notice error"><?= e($err) ?></div>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">

        <div class="field">
            <label>Email</label>
            <input
                type="email"
                name="email"
                placeholder="Admin email"
                autocomplete="username"
                required
            >
        </div>

        <div class="field">
            <label>Password</label>

            <div class="password-wrap">
                <input
                    type="password"
                    name="password"
                    id="adminPassword"
                    placeholder="Enter admin password"
                    autocomplete="current-password"
                    required
                >

                <button
                    type="button"
                    class="toggle-password"
                    onclick="togglePassword()"
                    aria-label="Show password"
                    id="eyeButton"
                >👁</button>
            </div>
        </div>

        <button type="submit" class="btn">Log in</button>
    </form>

    <p><a href="index.php">Back to site</a></p>
</div>

<script>
function togglePassword() {
    const input = document.getElementById('adminPassword');
    const button = document.getElementById('eyeButton');

    if (input.type === 'password') {
        input.type = 'text';
        button.textContent = '🙈';
        button.setAttribute('aria-label', 'Hide password');
    } else {
        input.type = 'password';
        button.textContent = '👁';
        button.setAttribute('aria-label', 'Show password');
    }
}
</script>

</body>
</html>
