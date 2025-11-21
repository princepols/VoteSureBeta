<?php
require_once __DIR__ . '/../config.php';
if (session_status() == PHP_SESSION_NONE) session_start();

// Helper function for safety if not already defined in config
if (!function_exists('h')) {
    function h($string) { return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8'); }
}

// Handle State Changes
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = $_POST['election_id']; 
    $action = $_POST['action'];
    
    if ($action === 'start') { 
        // Logic: Reset ALL to draft, then set specific ID to running
        $pdo->query("UPDATE elections SET status='draft'"); 
        $stmt = $pdo->prepare("UPDATE elections SET status='running' WHERE id=?"); 
        $stmt->execute([$id]); 
    }
    elseif ($action === 'close') { 
        $stmt = $pdo->prepare("UPDATE elections SET status='closed' WHERE id=?"); 
        $stmt->execute([$id]); 
    }
    header('Location: start_election.php'); exit;
}

// require admin login
if (empty($_SESSION['admin_id'])) {
    header('Location: login.php'); exit;
}

$elections = $pdo->query('SELECT * FROM elections ORDER BY id DESC')->fetchAll();
$page_title = 'Start/Stop Election';
include __DIR__ . '/header.php';
?>

<style>
    :root {
        --theme-orange: #ff7b00;
        --theme-dark-orange: #cc4400;
        --theme-light-orange: #fff5eb;
    }
    
    .text-orange { color: var(--theme-dark-orange) !important; }
    
    /* Status Badges */
    .badge-running {
        background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb;
        animation: pulse-green 2s infinite;
    }
    .badge-closed { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
    .badge-draft { background-color: #e2e3e5; color: #383d41; border: 1px solid #d6d8db; }

    /* Action Buttons */
    .btn-orange {
        background: linear-gradient(135deg, var(--theme-orange), var(--theme-dark-orange));
        color: white; border: none;
    }
    .btn-orange:hover {
        background: linear-gradient(135deg, var(--theme-dark-orange), var(--theme-orange));
        color: white;
    }

    /* Card Styling */
    .election-item {
        border-left: 4px solid transparent;
        transition: all 0.2s;
    }
    .election-item:hover { transform: translateX(5px); background-color: #fffaf5; }
    
    .election-item.status-running {
        border-left-color: #28a745; /* Green for active */
        background-color: #f0fff4;
    }
    .election-item.status-closed { border-left-color: #dc3545; }
    .election-item.status-draft { border-left-color: var(--theme-orange); }

    @keyframes pulse-green {
        0% { box-shadow: 0 0 0 0 rgba(40, 167, 69, 0.4); }
        70% { box-shadow: 0 0 0 6px rgba(40, 167, 69, 0); }
        100% { box-shadow: 0 0 0 0 rgba(40, 167, 69, 0); }
    }
</style>

<div class="container py-4">
    
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold text-orange mb-0"><i class="fas fa-power-off me-2"></i>Election Control</h2>
            <p class="text-muted mb-0">Control which election is currently active.</p>
        </div>
    </div>

    <div class="alert alert-warning border-warning shadow-sm d-flex align-items-center" role="alert">
        <i class="fas fa-exclamation-circle fa-2x me-3 text-orange"></i>
        <div>
            <strong>Note:</strong> Only one election can be <strong>Running</strong> at a time. 
            Starting a new election will automatically set any other running election back to 'Draft'.
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-header bg-white py-3 border-bottom">
            <h5 class="mb-0 text-secondary">Available Elections</h5>
        </div>
        <div class="list-group list-group-flush">
            <?php if (empty($elections)): ?>
                <div class="list-group-item p-5 text-center text-muted">
                    <i class="fas fa-inbox fa-3x mb-3 opacity-25"></i>
                    <p>No elections found.</p>
                </div>
            <?php else: ?>
                <?php foreach ($elections as $e): 
                    // Determine Badge Class
                    $badgeClass = 'badge-draft';
                    $rowClass = 'status-draft';
                    if ($e['status'] === 'running') { $badgeClass = 'badge-running'; $rowClass = 'status-running'; }
                    if ($e['status'] === 'closed') { $badgeClass = 'badge-closed'; $rowClass = 'status-closed'; }
                ?>
                
                <div class="list-group-item p-3 election-item <?php echo $rowClass; ?>">
                    <div class="row align-items-center">
                        
                        <div class="col-md-6 mb-2 mb-md-0">
                            <div class="d-flex align-items-center gap-2">
                                <span class="fw-bold h5 mb-0 text-dark"><?php echo h($e['title']); ?></span>
                                <?php if($e['status'] === 'running'): ?>
                                    <span class="badge bg-success rounded-pill px-3"><i class="fas fa-circle fa-xs me-1"></i> LIVE</span>
                                <?php endif; ?>
                            </div>
                            <div class="small text-muted">
                                Status: <span class="badge <?php echo $badgeClass; ?> text-uppercase"><?php echo h($e['status']); ?></span>
                                <span class="mx-1">&bull;</span> ID: #<?php echo h($e['id']); ?>
                            </div>
                        </div>

                        <div class="col-md-3 mb-2 mb-md-0 text-muted small">
                            <?php echo $e['description'] ? h(substr($e['description'], 0, 50)) . '...' : 'No description'; ?>
                        </div>

                        <div class="col-md-3 text-md-end">
                            <form method="post" class="d-inline">
                                <input type="hidden" name="election_id" value="<?php echo $e['id']; ?>">
                                
                                <?php if ($e['status'] === 'running'): ?>
                                    <button type="submit" name="action" value="close" class="btn btn-outline-danger btn-sm fw-bold px-3 shadow-sm">
                                        <i class="fas fa-stop-circle me-1"></i> Close Voting
                                    </button>
                                <?php elseif ($e['status'] === 'closed'): ?>
                                    <button type="submit" name="action" value="start" class="btn btn-secondary btn-sm px-3 opacity-75" onclick="return confirm('Re-open this closed election?');">
                                        <i class="fas fa-redo me-1"></i> Re-Open
                                    </button>
                                <?php else: ?>
                                    <button type="submit" name="action" value="start" class="btn btn-orange btn-sm px-3 fw-bold" onclick="return confirm('Start this election? This will stop any currently running elections.');">
                                        <i class="fas fa-play-circle me-1"></i> Start Election
                                    </button>
                                <?php endif; ?>
                            </form>
                        </div>

                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>