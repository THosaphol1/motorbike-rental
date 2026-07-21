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

function formalThaiIntegerText(int $number): string
{
    if ($number === 0) {
        return 'ศูนย์';
    }

    if ($number >= 1000000) {
        $millions = intdiv($number, 1000000);
        $remainder = $number % 1000000;
        return formalThaiIntegerText($millions) . 'ล้าน' . ($remainder > 0 ? formalThaiIntegerText($remainder) : '');
    }

    $digits = ['', 'หนึ่ง', 'สอง', 'สาม', 'สี่', 'ห้า', 'หก', 'เจ็ด', 'แปด', 'เก้า'];
    $units = ['', 'สิบ', 'ร้อย', 'พัน', 'หมื่น', 'แสน'];
    $text = '';
    $numberString = (string) $number;
    $length = strlen($numberString);

    for ($index = 0; $index < $length; $index++) {
        $digit = (int) $numberString[$index];
        $position = $length - $index - 1;

        if ($digit === 0) {
            continue;
        }

        if ($position === 1) {
            if ($digit === 1) {
                $text .= 'สิบ';
            } elseif ($digit === 2) {
                $text .= 'ยี่สิบ';
            } else {
                $text .= $digits[$digit] . 'สิบ';
            }
            continue;
        }

        if ($position === 0 && $digit === 1 && $length > 1) {
            $text .= 'เอ็ด';
            continue;
        }

        $text .= $digits[$digit] . $units[$position];
    }

    return $text;
}

function formalThaiBahtText(float $amount): string
{
    $normalized = number_format(max(0, $amount), 2, '.', '');
    [$baht, $satang] = array_map('intval', explode('.', $normalized));
    $result = formalThaiIntegerText($baht) . 'บาท';

    if ($satang === 0) {
        return $result . 'ถ้วน';
    }

    return $result . formalThaiIntegerText($satang) . 'สตางค์';
}

function formalEnglishIntegerText(int $number): string
{
    $small = [
        0 => 'zero', 1 => 'one', 2 => 'two', 3 => 'three', 4 => 'four',
        5 => 'five', 6 => 'six', 7 => 'seven', 8 => 'eight', 9 => 'nine',
        10 => 'ten', 11 => 'eleven', 12 => 'twelve', 13 => 'thirteen', 14 => 'fourteen',
        15 => 'fifteen', 16 => 'sixteen', 17 => 'seventeen', 18 => 'eighteen', 19 => 'nineteen',
    ];
    $tens = [20 => 'twenty', 30 => 'thirty', 40 => 'forty', 50 => 'fifty', 60 => 'sixty', 70 => 'seventy', 80 => 'eighty', 90 => 'ninety'];

    if ($number < 20) {
        return $small[$number];
    }
    if ($number < 100) {
        $base = intdiv($number, 10) * 10;
        $rest = $number % 10;
        return $tens[$base] . ($rest ? '-' . $small[$rest] : '');
    }
    if ($number < 1000) {
        $hundreds = intdiv($number, 100);
        $rest = $number % 100;
        return $small[$hundreds] . ' hundred' . ($rest ? ' ' . formalEnglishIntegerText($rest) : '');
    }

    foreach ([1000000000 => 'billion', 1000000 => 'million', 1000 => 'thousand'] as $unit => $label) {
        if ($number >= $unit) {
            $major = intdiv($number, $unit);
            $rest = $number % $unit;
            return formalEnglishIntegerText($major) . ' ' . $label . ($rest ? ' ' . formalEnglishIntegerText($rest) : '');
        }
    }

    return (string) $number;
}

function formalEnglishMoneyText(float $amount): string
{
    $normalized = number_format(max(0, $amount), 2, '.', '');
    [$baht, $satang] = array_map('intval', explode('.', $normalized));
    $result = ucfirst(formalEnglishIntegerText($baht)) . ' baht';
    return $satang === 0
        ? $result . ' only'
        : $result . ' and ' . formalEnglishIntegerText($satang) . ' satang';
}

function formalDocumentDate(string $value, bool $isEn, bool $withTime = false): string
{
    $timestamp = strtotime($value);
    if (!$timestamp) {
        return '-';
    }

    if ($isEn) {
        return date($withTime ? 'd F Y, H:i' : 'd F Y', $timestamp);
    }

    $months = [
        1 => 'มกราคม', 2 => 'กุมภาพันธ์', 3 => 'มีนาคม', 4 => 'เมษายน',
        5 => 'พฤษภาคม', 6 => 'มิถุนายน', 7 => 'กรกฎาคม', 8 => 'สิงหาคม',
        9 => 'กันยายน', 10 => 'ตุลาคม', 11 => 'พฤศจิกายน', 12 => 'ธันวาคม',
    ];
    $date = (int) date('j', $timestamp) . ' ' . $months[(int) date('n', $timestamp)] . ' ' . ((int) date('Y', $timestamp) + 543);
    return $withTime ? $date . ' เวลา ' . date('H:i', $timestamp) . ' น.' : $date;
}

