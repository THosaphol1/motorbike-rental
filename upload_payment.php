<?php
require_once 'includes/lang.php';
$page_title = (currentLang() === 'en' ? 'Payment and Slip Upload' : 'ชำระเงินและแนบสลิป') . ' | ' . (currentLang() === 'en' ? 'Motorbike Rental System' : 'ระบบเช่ามอเตอร์ไซค์');
require_once 'config/db.php';
require_once 'includes/settings.php';
require_once 'includes/user_auth.php';
require_once 'includes/payment_helper.php';
require_once 'includes/cancellation_helper.php';
ensurePaymentMethodColumn($conn);
ensureDepositColumns($conn);
ensureCancellationTables($conn);

$settings = getSettings($conn);
$logged_user = isUserLoggedIn() ? currentUser($conn) : null;
$error = '';
$message = '';
$booking = null;
$booking_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $booking_id = (int) ($_POST['booking_id'] ?? 0);
    $customer_phone = $logged_user ? $logged_user['phone'] : trim($_POST['customer_phone'] ?? '');

    $stmt = $logged_user
        ? $conn->prepare('SELECT * FROM bookings WHERE id = ? AND account_id = ? LIMIT 1')
        : $conn->prepare('SELECT * FROM bookings WHERE id = ? AND customer_phone = ? LIMIT 1');
    $stmt->execute($logged_user ? [$booking_id, $logged_user['id']] : [$booking_id, $customer_phone]);
    $booking = $stmt->fetch(PDO::FETCH_ASSOC);

    $cancellation = $booking ? cancellationRequestByBooking($conn, (int) $booking['id']) : null;
    $cancellationBlocksPayment = $cancellation && ($cancellation['status'] ?? '') !== 'rejected';

    if (!$booking) {
        $error = currentLang() === 'en' ? 'Booking not found. Please check booking number and phone number.' : 'ไม่พบข้อมูลการจอง กรุณาตรวจสอบเลขที่การจองและเบอร์โทรศัพท์';
    } elseif ($cancellationBlocksPayment) {
        $error = currentLang() === 'en'
            ? 'Payment cannot be submitted because this booking has a cancellation request.'
            : 'ไม่สามารถส่งสลิปได้ เนื่องจากรายการนี้อยู่ในขั้นตอนยกเลิกการจอง';
    } elseif (($booking['payment_method'] ?? 'transfer') === 'store_pay') {
        $message = currentLang() === 'en' ? 'This booking is set to pay at the shop. No payment slip is required.' : 'รายการนี้เลือกจ่ายหน้าร้าน ไม่ต้องแนบสลิป';
    } elseif (!isset($_FILES['payment_slip']) || $_FILES['payment_slip']['error'] === UPLOAD_ERR_NO_FILE) {
        $error = currentLang() === 'en' ? 'Please select a payment slip image.' : 'กรุณาเลือกรูปสลิปการชำระเงิน';
    } elseif ($_FILES['payment_slip']['error'] !== UPLOAD_ERR_OK) {
        $error = currentLang() === 'en' ? 'Slip upload failed.' : 'อัปโหลดสลิปไม่สำเร็จ';
    } else {
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
        $extension = strtolower(pathinfo($_FILES['payment_slip']['name'], PATHINFO_EXTENSION));

        if (!in_array($extension, $allowed, true)) {
            $error = currentLang() === 'en' ? 'Only jpg, jpeg, png and webp files are allowed.' : 'รองรับเฉพาะไฟล์ jpg, jpeg, png และ webp';
        } else {
            $upload_dir = 'uploads/slips/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }

            $file_name = 'slip_' . $booking_id . '_' . time() . '.' . $extension;
            $target = $upload_dir . $file_name;

            if (move_uploaded_file($_FILES['payment_slip']['tmp_name'], $target)) {
                $note = trim($_POST['payment_note'] ?? '');
                $update = $conn->prepare("UPDATE bookings SET payment_status = 'submitted', payment_slip = ?, payment_note = ? WHERE id = ?");
                $update->execute([$target, $note, $booking_id]);
                $message = currentLang() === 'en' ? 'Payment slip submitted. Please wait for admin verification.' : 'ส่งสลิปเรียบร้อยแล้ว กรุณารอผู้ดูแลตรวจสอบ';
            } else {
                $error = currentLang() === 'en' ? 'Could not save slip file.' : 'ไม่สามารถบันทึกไฟล์สลิปได้';
            }
        }
    }
}

