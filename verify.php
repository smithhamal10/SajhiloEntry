
<?php
require_once __DIR__ . '/app/bootstrap.php';

$email = $_SESSION['pending_email'] ?? '';

if (!$email) {
    header('Location: register.php');
    exit;
}

$msg = '';
$success = '';

// Find user
try {
    $q = db()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $q->execute([$email]);
    $u = $q->fetch();

    if (!$u) {
        unset($_SESSION['pending_email']);
        header('Location: register.php');
        exit;
    }

    if ($u['email_verified_at']) {
        unset($_SESSION['pending_email']);
        header('Location: login.php');
        exit;
    }

} catch (Throwable $e) {
    error_log('Verify page error: ' . $e->getMessage());
    die('Something went wrong. Please try again.');
}


// Handle POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    check_csrf();

    // =====================================
    // RESEND OTP
    // =====================================
    if (isset($_POST['resend'])) {

        $lastSent = (int)($_SESSION['otp_last_sent'] ?? 0);
        $wait = 60 - (time() - $lastSent);

        if ($wait > 0) {

            $msg = "Please wait $wait seconds before requesting another OTP.";

        } else {

            try {

                $q = db()->prepare(
                    'SELECT * FROM users WHERE email = ? LIMIT 1'
                );
                $q->execute([$email]);
                $u = $q->fetch();

                if (!$u) {

                    $msg = 'Account not found. Please register again.';

                } elseif ($u['email_verified_at']) {

                    unset($_SESSION['pending_email']);
                    header('Location: login.php');
                    exit;

                } else {

                    // Generate new six-digit OTP
                    $otp = (string) random_int(100000, 999999);

                    // Send email first
                    send_otp($email, $u['name'], $otp);

                    // Save new OTP after successful email sending
                    db()->prepare(
                        'UPDATE users
                         SET otp_hash = ?,
                             otp_expires_at = DATE_ADD(NOW(), INTERVAL 2 MINUTE)
                         WHERE id = ?'
                    )->execute([
                        password_hash($otp, PASSWORD_DEFAULT),
                        $u['id']
                    ]);

                    // Start 60-second resend cooldown
                    $_SESSION['otp_last_sent'] = time();

                    $success = 'A new OTP has been sent successfully. Check your inbox and spam folder.';
                }

            } catch (Throwable $e) {

                error_log('OTP resend failed: ' . $e->getMessage());

                $msg = 'Email could not be sent. Please try again later.';
            }
        }

    } else {

        // =====================================
        // VERIFY OTP
        // =====================================

        $otp = trim($_POST['otp'] ?? '');

        if (!preg_match('/^[0-9]{6}$/', $otp)) {

            $msg = 'Please enter a valid six-digit OTP.';

        } else {

            try {

                $q = db()->prepare(
                    'SELECT * FROM users WHERE email = ? LIMIT 1'
                );
                $q->execute([$email]);
                $u = $q->fetch();

                if (
                    $u &&
                    empty($u['email_verified_at']) === false
                ) {
                    header('Location: login.php');
                    exit;
                }

                if (
                    $u &&
                    !empty($u['otp_hash']) &&
                    !empty($u['otp_expires_at']) &&
                    strtotime($u['otp_expires_at']) > time() &&
                    password_verify($otp, $u['otp_hash'])
                ) {

                    // Mark email as verified
                    db()->prepare(
                        'UPDATE users
                         SET email_verified_at = NOW(),
                             otp_hash = NULL,
                             otp_expires_at = NULL
                         WHERE id = ?'
                    )->execute([$u['id']]);

                    session_regenerate_id(true);

                    $_SESSION['user_id'] = $u['id'];

                    unset(
                        $_SESSION['pending_email'],
                        $_SESSION['otp_last_sent']
                    );

                    if ($u['access_status'] === 'active') {
                        header('Location: dashboard.php');
                    } else {
                        header('Location: payment.php');
                    }

                    exit;

                } else {

                    $msg = 'Invalid or expired verification code. Please request a new OTP.';
                }

            } catch (Throwable $e) {

                error_log('OTP verification error: ' . $e->getMessage());

                $msg = 'Verification failed. Please try again.';
            }
        }
    }
}


// =====================================
// GET OTP EXPIRY TIME
// =====================================

$q = db()->prepare(
    'SELECT GREATEST(
        0,
        TIMESTAMPDIFF(SECOND, NOW(), otp_expires_at)
    ) AS remaining
    FROM users
    WHERE email = ?'
);

$q->execute([$email]);
$expiryData = $q->fetch();

$otpRemaining = (int)($expiryData['remaining'] ?? 0);


// =====================================
// GET RESEND COOLDOWN
// =====================================

$lastSent = (int)($_SESSION['otp_last_sent'] ?? 0);

$resendRemaining = max(
    0,
    60 - (time() - $lastSent)
);

