<?php
require_once 'includes/lang.php';
$page_title = 'รายการรถ | ระบบเช่ามอเตอร์ไซค์';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/image_helper.php';
/** @var PDO $conn */
$type = isset($_GET['type']) ? trim($_GET['type']) : '';
$start_date = isset($_GET['start_date']) ? trim($_GET['start_date']) : '';
$end_date = isset($_GET['end_date']) ? trim($_GET['end_date']) : '';
$error = '';
$today = date('Y-m-d');
$params = [];
$where = [];

if ($type !== '') {
    $where[] = 'bike_type = ?';
    $params[] = $type;
}

$availability_sql = '';
if ($start_date !== '' && $end_date !== '') {
    if (strtotime($end_date) < strtotime($start_date)) {
        $error = 'วันที่คืนรถต้องไม่ก่อนวันที่รับรถ';
    } else {
        $availability_sql = "SUM(status = 'available' AND id NOT IN (SELECT bike_id FROM bookings WHERE booking_status IN ('pending','approved') AND start_date <= ? AND end_date >= ?)) AS available_units,";
        array_unshift($params, $end_date, $start_date);
    }
}

if ($availability_sql === '') {
    $availability_sql = "SUM(status = 'available') AS available_units,";
}

$sql = "SELECT name, brand, bike_type,
    MIN(image_url) AS image_url,
    MIN(price_per_day) AS min_price,
    COUNT(*) AS total_units,
    $availability_sql
    SUM(status = 'rented') AS rented_units,
    SUM(status = 'maintenance') AS maintenance_units
    FROM bikes";

if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}

$sql .= ' GROUP BY name, brand, bike_type ORDER BY name';
$stmt = $conn->prepare($sql);
$stmt->execute($params);
$models = $stmt->fetchAll(PDO::FETCH_ASSOC);
$types = $conn->query('SELECT DISTINCT bike_type FROM bikes ORDER BY bike_type')->fetchAll(PDO::FETCH_COLUMN);

