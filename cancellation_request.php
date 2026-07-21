<?php
require_once __DIR__ . '/includes/lang.php';
$isEn = currentLang() === 'en';
$page_title = ($isEn ? 'Cancel booking' : 'ขอยกเลิกการจอง') . ' | MotoRent';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/includes/payment_helper.php';
require_once __DIR__ . '/includes/booking_ui.php';
require_once __DIR__ . '/includes/cancellation_helper.php';

ensurePaymentMethodColumn($conn);
ensureDepositColumns($conn);
ensureCancellationTables($conn);
requireUserLogin();

$user = currentUser($conn);
$bookingId = (int) ($_GET['id'] ?? $_POST['booking_id'] ?? 0);
$stmt = $conn->prepare(
    'SELECT bookings.*, bikes.name AS bike_name, bikes.brand AS bike_brand,
            bikes.color AS bike_color, bikes.license_plate, bikes.image_url
     FROM bookings
     JOIN bikes ON bikes.id = bookings.bike_id
     WHERE bookings.id = ? AND bookings.account_id = ? LIMIT 1'
);
$stmt->execute([$bookingId, (int) $user['id']]);
$booking = $stmt->fetch(PDO::FETCH_ASSOC);
$request = $booking ? cancellationRequestByBooking($conn, $bookingId) : null;
$error = '';

if (empty($_SESSION['cancel_csrf'])) {
    $_SESSION['cancel_csrf'] = bin2hex(random_bytes(24));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!$booking) {
            throw new RuntimeException($isEn ? 'Booking not found.' : 'ไม่พบรายการจอง');
        }
        if (!hash_equals((string) ($_SESSION['cancel_csrf'] ?? ''), (string) ($_POST['csrf_token'] ?? ''))) {
            throw new RuntimeException($isEn ? 'The form has expired. Please try again.' : 'แบบฟอร์มหมดอายุ กรุณาลองใหม่อีกครั้ง');
        }
        if (!cancellationCanRequest($booking)) {
            throw new RuntimeException($isEn
                ? 'This booking can no longer be cancelled through the website.'
                : 'รายการนี้ไม่สามารถส่งคำขอยกเลิกผ่านหน้าเว็บได้แล้ว');
        }
        if ($request && !in_array(($request['status'] ?? ''), ['rejected'], true)) {
            throw new RuntimeException($isEn ? 'A cancellation request already exists.' : 'รายการนี้มีคำขอยกเลิกอยู่แล้ว');
        }

        $reasonCode = (string) ($_POST['reason_code'] ?? '');
        $reasonDetails = trim((string) ($_POST['reason_details'] ?? ''));
        $options = cancellationReasonOptions($isEn ? 'en' : 'th');
        if (!isset($options[$reasonCode])) {
            throw new RuntimeException($isEn ? 'Please select a cancellation reason.' : 'กรุณาเลือกเหตุผลที่ขอยกเลิก');
        }
        if ($reasonCode === 'other' && $reasonDetails === '') {
            throw new RuntimeException($isEn ? 'Please provide more details.' : 'กรุณาระบุรายละเอียดเพิ่มเติม');
        }

        $requiresReview = cancellationNeedsAdminReview($booking);
        $newStatus = $requiresReview ? 'requested' : 'cancelled_no_refund';

        $conn->beginTransaction();
        if ($request) {
            $update = $conn->prepare(
                "UPDATE cancellation_requests
                 SET reason_code = ?, reason_details = ?, status = ?, requested_at = NOW(),
                     reviewed_by = NULL, reviewed_at = NULL, admin_note = NULL
                 WHERE id = ?"
            );
            $update->execute([$reasonCode, $reasonDetails, $newStatus, (int) $request['id']]);
        } else {
            $insert = $conn->prepare(
                'INSERT INTO cancellation_requests
                 (booking_id, account_id, reason_code, reason_details, status, requested_at)
                 VALUES (?, ?, ?, ?, ?, NOW())'
            );
            $insert->execute([$bookingId, (int) $user['id'], $reasonCode, $reasonDetails, $newStatus]);
        }

        if (!$requiresReview) {
            $updateBooking = $conn->prepare("UPDATE bookings SET booking_status = 'cancelled' WHERE id = ?");
            $updateBooking->execute([$bookingId]);
            cancellationSetBikeAvailable($conn, $bookingId);
        }
        $conn->commit();

        $_SESSION['user_booking_flash'] = [
            'type' => 'success',
            'message' => $requiresReview
                ? ($isEn ? 'Cancellation request submitted. The shop will review the payment and refund.' : 'ส่งคำขอยกเลิกแล้ว ร้านจะตรวจสอบยอดชำระและยอดคืนเงิน')
                : ($isEn ? 'Booking cancelled successfully. No refund is required.' : 'ยกเลิกรายการจองเรียบร้อยแล้ว เนื่องจากยังไม่มีการชำระเงิน'),
        ];
        header('Location: my_bookings.php#booking-' . $bookingId);
        exit;
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        $error = $e->getMessage();
    }
}

