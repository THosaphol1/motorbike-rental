<?php
require_once 'includes/lang.php';
$page_title = 'คู่มือการจอง | ระบบเช่ามอเตอร์ไซค์';
require_once 'config/db.php';
require_once 'includes/settings.php';

$settings = getSettings($conn);
$lang = currentLang();

$content = [
    'th' => [
        'kicker' => 'Booking Guide',
        'title' => 'คู่มือวิธีการจองรถมอเตอร์ไซค์',
        'subtitle' => 'สำหรับลูกค้าที่ใช้งานครั้งแรก ดูขั้นตอนการจอง การชำระเงิน และเอกสารที่ต้องเตรียมต่อไปนี้ก่อนมารับรถหน้าร้านได้เลย',
        'start_btn' => 'เริ่มเลือกรถ',
        'docs_btn' => 'ดูเอกสารที่ต้องเตรียม',
        'how_title' => 'ขั้นตอนการจองรถ',
        'how_desc' => 'ทำตามลำดับนี้ได้เลย ระบบออกแบบให้เข้าใจง่ายแม้เป็นผู้ใช้ครั้งแรก',
        'steps' => [
            ['สมัครสมาชิก / เข้าสู่ระบบ', 'กรอกข้อมูลจริงเพื่อให้ร้านตรวจสอบตัวตนและบันทึกข้อมูลผู้เช่าได้ถูกต้อง'],
            ['เลือกวันที่ต้องการเช่า', 'ดูรายการรถ ตรวจสอบสถานะว่าง 4 วันข้างหน้า หรือเลือกวันที่ใช้งานจริงก่อนทำรายการ'],
            ['เลือกรถและกรอกข้อมูลการจอง', 'เลือกคันที่ต้องการ ตรวจสอบราคา วันที่เช่า และยืนยันการจองเมื่อข้อมูลครบถ้วน'],
            ['ชำระเงินและแนบสลิป', 'หลังจองสำเร็จ ให้กดปุ่มชำระเงิน โอนตามยอดที่ระบบแจ้ง แล้วแนบสลิปกลับเข้าระบบ'],
            ['รอร้านตรวจสอบ', 'ผู้ดูแลจะตรวจสอบสลิปและข้อมูลการจอง หากถูกต้อง ระบบจะอัปเดตสถานะให้อัตโนมัติ'],
            ['ไปรับรถหน้าร้าน', 'นำเอกสารตัวจริงไปแสดง ตรวจสภาพรถ เซ็นเอกสาร และรับรถตามวันเวลาที่จองไว้'],
        ],
        'docs_title' => 'เอกสารที่ต้องเตรียมตอนไปรับรถหน้าร้าน',
        'docs_desc' => 'เพื่อความถูกต้องในการยืนยันตัวตน กรุณาเตรียมเอกสารดังต่อไปนี้',
        'thai_docs' => [
            ['🪪', 'บัตรประชาชนตัวจริง', 'ใช้ยืนยันตัวตนของผู้เช่า ชื่อควรตรงกับข้อมูลที่ใช้จอง'],
            ['🏍️', 'ใบขับขี่รถจักรยานยนต์', 'ต้องเป็นใบขับขี่ที่ยังไม่หมดอายุ และใช้แสดงก่อนรับรถทุกครั้ง'],
            ['📱', 'หลักฐานการจอง', 'เปิดหน้ารายการจองในเว็บไซต์ หรือแสดงรหัสการจองให้เจ้าหน้าที่ตรวจสอบ'],
            ['🧾', 'สลิป / หลักฐานการชำระเงิน', 'หากโอนเงินแล้ว ควรเตรียมสลิปไว้ในมือถือ เผื่อเจ้าหน้าที่ขอตรวจสอบอีกครั้ง'],
        ],
        'note_title' => 'หมายเหตุสำคัญ',
        'notes' => [
            'ผู้รับรถควรเป็นคนเดียวกับผู้ที่ทำรายการจอง',
            'หากไม่มีบัตรประชาชนหรือใบขับขี่ ร้านสามารถปฏิเสธการปล่อยรถได้',
            'กรุณาตรวจสภาพรถก่อนรับรถ และแจ้งร้านทันทีหากพบรอยหรือความเสียหาย',
            'คืนรถเกินกำหนดอาจมีค่าปรับตามเงื่อนไขของร้าน',
        ],
        'foreign_title' => 'กรณีลูกค้าต่างชาติ',
        'foreign_notes' => [
            'ควรเตรียม Passport ตัวจริง',
            'ใช้ใบขับขี่ประเทศต้นทาง และใบขับขี่สากล (IDP) ที่ครอบคลุมรถจักรยานยนต์',
            'ควรมีหลักฐานการจองและช่องทางติดต่อ เช่น WhatsApp หรือ Line',
            'หากเอกสารไม่ครบ ร้านสามารถปฏิเสธการปล่อยรถได้',
        ],
        'payment_title' => 'ข้อมูลการชำระเงิน',
        'payment_desc' => 'โอนเงินตามข้อมูลด้านล่าง แล้วกลับไปแนบสลิปในหน้ารายการจอง',
        'bank_title' => 'บัญชีสำหรับโอนเงิน',
        'bank_name' => 'ธนาคาร',
        'bank_owner' => 'ชื่อบัญชี',
        'bank_number' => 'เลขบัญชี',
        'bank_note' => 'หลังโอนแล้วให้กลับไปที่รายการจองและอัปโหลดสลิป เพื่อให้ร้านตรวจสอบ',
        'status_title' => 'ความหมายของสถานะ',
        'status_pending' => 'รอร้านตรวจสอบ / รอยืนยัน',
        'status_approved' => 'ร้านอนุมัติแล้ว',
        'status_paid' => 'ชำระเงินแล้ว',
        'status_rejected' => 'รายการไม่ผ่าน กรุณาติดต่อร้านหรือส่งใหม่',
        'cta_title' => 'พร้อมจองรถแล้วใช่ไหม?',
        'cta_desc' => 'เลือกวันที่ที่ต้องการใช้งาน แล้วตรวจสอบรถว่างได้ทันที',
        'cta_btn' => 'ไปเลือกรถ',
    ],
    'en' => [
        'kicker' => 'Booking Guide',
        'title' => 'Motorbike Rental Booking Guide',
        'subtitle' => 'For first-time and foreign customers, follow these steps to book, pay, upload your payment slip, and prepare documents before picking up the bike.',
        'start_btn' => 'Choose a Bike',
        'docs_btn' => 'Required Documents',
        'how_title' => 'How to Book',
        'how_desc' => 'Follow these simple steps. The system is designed to be easy for first-time users.',
        'steps' => [
            ['Register / Login', 'Use your real information so the shop can verify your identity and booking details correctly.'],
            ['Choose your rental dates', 'Check available bikes and the 4-day availability status before making a booking.'],
            ['Select a bike and fill in booking details', 'Choose an available bike, check the price and dates, then confirm the booking.'],
            ['Pay and upload payment slip', 'After booking, click Pay, transfer the exact amount, then upload your payment slip.'],
            ['Wait for shop verification', 'The admin will check your payment slip and booking details. The status will update after approval.'],
            ['Pick up the bike at the shop', 'Bring original documents, check the bike condition, sign the rental document, and receive the bike.'],
        ],
        'docs_title' => 'Documents Required at Pickup',
        'docs_desc' => 'Please prepare these documents for identity verification before receiving the bike.',
        'thai_docs' => [
            ['🪪', 'Original passport or national ID', 'Foreign customers should bring their original passport. Thai customers should bring their original ID card.'],
            ['🏍️', 'Motorcycle driving license', 'Bring a valid motorcycle license. Foreign customers should also bring an International Driving Permit (IDP).'],
            ['📱', 'Booking confirmation', 'Show your booking page or booking code to the staff.'],
            ['🧾', 'Payment proof', 'Keep your transfer slip or payment proof on your phone in case the staff needs to check it again.'],
        ],
        'note_title' => 'Important Notes',
        'notes' => [
            'The person picking up the bike should be the same person who made the booking.',
            'The shop may refuse to release the bike if required documents are missing.',
            'Please check the bike condition before pickup and report any scratches or damage immediately.',
            'Late returns may be subject to extra fees according to shop policy.',
        ],
        'foreign_title' => 'For Foreign Customers',
        'foreign_notes' => [
            'Bring your original passport.',
            'Bring your home-country driving license and an International Driving Permit (IDP) that covers motorcycles.',
            'Prepare your booking confirmation and contact method such as WhatsApp or Line.',
            'If documents are incomplete, the shop may refuse to release the bike.',
        ],
        'payment_title' => 'Payment Information',
        'payment_desc' => 'Transfer to the bank account below, then upload your payment slip in your booking page.',
        'bank_title' => 'Bank Transfer Account',
        'bank_name' => 'Bank',
        'bank_owner' => 'Account Name',
        'bank_number' => 'Account Number',
        'bank_note' => 'After transfer, return to your booking page and upload the payment slip for verification.',
        'status_title' => 'Booking Status Meaning',
        'status_pending' => 'Waiting for shop verification / pending approval',
        'status_approved' => 'Approved by the shop',
        'status_paid' => 'Payment completed',
        'status_rejected' => 'Rejected. Please contact the shop or upload again.',
        'cta_title' => 'Ready to book?',
        'cta_desc' => 'Choose your rental date and check bike availability now.',
        'cta_btn' => 'Choose a Bike',
    ],
];

