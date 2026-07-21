<?php
require_once 'includes/lang.php';
$is_en = currentLang() === 'en';
$page_title = ($is_en ? 'My Bookings' : 'การจองของฉัน') . ' | ' . ($is_en ? 'Motorbike Rental System' : 'ระบบเช่ามอเตอร์ไซค์');
require_once 'config/db.php';
require_once 'includes/image_helper.php';
require_once 'includes/user_auth.php';
require_once 'includes/payment_helper.php';
require_once 'includes/booking_ui.php';

ensurePaymentMethodColumn($conn);
ensureDepositColumns($conn);
requireUserLogin();
$user = currentUser($conn);

$stmt = $conn->prepare(
    'SELECT bookings.*, bikes.name AS bike_name, bikes.color AS bike_color,
            bikes.license_plate, bikes.image_url
     FROM bookings
     JOIN bikes ON bookings.bike_id = bikes.id
     WHERE bookings.account_id = ?
     ORDER BY bookings.created_at DESC'
);
$stmt->execute([$user['id']]);
$bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

include 'includes/header.php';
?>
<section class="section my-bookings-page">
    <div class="easy-booking-head">
        <div>
            <span class="eyebrow"><?php echo $is_en ? 'Booking history' : 'รายการของคุณ'; ?></span>
            <h1><?php echo $is_en ? 'My bookings' : 'การจองของฉัน'; ?></h1>
            <p><?php echo $is_en
                ? 'Check payment, confirmation and pickup status in one place.'
                : 'ตรวจสอบสถานะการจอง การชำระเงิน และขั้นตอนที่ต้องทำต่อได้ในหน้าเดียว'; ?></p>
        </div>
        <a class="btn" href="bikes.php"><?php echo $is_en ? 'Book another bike' : 'จองรถเพิ่ม'; ?></a>
    </div>

    <?php if (count($bookings) === 0): ?>
        <div class="booking-empty-state">
            <div class="booking-empty-icon">＋</div>
            <h2><?php echo $is_en ? 'You do not have a booking yet' : 'คุณยังไม่มีรายการจอง'; ?></h2>
            <p><?php echo $is_en ? 'Choose a bike and complete the easy booking form to get started.' : 'เลือกรถที่ต้องการ แล้วทำตามขั้นตอนจองแบบง่ายเพื่อเริ่มใช้งาน'; ?></p>
            <a class="btn" href="bikes.php"><?php echo $is_en ? 'Choose a motorbike' : 'เลือกรถมอเตอร์ไซค์'; ?></a>
        </div>
    <?php else: ?>
        <div class="booking-history-summary">
            <div><strong><?php echo count($bookings); ?></strong><span><?php echo $is_en ? 'total bookings' : 'รายการทั้งหมด'; ?></span></div>
            <div><strong><?php echo count(array_filter($bookings, fn($item) => ($item['booking_status'] ?? '') === 'approved')); ?></strong><span><?php echo $is_en ? 'confirmed' : 'ยืนยันแล้ว'; ?></span></div>
            <div><strong><?php echo count(array_filter($bookings, fn($item) => ($item['payment_status'] ?? '') === 'submitted')); ?></strong><span><?php echo $is_en ? 'awaiting slip review' : 'รอตรวจสลิป'; ?></span></div>
        </div>

        <div class="booking-history-list">
            <?php foreach ($bookings as $booking): ?>
                <?php
                $payment_status = $booking['payment_status'] ?? 'unpaid';
                $booking_status = $booking['booking_status'] ?? 'pending';
                $payment_method = $booking['payment_method'] ?? 'transfer';
                $days = bookingRentalDays($booking['start_date'], $booking['end_date']);
                $amount = (float) ($booking['total_price'] ?? 0) + (float) ($booking['deposit_amount'] ?? 0);
                ?>
                <article class="booking-history-card">
                    <div class="booking-history-image">
                        <img src="<?php echo htmlspecialchars(bikeImageUrl($booking['image_url'] ?? '')); ?>" alt="<?php echo htmlspecialchars($booking['bike_name']); ?>" onerror="this.onerror=null;this.src='assets/img/bike-placeholder.svg';">
                        <span class="booking-code-pill"><?php echo htmlspecialchars(bookingReference((int) $booking['id'])); ?></span>
                    </div>

                    <div class="booking-history-content">
                        <div class="booking-history-head">
                            <div>
                                <h2><?php echo htmlspecialchars($booking['bike_name']); ?></h2>
                                <p><?php echo htmlspecialchars(($booking['bike_color'] ?: '-') . ' · ' . $booking['license_plate']); ?></p>
                            </div>
                            <div class="booking-status-pair">
                                <span class="badge <?php echo htmlspecialchars($booking_status); ?>"><?php echo htmlspecialchars(bookingStatusText($booking_status)); ?></span>
                                <span class="badge <?php echo htmlspecialchars($payment_status); ?>"><?php echo htmlspecialchars(paymentStatusText($payment_status)); ?></span>
                            </div>
                        </div>

                        <div class="booking-history-details">
                            <div><span><?php echo $is_en ? 'Pickup' : 'รับรถ'; ?></span><strong><?php echo htmlspecialchars(formatBookingDate($booking['start_date'])); ?></strong></div>
                            <div><span><?php echo $is_en ? 'Return' : 'คืนรถ'; ?></span><strong><?php echo htmlspecialchars(formatBookingDate($booking['end_date'])); ?></strong></div>
                            <div><span><?php echo $is_en ? 'Rental period' : 'ระยะเวลา'; ?></span><strong><?php echo $days; ?> <?php echo $is_en ? ($days === 1 ? 'day' : 'days') : 'วัน'; ?></strong></div>
                            <div><span><?php echo $is_en ? 'Amount to pay' : 'ยอดที่ต้องชำระ'; ?></span><strong><?php echo number_format($amount); ?> <?php echo $is_en ? 'THB' : 'บาท'; ?></strong></div>
                        </div>

                        <div class="booking-next-action">
                            <span class="booking-next-icon"><?php echo $payment_status === 'paid' ? '✓' : ($payment_status === 'submitted' ? '⌛' : '→'); ?></span>
                            <div><strong><?php echo $is_en ? 'What to do next' : 'ขั้นตอนต่อไป'; ?></strong><p><?php echo htmlspecialchars(bookingNextStepText($booking)); ?></p></div>
                        </div>

                        <?php if (in_array(($booking['deposit_status'] ?? ''), ['returned', 'deducted'], true)): ?>
                            <?php
                            $customerDeposit = (float) ($booking['deposit_amount'] ?? 0);
                            $customerDeducted = ($booking['deposit_status'] ?? '') === 'deducted' ? (float) ($booking['deposit_deducted_amount'] ?? 0) : 0;
                            $customerRefund = max(0, $customerDeposit - $customerDeducted);
                            ?>
                            <div class="customer-deposit-summary">
                                <strong><?php echo $is_en ? 'Deposit settlement' : 'สรุปเงินมัดจำ'; ?></strong>
                                <div><span><?php echo $is_en ? 'Deposit' : 'เงินมัดจำ'; ?></span><b><?php echo number_format($customerDeposit, 2); ?> <?php echo $is_en ? 'THB' : 'บาท'; ?></b></div>
                                <div><span><?php echo $is_en ? 'Deducted' : 'ยอดหัก'; ?></span><b><?php echo number_format($customerDeducted, 2); ?> <?php echo $is_en ? 'THB' : 'บาท'; ?></b></div>
                                <div><span><?php echo $is_en ? 'Refunded' : 'ยอดคืน'; ?></span><b><?php echo number_format($customerRefund, 2); ?> <?php echo $is_en ? 'THB' : 'บาท'; ?></b></div>
                            </div>
                        <?php endif; ?>

                        <div class="booking-history-footer">
                            <span><?php echo $is_en ? 'Payment:' : 'ชำระเงิน:'; ?> <?php echo htmlspecialchars(paymentMethodText($payment_method)); ?></span>
                            <div class="row-actions">
                                <?php if ($payment_method === 'transfer' && in_array($payment_status, ['unpaid', 'rejected'], true) && $booking_status !== 'cancelled'): ?>
                                    <a class="btn small" href="booking_success.php?id=<?php echo (int) $booking['id']; ?>#payment-form"><?php echo $is_en ? 'Pay / upload slip' : 'ชำระเงิน / ส่งสลิป'; ?></a>
                                <?php elseif ($payment_status === 'submitted'): ?>
                                    <span class="btn small disabled"><?php echo $is_en ? 'Waiting for review' : 'รอตรวจสอบ'; ?></span>
                                <?php elseif ($payment_status === 'paid'): ?>
                                    <span class="btn small disabled"><?php echo $is_en ? 'Payment confirmed' : 'ชำระเงินแล้ว'; ?></span>
                                <?php endif; ?>
                                <?php if (in_array($booking_status, ['approved', 'completed'], true)): ?>
                                    <a class="btn small" href="booking_confirmation.php?id=<?php echo (int) $booking['id']; ?>"><?php echo $is_en ? 'Booking confirmation' : 'ใบยืนยันการจอง'; ?></a>
                                <?php endif; ?>
                                <?php if (in_array(($booking['deposit_status'] ?? ''), ['returned', 'deducted'], true)): ?>
                                    <a class="btn small secondary border" href="deposit_settlement.php?id=<?php echo (int) $booking['id']; ?>"><?php echo $is_en ? 'Deposit document' : 'ใบสรุปเงินมัดจำ'; ?></a>
                                <?php endif; ?>
                                <a class="btn small secondary border" href="booking_success.php?id=<?php echo (int) $booking['id']; ?>"><?php echo $is_en ? 'View details' : 'ดูรายละเอียด'; ?></a>
                            </div>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php include 'includes/footer.php'; ?>
