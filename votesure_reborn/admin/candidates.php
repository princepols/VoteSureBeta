<?php
require_once __DIR__ . '/../config.php';
session_start();
if (empty($_SESSION['admin_id'])) { header('Location: login.php'); exit; }
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
$page_title = 'Candidates';

// Define upload directory
$upload_dir = __DIR__ . '/../uploads/';
$upload_url = '/votesure_reborn/uploads/'; // Update this path if your folder structure is different

// Ensure upload directory exists and is writable
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0755, true);
}

// Delete candidate (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $_SESSION['flash_message'] = ['type'=>'danger','message'=>'Invalid CSRF token.'];
        header('Location: candidates.php'); exit;
    }
    $cid = intval($_POST['id'] ?? 0);
    try {
        // fetch photo name to delete file
        $stmt = $pdo->prepare('SELECT photo FROM candidates WHERE id = ?');
        $stmt->execute([$cid]);
        $row = $stmt->fetch();
        $pdo->prepare('DELETE FROM candidates WHERE id = ?')->execute([$cid]);
        // remove file if present
        if ($row && !empty($row['photo'])) {
            $path = $upload_dir . $row['photo'];
            if (file_exists($path)) {
                if (!unlink($path)) {
                    error_log("Failed to delete candidate photo: " . $path);
                }
            }
        }
        $_SESSION['flash_message'] = ['type'=>'success','message'=>'Candidate deleted.'];
    } catch (Exception $e) {
        $_SESSION['flash_message'] = ['type'=>'danger','message'=>'Error deleting candidate: ' . $e->getMessage()];
    }
    header('Location: candidates.php'); exit;
}

// Determine partylist
$partylist_id = isset($_GET['partylist_id']) ? intval($_GET['partylist_id']) : (isset($_POST['partylist_id']) ? intval($_POST['partylist_id']) : null);

// THEME STYLES
?>
<style>
    :root {
        --theme-orange: #ff7b00;
        --theme-dark-orange: #cc4400;
        --theme-light-orange: #fff5eb;
    }
    .text-orange { color: var(--theme-dark-orange) !important; }
    
    .btn-orange {
        background: linear-gradient(135deg, var(--theme-orange), var(--theme-dark-orange));
        color: white; border: none; transition: all 0.2s;
    }
    .btn-orange:hover {
        background: linear-gradient(135deg, var(--theme-dark-orange), var(--theme-orange));
        color: white; transform: translateY(-1px);
        box-shadow: 0 4px 8px rgba(255, 123, 0, 0.3);
    }

    .card-header-orange {
        background-color: var(--theme-light-orange);
        border-bottom: 2px solid var(--theme-orange);
        color: var(--theme-dark-orange);
    }

    /* Selection Card Styles */
    .selection-card {
        border: 1px solid #eee; border-left: 4px solid var(--theme-orange);
        transition: all 0.3s; cursor: pointer;
    }
    .selection-card:hover {
        transform: translateY(-3px); box-shadow: 0 10px 20px rgba(0,0,0,0.05);
        border-left-color: var(--theme-dark-orange); background-color: #fffaf5;
    }

    /* Candidate Card Styles */
    .candidate-card {
        border: none; box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        transition: transform 0.2s; overflow: hidden;
    }
    .candidate-card:hover { transform: translateY(-3px); }
    
    .candidate-img-container {
        height: 220px; width: 100%; background: #f8f9fa;
        display: flex; align-items: center; justify-content: center;
        overflow: hidden; position: relative;
    }
    .candidate-img-container img {
        width: 100%; height: 100%; object-fit: cover;
    }
</style>

<?php
// ======================================================
// VIEW 1: PARTYLIST SELECTOR (If no ID provided)
// ======================================================
if (!$partylist_id) {
    $pls = $pdo->query('SELECT p.id AS pid, p.name AS pname, e.title AS etitle FROM partylists p LEFT JOIN elections e ON p.election_id = e.id ORDER BY e.id DESC, p.id')->fetchAll();
    $page_title = 'Candidates - Select Position';
    include __DIR__ . '/header.php';
    ?>
    <div class="container py-4">
        <div class="mb-4">
            <h2 class="fw-bold text-orange mb-1"><i class="fas fa-id-card-alt me-2"></i>Select Position</h2>
            <p class="text-muted">Choose a Party List or Position to manage its candidates.</p>
        </div>

        <?php if (empty($pls)): ?>
            <div class="alert alert-warning border-warning d-flex align-items-center">
                <i class="fas fa-exclamation-triangle fa-2x me-3"></i>
                <div>No positions found. Please create an Election and a Party List first.</div>
            </div>
        <?php else: ?>
            <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4">
                <?php foreach ($pls as $p): ?>
                <div class="col">
                    <a href="candidates.php?partylist_id=<?php echo $p['pid']; ?>" class="text-decoration-none text-dark">
                        <div class="card selection-card h-100 p-3">
                            <div class="card-body">
                                <h5 class="card-title fw-bold mb-1"><?php echo htmlspecialchars($p['pname']); ?></h5>
                                <p class="card-text text-muted small mb-0">
                                    <i class="fas fa-calendar-alt me-1"></i> <?php echo htmlspecialchars($p['etitle']); ?>
                                </p>
                            </div>
                            <div class="card-footer bg-transparent border-0 text-end">
                                <span class="text-orange fw-bold small">Manage Candidates <i class="fas fa-arrow-right ms-1"></i></span>
                            </div>
                        </div>
                    </a>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php include __DIR__ . '/footer.php';
    exit;
}

