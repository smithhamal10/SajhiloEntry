<?php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/app/bootstrap.php';

require_admin();

$pdo = db();
/* -----------------------------
   ADMIN HELPERS
----------------------------- */

function admin_e($value): string {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function admin_redirect(): void {
    header('Location: admin.php');
    exit;
}

/* -----------------------------
   HANDLE FORM SUBMISSIONS
----------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $action = $_POST['action'] ?? '';

    try {

        /* APPROVE OR REJECT PAYMENT */
        if ($action === 'review_payment') {
            $paymentId = (int)($_POST['payment_id'] ?? 0);
            $decision = $_POST['decision'] ?? '';

            if ($paymentId <= 0 || !in_array($decision, ['approved', 'rejected'], true)) {
                throw new RuntimeException('Invalid payment request.');
            }

            $stmt = $pdo->prepare('SELECT user_id FROM payments WHERE id = ?');
            $stmt->execute([$paymentId]);
            $payment = $stmt->fetch();

            if (!$payment) {
                throw new RuntimeException('Payment not found.');
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                'UPDATE payments
                 SET status = ?, reviewed_at = NOW(), reviewed_by = ?
                 WHERE id = ?'
            );

            $stmt->execute([
                $decision,
                $config['admin']['email'] ?? 'admin',
                $paymentId
            ]);

            $accessStatus = $decision === 'approved' ? 'active' : 'rejected';

            $stmt = $pdo->prepare(
                'UPDATE users SET access_status = ? WHERE id = ?'
            );

            $stmt->execute([$accessStatus, $payment['user_id']]);

            $pdo->commit();

            flash('Payment ' . $decision . ' successfully.');
        }

        /* EDIT PAYMENT AMOUNT */
        elseif ($action === 'edit_amount') {
            $paymentId = (int)($_POST['payment_id'] ?? 0);
            $amount = (float)($_POST['amount'] ?? 0);

            if ($paymentId <= 0 || $amount < 0) {
                throw new RuntimeException('Invalid payment amount.');
            }

            $stmt = $pdo->prepare(
                'UPDATE payments SET amount = ? WHERE id = ?'
            );

            $stmt->execute([$amount, $paymentId]);

            flash('Payment amount updated successfully.');
        }

        /* EDIT USER */
        elseif ($action === 'edit_user') {
            $userId = (int)($_POST['user_id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $status = $_POST['access_status'] ?? '';

            if (
                $userId <= 0 ||
                $name === '' ||
                !filter_var($email, FILTER_VALIDATE_EMAIL) ||
                !in_array($status, ['active', 'pending', 'rejected'], true)
            ) {
                throw new RuntimeException('Please enter valid user details.');
            }

            $stmt = $pdo->prepare(
                'UPDATE users
                 SET name = ?, email = ?, access_status = ?
                 WHERE id = ?'
            );

            $stmt->execute([$name, $email, $status, $userId]);

            flash('User updated successfully.');
        }

        /* DELETE USER */
        elseif ($action === 'delete_user') {
            $userId = (int)($_POST['user_id'] ?? 0);

            if ($userId <= 0) {
                throw new RuntimeException('Invalid user.');
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare('DELETE FROM conversions WHERE user_id = ?');
            $stmt->execute([$userId]);

            $stmt = $pdo->prepare('DELETE FROM payments WHERE user_id = ?');
            $stmt->execute([$userId]);

            $stmt = $pdo->prepare('DELETE FROM users WHERE id = ?');
            $stmt->execute([$userId]);

            $pdo->commit();

            flash('User and associated records deleted.');
        }

        else {
            throw new RuntimeException('Unknown action.');
        }

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        flash('Error: ' . $e->getMessage());
    }

    admin_redirect();
}

/* -----------------------------
   DASHBOARD STATISTICS
----------------------------- */
$totalUsers = (int)$pdo->query(
    'SELECT COUNT(*) FROM users'
)->fetchColumn();

$activeUsers = (int)$pdo->query(
    "SELECT COUNT(*) FROM users WHERE access_status = 'active'"
)->fetchColumn();

$pendingPayments = (int)$pdo->query(
    "SELECT COUNT(*) FROM payments WHERE status = 'pending'"
)->fetchColumn();

$approvedPayments = (int)$pdo->query(
    "SELECT COUNT(*) FROM payments WHERE status = 'approved'"
)->fetchColumn();

$rejectedPayments = (int)$pdo->query(
    "SELECT COUNT(*) FROM payments WHERE status = 'rejected'"
)->fetchColumn();

$totalConversions = (int)$pdo->query(
    'SELECT COUNT(*) FROM conversions'
)->fetchColumn();

$totalRevenue = (float)$pdo->query(
    "SELECT COALESCE(SUM(amount), 0)
     FROM payments
     WHERE status = 'approved'"
)->fetchColumn();

/* -----------------------------
   FETCH USERS
----------------------------- */
$users = $pdo->query(
    'SELECT id, name, email, access_status, email_verified_at, created_at
     FROM users
     ORDER BY id DESC'
)->fetchAll();

/* -----------------------------
   FETCH PAYMENTS
----------------------------- */
$payments = $pdo->query(
    'SELECT p.*, u.name, u.email
     FROM payments p
     LEFT JOIN users u ON u.id = p.user_id
     ORDER BY p.id DESC'
)->fetchAll();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>SajhiloEntry Admin Dashboard</title>

    <link rel="stylesheet" href="assets/style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #f4f6f8;
            color: #172033;
            font-family: Arial, sans-serif;
        }

        .admin-nav {
            background: #102b46;
            color: white;
            padding: 17px 5%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }

        .admin-nav a {
            color: white;
            text-decoration: none;
        }

        .admin-brand {
            font-size: 22px;
            font-weight: bold;
        }

        .logout {
            background: #e34b4b;
            padding: 10px 16px;
            border-radius: 7px;
        }

        .admin-container {
            width: 94%;
            max-width: 1450px;
            margin: 30px auto;
        }

        .admin-container h1 {
            margin-bottom: 5px;
        }

        .subtitle {
            color: #667085;
            margin-top: 5px;
            margin-bottom: 25px;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: 16px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 22px;
            border-radius: 12px;
            border: 1px solid #e5e7eb;
            box-shadow: 0 3px 12px rgba(0,0,0,.04);
        }

        .stat-card small {
            color: #667085;
            font-size: 13px;
        }

        .stat-card h2 {
            font-size: 27px;
            margin: 12px 0 0;
            color: #123c5a;
        }

        .section {
            background: white;
            border-radius: 12px;
            padding: 22px;
            margin-bottom: 25px;
            border: 1px solid #e5e7eb;
            box-shadow: 0 3px 12px rgba(0,0,0,.04);
        }

        .section h2 {
            margin-top: 0;
            margin-bottom: 18px;
        }

        .table-wrap {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 850px;
        }

        th, td {
            text-align: left;
            padding: 13px 11px;
            border-bottom: 1px solid #edf0f2;
            vertical-align: middle;
            font-size: 14px;
        }

        th {
            background: #f7f9fb;
            color: #344054;
            white-space: nowrap;
        }

        input, select {
            width: 100%;
            padding: 9px;
            border: 1px solid #d0d5dd;
            border-radius: 6px;
            margin-bottom: 7px;
        }

        button, .action-link {
            display: inline-block;
            border: none;
            border-radius: 6px;
            padding: 9px 12px;
            cursor: pointer;
            text-decoration: none;
            color: white;
            font-size: 13px;
            margin: 2px;
        }

        .approve {
            background: #16834a;
        }

        .reject {
            background: #d92d20;
        }

        .edit {
            background: #2463a5;
        }

        .delete {
            background: #b42318;
        }

        .proof {
            background: #475467;
        }

        .save {
            background: #16834a;
        }

        .status {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            background: #eef2f6;
        }

        .status-approved,
        .status-active {
            background: #dcfae6;
            color: #067647;
        }

        .status-pending {
            background: #fff3cd;
            color: #946200;
        }

        .status-rejected {
            background: #fee4e2;
            color: #b42318;
        }

        .notice {
            background: #e8f4ff;
            color: #175b91;
            padding: 13px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            overflow-wrap: anywhere;
        }

        .small-form {
            min-width: 170px;
        }

        .inline-form {
            display: inline-block;
        }

        .user-edit-form {
            min-width: 190px;
        }

        .danger-note {
            color: #b42318;
            font-size: 12px;
        }

        @media(max-width: 600px) {
            .admin-container {
                width: 96%;
                margin: 18px auto;
            }

            .section {
                padding: 14px;
            }

            .admin-nav {
                padding: 15px;
            }
        }
    </style>
</head>

<body>

<nav class="admin-nav">
    <a href="index.php" class="admin-brand">SajhiloEntry Admin</a>
    <a href="admin-logout.php" class="logout">Logout</a>
</nav>

<main class="admin-container">

    <h1>Admin Dashboard</h1>
    <p class="subtitle">Manage users, payments, and website activity.</p>

    <?php show_flash(); ?>

    <!-- DASHBOARD STATISTICS -->
    <div class="stats">

        <div class="stat-card">
            <small>Total Users</small>
            <h2><?= number_format($totalUsers) ?></h2>
        </div>

        <div class="stat-card">
            <small>Active Users</small>
            <h2><?= number_format($activeUsers) ?></h2>
        </div>

        <div class="stat-card">
            <small>Pending Payments</small>
            <h2><?= number_format($pendingPayments) ?></h2>
        </div>

        <div class="stat-card">
            <small>Approved Payments</small>
            <h2><?= number_format($approvedPayments) ?></h2>
        </div>

        <div class="stat-card">
            <small>Rejected Payments</small>
            <h2><?= number_format($rejectedPayments) ?></h2>
        </div>

        <div class="stat-card">
            <small>Total Conversions</small>
            <h2><?= number_format($totalConversions) ?></h2>
        </div>

        <div class="stat-card">
            <small>Total Approved Revenue</small>
            <h2>NPR <?= number_format($totalRevenue, 2) ?></h2>
        </div>

    </div>

    <!-- USER MANAGEMENT -->
    <section class="section">

        <h2>User Management</h2>

        <div class="table-wrap">

            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>User Details</th>
                        <th>Account Status</th>
                        <th>Email Verification</th>
                        <th>Registered</th>
                        <th>Delete</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (!$users): ?>
                    <tr>
                        <td colspan="6">No users registered yet.</td>
                    </tr>
                <?php endif; ?>

                <?php foreach ($users as $u): ?>

                    <tr>
                        <td><?= (int)$u['id'] ?></td>

                        <td>
                            <form method="post" class="user-edit-form">
                                <input type="hidden" name="csrf" value="<?= admin_e(csrf()) ?>">
                                <input type="hidden" name="action" value="edit_user">
                                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">

                                <input
                                    type="text"
                                    name="name"
                                    value="<?= admin_e($u['name']) ?>"
                                    placeholder="Name"
                                    required
                                >

                                <input
                                    type="email"
                                    name="email"
                                    value="<?= admin_e($u['email']) ?>"
                                    placeholder="Email"
                                    required
                                >

                                <select name="access_status">
                                    <option value="active" <?= $u['access_status'] === 'active' ? 'selected' : '' ?>>Active</option>
                                    <option value="pending" <?= $u['access_status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                                    <option value="rejected" <?= $u['access_status'] === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                                </select>

                                <button type="submit" class="edit">Save User</button>
                            </form>
                        </td>

                        <td>
                            <span class="status status-<?= admin_e($u['access_status']) ?>">
                                <?= admin_e(ucfirst($u['access_status'])) ?>
                            </span>
                        </td>

                        <td>
                            <?= !empty($u['email_verified_at']) ? 'Verified' : 'Not verified' ?>
                        </td>

                        <td>
                            <?= admin_e($u['created_at']) ?>
                        </td>

                        <td>
                            <form method="post" onsubmit="return confirm('Are you sure you want to delete this user and all their payments and conversions?');">
                                <input type="hidden" name="csrf" value="<?= admin_e(csrf()) ?>">
                                <input type="hidden" name="action" value="delete_user">
                                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">

                                <button type="submit" class="delete">Delete</button>
                            </form>
                        </td>
                    </tr>

                <?php endforeach; ?>

                </tbody>
            </table>

        </div>

    </section>

    <!-- PAYMENT MANAGEMENT -->
    <section class="section">

        <h2>Payment Management</h2>

        <div class="table-wrap">

            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>User</th>
                        <th>Payment Method</th>
                        <th>Amount (NPR)</th>
                        <th>Reference</th>
                        <th>Payment Proof</th>
                        <th>Status</th>
                        <th>Review Payment</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (!$payments): ?>
                    <tr>
                        <td colspan="8">No payment records found.</td>
                    </tr>
                <?php endif; ?>

                <?php foreach ($payments as $p): ?>

                    <tr>

                        <td><?= (int)$p['id'] ?></td>

                        <td>
                            <?= admin_e($p['name'] ?? 'Deleted user') ?>
                            <br>
                            <small><?= admin_e($p['email'] ?? '') ?></small>
                        </td>

                        <td><?= admin_e($p['method']) ?></td>

                        <td>
                            <form method="post" class="small-form">
                                <input type="hidden" name="csrf" value="<?= admin_e(csrf()) ?>">
                                <input type="hidden" name="action" value="edit_amount">
                                <input type="hidden" name="payment_id" value="<?= (int)$p['id'] ?>">

                                <input
                                    type="number"
                                    name="amount"
                                    value="<?= admin_e($p['amount']) ?>"
                                    min="0"
                                    step="0.01"
                                    required
                                >

                                <button type="submit" class="save">Update Amount</button>
                            </form>
                        </td>

                        <td><?= admin_e($p['reference']) ?></td>

                        <td>
                            <?php if (!empty($p['proof_path'])): ?>
                                <a
                                    href="<?= admin_e($p['proof_path']) ?>"
                                    target="_blank"
                                    rel="noopener"
                                    class="action-link proof"
                                >View Proof</a>
                            <?php else: ?>
                                No proof
                            <?php endif; ?>
                        </td>

                        <td>
                            <span class="status status-<?= admin_e($p['status']) ?>">
                                <?= admin_e(ucfirst($p['status'])) ?>
                            </span>
                        </td>

                        <td>

                            <?php if ($p['status'] === 'pending'): ?>

                                <form method="post" class="inline-form">
                                    <input type="hidden" name="csrf" value="<?= admin_e(csrf()) ?>">
                                    <input type="hidden" name="action" value="review_payment">
                                    <input type="hidden" name="payment_id" value="<?= (int)$p['id'] ?>">
                                    <input type="hidden" name="decision" value="approved">

                                    <button type="submit" class="approve">Approve</button>
                                </form>

                                <form method="post" class="inline-form">
                                    <input type="hidden" name="csrf" value="<?= admin_e(csrf()) ?>">
                                    <input type="hidden" name="action" value="review_payment">
                                    <input type="hidden" name="payment_id" value="<?= (int)$p['id'] ?>">
                                    <input type="hidden" name="decision" value="rejected">

                                    <button type="submit" class="reject">Reject</button>
                                </form>

                            <?php else: ?>

                                Reviewed

                            <?php endif; ?>

                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>
            </table>

        </div>

    </section>

</main>

</body>
</html>
