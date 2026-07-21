<?php
require_once 'includes/lang.php';
$is_en = currentLang() === 'en';
$page_title = (currentLang() === 'en' ? 'About Us' : 'เกี่ยวกับเรา') . ' | ' . (currentLang() === 'en' ? 'Motorbike Rental System' : 'ระบบเช่ามอเตอร์ไซค์');
include 'includes/header.php';
?>
<section class="section">
    <div class="section-title">
        <h2>เกี่ยวกับ MotoRent</h2>
    </div>
    <div class="info-panel">
        <h3><?php echo currentLang() === 'en' ? 'Motorbike rental service for convenient travel' : 'บริการเช่ามอเตอร์ไซค์สำหรับการเดินทางที่สะดวก'; ?></h3>
        <p><?php echo currentLang() === 'en' ? 'MotoRent is a sample motorbike rental management system. Customers can browse bikes and submit booking requests online, while admins can manage bikes, bookings, and income reports in one system.' : 'MotoRent เป็นระบบตัวอย่างสำหรับจัดการร้านเช่ามอเตอร์ไซค์ ช่วยให้ลูกค้าดูรถและส่งคำขอจองผ่านเว็บไซต์ ส่วนผู้ดูแลสามารถจัดการรถ ตรวจสอบรายการจอง และดูรายงานรายรับได้ในระบบเดียว'; ?></p>
        <div class="feature-grid">
            <div><strong><?php echo currentLang() === 'en' ? 'Multiple Bike Types' : 'รถหลายประเภท'; ?></strong><span><?php echo currentLang() === 'en' ? 'Automatic, Manual, and Sport' : 'Automatic, Manual และ Sport'; ?></span></div>
            <div><strong><?php echo currentLang() === 'en' ? 'Booking Availability Check' : 'ตรวจสอบคิวจอง'; ?></strong><span><?php echo currentLang() === 'en' ? 'Prevents overlapping bookings for the same bike' : 'ป้องกันการจองรถคันเดียวกันในวันที่ทับกัน'; ?></span></div>
            <div><strong><?php echo currentLang() === 'en' ? 'Easy Management' : 'จัดการง่าย'; ?></strong><span><?php echo currentLang() === 'en' ? 'Admin dashboard included' : 'มีแดชบอร์ดสำหรับผู้ดูแลระบบ'; ?></span></div>
        </div>
    </div>
</section>
<?php include 'includes/footer.php'; ?>
