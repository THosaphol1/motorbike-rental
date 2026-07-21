<?php
require_once 'includes/lang.php';
$is_en = currentLang() === 'en';
$page_title = ($is_en ? 'My Bookings' : 'การจองของฉัน') . ' | ' . ($is_en ? 'Motorbike Rental System' : 'ระบบเช่ามอเตอร์ไซค์');
require_once 'config/db.php';
require_once 'includes/image_helper.php';
require_once 'includes/user_auth.php';
require_once 'includes/payment_helper.php';
require_once 'includes/booking_ui.php';
require_once 'includes/cancellation_helper.php';

ensurePaymentMethodColumn($conn);
ensureDepositColumns($conn);
ensureCancellationTables($conn);
requireUserLogin();
$user = currentUser($conn);

$stmt = $conn->prepare(
    'SELECT bookings.*, bikes.name AS bike_name, bikes.color AS bike_color,
            bikes.license_plate, bikes.image_url,
            cr.id AS cancellation_id, cr.reason_code AS cancellation_reason_code,
            cr.reason_details AS cancellation_reason_details,
            cr.status AS cancellation_status, cr.requested_at AS cancellation_requested_at,
            cr.admin_note AS cancellation_admin_note,
            r.paid_amount AS refund_paid_amount,
            r.deduction_amount AS refund_deduction_amount,
            r.refund_amount, r.refund_method, r.refund_date, r.refund_proof
     FROM bookings
     JOIN bikes ON bookings.bike_id = bikes.id
     LEFT JOIN cancellation_requests cr ON cr.booking_id = bookings.id
     LEFT JOIN refunds r ON r.cancellation_request_id = cr.id
     WHERE bookings.account_id = ?
     ORDER BY bookings.created_at DESC'
);
$stmt->execute([$user['id']]);
$bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

