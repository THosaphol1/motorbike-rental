<?php
$page_title = 'ข้อมูลส่วนตัว | ระบบเช่ามอเตอร์ไซค์';
require_once 'config/db.php';
require_once 'includes/user_auth.php';
requireUserLogin();
$user = currentUser($conn);
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name']);
    $phone = trim($_POST['phone']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    if ($full_name === '' || $phone === '' || $email === '') {
        $error = 'กรุณากรอกชื่อ เบอร์โทร และอีเมลให้ครบ';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'รูปแบบอีเมลไม่ถูกต้อง';
    } else {
        $check = $conn->prepare('SELECT COUNT(*) FROM accounts WHERE email = ? AND id <> ?');
        $check->execute([$email, $user['id']]);
        if ((int) $check->fetchColumn() > 0) {
            $error = 'อีเมลนี้ถูกใช้งานโดยสมาชิกอื่นแล้ว';
        } else {
            if ($password !== '') {
                if (strlen($password) < 6) {
                    $error = 'รหัสผ่านใหม่ต้องมีอย่างน้อย 6 ตัวอักษร';
                } else {
                    $stmt = $conn->prepare('UPDATE accounts SET full_name = ?, phone = ?, email = ?, password = ? WHERE id = ?');
                    $stmt->execute([$full_name, $phone, $email, password_hash($password, PASSWORD_DEFAULT), $user['id']]);
                }
            } else {
                $stmt = $conn->prepare('UPDATE accounts SET full_name = ?, phone = ?, email = ? WHERE id = ?');
                $stmt->execute([$full_name, $phone, $email, $user['id']]);
            }
            if ($error === '') {
                $_SESSION['user_name'] = $full_name;
                $message = 'บันทึกข้อมูลส่วนตัวเรียบร้อยแล้ว';
                $user = currentUser($conn);
            }
        }
    }
}
include 'includes/header.php';
?>
<section class="section">
    <div class="section-title"><h2>ข้อมูลส่วนตัว</h2></div>
    <?php if ($message): ?><div class="alert success"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
    <form class="form-panel" method="post" accept-charset="UTF-8">
        <div class="form-grid">
            <div class="field"><label for="full_name">ชื่อ-นามสกุล</label><input type="text" id="full_name" name="full_name" value="<?php echo htmlspecialchars($user['full_name']); ?>" required></div>
            <div class="field"><label for="phone">เบอร์โทรศัพท์</label><input type="text" id="phone" name="phone" value="<?php echo htmlspecialchars($user['phone']); ?>" required></div>
            <div class="field full"><label for="email">อีเมล</label><input type="email" id="email" name="email" value="<?php echo htmlspecialchars($user['email']); ?>" required></div>
            <div class="field full"><label for="password">รหัสผ่านใหม่</label><input type="password" id="password" name="password" placeholder="เว้นว่างไว้ถ้าไม่ต้องการเปลี่ยนรหัสผ่าน"></div>
        </div>
        <div class="actions top-space"><button class="btn" type="submit">บันทึกข้อมูล</button><a class="btn secondary border" href="my_bookings.php">การจองของฉัน</a></div>
    </form>
</section>
<?php include 'includes/footer.php'; ?>
