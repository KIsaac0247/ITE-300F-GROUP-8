<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

$user = requireRole(['student']);
$pdo = getPDO();
$bookingService = createBookingService();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['room_id'])) {
    try {
        $roomId = (int)$_POST['room_id'];
        $res = $bookingService->reserveBed((int)$user['id'], $roomId, getCurrentAcademicYear());
        setFlash('success', 'Space reserved for 24 hours (' . $res['booking_code'] . '). Complete Paystack deposit to confirm.');
        header('Location: ' . BASE_URL . '/student/dashboard.php');
        exit;
    } catch (Throwable $e) {
        setFlash('error', $e->getMessage());
        header('Location: ' . BASE_URL . '/student/rooms.php');
        exit;
    }
}

$studentLevel = (string)($user['student_level'] ?? '100');
$assignedHallId = !empty($user['assigned_hall_id']) ? (int)$user['assigned_hall_id'] : null;

$ownershipFilter = isset($_GET['ownership_type']) && $_GET['ownership_type'] !== '' ? (string)$_GET['ownership_type'] : null;
$hostelFilter = isset($_GET['hostel_id']) && $_GET['hostel_id'] !== '' ? (int)$_GET['hostel_id'] : null;
$capacityFilter = isset($_GET['capacity']) && $_GET['capacity'] !== '' ? (int)$_GET['capacity'] : null;

$hostelOptions = $pdo->query(
    "SELECT id, name, ownership_type, location FROM hostels
     ORDER BY FIELD(ownership_type, 'University_Owned', 'Private_Affiliated'), name ASC"
)->fetchAll();

// Load all exterior/interior photos & videos grouped by hostel_id for the pop-up gallery & showcase cards
$mediaByHostel = [];
try {
    $mRows = $pdo->query("SELECT * FROM hostel_media ORDER BY hostel_id ASC, id ASC")->fetchAll();
    foreach ($mRows as $mr) {
        $hid = (int)$mr['hostel_id'];
        $mediaByHostel[$hid][] = [
            'id'       => (int)$mr['id'],
            'category' => str_replace('_', ' ', (string)$mr['view_category']),
            'type'     => (string)$mr['media_type'],
            'url'      => BASE_URL . '/' . ltrim((string)$mr['file_path'], '/'),
            'caption'  => (string)$mr['caption'],
        ];
    }
} catch (Throwable $e) {
    $mediaByHostel = [];
}

$rooms = $bookingService->getAvailableRoomsForStudent($user['gender'], $capacityFilter, null, $hostelFilter, $ownershipFilter);

$pageTitle = 'Available Halls & Hostels - ' . APP_NAME;
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1>Available <?= $user['gender'] === 'M' ? 'Male-Only' : 'Female-Only' ?> Hall &amp; Hostel Rooms</h1>
    <a href="<?= e(BASE_URL) ?>/student/dashboard.php" class="btn btn-secondary">Back to Dashboard</a>
</div>

<?php if ($studentLevel === '100' && $assignedHallId): ?>
    <div class="alert alert-success">
        <strong>Level 100 Admission Notice:</strong> Your admission places you in a University Hall (subsidized rate). Reserve and pay within 24 hours before beds fill up—if your hall fills up, you may choose any accredited <strong>Private Affiliated Hostel</strong> below.
    </div>
<?php elseif ($studentLevel !== '100'): ?>
    <div class="alert alert-warning" style="background:#eff6ff; color:#1e3a5f; border:1px solid #bfdbfe;">
        <strong>Level <?= e($studentLevel) ?> Eligibility:</strong> Continuing students are not restricted to their former mother hall—you may reserve any available space in <strong>any University Hall with free beds</strong> or choose from our accredited <strong>Private Affiliated Hostels</strong> below.
    </div>
<?php endif; ?>

