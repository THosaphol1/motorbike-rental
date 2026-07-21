<?php
require_once 'includes/lang.php';
$page_title = 'เช็กสถานะการจอง | ระบบเช่ามอเตอร์ไซค์';
require_once 'config/db.php';
require_once 'includes/payment_helper.php';
ensurePaymentMethodColumn($conn);
ensureDepositColumns($conn);
require_once 'includes/image_helper.php';
$booking = null;
$error = '';
$booking_id = isset($_GET['booking_id']) ? trim($_GET['booking_id']) : '';
$phone = isset($_GET['phone']) ? trim($_GET['phone']) : '';

if ($booking_id !== '' || $phone !== '') {
    if ($booking_id === '' || $phone === '') {
        $error = 'กรุณากรอกเลขที่การจองและเบอร์โทรศัพท์ให้ครบ';
    } else {
        $stmt = $conn->prepare('SELECT bookings.*, bikes.name AS bike_name, bikes.license_plate FROM bookings JOIN bikes ON bookings.bike_id = bikes.id WHERE bookings.id = ? AND bookings.customer_phone = ? LIMIT 1');
        $stmt->execute([(int) $booking_id, $phone]);
        $booking = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$booking) {
            $error = currentLang() === 'en' ? 'Booking not found. Please check your booking ID and phone number.' : 'ไม่พบข้อมูลการจอง กรุณาตรวจสอบเลขที่การจองและเบอร์โทรศัพท์';
        }
    }
}
include 'includes/header.php';
?>
<section class="section">
    <div class="section-title">
        <h2>เช็กสถานะการจอง</h2>
    </div>

    <form class="form-panel" method="get" accept-charset="UTF-8">
        <div class="form-grid">
            <div class="field"><label for="booking_id"><?php echo currentLang() === 'en' ? 'Booking ID' : 'เลขที่การจอง'; ?></label><input type="number" name="booking_id" id="booking_id" value="<?php echo htmlspecialchars($booking_id); ?>" placeholder="เช่น 1" required></div>
            <div class="field"><label for="phone"><?php echo currentLang() === 'en' ? 'Phone Number' : 'เบอร์โทรศัพท์'; ?></label><input type="text" name="phone" id="phone" value="<?php echo htmlspecialchars($phone); ?>" required></div>
        </div>
        <div class="actions top-space"><button class="btn" type="submit"><?php echo currentLang() === 'en' ? 'Check' : 'ตรวจสอบ'; ?></button></div>
    </form>

    <?php if ($error): ?><div class="alert error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <?php if ($booking): ?>
        <div class="info-panel status-panel">
            <div class="section-title compact-title">
                <h2>รายการจอง #<?php echo $booking['id']; ?></h2>
                <span class="badge <?php echo htmlspecialchars($booking['booking_status']); ?>"><?php echo htmlspecialchars($booking['booking_status']); ?></span>
            </div>
            <div class="receipt-grid">
                <div>
                    <p><strong><?php echo currentLang() === 'en' ? 'Renter Name:' : 'ชื่อผู้เช่า:'; ?></strong> <?php echo htmlspecialchars($booking['customer_name']); ?></p>
                    <p><strong><?php echo currentLang() === 'en' ? 'Phone:' : 'เบอร์โทร:'; ?></strong> <?php echo htmlspecialchars($booking['customer_phone']); ?></p>
                    <p><strong><?php echo currentLang() === 'en' ? 'Bike:' : 'รถ:'; ?></strong> <?php echo htmlspecialchars($booking['bike_name']); ?></p>
                    <p><strong><?php echo currentLang() === 'en' ? 'License Plate:' : 'ทะเบียน:'; ?></strong> <?php echo htmlspecialchars($booking['license_plate']); ?></p>
                </div>
                <div>
                    <p><strong><?php echo currentLang() === 'en' ? 'Pickup Date:' : 'วันที่รับรถ:'; ?></strong> <?php echo htmlspecialchars($booking['start_date']); ?></p>
                    <p><strong><?php echo currentLang() === 'en' ? 'Return Date:' : 'วันที่คืนรถ:'; ?></strong> <?php echo htmlspecialchars($booking['end_date']); ?></p>
                    <p><strong><?php echo currentLang() === 'en' ? 'Actual Return:' : 'คืนจริง:'; ?></strong> <?php echo htmlspecialchars($booking['actual_return_date'] ?? '-'); ?></p>
                    <p><strong>ค่าเช่า:</strong> <?php echo number_format($booking['total_price']); ?> บาท</p>
                    <p><strong>เงินมัดจำ:</strong> <?php echo number_format($booking['deposit_amount'] ?? 0); ?> บาท (<?php echo htmlspecialchars(depositStatusText($booking['deposit_status'] ?? 'unpaid')); ?>)</p>
                    <p><strong>ยอดที่ต้องชำระ:</strong> <?php echo number_format(($booking['total_price'] ?? 0) + ($booking['deposit_amount'] ?? 0)); ?> บาท</p>
                    <p><strong><?php echo currentLang() === 'en' ? 'Late Fee:' : 'ค่าปรับ:'; ?></strong> <?php echo number_format($booking['late_fee'] ?? 0); ?> บาท</p>
                    <p><strong><?php echo currentLang() === 'en' ? 'Payment Status:' : 'สถานะชำระเงิน:'; ?></strong> <?php echo htmlspecialchars($booking['payment_status'] ?? 'unpaid'); ?></p>
                    <p><strong><?php echo currentLang() === 'en' ? 'Payment Method:' : 'วิธีชำระเงิน:'; ?></strong> <?php echo htmlspecialchars(paymentMethodText($booking['payment_method'] ?? 'transfer')); ?></p>
                </div>
            </div>
            <div class="actions top-space">
                <?php if (($booking['payment_method'] ?? 'transfer') === 'store_pay'): ?>
                    <a class="btn" href="booking_guide.php"><?php echo currentLang() === 'en' ? 'View Pickup Documents' : 'ดูเอกสารที่ต้องเตรียม'; ?></a>
                <?php else: ?>
                    <a class="btn" href="upload_payment.php?id=<?php echo $booking['id']; ?>"><?php echo currentLang() === 'en' ? 'Pay / Upload Slip' : 'ชำระเงิน / แนบสลิป'; ?></a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</section>
<?php include 'includes/footer.php'; ?>
