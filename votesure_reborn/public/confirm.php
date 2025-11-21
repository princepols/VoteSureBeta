<?php
require_once __DIR__ . '/../config.php';
session_start();

// Determine Status (Handling Success, Error, and Already Voted)
$status = 'error'; // Default
if (isset($_GET['success'])) {
    $status = 'success';
} elseif (isset($_GET['status']) && $_GET['status'] === 'already_voted') {
    $status = 'already';
}

$page_title = 'Vote Confirmation';
include __DIR__ . '/../includes/header.php';
?>

<style>
    :root {
        --theme-orange: #ff7b00;
        --theme-dark-orange: #cc4400;
        --theme-light-orange: #fff5eb;
    }
    body { background-color: var(--theme-light-orange); } /* Light background for contrast */
    
    .status-icon-wrapper {
        width: 100px; height: 100px;
        margin: 0 auto 20px auto;
        border-radius: 50%;
        display: flex; align-items: center; justify-content: center;
        font-size: 3rem;
        box-shadow: 0 5px 15px rgba(0,0,0,0.1);
    }
    
    .btn-orange-action {
        background: linear-gradient(135deg, var(--theme-orange), var(--theme-dark-orange));
        color: white; border: none; padding: 12px 35px; border-radius: 50px;
        font-weight: 600; transition: transform 0.2s;
    }
    .btn-orange-action:hover {
        transform: translateY(-2px); color: white;
        box-shadow: 0 5px 15px rgba(255, 123, 0, 0.4);
    }

    .btn-outline-dark-orange {
        color: var(--theme-dark-orange);
        border: 2px solid var(--theme-dark-orange);
        padding: 12px 35px; border-radius: 50px;
    }
    .btn-outline-dark-orange:hover {
        background-color: var(--theme-dark-orange);
        color: white;
    }

    .card-custom {
        border: none;
        border-radius: 15px;
        box-shadow: 0 20px 40px rgba(0,0,0,0.1);
        animation: fadeIn 0.5s ease-out;
    }

    /* Status specific colors */
    .status-success { border-top: 6px solid #28a745; }
    .status-already { border-top: 6px solid var(--theme-orange); }
    .status-error { border-top: 6px solid #dc3545; }
    
    @keyframes fadeIn { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
</style>

<div class="container py-5" style="height: 80vh; display: flex; align-items: center;">
  <div class="row justify-content-center w-100">
    <div class="col-md-7 col-lg-6">
      
      <div class="card card-custom p-5 text-center bg-white 
          <?php echo ($status === 'success' ? 'status-success' : ($status === 'already' ? 'status-already' : 'status-error')); ?>">
        
        <?php if ($status === 'success'): ?>
            <div class="status-icon-wrapper bg-success bg-opacity-10 text-success">
                <i class="fas fa-check-circle"></i>
            </div>
            <h2 class="fw-bold text-dark mb-2">Vote Submitted Successfully!</h2>
            <p class="text-muted mb-4">
                Thank you for your participation. Your vote has been securely recorded.
                <br>Your voice matters!
            </p>
            <div>
                <a class="btn btn-orange-action" href="index.php">
                    <i class="fas fa-sign-out-alt me-2"></i>Exit Voter Station
                </a>
            </div>

        <?php elseif ($status === 'already'): ?>
            <div class="status-icon-wrapper bg-warning bg-opacity-10 text-warning">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <h2 class="fw-bold text-dark mb-2">Vote Already Cast</h2>
            <p class="text-muted mb-4">
                Our records show that your Student ID has **already cast a ballot** in this election. Duplicate votes are not permitted.
            </p>
            <div>
                <a class="btn btn-outline-dark-orange" href="index.php">
                    <i class="fas fa-home me-2"></i>Return to Home
                </a>
            </div>

        <?php else: ?>
            <div class="status-icon-wrapper bg-danger bg-opacity-10 text-danger">
                <i class="fas fa-times-circle"></i>
            </div>
            <h2 class="fw-bold text-dark mb-2">Submission Failed</h2>
            <p class="text-muted mb-4">
                We encountered an issue and **no vote was recorded**. Please check your network or inform staff.
            </p>
            <div>
                <a class="btn btn-danger rounded-pill px-4" href="index.php">
                    <i class="fas fa-undo-alt me-2"></i>Try Again
                </a>
            </div>

        <?php endif; ?>

      </div>
      
      <div class="text-center mt-4">
          <small class="text-muted opacity-75">
            E-Voting System &copy; <?php echo date('Y'); ?>
            <span class="mx-2">&bull;</span>
            <a href="#" class="text-decoration-none text-muted">Need Help?</a>
          </small>
      </div>

    </div>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>