// ======================================================
// LOGIC: ADD CANDIDATE
// ======================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_candidate']) && isset($_POST['name'])) {
    $name = trim($_POST['name']);
    // Note: Changed placeholder in form to "Position" to match DB column usage, 
    // though user prompt originally said "Party list name" which seemed like a typo.
    $position = trim($_POST['position'] ?? ''); 
    $photo_name = null;
    
    if (!empty($_FILES['photo']['name'])) {
        $ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg','jpeg','png','webp','gif'];
        
        if (!in_array($ext, $allowed)) {
            $_SESSION['flash_message'] = ['type'=>'warning','message'=>'Invalid photo type. Allowed: JPG, JPEG, PNG, WEBP, GIF'];
            header('Location: candidates.php?partylist_id=' . $partylist_id); exit;
        }
        if ($_FILES['photo']['size'] > 5 * 1024 * 1024) {
            $_SESSION['flash_message'] = ['type'=>'warning','message'=>'File too large. Max 5MB allowed.'];
            header('Location: candidates.php?partylist_id=' . $partylist_id); exit;
        }
        if ($_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
            $_SESSION['flash_message'] = ['type'=>'danger','message'=>'File upload error: ' . $_FILES['photo']['error']];
            header('Location: candidates.php?partylist_id=' . $partylist_id); exit;
        }
        
        $photo_name = uniqid('c_') . '.' . $ext;
        $target_path = $upload_dir . $photo_name;
        
        if (!move_uploaded_file($_FILES['photo']['tmp_name'], $target_path)) {
            $_SESSION['flash_message'] = ['type'=>'danger','message'=>'Failed to upload photo. Check directory permissions.'];
            header('Location: candidates.php?partylist_id=' . $partylist_id); exit;
        }
        
        // Verify file existence
        if (!file_exists($target_path)) {
            $_SESSION['flash_message'] = ['type'=>'danger','message'=>'Photo upload failed. File not found.'];
            $photo_name = null;
        }
    }
    
    try {
        $stmt = $pdo->prepare('INSERT INTO candidates (partylist_id, name, position, photo) VALUES (?, ?, ?, ?)');
        $stmt->execute([$partylist_id, $name, $position, $photo_name]);
        $_SESSION['flash_message'] = ['type'=>'success','message'=>'Candidate added successfully.'];
    } catch (Exception $e) {
        $_SESSION['flash_message'] = ['type'=>'danger','message'=>'Error adding candidate: ' . $e->getMessage()];
    }
    
    header('Location: candidates.php?partylist_id=' . $partylist_id); exit;
}

// Fetch Data
$stmt = $pdo->prepare('SELECT * FROM partylists WHERE id = ?'); 
$stmt->execute([$partylist_id]); 
$pl = $stmt->fetch();

if (!$pl) {
    $_SESSION['flash_message'] = ['type'=>'danger','message'=>'Partylist not found.'];
    header('Location: candidates.php'); exit;
}

$candidates = $pdo->prepare('SELECT * FROM candidates WHERE partylist_id = ? ORDER BY id DESC'); 
$candidates->execute([$partylist_id]); 
$cands = $candidates->fetchAll();

$page_title = 'Manage Candidates';
include __DIR__ . '/header.php';
?>

