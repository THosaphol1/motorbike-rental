<?php
$page_title = 'ติดต่อเรา | ระบบเช่ามอเตอร์ไซค์';
require_once 'config/db.php';
require_once 'includes/settings.php';
$settings = getSettings($conn);
$sent = false;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name']);
    $phone = trim($_POST['phone']);
    $email = trim($_POST['email'] ?? '');
    $subject = trim($_POST['subject']);
    $message = trim($_POST['message']);

    if ($name === '' || $phone === '' || $subject === '' || $message === '') {
        $error = 'กรุณากรอกข้อมูลที่จำเป็นให้ครบถ้วน';
    } else {
        $stmt = $conn->prepare('INSERT INTO contact_messages (name, phone, email, subject, message) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$name, $phone, $email, $subject, $message]);
        $sent = true;
    }
}
include 'includes/header.php';
?>
<section class="section">
    <div class="section-title"><h2>ติดต่อร้าน</h2></div>
    <?php if ($sent): ?><div class="alert success">ส่งข้อความเรียบร้อยแล้ว เจ้าหน้าที่จะติดต่อกลับโดยเร็วที่สุด</div><?php endif; ?>
    <?php if ($error): ?><div class="alert error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
    <div class="two-column">
        <form class="form-panel" method="post" accept-charset="UTF-8">
            <div class="form-grid">
                <div class="field"><label for="name">ชื่อผู้ติดต่อ</label><input type="text" id="name" name="name" required></div>
                <div class="field"><label for="phone">เบอร์โทรศัพท์</label><input type="text" id="phone" name="phone" required></div>
                <div class="field"><label for="email">อีเมล</label><input type="email" id="email" name="email"></div>
                <div class="field"><label for="subject">หัวข้อ</label><input type="text" id="subject" name="subject" placeholder="เช่น สอบถามการเช่ารถ" required></div>
                <div class="field full"><label for="message">ข้อความ</label><textarea id="message" name="message" required></textarea></div>
            </div>
            <div class="actions top-space"><button class="btn" type="submit">ส่งข้อความ</button></div>
        </form>
        <div class="info-panel">
            <h3><?php echo htmlspecialchars($settings['shop_name']); ?></h3>
            <p><strong>โทร:</strong> <?php echo htmlspecialchars($settings['shop_phone']); ?></p>
            <p><strong>อีเมล:</strong> <?php echo htmlspecialchars($settings['shop_email']); ?></p>
            <p><strong>เวลาเปิด:</strong> <?php echo htmlspecialchars($settings['open_hours']); ?></p>
            <p><strong>ที่อยู่:</strong> <?php echo nl2br(htmlspecialchars($settings['shop_address'])); ?></p>
            <p><strong>เอกสารเช่า:</strong> <?php echo nl2br(htmlspecialchars($settings['rental_terms'])); ?></p>
        </div>
    </div>
</section>
<?php include 'includes/footer.php'; ?>
