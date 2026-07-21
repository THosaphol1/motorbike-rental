<?php
require_once 'includes/lang.php';
$page_title = 'หน้าแรก | ระบบเช่ามอเตอร์ไซค์';
require_once 'config/db.php';
require_once 'includes/image_helper.php';
$stmt = $conn->query("SELECT name, brand, bike_type, MIN(image_url) AS image_url, MIN(price_per_day) AS min_price, COUNT(*) AS total_units, SUM(status = 'maintenance') AS maintenance_units, MAX(id) AS latest_id FROM bikes GROUP BY name, brand, bike_type ORDER BY latest_id DESC LIMIT 3");
$models = $stmt->fetchAll(PDO::FETCH_ASSOC);

function homepageModelDayStatus(PDO $conn, array $model, string $date): array
{
    $stmt = $conn->prepare('SELECT id, status FROM bikes WHERE name = ? AND brand = ? AND bike_type = ?');
    $stmt->execute([$model['name'], $model['brand'], $model['bike_type']]);
    $bikes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $available = 0;
    $pending = 0;
    $booked = 0;
    $maintenance = 0;

    foreach ($bikes as $bike) {
        if ($bike['status'] === 'maintenance') {
            $maintenance++;
            continue;
        }

        if ($bike['status'] !== 'available') {
            $booked++;
            continue;
        }

        $booking_stmt = $conn->prepare("SELECT booking_status FROM bookings WHERE bike_id = ? AND booking_status IN ('pending','approved') AND start_date <= ? AND end_date >= ? ORDER BY FIELD(booking_status, 'approved', 'pending') LIMIT 1");
        $booking_stmt->execute([$bike['id'], $date, $date]);
        $booking_status = $booking_stmt->fetchColumn();

        if ($booking_status === 'approved') {
            $booked++;
        } elseif ($booking_status === 'pending') {
            $pending++;
        } else {
            $available++;
        }
    }

    if ($available > 0) {
        return ['available', 'ว่าง ' . $available . ' คัน'];
    }

    if ($pending > 0) {
        return ['pending', 'รอยืนยัน'];
    }

    if ($booked > 0) {
        return ['booked', 'เต็ม'];
    }

    return ['maintenance', 'ไม่พร้อม'];
}
include 'includes/header.php';
?>
<section class="hero">
    <div class="hero-inner">
        <h1>ระบบเช่ามอเตอร์ไซค์ออนไลน์</h1>
        <p>เลือกดูรถ ตรวจสอบวันว่างผ่านปฏิทินสี จองรถ แนบสลิป และติดตามสถานะการจองได้ในระบบเดียว</p>
        <div class="actions">
            <a class="btn secondary" href="bikes.php">ดูรายการรถ</a>
            <a class="btn warning" href="booking.php">จองเลย</a>
        </div>
    </div>
</section>

