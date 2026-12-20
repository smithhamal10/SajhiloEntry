
<?php
require_once __DIR__ . '/app/bootstrap.php';

$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $err = 'Please enter a valid email and password.';
    } else {
        try {
            $q = db()->prepare(
                'SELECT id, name, email, password_hash, email_verified_at, access_status
                 FROM users WHERE email = ? LIMIT 1'
            );

            $q->execute([$email]);
            $u = $q->fetch();

            if ($u && password_verify($password, $u['password_hash'])) {
                session_regenerate_id(true);

                $_SESSION['user_id'] = $u['id'];

                if (empty($u['email_verified_at'])) {
                    $_SESSION['pending_email'] = $u['email'];
                    header('Location: verify.php');
                } elseif ($u['access_status'] === 'active') {
                    header('Location: dashboard.php');
                } else {
                    header('Location: payment.php');
                }

                exit;
            }

            $err = 'Incorrect email or password.';

        } catch (Throwable $e) {
            error_log('Login error: ' . $e->getMessage());
            $err = 'Something went wrong. Please try again.';
        }
    }
}
?>

<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">

    <title>Log In | SajhiloEntry</title>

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
            top: 50%;
            transform: translateY(-50%);
            border: none;
            background: transparent;
            cursor: pointer;
            font-size: 20px;
            padding: 5px;
            color: #555;
        }
    </style>
</head>

<body>

<div class="auth">

    <a class="brand" href="index.php">SajhiloEntry</a>

    <h1>Welcome back</h1>

    <p class="smalltext">Log in to access your account.</p>

    <?php if ($err): ?>
        <div class="notice error"><?= e($err) ?></div>
    <?php endif; ?>

    <form method="post" action="login.php">

        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">

        <div class="field">
            <label for="email">Email address</label>

            <input
                type="email"
                id="email"
                name="email"
                value="<?= e($_POST['email'] ?? '') ?>"
                placeholder="Enter your email"
                autocomplete="email"
                required
            >
        </div>

        <div class="field">

            <label for="password">Password</label>

            <div class="password-wrap">

                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="Enter your password"
                    autocomplete="current-password"
                    required
                >

                <button
                    type="button"
                    class="toggle-password"
                    onclick="togglePassword('password', this)"
                    aria-label="Show password"
                    title="Show password"
                >👁</button>

            </div>
        </div>

        <button type="submit" class="btn">Log in</button>

    </form>

    <p class="smalltext">
    <a href="forgot_password.php">Forgot Password?</a>
</p>

<p class="smalltext">
    New here?
    <a href="register.php">Create an account</a>
</p>
    <p class="smalltext">
        <a href="index.php">Back to home</a>
    </p>

</div>

<script>
function togglePassword(id, button) {
    const input = document.getElementById(id);

    if (input.type === 'password') {
        input.type = 'text';
        button.textContent = '🙈';
        button.setAttribute('aria-label', 'Hide password');
        button.title = 'Hide password';
    } else {
        input.type = 'password';
        button.textContent = '👁';
        button.setAttribute('aria-label', 'Show password');
        button.title = 'Show password';
    }
}
</script>

</body>
</html>
