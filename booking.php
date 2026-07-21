<?php
require_once 'includes/lang.php';
$is_en = currentLang() === 'en';
$page_title = ($is_en ? 'Easy Booking' : 'จองรถแบบง่าย') . ' | ' . ($is_en ? 'Motorbike Rental System' : 'ระบบเช่ามอเตอร์ไซค์');
require_once 'config/db.php';
require_once 'includes/payment_helper.php';
require_once 'includes/settings.php';
require_once 'includes/image_helper.php';
require_once 'includes/account_verification.php';
require_once 'includes/user_auth.php';

ensureAccountVerificationColumns($conn);
ensurePaymentMethodColumn($conn);
ensureDepositColumns($conn);
requireUserLogin();

$user = currentUser($conn);
$settings = getSettings($conn);
$default_deposit_amount = (float) ($settings['rental_deposit_amount'] ?? 1000);

if (!isAccountApproved($user)) {
    include 'includes/header.php';
    ?>
    <section class="section">
        <div class="booking-empty-state">
            <div class="booking-empty-icon">!</div>
            <h2><?php echo $is_en ? 'Account verification required' : 'กรุณารอการตรวจสอบบัญชี'; ?></h2>
            <p><?php echo $is_en
                ? 'Your account must be approved by an administrator before you can book a bike.'
                : 'บัญชีของคุณต้องผ่านการอนุมัติจากผู้ดูแลก่อนจึงจะสามารถจองรถได้'; ?></p>
            <a class="btn" href="profile.php"><?php echo $is_en ? 'View account status' : 'ดูสถานะบัญชี'; ?></a>
            <a class="btn secondary border" href="index.php"><?php echo $is_en ? 'Back to home' : 'กลับหน้าแรก'; ?></a>
        </div>
    </section>
    <?php
    include 'includes/footer.php';
    exit;
}

$error = '';
$today = date('Y-m-d');
$selected_bike_id = isset($_GET['bike_id']) ? (int) $_GET['bike_id'] : 0;
$prefill_start = isset($_GET['start_date']) ? trim($_GET['start_date']) : '';
$prefill_end = isset($_GET['end_date']) ? trim($_GET['end_date']) : '';

$form = [
    'bike_id' => $selected_bike_id,
    'customer_type' => ($user['customer_type'] ?? 'thai') === 'foreigner' ? 'foreigner' : 'thai',
    'id_card' => '',
    'start_date' => $prefill_start,
    'end_date' => $prefill_end,
    'payment_method' => 'transfer',
    'note' => '',
];

$bikes = $conn->query("SELECT * FROM bikes WHERE status = 'available' ORDER BY name, color, license_plate")->fetchAll(PDO::FETCH_ASSOC);

$blocked_ranges = [];
try {
    $blocked_stmt = $conn->query("SELECT bike_id, start_date, end_date FROM bookings WHERE booking_status IN ('pending','approved') ORDER BY start_date");
    foreach ($blocked_stmt->fetchAll(PDO::FETCH_ASSOC) as $range) {
        $bikeId = (int) $range['bike_id'];
        if (!isset($blocked_ranges[$bikeId])) {
            $blocked_ranges[$bikeId] = [];
        }
        $blocked_ranges[$bikeId][] = [
            'start' => $range['start_date'],
            'end' => $range['end_date'],
        ];
    }
} catch (Throwable $e) {
    $blocked_ranges = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = [
        'bike_id' => (int) ($_POST['bike_id'] ?? 0),
        'customer_type' => ($_POST['customer_type'] ?? 'thai') === 'foreigner' ? 'foreigner' : 'thai',
        'id_card' => trim($_POST['id_card'] ?? ''),
        'start_date' => trim($_POST['start_date'] ?? ''),
        'end_date' => trim($_POST['end_date'] ?? ''),
        'payment_method' => in_array(($_POST['payment_method'] ?? 'transfer'), ['transfer', 'store_pay'], true)
            ? $_POST['payment_method']
            : 'transfer',
        'note' => trim($_POST['note'] ?? ''),
    ];

    $selected_bike_id = (int) $form['bike_id'];
    $bike_stmt = $conn->prepare("SELECT * FROM bikes WHERE id = ? AND status = 'available'");
    $bike_stmt->execute([$selected_bike_id]);
    $bike = $bike_stmt->fetch(PDO::FETCH_ASSOC);

    if (!$bike) {
        $error = $is_en ? 'The selected bike is not available. Please choose another bike.' : 'รถที่เลือกไม่พร้อมให้จอง กรุณาเลือกรถคันอื่น';
    } elseif (trim((string) ($user['full_name'] ?? '')) === '' || trim((string) ($user['phone'] ?? '')) === '') {
        $error = $is_en ? 'Please add your name and phone number in your profile before booking.' : 'กรุณาเพิ่มชื่อและเบอร์โทรศัพท์ในโปรไฟล์ก่อนทำการจอง';
    } elseif ($form['id_card'] === '' || $form['start_date'] === '' || $form['end_date'] === '') {
        $error = $is_en ? 'Please complete all required fields.' : 'กรุณากรอกข้อมูลที่จำเป็นให้ครบ';
    } elseif ($form['start_date'] < $today) {
        $error = $is_en ? 'Pickup date cannot be in the past.' : 'วันที่รับรถต้องไม่เป็นวันที่ผ่านมาแล้ว';
    } elseif (strtotime($form['end_date']) < strtotime($form['start_date'])) {
        $error = $is_en ? 'Return date cannot be earlier than pickup date.' : 'วันที่คืนรถต้องไม่ก่อนวันที่รับรถ';
    } else {
        $conflict_stmt = $conn->prepare("SELECT COUNT(*) FROM bookings WHERE bike_id = ? AND booking_status IN ('pending','approved') AND start_date <= ? AND end_date >= ?");
        $conflict_stmt->execute([$selected_bike_id, $form['end_date'], $form['start_date']]);
        $conflict_count = (int) $conflict_stmt->fetchColumn();

        if ($conflict_count > 0) {
            $error = $is_en
                ? 'This bike is already booked for the selected dates. Please choose different dates or another bike.'
                : 'รถคันนี้มีรายการจองในช่วงวันที่เลือกแล้ว กรุณาเปลี่ยนวันที่หรือเลือกรถคันอื่น';
        } else {
            $days = (int) floor((strtotime($form['end_date']) - strtotime($form['start_date'])) / 86400) + 1;
            $total_price = $days * (float) $bike['price_per_day'];
            $deposit_amount = $default_deposit_amount;
            $document_type = $form['customer_type'] === 'foreigner' ? 'Passport' : 'Thai ID Card';
            $customer_note = $form['customer_type'] === 'foreigner'
                ? '[Foreign customer | Document: Passport | IDP/Driving License required at pickup] '
                : '[Thai customer | Document: Thai ID Card] ';
            $booking_note = trim($customer_note . $form['note']);

            $stmt = $conn->prepare(
                'INSERT INTO bookings
                (account_id, bike_id, customer_name, customer_phone, customer_email, id_card, start_date, end_date, total_price, deposit_amount, deposit_status, payment_status, payment_method, note)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $user['id'],
                $selected_bike_id,
                $user['full_name'],
                $user['phone'],
                $user['email'],
                $form['id_card'],
                $form['start_date'],
                $form['end_date'],
                $total_price,
                $deposit_amount,
                'unpaid',
                'unpaid',
                $form['payment_method'],
                $booking_note,
            ]);

            header('Location: booking_success.php?id=' . $conn->lastInsertId());
            exit;
        }
    }
}

