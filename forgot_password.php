
<?php
require_once __DIR__ . '/app/bootstrap.php';

$err = '';
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $email = strtolower(trim($_POST['email'] ?? ''));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $err = 'Please enter a valid email address.';
    } else {
        // Always show the same response to avoid revealing registered emails.
        $msg = 'If an account exists with that email, a password reset link will be sent.';

        try {
            $q = db()->prepare(
                'SELECT id, name, email FROM users WHERE email = ? LIMIT 1'
            );
            $q->execute([$email]);
            $u = $q->fetch();

            if ($u) {
                $token = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $token);
                $expires = date('Y-m-d H:i:s', time() + 1800);

                db()->beginTransaction();

                db()->prepare(
                    'DELETE FROM password_resets WHERE user_id = ?'
                )->execute([$u['id']]);

                db()->prepare(
                    'INSERT INTO password_resets
                     (user_id, token_hash, expires_at)
                     VALUES (?, ?, ?)'
                )->execute([$u['id'], $tokenHash, $expires]);

                db()->commit();

                $resetUrl = rtrim($config['site']['base_url'], '/')
                    . '/reset_password.php?token=' . urlencode($token);

                $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

                $mail->isSMTP();
                $mail->Host = $config['smtp']['host'];
                $mail->SMTPAuth = true;
                $mail->Username = $config['smtp']['username'];
                $mail->Password = $config['smtp']['password'];
                $mail->Port = (int)$config['smtp']['port'];

                if (($config['smtp']['encryption'] ?? 'tls') === 'tls') {
                    $mail->SMTPSecure =
                        \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                } else {
                    $mail->SMTPSecure =
                        \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
                }

                $mail->CharSet = 'UTF-8';
                $mail->setFrom(
                    $config['smtp']['from_email'],
                    $config['smtp']['from_name']
                );
                $mail->addAddress($u['email'], $u['name']);

                $mail->isHTML(true);
                $mail->Subject = 'Reset Your SajhiloEntry Password';

                $safeName = htmlspecialchars(
                    $u['name'],
                    ENT_QUOTES | ENT_SUBSTITUTE,
                    'UTF-8'
                );

                $safeUrl = htmlspecialchars(
                    $resetUrl,
                    ENT_QUOTES | ENT_SUBSTITUTE,
                    'UTF-8'
                );

                $mail->Body = "
                    <h2>Password Reset</h2>
                    <p>Hello {$safeName},</p>
                    <p>We received a request to reset your SajhiloEntry password.</p>
                    <p>
                        <a href='{$safeUrl}'
                           style='background:#176b45;color:white;padding:12px 20px;text-decoration:none;border-radius:6px;'>
                           Reset Password
                        </a>
                    </p>
                    <p>This link expires in 30 minutes.</p>
                    <p>If you did not request this, ignore this email.</p>
                ";

                $mail->AltBody =
                    "Reset your SajhiloEntry password using this link: $resetUrl. "
                    . "The link expires in 30 minutes.";

                $mail->send();
            }
        } catch (Throwable $e) {
            if (db()->inTransaction()) {
                db()->rollBack();
            }

            error_log('Password reset error: ' . $e->getMessage());
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Forgot Password | SajhiloEntry</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="auth">
    <a class="brand" href="index.php">SajhiloEntry</a>

    <h1>Forgot password?</h1>
    <p class="smalltext">
        Enter your registered email address to receive a reset link.
    </p>

    <?php if ($err): ?>
        <div class="notice error"><?= e($err) ?></div>
    <?php endif; ?>

    <?php if ($msg): ?>
        <div class="notice"><?= e($msg) ?></div>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">

        <div class="field">
            <label for="email">Email address</label>
            <input
                type="email"
                id="email"
                name="email"
                placeholder="Enter your registered email"
                required
            >
        </div>

        <button type="submit" class="btn">Send Reset Link</button>
    </form>

    <p class="smalltext">
        <a href="login.php">Back to login</a>
    </p>
</div>
</body>
</html>
