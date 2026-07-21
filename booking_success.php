<?php
require_once 'includes/lang.php';
$is_en = currentLang() === 'en';
$page_title = ($is_en ? 'Booking Complete' : 'จองรถสำเร็จ') . ' | ' . ($is_en ? 'Motorbike Rental System' : 'ระบบเช่ามอเตอร์ไซค์');
require_once 'config/db.php';
require_once 'includes/payment_helper.php';
require_once 'includes/booking_ui.php';
require_once 'includes/image_helper.php';
require_once 'includes/user_auth.php';
require_once 'includes/settings.php';
require_once 'includes/cancellation_helper.php';

ensurePaymentMethodColumn($conn);
ensureDepositColumns($conn);
ensureCancellationTables($conn);
requireUserLogin();

$settings = getSettings($conn);
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$stmt = $conn->prepare(
    'SELECT bookings.*, bikes.name AS bike_name, bikes.brand AS bike_brand, bikes.color AS bike_color,
            bikes.license_plate, bikes.price_per_day, bikes.image_url,
            cr.status AS cancellation_status, cr.admin_note AS cancellation_admin_note
     FROM bookings
     JOIN bikes ON bookings.bike_id = bikes.id
     LEFT JOIN cancellation_requests cr ON cr.booking_id = bookings.id
     WHERE bookings.id = ? AND bookings.account_id = ?
     LIMIT 1'
);
$stmt->execute([$id, $_SESSION['account_id']]);
$booking = $stmt->fetch(PDO::FETCH_ASSOC);