function modelDayStatus(PDO $conn, array $model, string $date): array
{
    $stmt = $conn->prepare('SELECT id, status FROM bikes WHERE name = ? AND brand = ? AND bike_type = ?');
    $stmt->execute([$model['name'], $model['brand'], $model['bike_type']]);
    $units = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $available = 0;
    $pending = 0;
    $booked = 0;
    $maintenance = 0;

    foreach ($units as $unit) {
        if (($unit['status'] ?? '') === 'maintenance') {
            $maintenance++;
            continue;
        }

        if (($unit['status'] ?? '') !== 'available') {
            $booked++;
            continue;
        }

        $booking_stmt = $conn->prepare("SELECT booking_status FROM bookings WHERE bike_id = ? AND booking_status IN ('pending','approved') AND start_date <= ? AND end_date >= ? ORDER BY FIELD(booking_status, 'approved', 'pending') LIMIT 1");
        $booking_stmt->execute([(int) $unit['id'], $date, $date]);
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
<section class="section bikes-page">
    <div class="section-title">
        <div>
            <h2><?php echo currentLang() === 'en' ? 'Motorbike Models' : 'รายการรุ่นมอเตอร์ไซค์'; ?></h2>
            <p class="meta"><?php echo currentLang() === 'en' ? 'Choose a model first, then select an actual bike by color, license plate, and available dates.' : 'เลือกรุ่นก่อน แล้วค่อยเลือกคันตามสี ทะเบียน และวันว่าง'; ?></p>
        </div>
    </div>

    <?php if ($error): ?><div class="alert error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <form class="filter-bar" method="get" accept-charset="UTF-8">
        <label for="type">ประเภท</label>
        <select name="type" id="type">
            <option value="">ทั้งหมด</option>
            <?php foreach ($types as $item): ?>
                <option value="<?php echo htmlspecialchars($item); ?>" <?php echo $type === $item ? 'selected' : ''; ?>><?php echo htmlspecialchars($item); ?></option>
            <?php endforeach; ?>
        </select>
        <label for="start_date">วันที่รับรถ</label>
        <input type="date" name="start_date" id="start_date" min="<?php echo $today; ?>" value="<?php echo htmlspecialchars($start_date); ?>">
        <label for="end_date">วันที่คืนรถ</label>
        <input type="date" name="end_date" id="end_date" min="<?php echo $start_date ?: $today; ?>" value="<?php echo htmlspecialchars($end_date); ?>">
        <button class="btn" type="submit"><?php echo currentLang() === 'en' ? 'Search Available Bikes' : 'ค้นหารถว่าง'; ?></button>
        <a class="btn secondary border" href="bikes.php"><?php echo currentLang() === 'en' ? 'Clear' : 'ล้าง'; ?></a>
    </form>

    <?php if ($start_date && $end_date && !$error): ?>
        <div class="alert success">แสดงจำนวนรถว่างระหว่าง <?php echo htmlspecialchars($start_date); ?> ถึง <?php echo htmlspecialchars($end_date); ?></div>
    <?php endif; ?>

    <div class="bike-list-grid">
        <?php if (count($models) === 0): ?>
            <div class="info-panel full"><p>ไม่พบรุ่นรถตามเงื่อนไขที่เลือก</p></div>
        <?php endif; ?>
        <?php foreach ($models as $model): ?>
            <article class="card">
                <img class="bike-img" src="<?php echo htmlspecialchars(bikeImageUrl($model['image_url'])); ?>" alt="<?php echo htmlspecialchars($model['name']); ?>" onerror="this.onerror=null;this.src='assets/img/bike-placeholder.svg';">
                <div class="card-body">
                    <h3 class="bike-title"><?php echo htmlspecialchars($model['name']); ?></h3>
                    <p class="meta"><?php echo htmlspecialchars($model['brand']); ?> | <?php echo htmlspecialchars($model['bike_type']); ?></p>
                    <div class="inventory-summary">
                        <strong>รุ่นนี้มีทั้งหมด <?php echo (int) $model['total_units']; ?> คัน</strong>
                        <span>ว่าง <?php echo (int) $model['available_units']; ?> | ถูกเช่า <?php echo (int) $model['rented_units']; ?> | ซ่อมบำรุง <?php echo (int) $model['maintenance_units']; ?></span>
                    </div>
                    <p class="price">เริ่มต้น <?php echo number_format($model['min_price']); ?> บาท/วัน</p>

                    <div class="mini-availability">
                        <strong>สถานะ 4 วันข้างหน้า</strong>
                        <div class="mini-availability-grid">
                            <?php for ($i = 0; $i < 4; $i++): ?>
                                <?php
                                $date = date('Y-m-d', strtotime('+' . $i . ' day'));
                                [$day_status, $day_text] = modelDayStatus($conn, $model, $date);
                                $model_url = 'bike_model.php?name=' . urlencode($model['name']) . '&brand=' . urlencode($model['brand']) . '&type=' . urlencode($model['bike_type']) . '&start_date=' . urlencode($date) . '&end_date=' . urlencode($date);
                                ?>
                                <a class="mini-day <?php echo $day_status; ?>" href="<?php echo htmlspecialchars($model_url); ?>">
                                    <span><?php echo date('j', strtotime($date)); ?></span>
                                    <small><?php echo htmlspecialchars($day_text); ?></small>
                                </a>
                            <?php endfor; ?>
                        </div>
                    </div>
                    <div class="actions top-space">
                        <a class="btn" href="bike_model.php?name=<?php echo urlencode($model['name']); ?>&brand=<?php echo urlencode($model['brand']); ?>&type=<?php echo urlencode($model['bike_type']); ?>&start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>"><?php echo currentLang() === 'en' ? 'Select Bike / View Availability' : 'เลือกคัน / ดูวันว่าง'; ?></a>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</section>
<?php include 'includes/footer.php'; ?>