<div class="container py-4">
    
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <a href="candidates.php" class="text-decoration-none text-secondary small fw-bold"><i class="fas fa-arrow-left"></i> Back to List</a>
            <h2 class="fw-bold text-orange mb-0 mt-1"><?php echo htmlspecialchars($pl['name']); ?></h2>
            <span class="text-muted">Manage candidates for this list</span>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-5">
        <div class="card-header card-header-orange py-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0 fw-bold"><i class="fas fa-user-plus me-2"></i>Add New Candidate</h5>
        </div>
        <div class="card-body p-4">
            <form method="post" enctype="multipart/form-data" class="row g-3">
                <input type="hidden" name="partylist_id" value="<?php echo htmlspecialchars($partylist_id); ?>">
                
                <div class="col-md-4">
                    <div class="form-floating">
                        <input type="text" class="form-control" id="cName" name="name" placeholder="Full Name" required>
                        <label for="cName">Candidate Name</label>
                    </div>
                </div>
                
                <div class="col-md-4">
                    <div class="form-floating">
                        <input type="text" class="form-control" id="cPos" name="position" placeholder="Position">
                        <label for="cPos">Party List (e.g., Mocha Party list)</label>
                    </div>
                </div>
                
                <div class="col-md-4">
                    <div class="form-control h-100 d-flex flex-column justify-content-center bg-light">
                        <label class="small text-muted mb-1">Candidate Photo</label>
                        <input class="form-control form-control-sm" type="file" name="photo" accept="image/*">
                    </div>
                </div>
                
                <div class="col-12 text-end">
                    <button class="btn btn-orange px-4" name="add_candidate">
                        <i class="fas fa-save me-1"></i> Save Candidate
                    </button>
                </div>
            </form>
        </div>
    </div>

    <?php if (!is_writable($upload_dir)): ?>
        <div class="alert alert-warning"><i class="fas fa-folder-open me-2"></i><strong>System Warning:</strong> Upload directory is not writable. Check permissions for: <?php echo $upload_dir; ?></div>
    <?php endif; ?>

    <?php if (empty($cands)): ?>
        <div class="text-center py-5 text-muted bg-light rounded-3 border border-dashed">
            <i class="fas fa-users fa-3x mb-3 text-orange" style="opacity: 0.5;"></i>
            <p class="mb-0">No candidates added yet.</p>
            <small>Use the form above to add the first candidate.</small>
        </div>
    <?php else: ?>
        <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-4 g-4">
            <?php foreach ($cands as $c): 
                $image_path = $upload_dir . $c['photo'];
                $image_url = $upload_url . $c['photo'];
                $image_exists = $c['photo'] && file_exists($image_path);
            ?>
            <div class="col">
                <div class="card candidate-card h-100">
                    
                    <div class="candidate-img-container">
                        <?php if ($c['photo'] && $image_exists): ?>
                            <img src="<?php echo $image_url; ?>" alt="<?php echo htmlspecialchars($c['name']); ?>" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                            <div class="flex-column text-center" style="display:none;">
                                <i class="fas fa-broken-image fa-2x text-muted mb-2"></i>
                                <small class="text-muted">Load Error</small>
                            </div>
                        <?php else: ?>
                            <div class="flex-column text-center">
                                <i class="fas fa-user-circle fa-4x text-muted mb-2" style="opacity:0.3;"></i>
                                <?php if ($c['photo']): ?>
                                    <small class="text-danger" style="font-size:0.7rem">File Missing</small>
                                <?php else: ?>
                                    <small class="text-muted" style="font-size:0.7rem">No Photo</small>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="card-body text-center">
                        <h6 class="fw-bold mb-1"><?php echo htmlspecialchars($c['name']); ?></h6>
                        <div class="badge bg-light text-dark border mb-2">
                            <?php echo htmlspecialchars($c['position'] ?: 'Member'); ?>
                        </div>
                    </div>

                    <div class="card-footer bg-white border-top-0 text-center pb-3">
                        <form method="post" onsubmit="return confirm('Are you sure you want to delete <?php echo htmlspecialchars($c['name']); ?>?');">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                            <input type="hidden" name="id" value="<?php echo $c['id']; ?>">
                            <input type="hidden" name="action" value="delete">
                            <button class="btn btn-sm btn-outline-danger w-100 rounded-pill" type="submit">
                                <i class="fas fa-trash-alt me-1"></i> Remove
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="accordion mt-5" id="debugAccordion">
        <div class="accordion-item border-0 bg-transparent">
            <h2 class="accordion-header">
                <button class="accordion-button collapsed bg-transparent text-muted shadow-none p-0" type="button" data-bs-toggle="collapse" data-bs-target="#debugInfo">
                    <small><i class="fas fa-code me-1"></i> Developer Details</small>
                </button>
            </h2>
            <div id="debugInfo" class="accordion-collapse collapse" data-bs-parent="#debugAccordion">
                <div class="accordion-body small text-muted">
                    <p class="mb-1"><strong>Upload Dir:</strong> <?php echo $upload_dir; ?></p>
                    <p class="mb-1"><strong>Upload URL:</strong> <?php echo $upload_url; ?></p>
                    <p class="mb-1"><strong>Permissions:</strong> <?php echo is_writable($upload_dir) ? '<span class="text-success">Writable</span>' : '<span class="text-danger">Not Writable</span>'; ?></p>
                </div>
            </div>
        </div>
    </div>

</div>

<?php include __DIR__ . '/footer.php'; ?>