$isAdmin = isAdminLoggedIn();
$isEn = currentLang() === 'en' && !$isAdmin;
$settings = getSettings($conn);
$bookingId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

$sql = 'SELECT bookings.*, bikes.name AS bike_name, bikes.brand AS bike_brand,
               bikes.color AS bike_color, bikes.license_plate, bikes.price_per_day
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

$isConfirmed = $booking && in_array(($booking['booking_status'] ?? ''), ['approved', 'completed'], true);
$backUrl = $isAdmin ? 'admin/index.php' : 'my_bookings.php';
$documentTitle = $isEn ? 'Motorcycle Booking Confirmation Certificate' : 'หนังสือรับรองการจองรถมอเตอร์ไซค์';
?>
<!DOCTYPE html>
<html lang="<?php echo $isEn ? 'en' : 'th'; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($documentTitle); ?> | <?php echo htmlspecialchars($settings['shop_name'] ?? 'MotoRent'); ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="receipt-body booking-confirmation-body formal-document-body">
<main class="booking-document-page formal-booking-document-page">
    <?php if (!$booking): ?>
        <section class="document-message-card">
            <div class="document-message-icon">!</div>
            <h1><?php echo $isEn ? 'Booking not found' : 'ไม่พบข้อมูลการจอง'; ?></h1>
            <p><?php echo $isEn ? 'This booking does not exist or you do not have permission to view it.' : 'รายการนี้ไม่มีอยู่ หรือคุณไม่มีสิทธิ์เปิดเอกสารนี้'; ?></p>
            <a class="btn" href="<?php echo htmlspecialchars($backUrl); ?>"><?php echo $isEn ? 'Go back' : 'ย้อนกลับ'; ?></a>
        </section>
    <?php elseif (!$isConfirmed): ?>
        <section class="document-message-card">
            <div class="document-message-icon pending">⌛</div>
            <h1><?php echo $isEn ? 'Confirmation is not ready yet' : 'ใบยืนยันยังไม่พร้อม'; ?></h1>
            <p><?php echo $isEn
                ? 'The shop must confirm this booking before the document can be issued.'
                : 'แอดมินต้องยืนยันรายการจองก่อน ระบบจึงจะออกใบยืนยันให้ลูกค้าได้'; ?></p>
            <div class="document-current-status">
                <?php echo $isEn ? 'Current status:' : 'สถานะปัจจุบัน:'; ?>
                <strong><?php echo htmlspecialchars(bookingStatusText($booking['booking_status'] ?? 'pending', $isEn ? 'en' : 'th')); ?></strong>
            </div>
            <a class="btn" href="<?php echo htmlspecialchars($backUrl); ?>"><?php echo $isEn ? 'Go back' : 'ย้อนกลับ'; ?></a>
        </section>
    <?php else: ?>
        <?php
        $reference = bookingReference((int) $booking['id']);
        $createdAt = !empty($booking['created_at']) ? strtotime($booking['created_at']) : time();
        $documentYear = date('Y', $createdAt);
        $confirmationNumber = 'MR-BC-' . $documentYear . '-' . str_pad((string) $booking['id'], 6, '0', STR_PAD_LEFT);
        $days = bookingRentalDays($booking['start_date'], $booking['end_date']);
        $rentalFee = (float) ($booking['total_price'] ?? 0);
        $deposit = (float) ($booking['deposit_amount'] ?? 0);
        $grandTotal = $rentalFee + $deposit;
        $createdText = formalDocumentDate((string) ($booking['created_at'] ?? 'now'), $isEn, true);
        $printedText = formalDocumentDate(date('Y-m-d H:i:s'), $isEn, true);
        $verificationCode = strtoupper(substr(hash('sha256', implode('|', [
            (string) $booking['id'],
            (string) ($booking['created_at'] ?? ''),
            (string) $booking['start_date'],
            (string) $booking['end_date'],
            number_format($grandTotal, 2, '.', ''),
        ])), 0, 12));
        $amountInWords = $isEn ? formalEnglishMoneyText($grandTotal) : formalThaiBahtText($grandTotal);
        ?>

        <article class="booking-document formal-booking-document">
            <div class="formal-document-rule"></div>

            <header class="formal-document-header">
                <div class="formal-letterhead">
                    <h1><?php echo htmlspecialchars($settings['shop_name'] ?? 'MotoRent'); ?></h1>
                    <p><?php echo htmlspecialchars($settings['shop_address'] ?? '-'); ?></p>
                    <p>
                        <?php echo $isEn ? 'Tel.' : 'โทร.'; ?> <?php echo htmlspecialchars($settings['shop_phone'] ?? '-'); ?>
                        <?php if (!empty($settings['shop_email'])): ?>
                            <span class="formal-separator">|</span>
                            <?php echo $isEn ? 'Email' : 'อีเมล'; ?> <?php echo htmlspecialchars($settings['shop_email']); ?>
                        <?php endif; ?>
                    </p>
                </div>
                <table class="formal-document-meta" aria-label="Document information">
                    <tr>
                        <th><?php echo $isEn ? 'Document No.' : 'เลขที่เอกสาร'; ?></th>
                        <td><?php echo htmlspecialchars($confirmationNumber); ?></td>
                    </tr>
                    <tr>
                        <th><?php echo $isEn ? 'Booking No.' : 'เลขที่การจอง'; ?></th>
                        <td><?php echo htmlspecialchars($reference); ?></td>
                    </tr>
                    <tr>
                        <th><?php echo $isEn ? 'Print date' : 'วันที่จัดทำ'; ?></th>
                        <td><?php echo htmlspecialchars($printedText); ?></td>
                    </tr>
                </table>
            </header>

            <section class="formal-document-title-block">
                <p class="formal-document-type"><?php echo $isEn ? 'OFFICIAL BOOKING CONFIRMATION' : 'เอกสารรับรองการจองอย่างเป็นทางการ'; ?></p>
                <h2><?php echo htmlspecialchars($documentTitle); ?></h2>
                <p><?php echo $isEn ? 'Issued upon confirmation by the rental provider' : 'ออกโดยผู้ให้บริการภายหลังการตรวจสอบและยืนยันรายการจอง'; ?></p>
            </section>

            <section class="formal-letter-body">
                <dl class="formal-subject-grid">
                    <div>
                        <dt><?php echo $isEn ? 'Subject' : 'เรื่อง'; ?></dt>
                        <dd><?php echo $isEn ? 'Confirmation of motorcycle booking' : 'รับรองและยืนยันการจองรถมอเตอร์ไซค์'; ?></dd>
                    </div>
                    <div>
                        <dt><?php echo $isEn ? 'To' : 'เรียน'; ?></dt>
                        <dd><?php echo htmlspecialchars($booking['customer_name'] ?: '-'); ?></dd>
                    </div>
                </dl>
                <p class="formal-certification-text">
                    <?php if ($isEn): ?>
                        This certificate confirms that <strong><?php echo htmlspecialchars($booking['customer_name'] ?: '-'); ?></strong>
                        has made a motorcycle booking with <strong><?php echo htmlspecialchars($settings['shop_name'] ?? 'MotoRent'); ?></strong>.
                        The booking has been reviewed and confirmed in the rental system under the details stated below.
                    <?php else: ?>
                        หนังสือฉบับนี้ออกให้เพื่อรับรองว่า <strong><?php echo htmlspecialchars($booking['customer_name'] ?: '-'); ?></strong>
                        ได้ทำรายการจองรถมอเตอร์ไซค์กับ <strong><?php echo htmlspecialchars($settings['shop_name'] ?? 'MotoRent'); ?></strong>
                        และรายการดังกล่าวได้รับการตรวจสอบและยืนยันในระบบเรียบร้อยแล้ว โดยมีรายละเอียดตามที่ระบุไว้ในเอกสารฉบับนี้
                    <?php endif; ?>
                </p>
            </section>

            <section class="formal-document-section">
                <h3><span>1</span><?php echo $isEn ? 'Customer information' : 'ข้อมูลผู้จอง'; ?></h3>
                <table class="formal-data-table">
                    <tr>
                        <th><?php echo $isEn ? 'Full name' : 'ชื่อ-นามสกุล'; ?></th>
                        <td><?php echo htmlspecialchars($booking['customer_name'] ?: '-'); ?></td>
                        <th><?php echo $isEn ? 'ID / Passport' : 'เลขบัตรประชาชน / Passport'; ?></th>
                        <td><?php echo htmlspecialchars($booking['id_card'] ?: '-'); ?></td>
                    </tr>
                    <tr>
                        <th><?php echo $isEn ? 'Telephone' : 'เบอร์โทรศัพท์'; ?></th>
                        <td><?php echo htmlspecialchars($booking['customer_phone'] ?: '-'); ?></td>
                        <th><?php echo $isEn ? 'Email' : 'อีเมล'; ?></th>
                        <td><?php echo htmlspecialchars($booking['customer_email'] ?: '-'); ?></td>
                    </tr>
                </table>
            </section>

            <section class="formal-document-section">
                <h3><span>2</span><?php echo $isEn ? 'Vehicle and rental details' : 'ข้อมูลรถและรายละเอียดการเช่า'; ?></h3>
                <table class="formal-data-table">
                    <tr>
                        <th><?php echo $isEn ? 'Brand / model' : 'ยี่ห้อ / รุ่น'; ?></th>
                        <td><?php echo htmlspecialchars(trim(($booking['bike_brand'] ?? '') . ' ' . ($booking['bike_name'] ?? '')) ?: '-'); ?></td>
                        <th><?php echo $isEn ? 'Licence plate' : 'ป้ายทะเบียน'; ?></th>
                        <td><?php echo htmlspecialchars($booking['license_plate'] ?: '-'); ?></td>
                    </tr>
                    <tr>
                        <th><?php echo $isEn ? 'Colour' : 'สีรถ'; ?></th>
                        <td><?php echo htmlspecialchars($booking['bike_color'] ?: '-'); ?></td>
                        <th><?php echo $isEn ? 'Rate' : 'อัตราค่าเช่า'; ?></th>
                        <td><?php echo number_format((float) $booking['price_per_day'], 2); ?> <?php echo $isEn ? 'THB/day' : 'บาท/วัน'; ?></td>
                    </tr>
                    <tr>
                        <th><?php echo $isEn ? 'Pickup date' : 'วันที่รับรถ'; ?></th>
                        <td><?php echo htmlspecialchars(formalDocumentDate($booking['start_date'], $isEn)); ?></td>
                        <th><?php echo $isEn ? 'Return date' : 'วันที่คืนรถ'; ?></th>
                        <td><?php echo htmlspecialchars(formalDocumentDate($booking['end_date'], $isEn)); ?></td>
                    </tr>
                    <tr>
                        <th><?php echo $isEn ? 'Rental period' : 'ระยะเวลาเช่า'; ?></th>
                        <td><?php echo (int) $days; ?> <?php echo $isEn ? ($days === 1 ? 'day' : 'days') : 'วัน'; ?></td>
                        <th><?php echo $isEn ? 'Booking created' : 'วันที่ทำรายการ'; ?></th>
                        <td><?php echo htmlspecialchars($createdText); ?></td>
                    </tr>
                </table>
            </section>

            <section class="formal-document-section">
                <h3><span>3</span><?php echo $isEn ? 'Payment and financial summary' : 'ข้อมูลการชำระเงินและสรุปยอด'; ?></h3>
                <table class="formal-amount-table">
                    <thead>
                        <tr>
                            <th><?php echo $isEn ? 'Description' : 'รายการ'; ?></th>
                            <th><?php echo $isEn ? 'Status / method' : 'สถานะ / วิธีชำระ'; ?></th>
                            <th><?php echo $isEn ? 'Amount (THB)' : 'จำนวนเงิน (บาท)'; ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><?php echo $isEn ? 'Motorcycle rental fee' : 'ค่าเช่ารถมอเตอร์ไซค์'; ?></td>
                            <td rowspan="2">
                                <?php echo htmlspecialchars(paymentMethodText($booking['payment_method'] ?? 'transfer', $isEn ? 'en' : 'th')); ?><br>
                                <small><?php echo htmlspecialchars(paymentStatusText($booking['payment_status'] ?? 'unpaid', $isEn ? 'en' : 'th')); ?></small>
                            </td>
                            <td><?php echo number_format($rentalFee, 2); ?></td>
                        </tr>
                        <tr>
                            <td><?php echo $isEn ? 'Refundable security deposit' : 'เงินมัดจำ'; ?></td>
                            <td><?php echo number_format($deposit, 2); ?></td>
                        </tr>
                        <tr class="formal-total-row">
                            <td colspan="2"><?php echo $isEn ? 'Total booking amount' : 'ยอดรวมการจอง'; ?></td>
                            <td><?php echo number_format($grandTotal, 2); ?></td>
                        </tr>
                        <tr class="formal-amount-words-row">
                            <th><?php echo $isEn ? 'Amount in words' : 'จำนวนเงินตัวอักษร'; ?></th>
                            <td colspan="2"><?php echo htmlspecialchars($amountInWords); ?></td>
                        </tr>
                    </tbody>
                </table>
            </section>

            <section class="formal-document-section formal-conditions-section">
                <h3><span>4</span><?php echo $isEn ? 'Conditions and use of this certificate' : 'เงื่อนไขและการใช้เอกสาร'; ?></h3>
                <ol>
                    <li><?php echo $isEn ? 'This certificate confirms the booking only. It is not a tax invoice, payment receipt, or vehicle rental agreement.' : 'เอกสารฉบับนี้ใช้เป็นหลักฐานยืนยันการจองเท่านั้น ไม่ใช่ใบกำกับภาษี ใบเสร็จรับเงิน หรือสัญญาเช่ารถ'; ?></li>
                    <li><?php echo $isEn ? 'The customer must present the original ID/passport and a valid motorcycle driving licence on the pickup date.' : 'ผู้จองต้องแสดงบัตรประชาชนหรือ Passport ตัวจริง และใบขับขี่รถจักรยานยนต์ที่ยังไม่หมดอายุในวันรับรถ'; ?></li>
                    <li><?php echo htmlspecialchars($settings['rental_terms'] ?? ($isEn ? 'The booking remains subject to the rental provider\'s terms.' : 'การจองอยู่ภายใต้เงื่อนไขการเช่าของร้าน')); ?></li>
                </ol>
                <?php if (!empty($booking['note'])): ?>
                    <p class="formal-note"><strong><?php echo $isEn ? 'Customer note:' : 'หมายเหตุจากผู้จอง:'; ?></strong> <?php echo nl2br(htmlspecialchars($booking['note'])); ?></p>
                <?php endif; ?>
            </section>

            <section class="formal-approval-section">
                <div class="formal-verification-block">
                    <strong><?php echo $isEn ? 'Electronic verification' : 'ข้อมูลตรวจสอบเอกสาร'; ?></strong>
                    <dl>
                        <div><dt><?php echo $isEn ? 'Booking reference' : 'เลขอ้างอิง'; ?></dt><dd><?php echo htmlspecialchars($reference); ?></dd></div>
                        <div><dt><?php echo $isEn ? 'Verification code' : 'รหัสตรวจสอบ'; ?></dt><dd><?php echo htmlspecialchars($verificationCode); ?></dd></div>
                        <div><dt><?php echo $isEn ? 'Booking status' : 'สถานะการจอง'; ?></dt><dd><?php echo htmlspecialchars(bookingStatusText($booking['booking_status'], $isEn ? 'en' : 'th')); ?></dd></div>
                    </dl>
                    <p><?php echo $isEn
                        ? 'The information on this document can be checked against the MotoRent system using the booking reference above.'
                        : 'สามารถตรวจสอบความถูกต้องของข้อมูลในเอกสารฉบับนี้กับระบบ MotoRent โดยใช้เลขอ้างอิงข้างต้น'; ?></p>
                </div>

                <div class="formal-signature-block">
                    <p><?php echo $isEn ? 'Certified by' : 'ขอรับรองว่าข้อมูลข้างต้นถูกต้อง'; ?></p>
                    <div class="formal-signature-space"></div>
                    <strong>(........................................................)</strong>
                    <span><?php echo $isEn ? 'Booking confirmation officer' : 'เจ้าหน้าที่ผู้รับรองการจอง'; ?></span>
                    <span><?php echo htmlspecialchars($settings['shop_name'] ?? 'MotoRent'); ?></span>
                    <small><?php echo $isEn ? 'Official stamp (if any)' : 'ตราประทับของร้าน (ถ้ามี)'; ?></small>
                </div>
            </section>

            <footer class="formal-document-footer">
                <span><?php echo $isEn ? 'System-generated document. Alteration of information may invalidate this certificate.' : 'เอกสารสร้างจากระบบอิเล็กทรอนิกส์ การแก้ไขข้อความหรือข้อมูลอาจทำให้เอกสารสิ้นผลการรับรอง'; ?></span>
                <strong><?php echo htmlspecialchars($confirmationNumber); ?></strong>
            </footer>
        </article>

        <div class="receipt-actions no-print">
            <button class="btn" type="button" onclick="window.print()"><?php echo $isEn ? 'Print / Save as PDF' : 'พิมพ์ / บันทึกเป็น PDF'; ?></button>
            <a class="btn secondary border" href="<?php echo htmlspecialchars($backUrl); ?>"><?php echo $isEn ? 'Back' : 'กลับ'; ?></a>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