<!-- Visual Hall & Hostel Showcase Grid (Compact 3-Column Grid + Sequential Photo/Video Carousel) -->
<div class="card">
    <h2>Explore Halls &amp; Affiliated Hostels (Surroundings, Interiors &amp; Video Tours)</h2>
    <p class="muted-note">Images cycle automatically one after another inside each compact card, or use the arrows / click any card to inspect photos and video tours.</p>
    <div class="hostel-showcase-grid">
        <?php foreach ($hostelOptions as $ho): ?>
            <?php
                $hid = (int)$ho['id'];
                $isUniv = $ho['ownership_type'] === 'University_Owned';
                $items = $mediaByHostel[$hid] ?? [];
                $firstItem = $items[0] ?? null;
                $videoCount = 0;
                foreach ($items as $it) {
                    if ($it['type'] === 'video') {
                        $videoCount++;
                    }
                }
            ?>
            <div class="hostel-media-card" data-hostel-id="<?= $hid ?>" onclick="openHostelGallery(<?= $hid ?>, <?= e(json_encode($ho['name'])) ?>)">
                <div class="hm-thumb-wrap">
                    <?php if ($firstItem): ?>
                        <?php if ($firstItem['type'] === 'video'): ?>
                            <video src="<?= e($firstItem['url']) ?>" muted playsinline preload="metadata" class="hm-slide-media"></video>
                        <?php else: ?>
                            <img src="<?= e($firstItem['url']) ?>" alt="<?= e($ho['name']) ?>" class="hm-slide-media">
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="hm-empty-placeholder">No Media Uploaded Yet</div>
                    <?php endif; ?>

                    <span class="hm-badge <?= $isUniv ? 'hm-univ' : 'hm-priv' ?>">
                        <?= $isUniv ? 'University Hall' : 'Private Hostel' ?>
                    </span>
                    <span class="hm-count" id="hm_count_<?= $hid ?>">
                        <?= count($items) > 0 ? ('1 / ' . count($items) . ($videoCount > 0 ? ' (+Video)' : '')) : '0 Views' ?>
                    </span>

                    <?php if (count($items) > 1): ?>
                        <button type="button" class="hm-nav-btn hm-prev" title="Previous Photo/Video" onclick="event.stopPropagation(); stepHostelCardSlide(<?= $hid ?>, -1);">&#10094;</button>
                        <button type="button" class="hm-nav-btn hm-next" title="Next Photo/Video" onclick="event.stopPropagation(); stepHostelCardSlide(<?= $hid ?>, 1);">&#10095;</button>
                    <?php endif; ?>
                </div>
                <div class="hm-body">
                    <strong><?= e($ho['name']) ?></strong>
                    <small><?= e($ho['location']) ?></small>
                    <small id="hm_cap_<?= $hid ?>" style="color:#1e3a5f; font-weight:600; margin-top:4px; min-height:18px;">
                        <?= $firstItem ? e($firstItem['category'] . ': ' . $firstItem['caption']) : 'Awaiting gallery upload' ?>
                    </small>
                    <div style="margin-top:8px; display:flex; gap:6px; flex-wrap:wrap;">
                        <button type="button" class="btn btn-primary btn-sm">Inspect Gallery</button>
                        <a href="<?= e(BASE_URL) ?>/student/rooms.php?hostel_id=<?= $hid ?>" class="btn btn-secondary btn-sm" onclick="event.stopPropagation();">Filter Rooms</a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<div class="card">
    <form method="get" action="" class="inline-form">
        <div style="min-width:210px;">
            <label for="ownership_type">Accommodation Category</label>
            <select id="ownership_type" name="ownership_type">
                <option value="">All (Halls &amp; Hostels)</option>
                <option value="University_Owned" <?= $ownershipFilter === 'University_Owned' ? 'selected' : '' ?>>University Halls (Lower Rate)</option>
                <option value="Private_Affiliated" <?= $ownershipFilter === 'Private_Affiliated' ? 'selected' : '' ?>>Private Affiliated Hostels</option>
            </select>
        </div>
        <div style="min-width:230px;">
            <label for="hostel_id">Select Hall / Hostel</label>
            <select id="hostel_id" name="hostel_id">
                <option value="">-- All Halls &amp; Hostels --</option>
                <?php foreach ($hostelOptions as $ho): ?>
                    <?php $tag = $ho['ownership_type'] === 'University_Owned' ? 'University Hall' : 'Private Hostel'; ?>
                    <option value="<?= (int)$ho['id'] ?>" <?= $hostelFilter === (int)$ho['id'] ? 'selected' : '' ?>>
                        <?= e($ho['name']) ?> (<?= e($tag) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="min-width:165px;">
            <label for="capacity">Room Capacity</label>
            <select id="capacity" name="capacity">
                <option value="">All Capacities</option>
                <option value="1" <?= $capacityFilter === 1 ? 'selected' : '' ?>>1 in a Room</option>
                <option value="2" <?= $capacityFilter === 2 ? 'selected' : '' ?>>2 in a Room</option>
                <option value="3" <?= $capacityFilter === 3 ? 'selected' : '' ?>>3 in a Room</option>
                <option value="4" <?= $capacityFilter === 4 ? 'selected' : '' ?>>4 in a Room</option>
            </select>
        </div>
        <div>
            <button type="submit" class="btn btn-primary">Filter Rooms</button>
            <a href="<?= e(BASE_URL) ?>/student/rooms.php" class="btn btn-secondary">Reset</a>
        </div>
    </form>
</div>

<div class="card">
    <?php if (empty($rooms)): ?>
        <p>No available rooms match your current filter criteria.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Hall / Hostel &amp; Visual Tour</th>
                    <th>Block &amp; Room</th>
                    <th>Occupants</th>
                    <th>Capacity</th>
                    <th>Facilities &amp; Sharing</th>
                    <th>Free Spaces</th>
                    <th>Academic Year Fee (GHS)</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rooms as $room): ?>
                    <?php
                        $isUniv = $room['ownership_type'] === 'University_Owned';
                        $hid = (int)$room['hostel_id'];
                    ?>
                    <tr>
                        <td>
                            <strong><?= e($room['hostel_name']) ?></strong><br>
                            <span class="badge <?= $isUniv ? 'badge-checked_in' : 'badge-pending' ?>">
                                <?= $isUniv ? 'University Hall' : 'Private Hostel' ?>
                            </span>
                            <small><?= e($room['location']) ?></small><br>
                            <button type="button" class="btn btn-secondary btn-sm" style="margin-top:5px;" onclick="openHostelGallery(<?= $hid ?>, <?= e(json_encode($room['hostel_name'])) ?>)">
                                View Photos / Video Tour
                            </button>
                        </td>
                        <td><strong><?= e($room['block_name']) ?></strong><br>Room <strong><?= e($room['room_number']) ?></strong></td>
                        <td><span class="badge badge-confirmed"><?= $room['room_gender'] === 'M' ? 'Male Only' : 'Female Only' ?></span></td>
                        <td><?= (int)$room['capacity'] ?> in a room</td>
                        <td><?= e($room['room_facilities']) ?></td>
                        <td><strong><?= (int)$room['available_beds'] ?></strong> / <?= (int)$room['capacity'] ?></td>
                        <td><strong>GHS <?= number_format((float)$room['price_per_bed'], 2) ?></strong></td>
                        <td>
                            <form method="post" action="" onsubmit="return confirm('Place a 24-hour hold on a space in <?= e($room['hostel_name']) ?> (<?= e($room['block_name']) ?> - Room <?= e($room['room_number']) ?>)?');">
                                <input type="hidden" name="room_id" value="<?= (int)$room['id'] ?>">
                                <button type="submit" class="btn btn-success btn-sm">Reserve Space</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<!-- Pop-up Lightbox Modal for Hall / Hostel Surroundings, Interiors & Video Tours -->
