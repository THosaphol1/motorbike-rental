<?php
require_once __DIR__ . '/includes/utf8.php';
require_once __DIR__ . '/includes/lang.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/booking_ui.php';
require_once __DIR__ . '/includes/cancellation_helper.php';

ensureCancellationTables($conn);
if (!isUserLoggedIn() && !isAdminLoggedIn()) {
    $next = urlencode($_SERVER['REQUEST_URI'] ?? 'my_bookings.php');
    header('Location: login.php?next=' . $next);
    exit;
}

function cancellationFormalDate(?string $value, bool $withTime = false): string
{
    if (!$value || !strtotime($value)) {
        return '-';
    }
    $timestamp = strtotime($value);
    $months = [
        1 => 'มกราคม', 2 => 'กุมภาพันธ์', 3 => 'มีนาคม', 4 => 'เมษายน',
        5 => 'พฤษภาคม', 6 => 'มิถุนายน', 7 => 'กรกฎาคม', 8 => 'สิงหาคม',
        9 => 'กันยายน', 10 => 'ตุลาคม', 11 => 'พฤศจิกายน', 12 => 'ธันวาคม',
    ];
    $date = (int) date('j', $timestamp) . ' ' . $months[(int) date('n', $timestamp)] . ' ' . ((int) date('Y', $timestamp) + 543);
    return $withTime ? $date . ' เวลา ' . date('H:i', $timestamp) . ' น.' : $date;
}

function cancellationThaiIntegerText(int $number): string
{
    if ($number === 0) return 'ศูนย์';
    if ($number >= 1000000) {
        $million = intdiv($number, 1000000);
        $rest = $number % 1000000;
        return cancellationThaiIntegerText($million) . 'ล้าน' . ($rest ? cancellationThaiIntegerText($rest) : '');
    }
    $digits = ['', 'หนึ่ง', 'สอง', 'สาม', 'สี่', 'ห้า', 'หก', 'เจ็ด', 'แปด', 'เก้า'];
    $units = ['', 'สิบ', 'ร้อย', 'พัน', 'หมื่น', 'แสน'];
    $text = '';
    $str = (string) $number;
    $length = strlen($str);
    for ($i = 0; $i < $length; $i++) {
        $digit = (int) $str[$i];
        $position = $length - $i - 1;
        if ($digit === 0) continue;
        if ($position === 1) {
            $text .= $digit === 1 ? 'สิบ' : ($digit === 2 ? 'ยี่สิบ' : $digits[$digit] . 'สิบ');
        } elseif ($position === 0 && $digit === 1 && $length > 1) {
            $text .= 'เอ็ด';
        } else {
            $text .= $digits[$digit] . $units[$position];
        }
    }
    return $text;
}

function cancellationThaiBahtText(float $amount): string
{
    [$baht, $satang] = array_map('intval', explode('.', number_format(max(0, $amount), 2, '.', '')));
    $text = cancellationThaiIntegerText($baht) . 'บาท';
    return $satang === 0 ? $text . 'ถ้วน' : $text . cancellationThaiIntegerText($satang) . 'สตางค์';
}

$isAdmin = isAdminLoggedIn();
$bookingId = (int) ($_GET['id'] ?? 0);
$settings = getSettings($conn);
$sql = 'SELECT bookings.*, bookings.id AS booking_id, bikes.name AS bike_name, bikes.brand AS bike_brand,
               bikes.color AS bike_color, bikes.license_plate,
               cr.id AS cancellation_request_id, cr.reason_code,
               cr.reason_details, cr.status AS cancellation_status,
               cr.requested_at, cr.reviewed_at, cr.admin_note,
               r.paid_amount, r.deduction_amount, r.refund_amount,
               r.refund_method, r.refund_date, r.refund_proof, r.refund_note
        FROM bookings
        JOIN bikes ON bikes.id = bookings.bike_id
        JOIN cancellation_requests cr ON cr.booking_id = bookings.id
        LEFT JOIN refunds r ON r.cancellation_request_id = cr.id
        WHERE bookings.id = ?';