if ($booking_id > 0 && !$booking) {
    if ($logged_user) {
        $stmt = $conn->prepare('SELECT bookings.*, bikes.name AS bike_name FROM bookings JOIN bikes ON bookings.bike_id = bikes.id WHERE bookings.id = ? AND bookings.account_id = ? LIMIT 1');
        $stmt->execute([$booking_id, $logged_user['id']]);
    } else {
        $stmt = $conn->prepare('SELECT bookings.*, bikes.name AS bike_name FROM bookings JOIN bikes ON bookings.bike_id = bikes.id WHERE bookings.id = ? LIMIT 1');
        $stmt->execute([$booking_id]);
    }
    $booking = $stmt->fetch(PDO::FETCH_ASSOC);
}

$cancellation = $booking ? cancellationRequestByBooking($conn, (int) $booking['id']) : null;
$cancellation_blocks_payment = $cancellation && ($cancellation['status'] ?? '') !== 'rejected';
$is_store_pay = $booking && (($booking['payment_method'] ?? 'transfer') === 'store_pay');
include 'includes/header.php';
?>
<section class="section">
    <div class="section-title">
        <h2><?php echo currentLang() === 'en' ? 'Payment and Slip Upload' : 'ชำระเงินและแนบสลิป'; ?></h2>
        <a class="btn secondary border" href="check_booking.php"><?php echo currentLang() === 'en' ? 'Check Booking' : 'เช็กสถานะการจอง'; ?></a>
    </div>

    <?php if ($error): ?><div class="alert error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
    <?php if ($message): ?><div class="alert success"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>

    <?php if ($is_store_pay): ?>
        <div class="info-panel">
            <h3><?php echo currentLang() === 'en' ? 'Pay at shop' : 'จ่ายหน้าร้าน'; ?></h3>
            <p><?php echo currentLang() === 'en' ? 'This booking does not need a slip upload. Please pay and show original documents when picking up the bike.' : 'รายการนี้ไม่ต้องแนบสลิป กรุณาชำระเงินและแสดงเอกสารตัวจริงตอนมารับรถ'; ?></p>
            <a class="btn" href="booking_guide.php"><?php echo currentLang() === 'en' ? 'View Rental Guide' : 'ดูวิธีการเช่า'; ?></a>
        </div>
    <?php else: ?>
        <div class="info-panel">
            <h3><?php echo currentLang() === 'en' ? 'Bank Transfer Information' : 'ข้อมูลบัญชีสำหรับชำระเงิน'; ?></h3>
            <p><strong><?php echo currentLang() === 'en' ? 'Bank:' : 'ธนาคาร:'; ?></strong> <?php echo htmlspecialchars($settings['bank_name'] ?? '-'); ?></p>
            <p><strong><?php echo currentLang() === 'en' ? 'Account Name:' : 'ชื่อบัญชี:'; ?></strong> <?php echo htmlspecialchars($settings['bank_account_name'] ?? '-'); ?></p>
            <p><strong><?php echo currentLang() === 'en' ? 'Account Number:' : 'เลขบัญชี:'; ?></strong> <?php echo htmlspecialchars($settings['bank_account_number'] ?? '-'); ?></p>
            <?php if (!empty($settings['payment_qr_url'])): ?>
                <img class="qr-img" src="<?php echo htmlspecialchars($settings['payment_qr_url']); ?>" alt="QR Code">
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($booking): ?>
        <div class="info-panel">
            <h3><?php echo currentLang() === 'en' ? 'Booking #' : 'รายการจอง #'; ?><?php echo $booking['id']; ?></h3>
            <p><strong><?php echo currentLang() === 'en' ? 'Bike:' : 'รถ:'; ?></strong> <?php echo htmlspecialchars($booking['bike_name'] ?? ''); ?></p>
            <p><strong><?php echo currentLang() === 'en' ? 'Rental Fee:' : 'ค่าเช่า:'; ?></strong> <?php echo number_format($booking['total_price']); ?> <?php echo currentLang() === 'en' ? 'THB' : 'บาท'; ?></p>
            <p><strong><?php echo currentLang() === 'en' ? 'Deposit:' : 'เงินมัดจำ:'; ?></strong> <?php echo number_format($booking['deposit_amount'] ?? 0); ?> <?php echo currentLang() === 'en' ? 'THB' : 'บาท'; ?></p>
            <p><strong><?php echo currentLang() === 'en' ? 'Amount:' : 'ยอดที่ต้องชำระ:'; ?></strong> <?php echo number_format(($booking['total_price'] ?? 0) + ($booking['deposit_amount'] ?? 0)); ?> <?php echo currentLang() === 'en' ? 'THB' : 'บาท'; ?></p>
            <p><strong><?php echo currentLang() === 'en' ? 'Payment Method:' : 'วิธีชำระเงิน:'; ?></strong> <?php echo htmlspecialchars(paymentMethodText($booking['payment_method'] ?? 'transfer')); ?></p>
            <p><strong><?php echo currentLang() === 'en' ? 'Payment Status:' : 'สถานะชำระเงิน:'; ?></strong> <?php echo htmlspecialchars($booking['payment_status'] ?? 'unpaid'); ?></p>
        </div>
    <?php endif; ?>

    <?php if ($cancellation_blocks_payment): ?>
        <div class="alert warning"><?php echo currentLang() === 'en' ? 'This booking is being cancelled. Payment upload is disabled.' : 'รายการนี้อยู่ในขั้นตอนยกเลิก ระบบจึงปิดการอัปโหลดสลิป'; ?></div>
    <?php endif; ?>

    <?php if (!$is_store_pay && !$cancellation_blocks_payment): ?>
        <form class="form-panel" method="post" enctype="multipart/form-data" accept-charset="UTF-8">
            <div class="form-grid">
                <div class="field">
                    <label for="booking_id"><?php echo currentLang() === 'en' ? 'Booking Number' : 'เลขที่การจอง'; ?></label>
                    <input type="number" id="booking_id" name="booking_id" value="<?php echo $booking_id ?: ''; ?>" required>
                </div>
                <?php if (!$logged_user): ?>
                    <div class="field">
                        <label for="customer_phone"><?php echo currentLang() === 'en' ? 'Booking Phone Number' : 'เบอร์โทรศัพท์ที่ใช้จอง'; ?></label>
                        <input type="text" id="customer_phone" name="customer_phone" required>
                    </div>
                <?php endif; ?>
                <div class="field full">
                    <label for="payment_slip"><?php echo currentLang() === 'en' ? 'Payment Slip Image' : 'รูปสลิปการชำระเงิน'; ?></label>
                    <input type="file" id="payment_slip" name="payment_slip" accept="image/png,image/jpeg,image/webp" required>
                </div>
                <div class="field full">
                    <label for="payment_note"><?php echo currentLang() === 'en' ? 'Payment Note' : 'หมายเหตุการชำระเงิน'; ?></label>
                    <textarea id="payment_note" name="payment_note" placeholder="<?php echo currentLang() === 'en' ? 'Example: transferred at 14:30' : 'เช่น โอนเวลา 14:30 น.'; ?>"></textarea>
                </div>
            </div>
            <div class="actions top-space">
                <button class="btn" type="submit"><?php echo currentLang() === 'en' ? 'Submit Slip' : 'ส่งสลิปชำระเงิน'; ?></button>
            </div>
        </form>
    <?php endif; ?>
</section>
<?php include 'includes/footer.php'; ?>
