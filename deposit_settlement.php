<?php
require_once __DIR__ . '/includes/utf8.php';
require_once __DIR__ . '/includes/lang.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/payment_helper.php';
require_once __DIR__ . '/includes/booking_ui.php';

ensurePaymentMethodColumn($conn);
ensureDepositColumns($conn);

if (!isUserLoggedIn() && !isAdminLoggedIn()) {
    $next = urlencode($_SERVER['REQUEST_URI'] ?? 'my_bookings.php');
    header('Location: login.php?next=' . $next);
    exit;
}

function settlementDateText(?string $value, bool $isEn = false): string
{
    if (!$value || !strtotime($value)) {
        return '-';
    }

    $timestamp = strtotime($value);
    if ($isEn) {
        return date('d F Y, H:i', $timestamp);
    }

    $months = [
        1 => 'มกราคม', 2 => 'กุมภาพันธ์', 3 => 'มีนาคม', 4 => 'เมษายน',
        5 => 'พฤษภาคม', 6 => 'มิถุนายน', 7 => 'กรกฎาคม', 8 => 'สิงหาคม',
        9 => 'กันยายน', 10 => 'ตุลาคม', 11 => 'พฤศจิกายน', 12 => 'ธันวาคม',
    ];

    return date('j', $timestamp)
        . ' ' . $months[(int) date('n', $timestamp)]
        . ' ' . ((int) date('Y', $timestamp) + 543)
        . ' เวลา ' . date('H:i', $timestamp) . ' น.';
}

$isAdmin = isAdminLoggedIn();
$isEn = currentLang() === 'en' && !$isAdmin;
$settings = getSettings($conn);
$bookingId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

$sql = 'SELECT bookings.*, bikes.name AS bike_name, bikes.brand AS bike_brand,
               bikes.color AS bike_color, bikes.license_plate
        FROM bookings
        JOIN bikes ON bookings.bike_id = bikes.id
        WHERE bookings.id = ?';
$params = [$bookingId];

if (!$isAdmin) {
    $sql .= ' AND bookings.account_id = ?';
    $params[] = (int) ($_SESSION['account_id'] ?? 0);
}

$sql .= ' LIMIT 1';
$stmt = $conn->prepare($sql);
$stmt->execute($params);
$booking = $stmt->fetch(PDO::FETCH_ASSOC);

$isSettled = $booking && in_array(($booking['deposit_status'] ?? ''), ['returned', 'deducted'], true);
$backUrl = $isAdmin ? 'admin/index.php' : 'my_bookings.php';
$title = $isEn ? 'Deposit Settlement Certificate' : 'ใบสรุปการคืนและหักเงินมัดจำ';
?>
<!DOCTYPE html>
<html lang="<?php echo $isEn ? 'en' : 'th'; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($title); ?> | <?php echo htmlspecialchars($settings['shop_name'] ?? 'MotoRent'); ?></title>
    <link rel="stylesheet" href="assets/css/style.css?v=20260721deposit13">
