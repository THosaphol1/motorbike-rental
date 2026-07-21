<?php
require_once 'includes/lang.php';
$page_title = 'เข้าสู่ระบบ | ระบบเช่ามอเตอร์ไซค์';
require_once 'config/db.php';
require_once 'includes/account_verification.php';
require_once 'includes/user_auth.php';
ensureAccountVerificationColumns($conn);
$error = '';
$next = $_GET['next'] ?? 'index.php';

if (isset($_SESSION['account_id'])) {
    header('Location: ' . (($_SESSION['account_role'] ?? '') === 'admin' ? 'admin/index.php' : 'index.php'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login_id = trim($_POST['login_id']);
    $password = $_POST['password'];
    $next = $_POST['next'] ?? 'index.php';

    $stmt = $conn->prepare('SELECT * FROM accounts WHERE email = ? OR username = ? LIMIT 1');
    $stmt->execute([$login_id, $login_id]);
    $account = $stmt->fetch(PDO::FETCH_ASSOC);

    $valid_password = false;
    if ($account) {
        $valid_password = password_verify($password, $account['password']);
        if (!$valid_password && $password === $account['password']) {
            $valid_password = true;
            $new_hash = password_hash($password, PASSWORD_DEFAULT);
            $update = $conn->prepare('UPDATE accounts SET password = ? WHERE id = ?');
            $update->execute([$new_hash, $account['id']]);
        }
    }

    // สมาชิกเข้าสู่ระบบได้ทันที ไม่ต้องรอการอนุมัติจาก Admin

    if ($account && $valid_password) {
        $_SESSION['account_id'] = $account['id'];
        $_SESSION['account_role'] = $account['role'];
        $_SESSION['account_name'] = $account['full_name'];
        $_SESSION['user_id'] = $account['role'] === 'user' ? $account['id'] : null;
        $_SESSION['user_name'] = $account['full_name'];
        $_SESSION['admin_id'] = $account['role'] === 'admin' ? $account['id'] : null;
        $_SESSION['admin_name'] = $account['full_name'];

        if ($account['role'] === 'admin') {
            header('Location: admin/index.php');
        } else {
            header('Location: ' . ($next ?: 'index.php'));
        }
        exit;
    }

    $error = 'บัญชีหรือรหัสผ่านไม่ถูกต้อง';
}
include 'includes/header.php';
?>
<section class="section auth-modern-page login-clean-page">
    <div class="section-title"></div>
    <?php if (isset($_GET['notice'])): ?><div class="alert success"><?php echo htmlspecialchars($_GET['notice']); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
    <form class="form-panel login-clean-card" method="post" accept-charset="UTF-8">
        <input type="hidden" name="next" value="<?php echo htmlspecialchars($next); ?>">
        <div class="form-grid">
            <div class="field full"><label for="login_id">อีเมล หรือ Username</label><input type="text" id="login_id" name="login_id" placeholder="user@email.com หรือ admin" required></div>
            <div class="field full"><label for="password">รหัสผ่าน</label><input type="password" id="password" name="password" required></div>
        </div>
        <div class="actions top-space"><button class="btn login-clean-submit" type="submit">เข้าสู่ระบบ</button><a class="btn secondary border auth-secondary-btn login-clean-register" href="register.php">สมัครสมาชิก</a></div>
    </form>
</section>
<?php include 'includes/footer.php'; ?>