$bike_data = [];
foreach ($bikes as $bike) {
    $bike_data[(int) $bike['id']] = [
        'id' => (int) $bike['id'],
        'name' => $bike['name'],
        'brand' => $bike['brand'] ?? '',
        'color' => $bike['color'] ?? '',
        'license_plate' => $bike['license_plate'] ?? '',
        'price' => (float) $bike['price_per_day'],
        'image' => bikeImageUrl($bike['image_url'] ?? ''),
    ];
}

$user_initial_source = trim((string) ($user['full_name'] ?? 'U'));
$user_initial = function_exists('mb_substr')
    ? mb_substr($user_initial_source !== '' ? $user_initial_source : 'U', 0, 1, 'UTF-8')
    : substr($user_initial_source !== '' ? $user_initial_source : 'U', 0, 1);

$initial_step = 1;
if ($error !== '') {
    if ($form['bike_id'] && $form['start_date'] && $form['end_date'] && $form['id_card'] === '') {
        $initial_step = 2;
    }
}

include 'includes/header.php';
?>
<section class="section easy-booking-page">
    <div class="easy-booking-head">
        <div>
            <span class="eyebrow"><?php echo $is_en ? 'Easy booking' : 'จองง่าย ไม่ซับซ้อน'; ?></span>
            <h1><?php echo $is_en ? 'Book your motorbike in 3 simple steps' : 'จองมอเตอร์ไซค์ง่าย ๆ เพียง 3 ขั้นตอน'; ?></h1>
            <p><?php echo $is_en
                ? 'Choose a bike and dates, confirm your information, then review everything before submitting.'
                : 'เลือกรถและวันที่ ตรวจสอบข้อมูล แล้วดูสรุปก่อนยืนยัน ระบบจะบอกราคาและขั้นตอนถัดไปให้ทั้งหมด'; ?></p>
        </div>
        <a class="btn secondary border" href="bikes.php"><?php echo $is_en ? 'Choose another bike' : 'กลับไปเลือกรถ'; ?></a>
    </div>

    <ol class="booking-progress" aria-label="<?php echo $is_en ? 'Booking progress' : 'ขั้นตอนการจอง'; ?>">
        <li class="booking-progress-item active" data-progress-step="1">
            <span class="booking-progress-number">1</span>
            <span><strong><?php echo $is_en ? 'Bike & dates' : 'รถและวันที่'; ?></strong><small><?php echo $is_en ? 'Choose what you need' : 'เลือกคันและช่วงเช่า'; ?></small></span>
        </li>
        <li class="booking-progress-item" data-progress-step="2">
            <span class="booking-progress-number">2</span>
            <span><strong><?php echo $is_en ? 'Your details' : 'ข้อมูลผู้จอง'; ?></strong><small><?php echo $is_en ? 'Documents & payment' : 'เอกสารและวิธีชำระ'; ?></small></span>
        </li>
        <li class="booking-progress-item" data-progress-step="3">
            <span class="booking-progress-number">3</span>
            <span><strong><?php echo $is_en ? 'Review' : 'ตรวจสอบ'; ?></strong><small><?php echo $is_en ? 'Confirm before booking' : 'เช็กก่อนยืนยัน'; ?></small></span>
        </li>
        <li class="booking-progress-item" data-progress-step="4">
            <span class="booking-progress-number">4</span>
            <span><strong><?php echo $is_en ? 'Complete' : 'สำเร็จ'; ?></strong><small><?php echo $is_en ? 'Get booking number' : 'รับเลขที่การจอง'; ?></small></span>
        </li>
    </ol>

    <?php if ($error): ?>
        <div class="alert error booking-server-error" role="alert"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <?php if (count($bikes) === 0): ?>
        <div class="booking-empty-state">
            <div class="booking-empty-icon">0</div>
            <h2><?php echo $is_en ? 'No bikes are available right now' : 'ขณะนี้ยังไม่มีรถที่พร้อมให้จอง'; ?></h2>
            <p><?php echo $is_en ? 'Please check the bike list again later.' : 'กรุณากลับมาตรวจสอบรายการรถอีกครั้งภายหลัง'; ?></p>
            <a class="btn" href="bikes.php"><?php echo $is_en ? 'View bike list' : 'ดูรายการรถ'; ?></a>
        </div>
    <?php else: ?>
        <form id="easy-booking-form" class="easy-booking-form" method="post" novalidate accept-charset="UTF-8">
            <div class="booking-layout">
                <div class="booking-main">
                    <section class="booking-step-panel active" data-booking-step="1">
                        <div class="booking-panel-head">
                            <span class="step-kicker"><?php echo $is_en ? 'Step 1 of 3' : 'ขั้นตอนที่ 1 จาก 3'; ?></span>
                            <h2><?php echo $is_en ? 'Choose a bike and rental dates' : 'เลือกรถและช่วงวันที่ต้องการเช่า'; ?></h2>
                            <p><?php echo $is_en ? 'The system calculates the price and checks date conflicts automatically.' : 'ระบบจะคำนวณราคาและตรวจสอบช่วงวันที่ซ้ำให้อัตโนมัติ'; ?></p>
                        </div>

                        <div class="form-grid">
                            <div class="field full">
                                <label for="bike_id"><?php echo $is_en ? 'Motorbike' : 'มอเตอร์ไซค์ที่ต้องการ'; ?> <span class="required-mark">*</span></label>
                                <select name="bike_id" id="bike_id">
                                    <option value=""><?php echo $is_en ? '-- Choose a bike --' : '-- เลือกรถที่ต้องการเช่า --'; ?></option>
                                    <?php foreach ($bikes as $bike): ?>
                                        <option value="<?php echo (int) $bike['id']; ?>" <?php echo (int) $form['bike_id'] === (int) $bike['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($bike['name']); ?> · <?php echo htmlspecialchars($bike['color'] ?: '-'); ?> · <?php echo htmlspecialchars($bike['license_plate']); ?> · <?php echo number_format($bike['price_per_day']); ?> <?php echo $is_en ? 'THB/day' : 'บาท/วัน'; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="field-error" id="bike_id_error"></div>
                            </div>

                            <div class="field">
                                <label for="start_date"><?php echo $is_en ? 'Pickup date' : 'วันที่รับรถ'; ?> <span class="required-mark">*</span></label>
                                <input type="date" name="start_date" id="start_date" min="<?php echo $today; ?>" value="<?php echo htmlspecialchars($form['start_date']); ?>">
                                <small><?php echo $is_en ? 'Choose today or a future date.' : 'เลือกได้ตั้งแต่วันนี้เป็นต้นไป'; ?></small>
                                <div class="field-error" id="start_date_error"></div>
                            </div>
                            <div class="field">
                                <label for="end_date"><?php echo $is_en ? 'Return date' : 'วันที่คืนรถ'; ?> <span class="required-mark">*</span></label>
                                <input type="date" name="end_date" id="end_date" min="<?php echo $today; ?>" value="<?php echo htmlspecialchars($form['end_date']); ?>">
                                <small><?php echo $is_en ? 'Same-day rental counts as 1 day.' : 'รับและคืนวันเดียวกันคิดเป็น 1 วัน'; ?></small>
                                <div class="field-error" id="end_date_error"></div>
                            </div>
                        </div>

                        <div class="availability-feedback neutral" id="availability_feedback" aria-live="polite">
                            <span class="availability-icon">i</span>
                            <div><strong><?php echo $is_en ? 'Choose a bike and dates' : 'เลือกรถและวันที่'; ?></strong><p><?php echo $is_en ? 'Availability will appear here.' : 'ระบบจะแจ้งผลว่ารถว่างหรือไม่ตรงนี้'; ?></p></div>
                        </div>
                        <a class="availability-calendar-link" id="availability_calendar_link" href="#" hidden><?php echo $is_en ? 'View this bike’s availability calendar' : 'ดูปฏิทินวันว่างของรถคันนี้'; ?> →</a>

                        <div class="booking-step-actions">
                            <a class="btn secondary border" href="bikes.php"><?php echo $is_en ? 'Back' : 'ย้อนกลับ'; ?></a>
                            <button class="btn" type="button" data-next-step="2"><?php echo $is_en ? 'Continue to your details' : 'ต่อไป: ข้อมูลผู้จอง'; ?> <span aria-hidden="true">→</span></button>
                        </div>
                    </section>

                    <section class="booking-step-panel" data-booking-step="2">
                        <div class="booking-panel-head">
                            <span class="step-kicker"><?php echo $is_en ? 'Step 2 of 3' : 'ขั้นตอนที่ 2 จาก 3'; ?></span>
                            <h2><?php echo $is_en ? 'Confirm your details and payment method' : 'ตรวจสอบข้อมูลและเลือกวิธีชำระเงิน'; ?></h2>
                            <p><?php echo $is_en ? 'Your account information is filled in automatically.' : 'ข้อมูลบัญชีถูกเติมให้อัตโนมัติ คุณกรอกเฉพาะข้อมูลเอกสารที่จำเป็น'; ?></p>
                        </div>

                        <div class="customer-autofill-card">
                            <div class="customer-avatar"><?php echo htmlspecialchars($user_initial); ?></div>
                            <div>
                                <strong><?php echo htmlspecialchars($user['full_name'] ?? '-'); ?></strong>
                                <span><?php echo htmlspecialchars($user['phone'] ?? '-'); ?> · <?php echo htmlspecialchars($user['email'] ?? '-'); ?></span>
                            </div>
                            <a href="profile.php"><?php echo $is_en ? 'Edit profile' : 'แก้ไขโปรไฟล์'; ?></a>
                        </div>

                        <div class="form-grid">
                            <div class="field full">
                                <label><?php echo $is_en ? 'Customer type' : 'ประเภทลูกค้า'; ?></label>
                                <div class="customer-type-switch booking-type-switch">
                                    <button type="button" class="customer-type-btn" data-type="thai"><?php echo $is_en ? 'Thai customer' : 'ลูกค้าคนไทย'; ?></button>
                                    <button type="button" class="customer-type-btn" data-type="foreigner"><?php echo $is_en ? 'Foreign customer' : 'ลูกค้าต่างชาติ'; ?></button>
                                </div>
                                <input type="hidden" name="customer_type" id="customer_type" value="<?php echo htmlspecialchars($form['customer_type']); ?>">
                            </div>

                            <div class="field full foreign-booking-note" id="foreign_booking_note">
                                <strong><?php echo $is_en ? 'Documents for foreign customers' : 'เอกสารสำหรับลูกค้าต่างชาติ'; ?></strong>
                                <p><?php echo $is_en
                                    ? 'Enter your passport number and bring your original passport, motorcycle driving licence and International Driving Permit (IDP) on pickup.'
                                    : 'กรอกเลข Passport และนำ Passport ตัวจริง ใบขับขี่รถจักรยานยนต์ และใบขับขี่สากล (IDP) มาแสดงในวันรับรถ'; ?></p>
                            </div>

                            <div class="field full">
                                <label for="id_card" id="document_label"><?php echo $is_en ? 'Thai ID card number' : 'เลขบัตรประชาชน'; ?> <span class="required-mark">*</span></label>
                                <input type="text" name="id_card" id="id_card" value="<?php echo htmlspecialchars($form['id_card']); ?>" autocomplete="off">
                                <small id="document_help"><?php echo $is_en ? 'Enter the document number used for this booking.' : 'กรอกเลขเอกสารที่ใช้ในการจองครั้งนี้'; ?></small>
                                <div class="field-error" id="id_card_error"></div>
                            </div>

                            <div class="field full">
                                <label><?php echo $is_en ? 'Payment method' : 'วิธีชำระเงิน'; ?> <span class="required-mark">*</span></label>
                                <div class="payment-method-grid easy-payment-grid">
                                    <label class="payment-method-card">
                                        <input type="radio" name="payment_method" value="transfer" <?php echo $form['payment_method'] === 'transfer' ? 'checked' : ''; ?>>
                                        <span class="payment-method-icon">QR</span>
                                        <span class="payment-method-copy">
                                            <strong><?php echo $is_en ? 'Transfer / QR payment' : 'โอนเงิน / สแกน QR'; ?></strong>
                                            <span><?php echo $is_en ? 'Book first, then upload a payment slip for verification.' : 'จองเสร็จแล้วโอนเงินและอัปโหลดสลิปให้ร้านตรวจสอบ'; ?></span>
                                        </span>
                                    </label>
                                    <label class="payment-method-card">
                                        <input type="radio" name="payment_method" value="store_pay" <?php echo $form['payment_method'] === 'store_pay' ? 'checked' : ''; ?>>
                                        <span class="payment-method-icon">฿</span>
                                        <span class="payment-method-copy">
                                            <strong><?php echo $is_en ? 'Pay at the shop' : 'ชำระเงินที่หน้าร้าน'; ?></strong>
                                            <span><?php echo $is_en ? 'Pay when collecting the bike and bring original documents.' : 'ชำระในวันรับรถ พร้อมนำเอกสารตัวจริงมาแสดง'; ?></span>
                                        </span>
                                    </label>
                                </div>
                            </div>

                            <div class="field full">
                                <label for="note"><?php echo $is_en ? 'Additional request (optional)' : 'คำขอเพิ่มเติม (ไม่บังคับ)'; ?></label>
                                <textarea name="note" id="note" placeholder="<?php echo $is_en ? 'Example: I need two helmets' : 'ตัวอย่าง: ต้องการหมวกกันน็อก 2 ใบ'; ?>"><?php echo htmlspecialchars($form['note']); ?></textarea>
                            </div>
                        </div>

                        <div class="document-reminder-card">
                            <strong><?php echo $is_en ? 'Please prepare for pickup' : 'เอกสารที่ควรเตรียมในวันรับรถ'; ?></strong>
                            <span><?php echo $is_en ? 'Original ID/passport · Motorcycle driving licence · Booking confirmation' : 'บัตรประชาชนหรือ Passport ตัวจริง · ใบขับขี่รถจักรยานยนต์ · หลักฐานการจอง'; ?></span>
                        </div>

                        <div class="booking-step-actions">
                            <button class="btn secondary border" type="button" data-prev-step="1">← <?php echo $is_en ? 'Bike & dates' : 'กลับไปเลือกรถและวันที่'; ?></button>
                            <button class="btn" type="button" data-next-step="3"><?php echo $is_en ? 'Review booking' : 'ต่อไป: ตรวจสอบรายการ'; ?> <span aria-hidden="true">→</span></button>
                        </div>
                    </section>

                    <section class="booking-step-panel" data-booking-step="3">
                        <div class="booking-panel-head">
                            <span class="step-kicker"><?php echo $is_en ? 'Step 3 of 3' : 'ขั้นตอนที่ 3 จาก 3'; ?></span>
                            <h2><?php echo $is_en ? 'Review before confirming' : 'ตรวจสอบข้อมูลก่อนยืนยันการจอง'; ?></h2>
                            <p><?php echo $is_en ? 'Please make sure the bike, dates and payment method are correct.' : 'กรุณาตรวจสอบรถ วันที่ และวิธีชำระเงินให้ถูกต้องก่อนกดยืนยัน'; ?></p>
                        </div>

                        <div class="booking-review-grid">
                            <div class="review-card review-bike-card">
                                <span class="review-label"><?php echo $is_en ? 'Selected bike' : 'รถที่เลือก'; ?></span>
                                <div class="review-bike-row">
                                    <img id="review_bike_image" src="assets/img/bike-placeholder.svg" alt="">
                                    <div><strong id="review_bike_name">-</strong><span id="review_bike_meta">-</span></div>
                                </div>
                            </div>
                            <div class="review-card">
                                <span class="review-label"><?php echo $is_en ? 'Rental dates' : 'ช่วงวันที่เช่า'; ?></span>
                                <strong id="review_dates">-</strong>
                                <span id="review_days">-</span>
                            </div>
                            <div class="review-card">
                                <span class="review-label"><?php echo $is_en ? 'Renter' : 'ผู้จอง'; ?></span>
                                <strong><?php echo htmlspecialchars($user['full_name'] ?? '-'); ?></strong>
                                <span><?php echo htmlspecialchars($user['phone'] ?? '-'); ?></span>
                                <span id="review_document">-</span>
                            </div>
                            <div class="review-card">
                                <span class="review-label"><?php echo $is_en ? 'Payment method' : 'วิธีชำระเงิน'; ?></span>
                                <strong id="review_payment_method">-</strong>
                                <span id="review_payment_help">-</span>
                            </div>
                        </div>

                        <div class="final-price-card">
                            <div><span><?php echo $is_en ? 'Rental fee' : 'ค่าเช่ารถ'; ?></span><strong id="review_rental_fee">-</strong></div>
                            <div><span><?php echo $is_en ? 'Refundable deposit' : 'เงินมัดจำ'; ?></span><strong><?php echo number_format($default_deposit_amount); ?> <?php echo $is_en ? 'THB' : 'บาท'; ?></strong></div>
                            <div class="grand-total"><span><?php echo $is_en ? 'Amount to pay' : 'ยอดที่ต้องชำระ'; ?></span><strong id="review_grand_total">-</strong></div>
                            <small><?php echo $is_en
                                ? 'The deposit is returned after the bike is returned, subject to shop terms.'
                                : 'เงินมัดจำจะคืนให้หลังคืนรถ หากไม่มีค่าปรับหรือความเสียหายตามเงื่อนไขร้าน'; ?></small>
                        </div>

                        <label class="booking-confirm-check">
                            <input type="checkbox" id="booking_confirm">
                            <span><?php echo $is_en
                                ? 'I have checked the information and agree to follow the rental terms.'
                                : 'ฉันตรวจสอบข้อมูลแล้ว และยอมรับว่าจะปฏิบัติตามเงื่อนไขการเช่าของร้าน'; ?></span>
                        </label>
                        <div class="field-error" id="booking_confirm_error"></div>

                        <div class="booking-step-actions">
                            <button class="btn secondary border" type="button" data-prev-step="2">← <?php echo $is_en ? 'Edit details' : 'กลับไปแก้ข้อมูล'; ?></button>
                            <button class="btn booking-submit-btn" id="booking_submit" type="submit"><?php echo $is_en ? 'Confirm booking' : 'ยืนยันการจอง'; ?></button>
                        </div>
                    </section>
                </div>

                <aside class="booking-summary-sidebar">
                    <div class="selected-bike-preview" id="selected_bike_preview">
                        <img id="summary_bike_image" src="assets/img/bike-placeholder.svg" alt="">
                        <div class="selected-bike-copy">
                            <span><?php echo $is_en ? 'Your selection' : 'รายการที่คุณเลือก'; ?></span>
                            <strong id="summary_bike_name"><?php echo $is_en ? 'No bike selected' : 'ยังไม่ได้เลือกรถ'; ?></strong>
                            <small id="summary_bike_meta"><?php echo $is_en ? 'Choose a bike to see details.' : 'เลือกรถเพื่อดูรายละเอียด'; ?></small>
                        </div>
                    </div>
                    <div class="summary-price-list">
                        <div><span><?php echo $is_en ? 'Daily price' : 'ราคาต่อวัน'; ?></span><strong id="summary_daily_price">-</strong></div>
                        <div><span><?php echo $is_en ? 'Rental period' : 'ระยะเวลาเช่า'; ?></span><strong id="summary_days">-</strong></div>
                        <div><span><?php echo $is_en ? 'Rental fee' : 'ค่าเช่ารถ'; ?></span><strong id="summary_rental_fee">-</strong></div>
                        <div><span><?php echo $is_en ? 'Deposit' : 'เงินมัดจำ'; ?></span><strong><?php echo number_format($default_deposit_amount); ?> <?php echo $is_en ? 'THB' : 'บาท'; ?></strong></div>
                    </div>
                    <div class="summary-total-row">
                        <span><?php echo $is_en ? 'Amount to pay' : 'ยอดที่ต้องชำระ'; ?></span>
                        <strong id="summary_grand_total">-</strong>
                    </div>
                    <p class="summary-note"><?php echo $is_en ? 'You can review everything again before confirming.' : 'คุณยังสามารถตรวจสอบข้อมูลทั้งหมดอีกครั้งก่อนยืนยัน'; ?></p>
                </aside>
            </div>

            <div class="booking-mobile-bar">
                <div><span><?php echo $is_en ? 'Amount to pay' : 'ยอดที่ต้องชำระ'; ?></span><strong id="mobile_grand_total">-</strong></div>
                <button type="button" class="btn" id="mobile_next_button"><?php echo $is_en ? 'Continue' : 'ดำเนินการต่อ'; ?></button>
            </div>
        </form>
    <?php endif; ?>
</section>

<?php if (count($bikes) > 0): ?>
<script>
(function () {
    'use strict';

    const bikeData = <?php echo json_encode($bike_data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const blockedRanges = <?php echo json_encode($blocked_ranges, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const depositAmount = <?php echo json_encode($default_deposit_amount); ?>;
    const isEn = <?php echo $is_en ? 'true' : 'false'; ?>;
    const today = <?php echo json_encode($today); ?>;
    let currentStep = <?php echo (int) $initial_step; ?>;

    const form = document.getElementById('easy-booking-form');
    const panels = Array.from(document.querySelectorAll('[data-booking-step]'));
    const progressItems = Array.from(document.querySelectorAll('[data-progress-step]'));
    const bikeSelect = document.getElementById('bike_id');
    const startInput = document.getElementById('start_date');
    const endInput = document.getElementById('end_date');
    const documentInput = document.getElementById('id_card');
    const customerTypeInput = document.getElementById('customer_type');
    const confirmInput = document.getElementById('booking_confirm');
    const submitButton = document.getElementById('booking_submit');
    const mobileNextButton = document.getElementById('mobile_next_button');

    const text = {
        chooseBike: isEn ? 'Please choose a motorbike.' : 'กรุณาเลือกรถที่ต้องการเช่า',
        chooseStart: isEn ? 'Please choose a pickup date.' : 'กรุณาเลือกวันที่รับรถ',
        chooseEnd: isEn ? 'Please choose a return date.' : 'กรุณาเลือกวันที่คืนรถ',
        pastDate: isEn ? 'Pickup date cannot be in the past.' : 'วันที่รับรถต้องไม่เป็นวันที่ผ่านมาแล้ว',
        invalidRange: isEn ? 'Return date cannot be earlier than pickup date.' : 'วันที่คืนรถต้องไม่ก่อนวันที่รับรถ',
        unavailableTitle: isEn ? 'This bike is not available for these dates' : 'รถคันนี้ไม่ว่างในช่วงวันที่เลือก',
        unavailableText: isEn ? 'Please change the dates or choose another bike.' : 'กรุณาเปลี่ยนช่วงวันที่หรือเลือกรถคันอื่น',
        availableTitle: isEn ? 'Bike available' : 'รถว่าง พร้อมจอง',
        availableText: isEn ? 'You can continue to the next step.' : 'คุณสามารถดำเนินการขั้นตอนถัดไปได้',
        waitingTitle: isEn ? 'Waiting for your dates' : 'รอเลือกวันที่',
        waitingText: isEn ? 'Choose pickup and return dates to check availability.' : 'เลือกวันที่รับและคืนรถเพื่อให้ระบบตรวจสอบรถว่าง',
        documentRequired: isEn ? 'Please enter your document number.' : 'กรุณากรอกเลขเอกสาร',
        confirmRequired: isEn ? 'Please confirm that you checked the information.' : 'กรุณาติ๊กยืนยันว่าตรวจสอบข้อมูลแล้ว',
        day: isEn ? 'day' : 'วัน',
        days: isEn ? 'days' : 'วัน',
        transfer: isEn ? 'Transfer / QR payment' : 'โอนเงิน / สแกน QR',
        transferHelp: isEn ? 'Upload your payment slip after booking.' : 'อัปโหลดสลิปหลังจากจองสำเร็จ',
        storePay: isEn ? 'Pay at the shop' : 'ชำระเงินที่หน้าร้าน',
        storePayHelp: isEn ? 'Pay when collecting the bike.' : 'ชำระในวันมารับรถ',
        thaiId: isEn ? 'Thai ID card number' : 'เลขบัตรประชาชน',
        passport: isEn ? 'Passport number' : 'เลข Passport',
        continueText: isEn ? 'Continue' : 'ดำเนินการต่อ',
        confirmText: isEn ? 'Confirm booking' : 'ยืนยันการจอง',
        submittingText: isEn ? 'Saving booking…' : 'กำลังบันทึกการจอง…'
    };

    function money(value) {
        return Number(value || 0).toLocaleString('en-US', { maximumFractionDigits: 0 }) + (isEn ? ' THB' : ' บาท');
    }

    function parseDate(value) {
        if (!value) return null;
        const parts = value.split('-').map(Number);
        if (parts.length !== 3) return null;
        return new Date(parts[0], parts[1] - 1, parts[2]);
    }

    function rentalDays() {
        const start = parseDate(startInput.value);
        const end = parseDate(endInput.value);
        if (!start || !end || end < start) return 0;
        return Math.floor((end.getTime() - start.getTime()) / 86400000) + 1;
    }

    function selectedBike() {
        return bikeData[String(bikeSelect.value)] || bikeData[Number(bikeSelect.value)] || null;
    }

    function hasConflict() {
        const bikeId = String(bikeSelect.value || '');
        if (!bikeId || !startInput.value || !endInput.value) return false;
        const ranges = blockedRanges[bikeId] || blockedRanges[Number(bikeId)] || [];
        return ranges.some(range => range.start <= endInput.value && range.end >= startInput.value);
    }

    function setFieldError(id, message) {
        const errorBox = document.getElementById(id + '_error');
        const input = document.getElementById(id);
        if (errorBox) errorBox.textContent = message || '';
        if (input) input.classList.toggle('input-error', Boolean(message));
    }

    function clearStepErrors(step) {
        if (step === 1) {
            setFieldError('bike_id', '');
            setFieldError('start_date', '');
            setFieldError('end_date', '');
        }
        if (step === 2) setFieldError('id_card', '');
        if (step === 3) {
            const box = document.getElementById('booking_confirm_error');
            if (box) box.textContent = '';
        }
    }

    function updateAvailability() {
        const box = document.getElementById('availability_feedback');
        if (!box) return;

        box.className = 'availability-feedback neutral';
        if (!bikeSelect.value || !startInput.value || !endInput.value) {
            box.innerHTML = '<span class="availability-icon">i</span><div><strong>' + text.waitingTitle + '</strong><p>' + text.waitingText + '</p></div>';
            return;
        }

        if (endInput.value < startInput.value || startInput.value < today) {
            box.className = 'availability-feedback unavailable';
            box.innerHTML = '<span class="availability-icon">!</span><div><strong>' + (startInput.value < today ? text.pastDate : text.invalidRange) + '</strong><p>' + text.unavailableText + '</p></div>';
            return;
        }

        if (hasConflict()) {
            box.className = 'availability-feedback unavailable';
            box.innerHTML = '<span class="availability-icon">×</span><div><strong>' + text.unavailableTitle + '</strong><p>' + text.unavailableText + '</p></div>';
        } else {
            box.className = 'availability-feedback available';
            box.innerHTML = '<span class="availability-icon">✓</span><div><strong>' + text.availableTitle + '</strong><p>' + text.availableText + '</p></div>';
        }
    }

    function updateSummary() {
        const bike = selectedBike();
        const days = rentalDays();
        const rentalFee = bike && days ? Number(bike.price) * days : 0;
        const total = bike && days ? rentalFee + Number(depositAmount) : 0;

        const image = bike ? bike.image : 'assets/img/bike-placeholder.svg';
        const name = bike ? bike.name : (isEn ? 'No bike selected' : 'ยังไม่ได้เลือกรถ');
        const meta = bike
            ? [bike.color || '-', bike.license_plate || '-'].join(' · ')
            : (isEn ? 'Choose a bike to see details.' : 'เลือกรถเพื่อดูรายละเอียด');

        const calendarLink = document.getElementById('availability_calendar_link');
        if (calendarLink) {
            calendarLink.hidden = !bike;
            calendarLink.href = bike ? 'bike_calendar.php?bike_id=' + encodeURIComponent(bike.id) : '#';
        }

        document.getElementById('summary_bike_image').src = image;
        document.getElementById('summary_bike_name').textContent = name;
        document.getElementById('summary_bike_meta').textContent = meta;
        document.getElementById('summary_daily_price').textContent = bike ? money(bike.price) : '-';
        document.getElementById('summary_days').textContent = days ? days + ' ' + (days === 1 ? text.day : text.days) : '-';
        document.getElementById('summary_rental_fee').textContent = rentalFee ? money(rentalFee) : '-';
        document.getElementById('summary_grand_total').textContent = total ? money(total) : '-';
        document.getElementById('mobile_grand_total').textContent = total ? money(total) : '-';

        document.getElementById('review_bike_image').src = image;
        document.getElementById('review_bike_name').textContent = name;
        document.getElementById('review_bike_meta').textContent = meta;
        document.getElementById('review_dates').textContent = startInput.value && endInput.value
            ? startInput.value + ' → ' + endInput.value
            : '-';
        document.getElementById('review_days').textContent = days ? days + ' ' + (days === 1 ? text.day : text.days) : '-';
        document.getElementById('review_rental_fee').textContent = rentalFee ? money(rentalFee) : '-';
        document.getElementById('review_grand_total').textContent = total ? money(total) : '-';

        const customerType = customerTypeInput.value;
        document.getElementById('review_document').textContent = (customerType === 'foreigner' ? text.passport : text.thaiId) + ': ' + (documentInput.value || '-');

        const paymentMethod = form.querySelector('input[name="payment_method"]:checked')?.value || 'transfer';
        document.getElementById('review_payment_method').textContent = paymentMethod === 'store_pay' ? text.storePay : text.transfer;
        document.getElementById('review_payment_help').textContent = paymentMethod === 'store_pay' ? text.storePayHelp : text.transferHelp;
    }

    function validateStep(step) {
        clearStepErrors(step);
        let valid = true;

        if (step === 1) {
            if (!bikeSelect.value) {
                setFieldError('bike_id', text.chooseBike);
                valid = false;
            }
            if (!startInput.value) {
                setFieldError('start_date', text.chooseStart);
                valid = false;
            } else if (startInput.value < today) {
                setFieldError('start_date', text.pastDate);
                valid = false;
            }
            if (!endInput.value) {
                setFieldError('end_date', text.chooseEnd);
                valid = false;
            } else if (startInput.value && endInput.value < startInput.value) {
                setFieldError('end_date', text.invalidRange);
                valid = false;
            }
            if (valid && hasConflict()) {
                setFieldError('end_date', text.unavailableText);
                valid = false;
            }
        }

        if (step === 2 && !documentInput.value.trim()) {
            setFieldError('id_card', text.documentRequired);
            valid = false;
        }

        if (step === 3 && !confirmInput.checked) {
            const box = document.getElementById('booking_confirm_error');
            if (box) box.textContent = text.confirmRequired;
            valid = false;
        }

        if (!valid) {
            const firstError = panels[step - 1]?.querySelector('.input-error, .field-error:not(:empty)');
            if (firstError) firstError.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }

        return valid;
    }

    function showStep(step) {
        currentStep = Math.max(1, Math.min(3, Number(step) || 1));
        panels.forEach(panel => panel.classList.toggle('active', Number(panel.dataset.bookingStep) === currentStep));
        progressItems.forEach(item => {
            const itemStep = Number(item.dataset.progressStep);
            item.classList.toggle('active', itemStep === currentStep);
            item.classList.toggle('done', itemStep < currentStep);
        });

        updateSummary();
        updateMobileButton();
        window.scrollTo({ top: document.querySelector('.booking-progress').offsetTop - 90, behavior: 'smooth' });
    }

    function setCustomerType(type) {
        customerTypeInput.value = type;
        document.querySelectorAll('.booking-type-switch .customer-type-btn').forEach(button => {
            button.classList.toggle('active', button.dataset.type === type);
        });

        const note = document.getElementById('foreign_booking_note');
        const label = document.getElementById('document_label');
        const help = document.getElementById('document_help');
        if (note) note.style.display = type === 'foreigner' ? 'block' : 'none';
        if (label) label.innerHTML = (type === 'foreigner' ? text.passport : text.thaiId) + ' <span class="required-mark">*</span>';
        if (help) help.textContent = type === 'foreigner'
            ? (isEn ? 'Use the passport number that you will show at pickup.' : 'ใช้เลข Passport ที่จะนำมาแสดงในวันรับรถ')
            : (isEn ? 'Use the Thai ID card number that you will show at pickup.' : 'ใช้เลขบัตรประชาชนที่จะนำมาแสดงในวันรับรถ');
        documentInput.placeholder = type === 'foreigner' ? text.passport : text.thaiId;
        updateSummary();
    }

    function updateMobileButton() {
        if (!mobileNextButton) return;
        mobileNextButton.textContent = currentStep === 3 ? text.confirmText : text.continueText;
    }

    document.querySelectorAll('[data-next-step]').forEach(button => {
        button.addEventListener('click', function () {
            if (validateStep(currentStep)) showStep(Number(button.dataset.nextStep));
        });
    });

    document.querySelectorAll('[data-prev-step]').forEach(button => {
        button.addEventListener('click', function () {
            showStep(Number(button.dataset.prevStep));
        });
    });

    document.querySelectorAll('.booking-type-switch .customer-type-btn').forEach(button => {
        button.addEventListener('click', () => setCustomerType(button.dataset.type));
    });

    [bikeSelect, startInput, endInput].forEach(input => {
        input.addEventListener('change', function () {
            if (input === startInput && startInput.value) {
                endInput.min = startInput.value;
                if (endInput.value && endInput.value < startInput.value) endInput.value = startInput.value;
            }
            clearStepErrors(1);
            updateAvailability();
            updateSummary();
        });
        input.addEventListener('input', function () {
            updateAvailability();
            updateSummary();
        });
    });

    documentInput.addEventListener('input', updateSummary);
    form.querySelectorAll('input[name="payment_method"]').forEach(input => input.addEventListener('change', updateSummary));
    confirmInput.addEventListener('change', function () {
        if (confirmInput.checked) document.getElementById('booking_confirm_error').textContent = '';
    });

    mobileNextButton.addEventListener('click', function () {
        if (currentStep < 3) {
            if (validateStep(currentStep)) showStep(currentStep + 1);
        } else if (validateStep(3)) {
            form.requestSubmit(submitButton);
        }
    });

    form.addEventListener('submit', function (event) {
        let firstInvalidStep = 0;
        for (let step = 1; step <= 3; step++) {
            if (!validateStep(step)) {
                firstInvalidStep = step;
                break;
            }
        }

        if (firstInvalidStep) {
            event.preventDefault();
            showStep(firstInvalidStep);
            return;
        }

        submitButton.disabled = true;
        submitButton.textContent = text.submittingText;
        mobileNextButton.disabled = true;
    });

    setCustomerType(customerTypeInput.value || 'thai');
    if (startInput.value) endInput.min = startInput.value;
    updateAvailability();
    updateSummary();
    showStep(currentStep);
})();
</script>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