<div class="gallery-modal-backdrop" id="hostelGalleryModal" style="display:none;" onclick="closeHostelGallery(event)">
    <div class="gallery-modal-box" onclick="event.stopPropagation();">
        <div class="ticket-work-header" style="margin-bottom:12px;">
            <h2 id="galleryModalTitle" style="margin:0;">Hall / Hostel Visual Tour</h2>
            <button type="button" class="btn btn-secondary btn-sm" onclick="closeHostelGallery()">Close &times;</button>
        </div>
        <div id="galleryModalStage" class="gallery-stage"></div>
        <p id="galleryModalCaption" style="font-weight:600; color:#1e3a5f; margin:8px 0 12px 0; text-align:center;"></p>
        <div id="galleryModalThumbs" class="gallery-thumbs"></div>
    </div>
</div>

<script>
var HOSTEL_MEDIA_DATA = <?= json_encode($mediaByHostel, JSON_UNESCAPED_SLASHES) ?>;
var HOSTEL_SLIDE_INDEX = {};

function renderHostelCardSlide(hostelId, index) {
    var items = HOSTEL_MEDIA_DATA[hostelId] || [];
    if (items.length === 0) return;
    var total = items.length;
    var safeIdx = ((index % total) + total) % total;
    HOSTEL_SLIDE_INDEX[hostelId] = safeIdx;

    var card = document.querySelector('.hostel-media-card[data-hostel-id="' + hostelId + '"]');
    if (!card) return;
    var wrap = card.querySelector('.hm-thumb-wrap');
    var oldMedia = wrap.querySelector('.hm-slide-media');
    var item = items[safeIdx];

    var newMedia;
    if (item.type === 'video') {
        newMedia = document.createElement('video');
        newMedia.src = item.url;
        newMedia.muted = true;
        newMedia.playsInline = true;
        newMedia.preload = 'metadata';
    } else {
        newMedia = document.createElement('img');
        newMedia.src = item.url;
        newMedia.alt = item.caption || '';
    }
    newMedia.className = 'hm-slide-media';

    if (oldMedia) {
        wrap.replaceChild(newMedia, oldMedia);
    } else {
        wrap.insertBefore(newMedia, wrap.firstChild);
    }

    var countEl = document.getElementById('hm_count_' + hostelId);
    if (countEl) {
        countEl.textContent = (safeIdx + 1) + ' / ' + total + (item.type === 'video' ? ' (Video)' : '');
    }
    var capEl = document.getElementById('hm_cap_' + hostelId);
    if (capEl) {
        capEl.textContent = item.category + ': ' + item.caption;
    }
}