$userFlash = $_SESSION['user_booking_flash'] ?? null;
unset($_SESSION['user_booking_flash']);
include 'includes/header.php';
?>
<section class="section my-bookings-page">
    <?php if ($userFlash): ?>
        <div class="admin-flash <?php echo htmlspecialchars($userFlash['type'] ?? 'success'); ?>">
            <strong><?php echo $is_en ? 'Updated' : 'ดำเนินการแล้ว'; ?></strong>
            <span><?php echo htmlspecialchars($userFlash['message'] ?? ''); ?></span>
        </div>
    <?php endif; ?>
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
                $cancellationStatus = $booking['cancellation_status'] ?? null;
                $hasActiveCancellation = in_array($cancellationStatus, ['requested', 'approved', 'refund_pending'], true);
                $canRequestCancellation = cancellationCanRequest($booking)
                    && (!$cancellationStatus || $cancellationStatus === 'rejected');
                ?>
                <article class="booking-history-card" id="booking-<?php echo (int) $booking['id']; ?>">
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

                        <?php if ($cancellationStatus): ?>
                            <?php
                            $cancellationFinal = in_array($cancellationStatus, ['cancelled_no_refund', 'refunded'], true);
                            $refundPaid = (float) ($booking['refund_paid_amount'] ?? 0);
                            $refundDeducted = (float) ($booking['refund_deduction_amount'] ?? 0);
                            $refundAmount = (float) ($booking['refund_amount'] ?? 0);
                            ?>
                            <div class="customer-cancellation-box status-<?php echo htmlspecialchars($cancellationStatus); ?>">
                                <div class="customer-cancellation-head">
                                    <div>
                                        <span><?php echo $is_en ? 'Cancellation' : 'การยกเลิก'; ?></span>
                                        <strong><?php echo htmlspecialchars(cancellationStatusText($cancellationStatus, $is_en ? 'en' : 'th')); ?></strong>
                                    </div>
                                    <span class="cancellation-status-dot"></span>
                                </div>
                                <p><b><?php echo $is_en ? 'Reason:' : 'เหตุผล:'; ?></b> <?php echo htmlspecialchars(cancellationReasonText($booking['cancellation_reason_code'] ?? '', $is_en ? 'en' : 'th')); ?></p>
                                <?php if (!empty($booking['cancellation_reason_details'])): ?><p><?php echo nl2br(htmlspecialchars($booking['cancellation_reason_details'])); ?></p><?php endif; ?>
                                <?php if (!empty($booking['cancellation_admin_note'])): ?><p class="cancellation-admin-note"><b><?php echo $is_en ? 'Shop note:' : 'หมายเหตุจากร้าน:'; ?></b> <?php echo nl2br(htmlspecialchars($booking['cancellation_admin_note'])); ?></p><?php endif; ?>
                                <?php if (in_array($cancellationStatus, ['refund_pending', 'refunded'], true)): ?>
                                    <div class="customer-refund-grid">
                                        <div><span><?php echo $is_en ? 'Paid' : 'ยอดที่ชำระ'; ?></span><strong><?php echo number_format($refundPaid, 2); ?> <?php echo $is_en ? 'THB' : 'บาท'; ?></strong></div>
                                        <div><span><?php echo $is_en ? 'Deducted' : 'ยอดหัก'; ?></span><strong><?php echo number_format($refundDeducted, 2); ?> <?php echo $is_en ? 'THB' : 'บาท'; ?></strong></div>
                                        <div><span><?php echo $is_en ? 'Refund' : 'ยอดคืน'; ?></span><strong><?php echo number_format($refundAmount, 2); ?> <?php echo $is_en ? 'THB' : 'บาท'; ?></strong></div>
                                    </div>
                                <?php endif; ?>
                                <?php if ($cancellationStatus === 'requested'): ?><small><?php echo $is_en ? 'The shop is reviewing your request and payment information.' : 'ร้านกำลังตรวจสอบคำขอและข้อมูลการชำระเงิน'; ?></small><?php endif; ?>
                                <?php if ($cancellationStatus === 'refund_pending'): ?><small><?php echo $is_en ? 'The cancellation is approved. Please wait for the refund.' : 'ร้านอนุมัติการยกเลิกแล้ว กรุณารอการคืนเงิน'; ?></small><?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <div class="booking-history-footer">
                            <span><?php echo $is_en ? 'Payment:' : 'ชำระเงิน:'; ?> <?php echo htmlspecialchars(paymentMethodText($payment_method)); ?></span>
                            <div class="row-actions">
                                <?php if (!$hasActiveCancellation && $payment_method === 'transfer' && in_array($payment_status, ['unpaid', 'rejected'], true) && $booking_status !== 'cancelled'): ?>
                                    <a class="btn small" href="booking_success.php?id=<?php echo (int) $booking['id']; ?>#payment-form"><?php echo $is_en ? 'Pay / upload slip' : 'ชำระเงิน / ส่งสลิป'; ?></a>
                                <?php elseif (!$hasActiveCancellation && $payment_status === 'submitted'): ?>
                                    <span class="btn small disabled"><?php echo $is_en ? 'Waiting for review' : 'รอตรวจสอบ'; ?></span>
                                <?php elseif (!$hasActiveCancellation && $payment_status === 'paid'): ?>
                                    <span class="btn small disabled"><?php echo $is_en ? 'Payment confirmed' : 'ชำระเงินแล้ว'; ?></span>
                                <?php endif; ?>
                                <?php if (!$hasActiveCancellation && !$cancellationStatus && in_array($booking_status, ['approved', 'completed'], true)): ?>
                                    <a class="btn small" href="booking_confirmation.php?id=<?php echo (int) $booking['id']; ?>"><?php echo $is_en ? 'Booking confirmation' : 'ใบยืนยันการจอง'; ?></a>
                                <?php endif; ?>
                                <?php if (in_array(($booking['deposit_status'] ?? ''), ['returned', 'deducted'], true)): ?>
                                    <a class="btn small secondary border" href="deposit_settlement.php?id=<?php echo (int) $booking['id']; ?>"><?php echo $is_en ? 'Deposit document' : 'ใบสรุปเงินมัดจำ'; ?></a>
                                <?php endif; ?>
                                <?php if ($canRequestCancellation): ?>
                                    <a class="btn small danger-soft" href="cancellation_request.php?id=<?php echo (int) $booking['id']; ?>"><?php echo $is_en ? 'Cancel booking' : 'ขอยกเลิกการจอง'; ?></a>
                                <?php endif; ?>
                                <?php if (in_array($cancellationStatus, ['cancelled_no_refund', 'refunded'], true)): ?>
                                    <a class="btn small secondary border" href="cancellation_document.php?id=<?php echo (int) $booking['id']; ?>"><?php echo $is_en ? 'Cancellation document' : 'ใบยืนยันการยกเลิก'; ?></a>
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
