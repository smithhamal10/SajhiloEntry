
<?php
require_once __DIR__ . '/app/bootstrap.php';

$err = '';
$success = false;

$token = trim($_GET['token'] ?? $_POST['token'] ?? '');

$validToken = preg_match('/^[a-f0-9]{64}$/', $token);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (!$validToken) {
        $err = 'Invalid or expired reset link.';
    } elseif (strlen($password) < 8) {
        $err = 'Password must contain at least 8 characters.';
    } elseif ($password !== $confirm) {
        $err = 'Passwords do not match.';
    } else {
        try {
            $pdo = db();

            $q = $pdo->prepare(
                'SELECT id, user_id FROM password_resets
                 WHERE token_hash = ?
                 AND expires_at > NOW()
                 AND used_at IS NULL
                 LIMIT 1'
            );

            $q->execute([hash('sha256', $token)]);
            $reset = $q->fetch();

            if (!$reset) {
                $err = 'Invalid or expired reset link.';
            } else {
                $pdo->beginTransaction();

                $update = $pdo->prepare(
                    'UPDATE users SET password_hash = ? WHERE id = ?'
                );

                $update->execute([
                    password_hash($password, PASSWORD_DEFAULT),
                    $reset['user_id']
                ]);

                $pdo->prepare(
                    'UPDATE password_resets SET used_at = NOW() WHERE id = ?'
                )->execute([$reset['id']]);

                // Invalidate any other outstanding reset links.
                $pdo->prepare(
                    'DELETE FROM password_resets WHERE user_id = ? AND id != ?'
                )->execute([$reset['user_id'], $reset['id']]);

                $pdo->commit();

                $success = true;
            }
        } catch (Throwable $e) {
            if (db()->inTransaction()) {
                db()->rollBack();
            }

            error_log('Reset password error: ' . $e->getMessage());
            $err = 'Something went wrong. Please try again.';
        }
    }
}

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reset Password | SajhiloEntry</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="auth">
    <a class="brand" href="index.php">SajhiloEntry</a>

    <?php if ($success): ?>
        <h1>Password updated!</h1>
        <div class="notice">
            Your password has been changed successfully.
        </div>
        <p><a href="login.php">Log in now</a></p>

    <?php elseif (!$validToken): ?>
        <h1>Invalid reset link</h1>
        <div class="notice error">
            This password reset link is invalid.
        </div>
        <p><a href="forgot_password.php">Request another link</a></p>

    <?php else: ?>
        <h1>Create new password</h1>
        <p class="smalltext">Choose a new password for your account.</p>

        <?php if ($err): ?>
            <div class="notice error"><?= e($err) ?></div>
        <?php endif; ?>

        <form method="post">
            <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
            <input type="hidden" name="token" value="<?= e($token) ?>">

            <div class="field">
                <label for="password">New password</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    minlength="8"
                    autocomplete="new-password"
                    required
                >
            </div>

            <div class="field">
                <label for="confirm_password">Confirm new password</label>
                <input
                    type="password"
                    id="confirm_password"
                    name="confirm_password"
                    minlength="8"
                    autocomplete="new-password"
                    required
                >
            </div>

            <button type="submit" class="btn">Update Password</button>
        </form>
    <?php endif; ?>
</div>
</body>
</html>