function stepHostelCardSlide(hostelId, delta) {
    var cur = HOSTEL_SLIDE_INDEX[hostelId] || 0;
    renderHostelCardSlide(hostelId, cur + delta);
}

// Auto-advance each hostel card's photos sequentially every 3.5 seconds (pauses on hover)
document.addEventListener('DOMContentLoaded', function() {
    Object.keys(HOSTEL_MEDIA_DATA).forEach(function(hid) {
        var items = HOSTEL_MEDIA_DATA[hid] || [];
        if (items.length <= 1) return;
        HOSTEL_SLIDE_INDEX[hid] = 0;
        var card = document.querySelector('.hostel-media-card[data-hostel-id="' + hid + '"]');
        var paused = false;
        if (card) {
            card.addEventListener('mouseenter', function() { paused = true; });
            card.addEventListener('mouseleave', function() { paused = false; });
        }
        setInterval(function() {
            if (!paused) {
                stepHostelCardSlide(hid, 1);
            }
        }, 3500);
    });
});

function openHostelGallery(hostelId, hostelName) {
    var modal = document.getElementById('hostelGalleryModal');
    var titleEl = document.getElementById('galleryModalTitle');
    var thumbsEl = document.getElementById('galleryModalThumbs');
    var items = HOSTEL_MEDIA_DATA[hostelId] || [];

    titleEl.textContent = hostelName + ' — Surroundings, Interior & Video Tour';
    thumbsEl.innerHTML = '';

    if (items.length === 0) {
        document.getElementById('galleryModalStage').innerHTML = '<p class="muted-note" style="padding:30px; text-align:center;">No photos or videos uploaded for this facility yet.</p>';
        document.getElementById('galleryModalCaption').textContent = '';
        modal.style.display = 'flex';
        return;
    }

    items.forEach(function(item, idx) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'gallery-thumb-btn' + (idx === 0 ? ' active' : '');
        btn.textContent = (item.type === 'video' ? '▶ ' : '🖼 ') + item.category;
        btn.onclick = function() {
            document.querySelectorAll('.gallery-thumb-btn').forEach(function(b) { b.classList.remove('active'); });
            btn.classList.add('active');
            renderGalleryItem(item);
        };
        thumbsEl.appendChild(btn);
    });

    renderGalleryItem(items[0]);
    modal.style.display = 'flex';
}

function renderGalleryItem(item) {
    var stage = document.getElementById('galleryModalStage');
    var cap = document.getElementById('galleryModalCaption');
    if (item.type === 'video') {
        stage.innerHTML = '<video controls autoplay style="max-width:100%; max-height:420px; border-radius:6px; background:#000;"><source src="' + item.url + '">Your browser does not support video playback.</video>';
    } else {
        stage.innerHTML = '<img src="' + item.url + '" alt="' + item.caption + '" style="max-width:100%; max-height:420px; border-radius:6px; object-fit:contain;">';
    }
    cap.textContent = '[' + item.category + '] ' + item.caption;
}

function closeHostelGallery(e) {
    if (!e || e.target.id === 'hostelGalleryModal') {
        var stage = document.getElementById('galleryModalStage');
        if (stage) stage.innerHTML = '';
        document.getElementById('hostelGalleryModal').style.display = 'none';
    }
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