$params = [$bookingId];
if (!$isAdmin) {
    $sql .= ' AND bookings.account_id = ?';
    $params[] = (int) ($_SESSION['account_id'] ?? 0);
}
$sql .= ' LIMIT 1';
$stmt = $conn->prepare($sql);
$stmt->execute($params);
$document = $stmt->fetch(PDO::FETCH_ASSOC);
$isReady = $document && in_array(($document['cancellation_status'] ?? ''), ['refunded', 'cancelled_no_refund'], true);
$backUrl = $isAdmin ? 'admin/index.php' : 'my_bookings.php';
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ใบยืนยันการยกเลิกและคืนเงิน | <?php echo htmlspecialchars($settings['shop_name'] ?? 'MotoRent'); ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="receipt-body formal-document-body cancellation-document-body">
<main class="booking-document-page cancellation-document-page">
    <?php if (!$document): ?>
        <section class="document-message-card"><h1>ไม่พบเอกสาร</h1><p>รายการนี้ไม่มีอยู่ หรือคุณไม่มีสิทธิ์เปิดเอกสาร</p><a class="btn" href="<?php echo htmlspecialchars($backUrl); ?>">ย้อนกลับ</a></section>
    <?php elseif (!$isReady): ?>
        <section class="document-message-card"><h1>เอกสารยังไม่พร้อม</h1><p>ระบบจะออกเอกสารหลังร้านดำเนินการยกเลิกและคืนเงินเสร็จเรียบร้อย</p><div class="document-current-status">สถานะปัจจุบัน: <strong><?php echo htmlspecialchars(cancellationStatusText($document['cancellation_status'], 'th')); ?></strong></div><a class="btn" href="<?php echo htmlspecialchars($backUrl); ?>">ย้อนกลับ</a></section>
    <?php else: ?>
        <?php
        $paid = (float) ($document['paid_amount'] ?? 0);
        $deducted = (float) ($document['deduction_amount'] ?? 0);
        $refunded = (float) ($document['refund_amount'] ?? 0);
        $documentNo = cancellationDocumentReference((int) $document['cancellation_request_id'], $document['requested_at']);
        $verificationCode = strtoupper(substr(hash('sha256', implode('|', [
            (string) $document['cancellation_request_id'],
            (string) $document['booking_id'],
            (string) $document['requested_at'],
            number_format($refunded, 2, '.', ''),
        ])), 0, 12));
        ?>
        <div class="document-toolbar no-print">
            <a class="btn secondary border" href="<?php echo htmlspecialchars($backUrl); ?>">ย้อนกลับ</a>
            <?php if (!empty($document['refund_proof'])): ?><a class="btn secondary border" href="<?php echo htmlspecialchars($document['refund_proof']); ?>" target="_blank" rel="noopener">ดูหลักฐานคืนเงิน</a><?php endif; ?>
            <button class="btn" type="button" onclick="window.print()">พิมพ์ / บันทึกเป็น PDF</button>
        </div>

        <article class="formal-booking-document cancellation-formal-document">
            <div class="formal-document-rule"></div>
            <header class="formal-document-header">
                <div class="formal-letterhead">
                    <h1><?php echo htmlspecialchars($settings['shop_name'] ?? 'MotoRent'); ?></h1>
                    <p><?php echo htmlspecialchars($settings['shop_address'] ?? '-'); ?></p>
                    <p>โทร. <?php echo htmlspecialchars($settings['shop_phone'] ?? '-'); ?><?php if (!empty($settings['shop_email'])): ?> <span class="formal-separator">|</span> อีเมล <?php echo htmlspecialchars($settings['shop_email']); ?><?php endif; ?></p>
                </div>
                <table class="formal-document-meta">
                    <tr><th>เลขที่เอกสาร</th><td><?php echo htmlspecialchars($documentNo); ?></td></tr>
                    <tr><th>เลขที่การจอง</th><td><?php echo htmlspecialchars(bookingReference((int) $document['booking_id'])); ?></td></tr>
                    <tr><th>วันที่ออกเอกสาร</th><td><?php echo htmlspecialchars(cancellationFormalDate(date('Y-m-d H:i:s'), true)); ?></td></tr>
                </table>
            </header>

            <section class="formal-document-title-block">
                <p class="formal-document-type">CANCELLATION AND REFUND CONFIRMATION</p>
                <h2>ใบยืนยันการยกเลิกการจองและคืนเงิน</h2>
                <p>ออกเพื่อรับรองผลการดำเนินการยกเลิกรายการจองในระบบ MotoRent</p>
            </section>

            <section class="formal-letter-body">
                <dl class="formal-subject-grid">
                    <div><dt>เรื่อง</dt><dd>ยืนยันการยกเลิกการจองรถมอเตอร์ไซค์และสรุปยอดเงิน</dd></div>
                    <div><dt>เรียน</dt><dd><?php echo htmlspecialchars($document['customer_name'] ?: '-'); ?></dd></div>
                </dl>
                <p class="formal-certification-text">เอกสารฉบับนี้รับรองว่า ร้านได้ดำเนินการยกเลิกรายการจองของ <strong><?php echo htmlspecialchars($document['customer_name'] ?: '-'); ?></strong> ตามคำขอของลูกค้า และได้สรุปยอดชำระ ยอดหัก และยอดคืนตามรายละเอียดด้านล่างเรียบร้อยแล้ว</p>
            </section>

            <section class="formal-document-section">
                <h3><span>1</span>ข้อมูลลูกค้าและรายการจอง</h3>
                <table class="formal-data-table">
                    <tr><th>ชื่อ-นามสกุล</th><td><?php echo htmlspecialchars($document['customer_name'] ?: '-'); ?></td><th>เบอร์โทรศัพท์</th><td><?php echo htmlspecialchars($document['customer_phone'] ?: '-'); ?></td></tr>
                    <tr><th>อีเมล</th><td><?php echo htmlspecialchars($document['customer_email'] ?: '-'); ?></td><th>วันที่ส่งคำขอ</th><td><?php echo htmlspecialchars(cancellationFormalDate($document['requested_at'], true)); ?></td></tr>
                    <tr><th>รถที่จอง</th><td><?php echo htmlspecialchars(trim(($document['bike_brand'] ?? '') . ' ' . ($document['bike_name'] ?? '')) ?: '-'); ?></td><th>ป้ายทะเบียน</th><td><?php echo htmlspecialchars($document['license_plate'] ?: '-'); ?></td></tr>
                    <tr><th>วันรับรถ</th><td><?php echo htmlspecialchars(cancellationFormalDate($document['start_date'])); ?></td><th>วันคืนรถ</th><td><?php echo htmlspecialchars(cancellationFormalDate($document['end_date'])); ?></td></tr>
                </table>
            </section>

            <section class="formal-document-section">
                <h3><span>2</span>เหตุผลและผลการพิจารณา</h3>
                <table class="formal-data-table">
                    <tr><th>เหตุผลหลัก</th><td colspan="3"><?php echo htmlspecialchars(cancellationReasonText($document['reason_code'], 'th')); ?></td></tr>
                    <tr><th>รายละเอียดจากลูกค้า</th><td colspan="3"><?php echo nl2br(htmlspecialchars($document['reason_details'] ?: '-')); ?></td></tr>
                    <tr><th>หมายเหตุจากร้าน</th><td colspan="3"><?php echo nl2br(htmlspecialchars($document['admin_note'] ?: '-')); ?></td></tr>
                    <tr><th>สถานะสุดท้าย</th><td colspan="3"><strong><?php echo htmlspecialchars(cancellationStatusText($document['cancellation_status'], 'th')); ?></strong></td></tr>
                </table>
            </section>

            <section class="formal-document-section">
                <h3><span>3</span>สรุปยอดเงิน</h3>
                <table class="formal-money-table cancellation-money-table">
                    <tr><th>รายการ</th><th>จำนวนเงิน (บาท)</th></tr>
                    <tr><td>ยอดที่ลูกค้าชำระ</td><td><?php echo number_format($paid, 2); ?></td></tr>
                    <tr><td>ยอดที่หัก / ค่าธรรมเนียม</td><td><?php echo number_format($deducted, 2); ?></td></tr>
                    <tr class="formal-total-row"><td>ยอดคืนให้ลูกค้า</td><td><?php echo number_format($refunded, 2); ?></td></tr>
                    <tr><td>จำนวนเงินตัวอักษร</td><td><?php echo htmlspecialchars(cancellationThaiBahtText($refunded)); ?></td></tr>
                </table>
                <div class="cancellation-refund-detail-grid">
                    <div><span>วิธีคืนเงิน</span><strong><?php echo htmlspecialchars(refundMethodText($document['refund_method'] ?? 'other', 'th')); ?></strong></div>
                    <div><span>วันที่คืนเงิน</span><strong><?php echo htmlspecialchars(cancellationFormalDate($document['refund_date'])); ?></strong></div>
                </div>
                <?php if (!empty($document['refund_note'])): ?><p class="formal-note"><strong>หมายเหตุการคืนเงิน:</strong> <?php echo nl2br(htmlspecialchars($document['refund_note'])); ?></p><?php endif; ?>
            </section>

            <section class="formal-document-note">
                <strong>หมายเหตุสำคัญ</strong>
                <p>เอกสารฉบับนี้ใช้ยืนยันการยกเลิกรายการจองและผลการคืนเงินเท่านั้น ไม่ใช่ใบเสร็จรับเงินหรือสัญญาเช่ารถ หากมีข้อสงสัยให้ติดต่อร้านโดยอ้างอิงเลขที่เอกสารด้านบน</p>
            </section>

            <section class="formal-signature-grid">
                <div><div class="formal-signature-line"></div><strong>เจ้าหน้าที่ผู้ดำเนินการ</strong><span>วันที่ ______ / ______ / ______</span></div>
                <div><div class="formal-signature-line"></div><strong>ลูกค้า / ผู้รับเงินคืน</strong><span>วันที่ ______ / ______ / ______</span></div>
            </section>

            <footer class="formal-document-footer">
                <span>รหัสตรวจสอบเอกสาร: <strong><?php echo htmlspecialchars($verificationCode); ?></strong></span>
                <span>สร้างจากระบบ MotoRent</span>
            </footer>
        </article>
    <?php endif; ?>
</main>
</body>
</html>
