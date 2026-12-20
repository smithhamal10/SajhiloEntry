
<?php

/*
|--------------------------------------------------------------------------
| SajhiloEntry Bootstrap
|--------------------------------------------------------------------------
*/

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/*
|--------------------------------------------------------------------------
| CONFIGURATION
|--------------------------------------------------------------------------
*/

$configFile = dirname(__DIR__) . '/config.php';

if (!file_exists($configFile)) {
    http_response_code(500);
    exit('Setup required: configure config.php.');
}

$config = require $configFile;

require_once dirname(__DIR__) . '/vendor/autoload.php';

/*
|--------------------------------------------------------------------------
| DATABASE CONNECTION
|--------------------------------------------------------------------------
*/

if (!function_exists('db')) {
    function db(): PDO
    {
        global $config;

        static $pdo = null;

        if ($pdo === null) {
            $d = $config['db'];

            $pdo = new PDO(
                "mysql:host={$d['host']};dbname={$d['name']};charset=utf8mb4",
                $d['user'],
                $d['pass'],
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false
                ]
            );
        }

        return $pdo;
    }
}

/*
|--------------------------------------------------------------------------
| OUTPUT ESCAPING
|--------------------------------------------------------------------------
*/

if (!function_exists('e')) {
    function e(string $value): string
    {
        return htmlspecialchars(
            $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }
}

/*
|--------------------------------------------------------------------------
| CSRF SECURITY
|--------------------------------------------------------------------------
*/

if (!function_exists('csrf')) {
    function csrf(): string
    {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf'];
    }
}

if (!function_exists('check_csrf')) {
    function check_csrf(): void
    {
        if (
            !hash_equals(
                $_SESSION['csrf'] ?? '',
                $_POST['csrf'] ?? ''
            )
        ) {
            http_response_code(419);
            exit('Invalid request token. Refresh and try again.');
        }
    }
}

/*
|--------------------------------------------------------------------------
| USER FUNCTIONS
|--------------------------------------------------------------------------
*/

if (!function_exists('user')) {
    function user(): ?array
    {
        if (empty($_SESSION['user_id'])) {
            return null;
        }

        $stmt = db()->prepare(
            'SELECT * FROM users WHERE id = ?'
        );

        $stmt->execute([$_SESSION['user_id']]);

        return $stmt->fetch() ?: null;
    }
}

if (!function_exists('require_login')) {
    function require_login(): array
    {
        $u = user();

        if (!$u) {
            header('Location: login.php');
            exit;
        }

        return $u;
    }
}

if (!function_exists('require_active')) {
    function require_active(): array
    {
        $u = require_login();

        if (empty($u['email_verified_at'])) {
            header('Location: verify.php');
            exit;
        }

        if (($u['access_status'] ?? '') !== 'active') {
            header('Location: payment.php');
            exit;
        }

        return $u;
    }
}

/*
|--------------------------------------------------------------------------
| FLASH MESSAGES
|--------------------------------------------------------------------------
*/

if (!function_exists('flash')) {
    function flash(string $msg): void
    {
        $_SESSION['flash'] = $msg;
    }
}

if (!function_exists('show_flash')) {
    function show_flash(): void
    {
        if (!empty($_SESSION['flash'])) {
            echo '<div class="notice">'
                . e($_SESSION['flash'])
                . '</div>';

            unset($_SESSION['flash']);
        }
    }
}

/*
|--------------------------------------------------------------------------
| EMAIL OTP
|--------------------------------------------------------------------------
*/

if (!function_exists('send_otp')) {
    function send_otp(
        string $email,
        string $name,
        string $otp
    ): void {
        global $config;

        $m = new PHPMailer\PHPMailer\PHPMailer(true);
        $s = $config['smtp'];

        $m->isSMTP();
        $m->Host = $s['host'];
        $m->SMTPAuth = true;
        $m->Username = $s['username'];
        $m->Password = $s['password'];

        $m->SMTPSecure =
            PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;

        $m->Port = (int)$s['port'];

        $m->setFrom(
            $s['from_email'],
            $s['from_name']
        );

        $m->addAddress($email, $name);

        $m->isHTML(true);
        $m->Subject = 'Your SajhiloEntry verification code';

        $m->Body =
            '<p>Your verification code is '
            . '<strong style="font-size:24px">'
            . e($otp)
            . '</strong>.</p>'
            . '<p>It expires in 10 minutes. '
            . 'If you did not request this, ignore this email.</p>';

        $m->AltBody =
            "Your verification code is $otp. It expires in 10 minutes.";

        $m->send();
    }
}

/*
|--------------------------------------------------------------------------
| ADMIN AUTHENTICATION
|--------------------------------------------------------------------------
*/

if (!function_exists('admin_ok')) {
    function admin_ok(): bool
    {
        return !empty($_SESSION['is_admin'])
            && $_SESSION['is_admin'] === true;
    }
}

if (!function_exists('require_admin')) {
    function require_admin(): void
    {
        if (!admin_ok()) {
            header('Location: admin-login.php');
            exit;
        }
    }
}