$paidAmount = $booking ? cancellationPaidAmount($booking) : 0;
$requiresReview = $booking ? cancellationNeedsAdminReview($booking) : false;
$canRequest = $booking ? cancellationCanRequest($booking) : false;
$reasonOptions = cancellationReasonOptions($isEn ? 'en' : 'th');
include __DIR__ . '/includes/header.php';
?>
<section class="section cancellation-request-page">
    <div class="cancellation-page-head">
        <div>
            <span class="eyebrow"><?php echo $isEn ? 'Cancellation request' : 'คำขอยกเลิก'; ?></span>
            <h1><?php echo $isEn ? 'Cancel your booking' : 'ขอยกเลิกการจอง'; ?></h1>
            <p><?php echo $isEn
                ? 'Tell the shop why you need to cancel. Your booking history will be kept as evidence.'
                : 'แจ้งเหตุผลให้ร้านตรวจสอบ ระบบจะเก็บประวัติรายการไว้เป็นหลักฐานและจะไม่ลบการจองทิ้ง'; ?></p>
        </div>
        <a class="btn secondary border" href="my_bookings.php"><?php echo $isEn ? 'Back to my bookings' : 'กลับไปการจองของฉัน'; ?></a>
    </div>

    <?php if ($error): ?><div class="alert error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <?php if (!$booking): ?>
        <div class="booking-empty-state"><h2><?php echo $isEn ? 'Booking not found' : 'ไม่พบรายการจอง'; ?></h2><a class="btn" href="my_bookings.php"><?php echo $isEn ? 'Go back' : 'ย้อนกลับ'; ?></a></div>
    <?php else: ?>
        <div class="cancellation-layout">
            <aside class="cancellation-booking-card">
                <span class="booking-code-pill"><?php echo htmlspecialchars(bookingReference((int) $booking['id'])); ?></span>
                <h2><?php echo htmlspecialchars($booking['bike_name']); ?></h2>
                <p><?php echo htmlspecialchars(($booking['bike_color'] ?: '-') . ' · ' . ($booking['license_plate'] ?: '-')); ?></p>
                <dl>
                    <div><dt><?php echo $isEn ? 'Pickup' : 'วันรับรถ'; ?></dt><dd><?php echo htmlspecialchars(formatBookingDate($booking['start_date'])); ?></dd></div>
                    <div><dt><?php echo $isEn ? 'Return' : 'วันคืนรถ'; ?></dt><dd><?php echo htmlspecialchars(formatBookingDate($booking['end_date'])); ?></dd></div>
                    <div><dt><?php echo $isEn ? 'Rental fee' : 'ค่าเช่า'; ?></dt><dd><?php echo number_format((float) $booking['total_price'], 2); ?> <?php echo $isEn ? 'THB' : 'บาท'; ?></dd></div>
                    <div><dt><?php echo $isEn ? 'Deposit' : 'เงินมัดจำ'; ?></dt><dd><?php echo number_format((float) ($booking['deposit_amount'] ?? 0), 2); ?> <?php echo $isEn ? 'THB' : 'บาท'; ?></dd></div>
                    <div class="cancellation-paid-row"><dt><?php echo $isEn ? 'Amount requiring review' : 'ยอดที่ต้องตรวจสอบ'; ?></dt><dd><?php echo number_format($paidAmount, 2); ?> <?php echo $isEn ? 'THB' : 'บาท'; ?></dd></div>
                </dl>
            </aside>

            <div class="cancellation-form-card">
                <?php if ($request && !in_array(($request['status'] ?? ''), ['rejected'], true)): ?>
                    <div class="cancellation-existing-state status-<?php echo htmlspecialchars($request['status']); ?>">
                        <span class="cancellation-state-icon">✓</span>
                        <h2><?php echo htmlspecialchars(cancellationStatusText($request['status'], $isEn ? 'en' : 'th')); ?></h2>
                        <p><?php echo $isEn ? 'You can follow the latest progress from My Bookings.' : 'ติดตามความคืบหน้าล่าสุดได้จากหน้า “การจองของฉัน”'; ?></p>
                        <a class="btn" href="my_bookings.php#booking-<?php echo (int) $booking['id']; ?>"><?php echo $isEn ? 'View status' : 'ดูสถานะ'; ?></a>
                    </div>
                <?php elseif (!$canRequest): ?>
                    <div class="cancellation-existing-state status-rejected">
                        <span class="cancellation-state-icon">!</span>
                        <h2><?php echo $isEn ? 'Online cancellation is unavailable' : 'ไม่สามารถยกเลิกผ่านหน้าเว็บได้'; ?></h2>
                        <p><?php echo $isEn ? 'Please contact the shop directly for assistance.' : 'กรุณาติดต่อร้านโดยตรงเพื่อให้เจ้าหน้าที่ตรวจสอบรายการ'; ?></p>
                        <a class="btn" href="contact.php"><?php echo $isEn ? 'Contact the shop' : 'ติดต่อร้าน'; ?></a>
                    </div>
                <?php else: ?>
                    <?php if ($request && ($request['status'] ?? '') === 'rejected'): ?>
                        <div class="cancellation-rejected-note">
                            <strong><?php echo $isEn ? 'Previous request was rejected' : 'คำขอก่อนหน้าไม่ได้รับอนุมัติ'; ?></strong>
                            <p><?php echo htmlspecialchars($request['admin_note'] ?: ($isEn ? 'Please review the details and submit again.' : 'กรุณาตรวจสอบรายละเอียดแล้วส่งคำขอใหม่')); ?></p>
                        </div>
                    <?php endif; ?>

                    <div class="cancellation-review-note <?php echo $requiresReview ? 'needs-review' : 'instant-cancel'; ?>">
                        <strong><?php echo $requiresReview
                            ? ($isEn ? 'Admin review required' : 'ต้องรอร้านตรวจสอบ')
                            : ($isEn ? 'Cancellation will be immediate' : 'ยกเลิกได้ทันที'); ?></strong>
                        <p><?php echo $requiresReview
                            ? ($isEn ? 'Because payment evidence or a paid amount exists, the shop must verify the refund before completing the cancellation.' : 'เนื่องจากมีการชำระเงินหรือส่งหลักฐานแล้ว ร้านต้องตรวจสอบยอดคืนก่อนดำเนินการให้เสร็จ')
                            : ($isEn ? 'No payment has been recorded, so the booking will be cancelled immediately after confirmation.' : 'ระบบยังไม่พบยอดชำระ จึงยกเลิกได้ทันทีหลังยืนยันคำขอ'); ?></p>
                    </div>

                    <form method="post" class="cancellation-request-form" accept-charset="UTF-8">
                        <input type="hidden" name="booking_id" value="<?php echo (int) $booking['id']; ?>">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['cancel_csrf']); ?>">

                        <label for="reason_code"><?php echo $isEn ? 'Reason for cancellation' : 'เหตุผลที่ขอยกเลิก'; ?> <span class="required-mark"><?php echo $isEn ? 'Required' : 'จำเป็น'; ?></span></label>
                        <select id="reason_code" name="reason_code" required>
                            <option value=""><?php echo $isEn ? 'Select a reason' : 'เลือกเหตุผล'; ?></option>
                            <?php foreach ($reasonOptions as $code => $label): ?>
                                <option value="<?php echo htmlspecialchars($code); ?>"><?php echo htmlspecialchars($label); ?></option>
                            <?php endforeach; ?>
                        </select>

                        <label for="reason_details"><?php echo $isEn ? 'Additional details' : 'รายละเอียดเพิ่มเติม'; ?></label>
                        <textarea id="reason_details" name="reason_details" rows="5" placeholder="<?php echo $isEn ? 'Add any information the shop should know' : 'แจ้งข้อมูลที่ต้องการให้ร้านทราบ เช่น ต้องการเลื่อนวันแทนการคืนเงิน'; ?>"></textarea>

                        <label class="cancellation-confirm-check">
                            <input type="checkbox" required>
                            <span><?php echo $isEn
                                ? 'I confirm that I want to cancel this booking and understand that any refund is subject to shop review.'
                                : 'ฉันยืนยันว่าต้องการยกเลิกรายการนี้ และเข้าใจว่ายอดคืนเงินต้องผ่านการตรวจสอบจากร้าน'; ?></span>
                        </label>

                        <button class="btn danger full-width cancellation-submit-button" type="submit" onclick="return confirm('<?php echo $isEn ? 'Submit this cancellation request?' : 'ยืนยันส่งคำขอยกเลิกรายการนี้?'; ?>')">
                            <?php echo $requiresReview
                                ? ($isEn ? 'Submit cancellation request' : 'ส่งคำขอยกเลิกให้ร้านตรวจสอบ')
                                : ($isEn ? 'Confirm cancellation' : 'ยืนยันยกเลิกการจอง'); ?>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