$c = $content[$lang];

include 'includes/header.php';
?>
<section class="hero guide-hero">
    <div class="hero-inner">
        <div class="guide-top-row">
            <span class="guide-kicker"><?php echo htmlspecialchars($c['kicker']); ?></span>
            <div class="guide-language-card">
                <span><?php echo $lang === 'en' ? 'Language' : 'ภาษา'; ?></span>
                <a class="<?php echo $lang === 'th' ? 'active' : ''; ?>" href="<?php echo langUrl('th'); ?>">ไทย</a>
                <a class="<?php echo $lang === 'en' ? 'active' : ''; ?>" href="<?php echo langUrl('en'); ?>">English</a>
            </div>
        </div>

        <h1><?php echo htmlspecialchars($c['title']); ?></h1>
        <p><?php echo htmlspecialchars($c['subtitle']); ?></p>
        <div class="actions">
            <a class="btn secondary" href="bikes.php"><?php echo htmlspecialchars($c['start_btn']); ?></a>
            <a class="btn warning" href="#pickup-documents"><?php echo htmlspecialchars($c['docs_btn']); ?></a>
        </div>
    </div>
</section>

<section class="section">
    <div class="section-title">
        <div>
            <h2><?php echo htmlspecialchars($c['how_title']); ?></h2>
            <p class="meta"><?php echo htmlspecialchars($c['how_desc']); ?></p>
        </div>
    </div>

    <div class="grid guide-grid">
        <?php foreach ($c['steps'] as $index => $step): ?>
            <article class="card guide-card">
                <div class="card-body">
                    <div class="guide-step-no"><?php echo $index + 1; ?></div>
                    <h3><?php echo htmlspecialchars($step[0]); ?></h3>
                    <p class="meta"><?php echo htmlspecialchars($step[1]); ?></p>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<section class="section" id="pickup-documents">
    <div class="section-title">
        <div>
            <h2><?php echo htmlspecialchars($c['docs_title']); ?></h2>
            <p class="meta"><?php echo htmlspecialchars($c['docs_desc']); ?></p>
        </div>
    </div>

    <div class="grid guide-grid docs-grid">
        <?php foreach ($c['thai_docs'] as $doc): ?>
            <article class="card doc-card required-doc">
                <div class="card-body">
                    <div class="guide-icon"><?php echo $doc[0]; ?></div>
                    <h3><?php echo htmlspecialchars($doc[1]); ?></h3>
                    <p class="meta"><?php echo htmlspecialchars($doc[2]); ?></p>
                </div>
            </article>
        <?php endforeach; ?>
    </div>

    <div class="guide-two-col top-space">
        <div class="info-panel notice-panel">
            <h3><?php echo htmlspecialchars($c['note_title']); ?></h3>
            <ul class="guide-list">
                <?php foreach ($c['notes'] as $note): ?>
                    <li><?php echo htmlspecialchars($note); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>

        <div class="info-panel notice-panel foreign-panel">
            <h3><?php echo htmlspecialchars($c['foreign_title']); ?></h3>
            <ul class="guide-list">
                <?php foreach ($c['foreign_notes'] as $note): ?>
                    <li><?php echo htmlspecialchars($note); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</section>