include 'includes/header.php';
?>
<section class="section booking-success-page">
    <?php if ($booking): ?>
        <?php
        $booking_code = bookingReference((int) $booking['id']);
        $rental_days = bookingRentalDays($booking['start_date'], $booking['end_date']);
        $rental_fee = (float) ($booking['total_price'] ?? 0);
        $deposit = (float) ($booking['deposit_amount'] ?? 0);
        $amount_to_pay = $rental_fee + $deposit;
        $payment_method = $booking['payment_method'] ?? 'transfer';
        $payment_status = $booking['payment_status'] ?? 'unpaid';
        $booking_status = $booking['booking_status'] ?? 'pending';
        $cancellation_status = $booking['cancellation_status'] ?? null;
        $has_cancellation = in_array($cancellation_status, ['requested', 'approved', 'refund_pending', 'refunded', 'cancelled_no_refund'], true);
        $can_cancel_booking = cancellationCanRequest($booking) && (!$cancellation_status || $cancellation_status === 'rejected');
        $display_note = trim((string) ($booking['note'] ?? ''));
        $display_note = preg_replace('/^\[[^\]]+\]\s*/u', '', $display_note) ?? $display_note;
        ?>

        <ol class="booking-progress booking-progress-complete" aria-label="<?php echo $is_en ? 'Booking progress' : 'ขั้นตอนการจอง'; ?>">
            <?php
            $success_steps = $is_en
                ? [['Bike & dates', 'Selected'], ['Your details', 'Completed'], ['Review', 'Confirmed'], ['Complete', 'Booking number ready']]
                : [['รถและวันที่', 'เลือกแล้ว'], ['ข้อมูลผู้จอง', 'เรียบร้อย'], ['ตรวจสอบ', 'ยืนยันแล้ว'], ['สำเร็จ', 'ได้รับเลขที่การจอง']];
            ?>
            <?php foreach ($success_steps as $index => $step): ?>
                <li class="booking-progress-item done <?php echo $index === 3 ? 'active' : ''; ?>">
                    <span class="booking-progress-number"><?php echo $index < 3 ? '✓' : '4'; ?></span>
                    <span><strong><?php echo htmlspecialchars($step[0]); ?></strong><small><?php echo htmlspecialchars($step[1]); ?></small></span>
                </li>
            <?php endforeach; ?>
        </ol>

        <div class="booking-success-hero">
            <div class="success-checkmark">✓</div>
            <div class="success-hero-copy">
                <span class="eyebrow"><?php echo $is_en ? 'Booking saved' : 'บันทึกการจองแล้ว'; ?></span>
                <h1><?php echo $is_en ? 'Your booking is complete' : 'จองรถสำเร็จแล้ว'; ?></h1>
                <p><?php echo htmlspecialchars(bookingNextStepText($booking)); ?></p>
            </div>
            <div class="booking-code-card">
                <span><?php echo $is_en ? 'Booking number' : 'เลขที่การจอง'; ?></span>
                <strong><?php echo htmlspecialchars($booking_code); ?></strong>
                <small><?php echo $is_en ? 'Keep this number for reference.' : 'เก็บเลขนี้ไว้สำหรับตรวจสอบสถานะ'; ?></small>
            </div>
        </div>

        <div class="success-status-strip">
            <div>
                <span><?php echo $is_en ? 'Booking status' : 'สถานะการจอง'; ?></span>
                <strong><span class="badge <?php echo htmlspecialchars($booking_status); ?>"><?php echo htmlspecialchars(bookingStatusText($booking_status)); ?></span></strong>
            </div>
            <div>
                <span><?php echo $is_en ? 'Payment status' : 'สถานะชำระเงิน'; ?></span>
                <strong><span class="badge <?php echo htmlspecialchars($payment_status); ?>"><?php echo htmlspecialchars(paymentStatusText($payment_status)); ?></span></strong>
            </div>
            <div>
                <span><?php echo $is_en ? 'Payment method' : 'วิธีชำระเงิน'; ?></span>
                <strong><?php echo htmlspecialchars(paymentMethodText($payment_method)); ?></strong>
            </div>
        </div>

        <?php if ($cancellation_status): ?>
            <div class="customer-cancellation-box status-<?php echo htmlspecialchars($cancellation_status); ?> booking-success-cancellation-box">
                <div class="customer-cancellation-head">
                    <div><span><?php echo $is_en ? 'Cancellation' : 'การยกเลิก'; ?></span><strong><?php echo htmlspecialchars(cancellationStatusText($cancellation_status, $is_en ? 'en' : 'th')); ?></strong></div>
                    <span class="cancellation-status-dot"></span>
                </div>
                <?php if (!empty($booking['cancellation_admin_note'])): ?><p><b><?php echo $is_en ? 'Shop note:' : 'หมายเหตุจากร้าน:'; ?></b> <?php echo nl2br(htmlspecialchars($booking['cancellation_admin_note'])); ?></p><?php endif; ?>
                <a class="btn small secondary border" href="my_bookings.php#booking-<?php echo (int) $booking['id']; ?>"><?php echo $is_en ? 'View cancellation status' : 'ดูสถานะการยกเลิก'; ?></a>
            </div>
        <?php endif; ?>

        <div class="booking-success-layout">
            <div class="booking-success-main">
                <div class="success-detail-card">
                    <div class="success-card-head">
                        <div>
                            <span class="step-kicker"><?php echo $is_en ? 'Booking summary' : 'สรุปรายการจอง'; ?></span>
                            <h2><?php echo $is_en ? 'Please check your booking details' : 'รายละเอียดการจองของคุณ'; ?></h2>
                        </div>
                        <a class="btn small secondary border" href="my_bookings.php"><?php echo $is_en ? 'My bookings' : 'การจองของฉัน'; ?></a>
                    </div>

                    <div class="success-bike-row">
                        <img src="<?php echo htmlspecialchars(bikeImageUrl($booking['image_url'] ?? '')); ?>" alt="<?php echo htmlspecialchars($booking['bike_name']); ?>" onerror="this.onerror=null;this.src='assets/img/bike-placeholder.svg';">
                        <div>
                            <strong><?php echo htmlspecialchars($booking['bike_name']); ?></strong>
                            <span><?php echo htmlspecialchars(($booking['bike_color'] ?: '-') . ' · ' . $booking['license_plate']); ?></span>
                            <small><?php echo number_format((float) $booking['price_per_day']); ?> <?php echo $is_en ? 'THB/day' : 'บาท/วัน'; ?></small>
                        </div>
                    </div>

                    <div class="success-detail-grid">
                        <div><span><?php echo $is_en ? 'Pickup date' : 'วันที่รับรถ'; ?></span><strong><?php echo htmlspecialchars(formatBookingDate($booking['start_date'])); ?></strong></div>
                        <div><span><?php echo $is_en ? 'Return date' : 'วันที่คืนรถ'; ?></span><strong><?php echo htmlspecialchars(formatBookingDate($booking['end_date'])); ?></strong></div>
                        <div><span><?php echo $is_en ? 'Rental period' : 'ระยะเวลาเช่า'; ?></span><strong><?php echo $rental_days; ?> <?php echo $is_en ? ($rental_days === 1 ? 'day' : 'days') : 'วัน'; ?></strong></div>
                        <div><span><?php echo $is_en ? 'Renter' : 'ชื่อผู้จอง'; ?></span><strong><?php echo htmlspecialchars($booking['customer_name']); ?></strong></div>
                        <div><span><?php echo $is_en ? 'Phone number' : 'เบอร์โทรศัพท์'; ?></span><strong><?php echo htmlspecialchars($booking['customer_phone']); ?></strong></div>
                        <div><span><?php echo $is_en ? 'Document number' : 'เลขเอกสาร'; ?></span><strong><?php echo htmlspecialchars($booking['id_card']); ?></strong></div>
                    </div>

                    <?php if ($display_note !== ''): ?>
                        <div class="success-note-box"><strong><?php echo $is_en ? 'Additional request' : 'คำขอเพิ่มเติม'; ?></strong><p><?php echo nl2br(htmlspecialchars($display_note)); ?></p></div>
                    <?php endif; ?>
                </div>

                <?php if (!$has_cancellation && $payment_method === 'transfer' && !in_array($payment_status, ['paid', 'submitted'], true)): ?>
                    <section class="easy-payment-section" id="payment-form">
                        <div class="easy-payment-head">
                            <span class="step-kicker"><?php echo $is_en ? 'Next step' : 'ขั้นตอนถัดไป'; ?></span>
                            <h2><?php echo $is_en ? 'Pay and upload your slip' : 'ชำระเงินและอัปโหลดสลิป'; ?></h2>
                            <p><?php echo $is_en
                                ? 'Transfer the exact amount below, then upload a clear slip image.'
                                : 'โอนเงินตามยอดด้านล่าง แล้วอัปโหลดรูปสลิปที่เห็นข้อมูลชัดเจน'; ?></p>
                        </div>

                        <div class="payment-instruction-grid">
                            <div class="payment-account-card">
                                <span><?php echo $is_en ? 'Amount to transfer' : 'ยอดที่ต้องโอน'; ?></span>
                                <strong class="payment-big-amount"><?php echo number_format($amount_to_pay); ?> <?php echo $is_en ? 'THB' : 'บาท'; ?></strong>
                                <dl>
                                    <div><dt><?php echo $is_en ? 'Bank' : 'ธนาคาร'; ?></dt><dd><?php echo htmlspecialchars($settings['bank_name'] ?? '-'); ?></dd></div>
                                    <div><dt><?php echo $is_en ? 'Account name' : 'ชื่อบัญชี'; ?></dt><dd><?php echo htmlspecialchars($settings['bank_account_name'] ?? '-'); ?></dd></div>
                                    <div><dt><?php echo $is_en ? 'Account number' : 'เลขบัญชี'; ?></dt><dd><?php echo htmlspecialchars($settings['bank_account_number'] ?? '-'); ?></dd></div>
                                </dl>
                                <?php if (!empty($settings['payment_qr_url'])): ?>
                                    <img class="easy-payment-qr" src="<?php echo htmlspecialchars($settings['payment_qr_url']); ?>" alt="QR Code">
                                <?php endif; ?>
                            </div>

                            <form class="payment-upload-card" method="post" enctype="multipart/form-data" action="upload_payment.php" accept-charset="UTF-8">
                                <input type="hidden" name="booking_id" value="<?php echo (int) $booking['id']; ?>">
                                <label class="slip-drop-zone" for="payment_slip">
                                    <input type="file" id="payment_slip" name="payment_slip" accept="image/png,image/jpeg,image/webp" required>
                                    <span class="slip-upload-icon">＋</span>
                                    <strong><?php echo $is_en ? 'Choose payment slip' : 'เลือกรูปสลิปการชำระเงิน'; ?></strong>
                                    <small><?php echo $is_en ? 'JPG, PNG or WEBP · clear and readable' : 'รองรับ JPG, PNG หรือ WEBP · รูปต้องชัดเจน'; ?></small>
                                    <img id="slip_preview" alt="<?php echo $is_en ? 'Slip preview' : 'ตัวอย่างสลิป'; ?>">
                                </label>
                                <div class="field">
                                    <label for="payment_note"><?php echo $is_en ? 'Payment note (optional)' : 'หมายเหตุการชำระเงิน (ไม่บังคับ)'; ?></label>
                                    <textarea id="payment_note" name="payment_note" placeholder="<?php echo $is_en ? 'Example: transferred at 14:30' : 'ตัวอย่าง: โอนเวลา 14:30 น.'; ?>"></textarea>
                                </div>
                                <button class="btn payment-submit-wide" type="submit"><?php echo $is_en ? 'Submit payment slip' : 'ส่งสลิปชำระเงิน'; ?></button>
                            </form>
                        </div>
                    </section>
                <?php elseif (!$has_cancellation && $payment_method === 'store_pay'): ?>
                    <div class="next-step-card store-pay-card">
                        <span class="next-step-icon">฿</span>
                        <div>
                            <strong><?php echo $is_en ? 'Pay at the shop' : 'ชำระเงินที่หน้าร้าน'; ?></strong>
                            <p><?php echo $is_en
                                ? 'Bring your original ID/passport, motorcycle driving licence and booking number on the pickup date.'
                                : 'ในวันรับรถ กรุณานำบัตรประชาชนหรือ Passport ตัวจริง ใบขับขี่รถจักรยานยนต์ และเลขที่การจองมาแสดง'; ?></p>
                        </div>
                        <a class="btn secondary border" href="booking_guide.php"><?php echo $is_en ? 'View pickup guide' : 'ดูคู่มือรับรถ'; ?></a>
                    </div>
                <?php elseif (!$has_cancellation && $payment_status === 'submitted'): ?>
                    <div class="next-step-card submitted-card">
                        <span class="next-step-icon">⌛</span>
                        <div><strong><?php echo $is_en ? 'Slip submitted successfully' : 'ส่งสลิปเรียบร้อยแล้ว'; ?></strong><p><?php echo htmlspecialchars(bookingNextStepText($booking)); ?></p></div>
                        <a class="btn secondary border" href="my_bookings.php"><?php echo $is_en ? 'Check status' : 'ตรวจสอบสถานะ'; ?></a>
                    </div>
                <?php elseif (!$has_cancellation && $payment_status === 'paid'): ?>
                    <div class="next-step-card paid-card">
                        <span class="next-step-icon">✓</span>
                        <div><strong><?php echo $is_en ? 'Payment confirmed' : 'ยืนยันการชำระเงินแล้ว'; ?></strong><p><?php echo htmlspecialchars(bookingNextStepText($booking)); ?></p></div>
                        <a class="btn secondary border" href="booking_guide.php"><?php echo $is_en ? 'Prepare for pickup' : 'เตรียมตัวรับรถ'; ?></a>
                    </div>
                <?php endif; ?>
            </div>

            <aside class="success-price-sidebar">
                <span class="step-kicker"><?php echo $is_en ? 'Payment summary' : 'สรุปยอดเงิน'; ?></span>
                <h3><?php echo $is_en ? 'Booking total' : 'ยอดรวมการจอง'; ?></h3>
                <div class="success-price-list">
                    <div><span><?php echo $is_en ? 'Rental fee' : 'ค่าเช่ารถ'; ?></span><strong><?php echo number_format($rental_fee); ?> <?php echo $is_en ? 'THB' : 'บาท'; ?></strong></div>
                    <div><span><?php echo $is_en ? 'Refundable deposit' : 'เงินมัดจำ'; ?></span><strong><?php echo number_format($deposit); ?> <?php echo $is_en ? 'THB' : 'บาท'; ?></strong></div>
                    <div class="success-grand-total"><span><?php echo $is_en ? 'Amount to pay' : 'ยอดที่ต้องชำระ'; ?></span><strong><?php echo number_format($amount_to_pay); ?> <?php echo $is_en ? 'THB' : 'บาท'; ?></strong></div>
                </div>
                <p><?php echo $is_en
                    ? 'The deposit is returned after the motorcycle is returned, subject to the shop terms.'
                    : 'เงินมัดจำจะคืนให้หลังคืนรถ หากไม่มีค่าปรับหรือความเสียหายตามเงื่อนไขร้าน'; ?></p>
                <div class="success-sidebar-actions">
                    <?php if (in_array($booking_status, ['approved', 'completed'], true)): ?>
                        <a class="btn" href="booking_confirmation.php?id=<?php echo (int) $booking['id']; ?>"><?php echo $is_en ? 'Open booking confirmation' : 'เปิดใบยืนยันการจอง'; ?></a>
                    <?php endif; ?>
                    <?php if ($can_cancel_booking): ?>
                        <a class="btn danger-soft" href="cancellation_request.php?id=<?php echo (int) $booking['id']; ?>"><?php echo $is_en ? 'Cancel booking' : 'ขอยกเลิกการจอง'; ?></a>
                    <?php endif; ?>
                    <?php if (in_array($cancellation_status, ['refunded', 'cancelled_no_refund'], true)): ?>
                        <a class="btn secondary border" href="cancellation_document.php?id=<?php echo (int) $booking['id']; ?>"><?php echo $is_en ? 'Cancellation document' : 'ใบยืนยันการยกเลิก'; ?></a>
                    <?php endif; ?>
                    <a class="btn<?php echo in_array($booking_status, ['approved', 'completed'], true) ? ' secondary border' : ''; ?>" href="my_bookings.php"><?php echo $is_en ? 'View my bookings' : 'ดูการจองของฉัน'; ?></a>
                    <a class="btn secondary border" href="bikes.php"><?php echo $is_en ? 'View more bikes' : 'ดูรถคันอื่น'; ?></a>
                    <a class="btn secondary border" href="index.php"><?php echo $is_en ? 'Back to home' : 'กลับหน้าแรก'; ?></a>
                </div>
            </aside>
        </div>

        <script>
        (function () {
            const input = document.getElementById('payment_slip');
            const preview = document.getElementById('slip_preview');
            if (!input || !preview) return;
            input.addEventListener('change', function () {
                const file = input.files && input.files[0];
                if (!file) {
                    preview.removeAttribute('src');
                    preview.classList.remove('visible');
                    return;
                }
                preview.src = URL.createObjectURL(file);
                preview.classList.add('visible');
            });
        })();
        </script>
    <?php else: ?>
        <div class="booking-empty-state">
            <div class="booking-empty-icon">?</div>
            <h2><?php echo $is_en ? 'Booking not found' : 'ไม่พบข้อมูลการจอง'; ?></h2>
            <p><?php echo $is_en ? 'The booking may not belong to this account or the link is incorrect.' : 'รายการจองอาจไม่ได้อยู่ในบัญชีนี้ หรือลิงก์ที่เปิดไม่ถูกต้อง'; ?></p>
            <a class="btn" href="my_bookings.php"><?php echo $is_en ? 'View my bookings' : 'ดูการจองของฉัน'; ?></a>
        </div>
    <?php endif; ?>
</section>
<?php include 'includes/footer.php'; ?>
