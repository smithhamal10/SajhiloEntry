
<?php
require_once __DIR__ . '/app/bootstrap.php';

$err = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $name = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $pass = $_POST['password'] ?? '';

    if (
        $name === '' ||
        strlen($name) > 120 ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($pass) < 8
    ) {
        $err = 'Enter a valid name, email, and password of at least 8 characters.';
    } else {
        try {
            $q = db()->prepare(
                'SELECT * FROM users WHERE email = ? LIMIT 1'
            );
            $q->execute([$email]);
            $existing = $q->fetch();

            $otp = (string) random_int(100000, 999999);
            $otpHash = password_hash($otp, PASSWORD_DEFAULT);
            $passwordHash = password_hash($pass, PASSWORD_DEFAULT);

            if ($existing) {

                if (!empty($existing['email_verified_at'])) {

                    $err = 'This email is already registered and verified. Please log in.';

                } else {

                    $update = db()->prepare(
                        'UPDATE users
                         SET name = ?,
                             password_hash = ?,
                             otp_hash = ?,
                             otp_expires_at = DATE_ADD(NOW(), INTERVAL 2 MINUTE)
                         WHERE id = ? AND email_verified_at IS NULL'
                    );

                    $update->execute([
                        $name,
                        $passwordHash,
                        $otpHash,
                        $existing['id']
                    ]);

                    $_SESSION['pending_email'] = $email;

                    try {
                        send_otp($email, $name, $otp);

                        $_SESSION['otp_last_sent'] = time();

                        header('Location: verify.php');
                        exit;

                    } catch (Throwable $e) {
                        error_log('SajhiloEntry OTP resend error: ' . $e->getMessage());

                        $err = 'Your account exists but the OTP email failed. Please try Resend OTP.';
                    }
                }

            } else {

                $insert = db()->prepare(
                    'INSERT INTO users
                    (name, email, password_hash, otp_hash, otp_expires_at)
                    VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 2 MINUTE))'
                );

                $insert->execute([
                    $name,
                    $email,
                    $passwordHash,
                    $otpHash
                ]);

                $_SESSION['pending_email'] = $email;

                try {
                    send_otp($email, $name, $otp);

                    $_SESSION['otp_last_sent'] = time();

                    header('Location: verify.php');
                    exit;

                } catch (Throwable $e) {
                    error_log('SajhiloEntry registration OTP error: ' . $e->getMessage());

                    $err = 'Your account was created, but OTP email failed. Please try Resend OTP.';
                }
            }

        } catch (PDOException $e) {
            error_log('SajhiloEntry registration database error: ' . $e->getMessage());

            $err = 'Registration could not be completed. Please try again.';
        }
    }
}
?>

<!doctype html>
<html lang="en">

<head>

    <meta charset="utf-8">

    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Create Account | SajhiloEntry</title>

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

    <a class="brand" href="index.php">
        SajhiloEntry
    </a>

    <h1>Create account</h1>

    <p class="muted">
        Create your SajhiloEntry account and verify your email to continue.
    </p>

    <?php if ($err): ?>
        <div class="notice error">
            <?= e($err) ?>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="notice">
            <?= e($success) ?>
        </div>
    <?php endif; ?>

    <form method="post" action="register.php">

        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">

        <div class="field">
            <label for="name">Full name</label>

            <input
                type="text"
                id="name"
                name="name"
                placeholder="Enter your full name"
                maxlength="120"
                value="<?= e($_POST['name'] ?? '') ?>"
                required
            >
        </div>

        <div class="field">
            <label for="email">Email address</label>

            <input
                type="email"
                id="email"
                name="email"
                placeholder="Enter your email"
                value="<?= e($_POST['email'] ?? '') ?>"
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
                    placeholder="Minimum 8 characters"
                    minlength="8"
                    autocomplete="new-password"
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

            <small>Minimum 8 characters required.</small>

        </div>

        <button class="btn" type="submit">
            Create account
        </button>

    </form>

    <p class="smalltext">
        Already registered?
        <a href="login.php">Log in</a>
    </p>

    <p class="smalltext">
        By creating an account, you agree to use SajhiloEntry responsibly.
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