<section class="section">
    <div class="section-title">
        <div>
            <h2>รถแนะนำ</h2>
            <p class="meta">แสดงเป็นรุ่นรถก่อน แล้วให้ลูกค้าเลือกคันจริงตามสี ทะเบียน และวันที่ว่าง</p>
        </div>
        <a href="bikes.php">ดูทั้งหมด</a>
    </div>
    <div class="calendar-legend home-legend">
        <span><i class="dot available"></i> สีเขียว = ยังมีรถว่างในรุ่นนี้</span>
        <span><i class="dot pending"></i> สีเหลือง = มีรายการรอยืนยัน</span>
        <span><i class="dot booked"></i> สีแดง = รถในรุ่นนี้เต็มแล้ว</span>
        <span><i class="dot maintenance"></i> สีเทา = รถไม่พร้อมให้เช่า</span>
    </div>
    <div class="info-panel realtime-note">
        <strong>สถานะด้านล่างดึงจากข้อมูลจริง</strong>
        <span>ถ้ารุ่นเดียวกันมีหลายคัน ระบบจะนับจำนวนคันว่างจากสี ทะเบียน สถานะรถ และรายการจองล่าสุด</span>
    </div>
    <div class="grid grid-3 top-space home-model-grid">
        <?php foreach ($models as $model): ?>
            <article class="card">
                <img class="bike-img" src="<?php echo htmlspecialchars(bikeImageUrl($model['image_url'])); ?>" alt="<?php echo htmlspecialchars($model['name']); ?>" onerror="this.onerror=null;this.src='assets/img/bike-placeholder.svg';">
                <div class="card-body">
                    <h3 class="bike-title"><?php echo htmlspecialchars($model['name']); ?></h3>
                    <p class="meta"><?php echo htmlspecialchars($model['brand']); ?> | <?php echo htmlspecialchars($model['bike_type']); ?></p>
                    <div class="inventory-summary">
                        <strong>รุ่นนี้มีทั้งหมด <?php echo (int) $model['total_units']; ?> คัน</strong>
                        <span>ส่งซ่อมบำรุง <?php echo (int) $model['maintenance_units']; ?> คัน</span>
                    </div>
                    <p class="price">เริ่มต้น <?php echo number_format($model['min_price']); ?> บาท/วัน</p>
                    <div class="mini-availability">
                        <strong>สถานะ 4 วันข้างหน้า</strong>
                        <div class="mini-availability-grid">
                            <?php for ($i = 0; $i < 4; $i++): ?>
                                <?php
                                $date = date('Y-m-d', strtotime('+' . $i . ' day'));
                                [$status, $status_text] = homepageModelDayStatus($conn, $model, $date);
                                $model_url = 'bike_model.php?name=' . urlencode($model['name']) . '&brand=' . urlencode($model['brand']) . '&type=' . urlencode($model['bike_type']) . '&start_date=' . urlencode($date) . '&end_date=' . urlencode($date);
                                ?>
                                <a class="mini-day <?php echo $status; ?>" href="<?php echo htmlspecialchars($model_url); ?>">
                                    <span><?php echo date('j', strtotime($date)); ?></span>
                                    <small><?php echo htmlspecialchars($status_text); ?></small>
                                </a>
                            <?php endfor; ?>
                        </div>
                    </div>
                    <div class="actions top-space">
                        <a class="btn" href="bike_model.php?name=<?php echo urlencode($model['name']); ?>&brand=<?php echo urlencode($model['brand']); ?>&type=<?php echo urlencode($model['bike_type']); ?>"><?php echo currentLang() === 'en' ? 'Select Bike in This Model' : 'เลือกคันในรุ่นนี้'; ?></a>
                        <a class="btn secondary border" href="bikes.php"><?php echo currentLang() === 'en' ? 'View Other Models' : 'ดูรุ่นอื่น'; ?></a>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<section class="section compact">
    <div class="info-panel">
        <h2>แนวคิดของระบบ</h2>
        <p>ระบบนี้ช่วยลดการจดบันทึกด้วยกระดาษ โดยเก็บข้อมูลรถ ลูกค้า วันที่เช่า ยอดเงิน สถานะการชำระเงิน และสถานะการจองไว้ในฐานข้อมูล MySQL ทำให้ลูกค้าเห็นวันว่างก่อนจอง และผู้ดูแลจัดการข้อมูลย้อนหลังได้ง่ายขึ้น</p>
    </div>
</section>

<section class="section">
    <div class="guide-preview-panel">
        <div>
            <span class="eyebrow">New User Guide</span>
            <h2>จองไม่เป็นใช่ไหม?</h2>
            <p>ดูคู่มือวิธีการจองรถ ขั้นตอนการชำระเงิน และเอกสารที่ต้องเตรียมตอนไปรับรถหน้าร้าน</p>
        </div>
        <a class="btn" href="booking_guide.php">ดูคู่มือการจอง</a>
    </div>
</section>

<?php include 'includes/footer.php'; ?>