?>

<!doctype html>
<html lang="en">

<head>

    <meta charset="utf-8">

    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Verify Email | SajhiloEntry</title>

    <link rel="stylesheet" href="assets/style.css">

    <style>

        .timer-box {
            background: #f5f7f2;
            border: 1px solid #dce5d7;
            border-radius: 10px;
            padding: 15px;
            margin: 18px 0;
            text-align: center;
        }

        .timer-box p {
            margin: 5px 0;
            font-size: 13px;
        }

        .timer {
            font-size: 26px;
            font-weight: bold;
            color: #267343;
        }

        .timer.expired {
            color: #d93025;
        }

        .otp-input {
            text-align: center;
            letter-spacing: 8px;
            font-size: 24px;
            font-weight: bold;
        }

        .resend-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .resend-form {
            margin-top: 15px;
        }

    </style>

</head>

<body>

<div class="auth">

    <a class="brand" href="index.php">SajhiloEntry</a>

    <h1>Verify your email</h1>

    <p class="muted">
        Enter the six-digit code sent to
        <strong><?= e($email) ?></strong>.
    </p>


    <?php if ($msg): ?>

        <div class="notice error">
            <?= e($msg) ?>
        </div>

    <?php endif; ?>


    <?php if ($success): ?>

        <div class="notice">
            <?= e($success) ?>
        </div>

    <?php endif; ?>


    <!-- OTP countdown -->

    <div class="timer-box">

        <p>OTP expires in</p>

        <div class="timer" id="otpTimer">
            02:00
        </div>

        <p id="otpStatus">
            Enter your OTP before it expires.
        </p>

    </div>


    <!-- OTP verification form -->

    <form method="post" action="verify.php">

        <input
            type="hidden"
            name="csrf"
            value="<?= e(csrf()) ?>"
        >

        <div class="field">

            <label for="otp">Verification code</label>

            <input
                class="otp-input"
                type="text"
                id="otp"
                name="otp"
                inputmode="numeric"
                pattern="[0-9]{6}"
                minlength="6"
                maxlength="6"
                placeholder="000000"
                autocomplete="one-time-code"
                required
                autofocus
            >

        </div>

        <button class="btn" type="submit">
            Verify Email
        </button>

    </form>


    <!-- Resend OTP form -->

    <form method="post" action="verify.php" class="resend-form">

        <input
            type="hidden"
            name="csrf"
            value="<?= e(csrf()) ?>"
        >

        <button
            class="btn secondary resend-btn"
            type="submit"
            name="resend"
            value="1"
            id="resendButton"
            <?= $resendRemaining > 0 ? 'disabled' : '' ?>
        >
            Resend OTP
        </button>

        <p class="smalltext" id="resendTimer">

            <?php if ($resendRemaining > 0): ?>

                Resend available in <?= $resendRemaining ?> seconds

            <?php else: ?>

                You can request a new OTP now.

            <?php endif; ?>

        </p>

    </form>


    <p class="smalltext">
        Didn't receive your email? Check your spam folder.
    </p>

    <p class="smalltext">
        <a href="index.php">Back to home</a>
    </p>

</div>


<script>

// =====================================
// OTP EXPIRY COUNTDOWN - 2 MINUTES
// =====================================

let otpSeconds = <?= $otpRemaining ?>;

const otpTimer = document.getElementById('otpTimer');
const otpStatus = document.getElementById('otpStatus');

function updateOtpTimer() {

    let minutes = Math.floor(otpSeconds / 60);
    let seconds = otpSeconds % 60;

    otpTimer.textContent =
        String(minutes).padStart(2, '0') + ':' +
        String(seconds).padStart(2, '0');

    if (otpSeconds <= 0) {

        otpTimer.classList.add('expired');

        otpStatus.textContent =
            'OTP expired! Please request a new code.';

        return;
    }

    otpSeconds--;
}

updateOtpTimer();

if (otpSeconds > 0) {
    setInterval(updateOtpTimer, 1000);
}


// =====================================
// RESEND OTP COUNTDOWN - 60 SECONDS
// =====================================

let resendSeconds = <?= $resendRemaining ?>;

const resendButton = document.getElementById('resendButton');

const resendTimer = document.getElementById('resendTimer');

function updateResendTimer() {

    if (resendSeconds > 0) {

        resendButton.disabled = true;

        resendTimer.textContent =
            'Resend available in ' + resendSeconds + ' seconds';

        resendSeconds--;

    } else {

        resendButton.disabled = false;

        resendTimer.textContent =
            'You can request a new OTP now.';
    }
}

updateResendTimer();

if (resendSeconds > 0) {

    const resendInterval = setInterval(function() {

        updateResendTimer();

        if (resendSeconds <= 0) {
            clearInterval(resendInterval);
        }

    }, 1000);
}

</script>

</body>
</html>