</head>
<body class="receipt-body formal-document-body deposit-settlement-body">
<main class="booking-document-page formal-booking-document-page">
    <?php if (!$booking): ?>
        <section class="document-message-card">
            <div class="document-message-icon">!</div>
            <h1><?php echo $isEn ? 'Booking not found' : 'ไม่พบข้อมูลการจอง'; ?></h1>
            <p><?php echo $isEn ? 'The document does not exist or you do not have permission to view it.' : 'ไม่พบเอกสาร หรือคุณไม่มีสิทธิ์เปิดรายการนี้'; ?></p>
            <a class="btn" href="<?php echo htmlspecialchars($backUrl); ?>"><?php echo $isEn ? 'Go back' : 'ย้อนกลับ'; ?></a>
        </section>
    <?php elseif (!$isSettled): ?>
        <section class="document-message-card">
            <div class="document-message-icon pending">⌛</div>
            <h1><?php echo $isEn ? 'Deposit settlement is not ready' : 'ยังไม่มีการสรุปเงินมัดจำ'; ?></h1>
            <p><?php echo $isEn ? 'The shop must record a full refund or a deduction before this document can be issued.' : 'แอดมินต้องบันทึกการคืนเต็มจำนวนหรือระบุยอดหักมัดจำก่อน ระบบจึงจะออกเอกสารได้'; ?></p>
            <a class="btn" href="<?php echo htmlspecialchars($backUrl); ?>"><?php echo $isEn ? 'Go back' : 'ย้อนกลับ'; ?></a>
        </section>
    <?php else: ?>
        <?php
        $reference = bookingReference((int) $booking['id']);
        $documentTimestamp = strtotime((string) ($booking['deposit_settled_at'] ?? '')) ?: time();
        $documentYear = date('Y', $documentTimestamp);
        $documentNumber = 'MR-DS-' . $documentYear . '-' . str_pad((string) $booking['id'], 6, '0', STR_PAD_LEFT);
        $deposit = (float) ($booking['deposit_amount'] ?? 0);
        $deducted = ($booking['deposit_status'] ?? '') === 'deducted'
            ? (float) ($booking['deposit_deducted_amount'] ?? 0)
            : 0;
        $refunded = max(0, $deposit - $deducted);
        $statusText = $deducted > 0
            ? ($isEn ? 'Deposit partially or fully deducted' : 'มีการหักเงินมัดจำ')
            : ($isEn ? 'Deposit fully refunded' : 'คืนเงินมัดจำเต็มจำนวน');
        $verificationCode = strtoupper(substr(hash('sha256', implode('|', [
            (string) $booking['id'],
            number_format($deposit, 2, '.', ''),
            number_format($deducted, 2, '.', ''),
            (string) ($booking['deposit_settled_at'] ?? ''),
        ])), 0, 12));
        ?>

        <article class="booking-document formal-booking-document deposit-settlement-document">
            <div class="formal-document-rule"></div>

            <header class="formal-document-header">
                <div class="formal-letterhead">
                    <h1><?php echo htmlspecialchars($settings['shop_name'] ?? 'MotoRent'); ?></h1>
                    <p><?php echo htmlspecialchars($settings['shop_address'] ?? '-'); ?></p>
                    <p>
                        <?php echo $isEn ? 'Tel.' : 'โทร.'; ?> <?php echo htmlspecialchars($settings['shop_phone'] ?? '-'); ?>
                        <?php if (!empty($settings['shop_email'])): ?>
                            <span class="formal-separator">|</span>
                            <?php echo htmlspecialchars($settings['shop_email']); ?>
                        <?php endif; ?>
                    </p>
                </div>
                <table class="formal-document-meta" aria-label="Document information">
                    <tr>
                        <th><?php echo $isEn ? 'Document No.' : 'เลขที่เอกสาร'; ?></th>
                        <td><?php echo htmlspecialchars($documentNumber); ?></td>
                    </tr>
                    <tr>
                        <th><?php echo $isEn ? 'Booking Ref.' : 'เลขที่การจอง'; ?></th>
                        <td><?php echo htmlspecialchars($reference); ?></td>
                    </tr>
                    <tr>
                        <th><?php echo $isEn ? 'Settlement date' : 'วันที่สรุปรายการ'; ?></th>
                        <td><?php echo htmlspecialchars(settlementDateText($booking['deposit_settled_at'] ?? null, $isEn)); ?></td>
                    </tr>
                </table>
            </header>

            <section class="formal-document-title-block">
                <p class="formal-document-type"><?php echo $isEn ? 'OFFICIAL DEPOSIT SETTLEMENT' : 'เอกสารสรุปเงินมัดจำอย่างเป็นทางการ'; ?></p>
                <h2><?php echo htmlspecialchars($title); ?></h2>
                <p><?php echo $isEn ? 'Issued after the rental provider records the deposit settlement' : 'ออกภายหลังร้านบันทึกการคืนหรือการหักเงินมัดจำเรียบร้อยแล้ว'; ?></p>
            </section>

            <section class="formal-letter-body">
                <p class="formal-certification-text">
                    <?php if ($isEn): ?>
                        This document certifies the settlement of the security deposit for booking
                        <strong><?php echo htmlspecialchars($reference); ?></strong>. The amounts and reason below were recorded by the rental provider.
                    <?php else: ?>
                        เอกสารฉบับนี้ออกให้เพื่อรับรองการสรุปเงินมัดจำของรายการจอง
                        <strong><?php echo htmlspecialchars($reference); ?></strong>
                        โดยร้านได้บันทึกยอดเงินที่รับ ยอดที่หัก และยอดที่คืนลูกค้าตามรายละเอียดด้านล่าง
                    <?php endif; ?>
                </p>
            </section>

            <section class="formal-document-section">
                <h3><span>1</span><?php echo $isEn ? 'Customer and booking information' : 'ข้อมูลลูกค้าและรายการจอง'; ?></h3>
                <table class="formal-data-table">
                    <tr>
                        <th><?php echo $isEn ? 'Customer' : 'ชื่อผู้เช่า'; ?></th>
                        <td><?php echo htmlspecialchars($booking['customer_name'] ?: '-'); ?></td>
                        <th><?php echo $isEn ? 'Telephone' : 'เบอร์โทรศัพท์'; ?></th>
                        <td><?php echo htmlspecialchars($booking['customer_phone'] ?: '-'); ?></td>
                    </tr>
                    <tr>
                        <th><?php echo $isEn ? 'Motorcycle' : 'รถมอเตอร์ไซค์'; ?></th>
                        <td><?php echo htmlspecialchars(trim(($booking['bike_brand'] ?? '') . ' ' . ($booking['bike_name'] ?? '')) ?: '-'); ?></td>
                        <th><?php echo $isEn ? 'Licence plate' : 'ป้ายทะเบียน'; ?></th>
                        <td><?php echo htmlspecialchars($booking['license_plate'] ?: '-'); ?></td>
                    </tr>
                    <tr>
                        <th><?php echo $isEn ? 'Pickup date' : 'วันที่รับรถ'; ?></th>
                        <td><?php echo htmlspecialchars(formatBookingDate($booking['start_date'], $isEn ? 'en' : 'th')); ?></td>
                        <th><?php echo $isEn ? 'Actual return' : 'วันที่คืนรถจริง'; ?></th>
                        <td><?php echo htmlspecialchars(formatBookingDate($booking['actual_return_date'] ?? $booking['end_date'], $isEn ? 'en' : 'th')); ?></td>
                    </tr>
                </table>
            </section>

            <section class="formal-document-section">
                <h3><span>2</span><?php echo $isEn ? 'Deposit settlement summary' : 'สรุปการคืนและหักเงินมัดจำ'; ?></h3>
                <table class="formal-amount-table deposit-settlement-table">
                    <thead>
                        <tr>
                            <th><?php echo $isEn ? 'Description' : 'รายการ'; ?></th>
                            <th><?php echo $isEn ? 'Status / explanation' : 'สถานะ / รายละเอียด'; ?></th>
                            <th><?php echo $isEn ? 'Amount (THB)' : 'จำนวนเงิน (บาท)'; ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><?php echo $isEn ? 'Security deposit received' : 'เงินมัดจำที่ร้านรับไว้'; ?></td>
                            <td><?php echo htmlspecialchars(depositStatusText('paid', $isEn ? 'en' : 'th')); ?></td>
                            <td><?php echo number_format($deposit, 2); ?></td>
                        </tr>
                        <tr class="deposit-deduction-row">
                            <td><?php echo $isEn ? 'Amount deducted' : 'จำนวนเงินที่หัก'; ?></td>
                            <td><?php echo htmlspecialchars($deducted > 0 ? ($booking['deposit_note'] ?: '-') : ($isEn ? 'No deduction' : 'ไม่มีการหัก')); ?></td>
                            <td><?php echo number_format($deducted, 2); ?></td>
                        </tr>
                        <tr class="formal-total-row">
                            <td colspan="2"><?php echo $isEn ? 'Amount refunded to customer' : 'จำนวนเงินที่คืนให้ลูกค้า'; ?></td>
                            <td><?php echo number_format($refunded, 2); ?></td>
                        </tr>
                    </tbody>
                </table>
                <div class="deposit-document-status">
                    <strong><?php echo $isEn ? 'Settlement result:' : 'ผลการสรุป:'; ?></strong>
                    <?php echo htmlspecialchars($statusText); ?>
                </div>
            </section>

            <section class="formal-document-section formal-conditions-section">
                <h3><span>3</span><?php echo $isEn ? 'Notes and acknowledgement' : 'เหตุผลและการรับทราบ'; ?></h3>
                <p class="formal-note">
                    <strong><?php echo $isEn ? 'Deduction reason / note:' : 'เหตุผลการหักหรือหมายเหตุ:'; ?></strong>
                    <?php echo nl2br(htmlspecialchars($booking['deposit_note'] ?: ($isEn ? 'No deduction was recorded.' : 'ไม่มีการหักเงินมัดจำ'))); ?>
                </p>
                <ol>
                    <li><?php echo $isEn ? 'This document records the deposit settlement only and is not a tax invoice.' : 'เอกสารนี้เป็นหลักฐานสรุปเงินมัดจำ ไม่ใช่ใบกำกับภาษี'; ?></li>
                    <li><?php echo $isEn ? 'Both parties should retain a copy for reference.' : 'ร้านและลูกค้าควรเก็บสำเนาเอกสารไว้เป็นหลักฐาน'; ?></li>
                </ol>
            </section>

            <section class="formal-approval-section">
                <div class="formal-verification-block">
                    <strong><?php echo $isEn ? 'Electronic verification' : 'ข้อมูลตรวจสอบเอกสาร'; ?></strong>
                    <dl>
                        <div><dt><?php echo $isEn ? 'Booking reference' : 'เลขอ้างอิง'; ?></dt><dd><?php echo htmlspecialchars($reference); ?></dd></div>
                        <div><dt><?php echo $isEn ? 'Verification code' : 'รหัสตรวจสอบ'; ?></dt><dd><?php echo htmlspecialchars($verificationCode); ?></dd></div>
                        <div><dt><?php echo $isEn ? 'Deposit status' : 'สถานะเงินมัดจำ'; ?></dt><dd><?php echo htmlspecialchars(depositStatusText($booking['deposit_status'], $isEn ? 'en' : 'th')); ?></dd></div>
                    </dl>
                </div>
                <div class="formal-signature-block">
                    <p><?php echo $isEn ? 'Rental staff' : 'เจ้าหน้าที่ผู้ดำเนินการ'; ?></p>
                    <div class="formal-signature-space"></div>
                    <strong>(............................................................)</strong>
                    <span><?php echo $isEn ? 'Signature' : 'ลายมือชื่อ'; ?></span>
                </div>
            </section>

            <section class="deposit-customer-signature">
                <div>
                    <p><?php echo $isEn ? 'Customer acknowledgement' : 'ลูกค้าผู้รับเงินคืน / รับทราบยอดหัก'; ?></p>
                    <br>
                    <strong>(............................................................)</strong>
                    <span><?php echo $isEn ? 'Signature' : 'ลายมือชื่อ'; ?></span>
                </div>
                <div>
                    <p><?php echo $isEn ? 'Date' : 'วันที่'; ?></p>
                    <br>
                    <strong>........../........../..........</strong>
                </div>
            </section>

            <footer class="formal-document-footer">
                <span><?php echo $isEn ? 'Generated by MotoRent. Keep this document with the booking record.' : 'เอกสารสร้างโดยระบบ MotoRent กรุณาเก็บไว้คู่กับรายการจอง'; ?></span>
                <strong><?php echo htmlspecialchars($documentNumber); ?></strong>
            </footer>
        </article>

        <div class="receipt-actions no-print">
            <button class="btn" type="button" onclick="window.print()"><?php echo $isEn ? 'Print / Save PDF' : 'พิมพ์ / บันทึกเป็น PDF'; ?></button>
            <a class="btn secondary border" href="<?php echo htmlspecialchars($backUrl); ?>"><?php echo $isEn ? 'Back' : 'ย้อนกลับ'; ?></a>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