<section class="section">
    <div class="section-title">
        <div>
            <h2><?php echo htmlspecialchars($c['payment_title']); ?></h2>
            <p class="meta"><?php echo htmlspecialchars($c['payment_desc']); ?></p>
        </div>
    </div>


    <div class="info-panel pay-at-shop-guide-panel top-space">
        <h3><?php echo $lang === 'en' ? 'Payment options' : 'ตัวเลือกการชำระเงิน'; ?></h3>
        <p><strong><?php echo $lang === 'en' ? 'Bank transfer:' : 'โอนเงิน:'; ?></strong> <?php echo $lang === 'en' ? 'Transfer after booking, then upload the payment slip for admin verification.' : 'โอนเงินหลังจอง แล้วแนบสลิปในระบบเพื่อให้ผู้ดูแลตรวจสอบ'; ?></p>
        <p><strong><?php echo $lang === 'en' ? 'Pay at shop:' : 'จ่ายหน้าร้าน:'; ?></strong> <?php echo $lang === 'en' ? 'Pay when picking up the bike. Bring original ID/passport, motorcycle license, booking confirmation, and deposit if required.' : 'ชำระเงินตอนมารับรถที่ร้าน พร้อมบัตรประชาชนหรือ Passport ตัวจริง ใบขับขี่ หลักฐานการจอง และเงินมัดจำถ้าร้านกำหนด'; ?></p>
    </div>

    <div class="guide-two-col">
        <div class="info-panel payment-box">
            <h3><?php echo htmlspecialchars($c['bank_title']); ?></h3>
            <p><strong><?php echo htmlspecialchars($c['bank_name']); ?>:</strong> <?php echo htmlspecialchars($settings['bank_name'] ?? '-'); ?></p>
            <p><strong><?php echo htmlspecialchars($c['bank_owner']); ?>:</strong> <?php echo htmlspecialchars($settings['bank_account_name'] ?? '-'); ?></p>
            <p><strong><?php echo htmlspecialchars($c['bank_number']); ?>:</strong> <?php echo htmlspecialchars($settings['bank_account_number'] ?? '-'); ?></p>
            <p class="meta"><?php echo htmlspecialchars($c['bank_note']); ?></p>
        </div>

        <div class="info-panel payment-box">
            <h3><?php echo htmlspecialchars($c['status_title']); ?></h3>
            <p><span class="badge pending">pending</span> <?php echo htmlspecialchars($c['status_pending']); ?></p>
            <p><span class="badge approved">approved</span> <?php echo htmlspecialchars($c['status_approved']); ?></p>
            <p><span class="badge paid">paid</span> <?php echo htmlspecialchars($c['status_paid']); ?></p>
            <p><span class="badge rejected">rejected</span> <?php echo htmlspecialchars($c['status_rejected']); ?></p>
        </div>
    </div>
</section>

<section class="section compact">
    <div class="guide-cta">
        <div>
            <h2><?php echo htmlspecialchars($c['cta_title']); ?></h2>
            <p class="meta"><?php echo htmlspecialchars($c['cta_desc']); ?></p>
        </div>
        <a class="btn warning" href="bikes.php"><?php echo htmlspecialchars($c['cta_btn']); ?></a>
    </div>
</section>
<?php include 'includes/footer.php'; ?>
