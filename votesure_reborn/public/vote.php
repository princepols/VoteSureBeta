<?php
require_once __DIR__ . '/../config.php';
session_start();

// 1. Auth Check
if (empty($_SESSION['voter_student_id'])) { header('Location: index.php'); exit; }
$student_id = $_SESSION['voter_student_id'];

// 2. Registration Check
$chk = $pdo->prepare("SELECT * FROM registered_voters WHERE student_id = ?");
$chk->execute([$student_id]);
if (!$chk->fetch()) {
    unset($_SESSION['voter_student_id']);
    header('Location: index.php?error=not_registered'); exit;
}

// 3. Get Active Election
$stmt = $pdo->prepare("SELECT * FROM elections WHERE status='running' ORDER BY id DESC LIMIT 1");
$stmt->execute();
$election = $stmt->fetch();

if (!$election) {
    header('Location: index.php?error=no_election'); exit;
}

// 4. Check if already voted
$votedCheck = $pdo->prepare("SELECT id FROM votes WHERE student_id = ? AND election_id = ? LIMIT 1");
$votedCheck->execute([$student_id, $election['id']]);
if ($votedCheck->fetch()) {
    header('Location: confirm.php?status=already_voted'); exit;
}

// 5. Fetch partylist + candidates
$stmt = $pdo->prepare("
  SELECT p.id AS pid, p.name AS pname,
         c.id AS cid, c.name AS cname, c.photo AS cphoto, c.position AS cpos
  FROM partylists p
  LEFT JOIN candidates c ON p.id = c.partylist_id
  WHERE p.election_id = ?
  ORDER BY p.id, c.id
");
$stmt->execute([$election['id']]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$partylists = [];
foreach ($rows as $r) {
    if (!isset($partylists[$r['pid']])) {
        $partylists[$r['pid']] = ['name' => $r['pname'], 'candidates' => []];
    }
    if ($r['cid']) {
        $partylists[$r['pid']]['candidates'][] = [
            'id' => $r['cid'],
            'name' => $r['cname'],
            'photo' => $r['cphoto'],
            'position' => $r['cpos']
        ];
    }
}

$page_title = 'Cast Your Vote';
include __DIR__ . '/../includes/header.php';
?>

<style>
    :root {
        --theme-orange: #ff7b00;
        --theme-dark-orange: #cc4400;
        --theme-light-orange: #FFA047; /*fff5eb */
    }
    body { background-color: #fdfdfd; }
    
    .header-gradient {
        background: linear-gradient(135deg, var(--theme-orange), var(--theme-dark-orange));
        color: white; border-radius: 12px 12px 0 0;
    }
    
    .candidate-card {
        border: 2px solid #f0f0f0; border-radius: 12px;
        transition: all 0.2s ease; cursor: pointer;
        background: white; height: 100%; position: relative; overflow: hidden;
    }
    .candidate-card:hover {
        border-color: #ffcd99; transform: translateY(-2px); /*ffcd99 */
        box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    }
    .candidate-card.selected-card {
        border-color: var(--theme-orange); background-color: var(--theme-light-orange);
        box-shadow: 0 0 0 2px rgba(255, 123, 0, 0.2);
    }
    .candidate-card.selected-card .check-indicator {
        background-color: var(--theme-orange); border-color: var(--theme-orange); color: white;
    }
    
    .radio-choice { position: absolute; opacity: 0; width: 0; height: 0; }
    
    .check-indicator {
        width: 24px; height: 24px; border-radius: 50%; border: 2px solid #ddd;
        background: white; display: flex; align-items: center; justify-content: center;
        font-size: 12px; transition: all 0.2s;
    }
    
    .img-wrapper {
        height: 180px; background: #f8f9fa; display: flex;
        align-items: center; justify-content: center; overflow: hidden;
        border-radius: 10px 10px 0 0;
    }
    
    .btn-orange-action {
        background: linear-gradient(135deg, var(--theme-orange), var(--theme-dark-orange));
        color: white; border: none; padding: 12px 30px; border-radius: 50px;
        font-weight: 600; letter-spacing: 0.5px;
        box-shadow: 0 4px 10px rgba(255, 123, 0, 0.3); transition: all 0.3s;
    }
    .btn-orange-action:hover {
        transform: translateY(-2px); box-shadow: 0 6px 15px rgba(255, 123, 0, 0.4); color: white;
    }

    /* Error Alert Box Animation */
    #validationAlert { display: none; animation: slideDown 0.3s ease-out; }
    @keyframes slideDown { from { opacity:0; transform:translateY(-10px); } to { opacity:1; transform:translateY(0); } }
</style>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-10">
            
            <div class="card shadow-lg border-0 rounded-4 mb-5">
                <div class="card-body p-0">
                    <div class="header-gradient p-4 text-center">
                        <h2 class="fw-bold mb-1"><?php echo htmlspecialchars($election['title']); ?></h2>
                        <p class="mb-0 opacity-75"><?php echo htmlspecialchars($election['description']); ?></p>
                    </div>
                    <div class="p-3 bg-light border-top d-flex justify-content-between align-items-center small text-muted rounded-bottom-4">
                        <span><i class="fas fa-id-card me-1"></i> Voter ID: <strong><?php echo htmlspecialchars($student_id); ?></strong></span>
                        <span><i class="fas fa-info-circle me-1"></i> Please select one candidate per position</span>
                    </div>
                </div>
            </div>

            <div id="validationAlert" class="alert alert-danger border-danger shadow-sm rounded-3 mb-4">
                <div class="d-flex">
                    <i class="fas fa-exclamation-circle fa-2x me-3 mt-1"></i>
                    <div>
                        <h5 class="alert-heading fw-bold mb-1">Incomplete Ballot</h5>
                        <p class="mb-0">Please select a candidate for the following positions:</p>
                        <ul class="mb-0 mt-2 fw-semibold" id="missingPositionsList"></ul>
                    </div>
                </div>
            </div>

            <?php if(isset($_GET['error'])): ?>
            <div class="alert alert-danger">
                Error submitting vote. Please try again.
            </div>
            <?php endif; ?>

            <form method="post" id="voteForm" action="vote_submit.php">
                
                <?php foreach ($partylists as $pid => $p): ?>
                    <div class="mb-5 position-section" data-position-name="<?php echo htmlspecialchars($p['name']); ?>">
                        
                        <div class="d-flex align-items-center mb-3">
                            <div class="bg-orange text-white rounded-circle d-flex align-items-center justify-content-center me-2" 
                                 style="width:32px; height:32px; background: var(--theme-orange);">
                                <i class="fas fa-vote-yea small"></i>
                            </div>
                            <h4 class="fw-bold text-dark mb-0"><?php echo htmlspecialchars($p['name']); ?></h4>
                        </div>

                        <div class="row g-3 candidates-container">
                            <?php if (count($p['candidates']) === 0): ?>
                                <div class="col-12">
                                    <div class="alert alert-light border text-center text-muted py-4">
                                        <i class="fas fa-user-slash me-2 opacity-50"></i> No candidates available for this position.
                                    </div>
                                    <input type="hidden" class="no-candidates-flag" value="1">
                                </div>
                            <?php else: ?>
                                <?php foreach ($p['candidates'] as $cand): ?>
                                    <div class="col-md-4 col-sm-6">
                                        <label class="w-100 h-100">
                                            <input class="radio-choice" type="radio" name="choice[<?php echo intval($pid); ?>]" 
                                                   value="<?php echo intval($cand['id']); ?>" 
                                                   data-name="<?php echo htmlspecialchars($cand['name']); ?>"
                                                   data-position="<?php echo htmlspecialchars($p['name']); ?>">
                                            
                                            <div class="candidate-card shadow-sm">
                                                <div class="img-wrapper">
                                                    <?php if ($cand['photo']): ?>
                                                        <img src="/votesure_reborn/uploads/<?php echo htmlspecialchars($cand['photo']); ?>" 
                                                             alt="<?php echo htmlspecialchars($cand['name']); ?>"
                                                             style="width:100%; height:100%; object-fit: cover;">
                                                    <?php else: ?>
                                                        <i class="fas fa-user fa-4x text-secondary opacity-25"></i>
                                                    <?php endif; ?>
                                                </div>
                                                
                                                <div class="p-3">
                                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                                        <div>
                                                            <h6 class="fw-bold text-dark mb-0"><?php echo htmlspecialchars($cand['name']); ?></h6>
                                                            <small class="text-muted"><?php echo htmlspecialchars($cand['position']); ?></small>
                                                        </div>
                                                        <div class="check-indicator">
                                                            <i class="fas fa-check"></i>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    <hr class="my-5 border-secondary opacity-10">
                <?php endforeach; ?>

                <div class="d-flex justify-content-between align-items-center mt-4 pb-5">
                    <a href="index.php" class="text-decoration-none text-muted"><i class="fas fa-arrow-left me-1"></i> Cancel</a>
                    <button class="btn btn-orange-action btn-lg" type="button" id="reviewBtn">
                        Review Choices <i class="fas fa-chevron-right ms-2"></i>
                    </button>
                </div>
            </form>

        </div>
    </div>
</div>

<div class="modal fade" id="confirmModal" tabindex="-1" data-bs-backdrop="static">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg rounded-4">
      <div class="modal-header border-0 bg-light rounded-top-4">
        <h5 class="modal-title fw-bold text-dark"><i class="fas fa-clipboard-check me-2 text-orange"></i>Confirm Your Vote</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body p-4">
        <p class="small text-muted mb-3">Please review your selections carefully. You cannot change your vote once submitted.</p>
        <div id="confirmBody" class="vstack gap-2"></div>
      </div>
      <div class="modal-footer border-0 bg-light rounded-bottom-4">
        <button class="btn btn-outline-secondary border-0" data-bs-dismiss="modal">Go Back</button>
        <button class="btn btn-orange-action px-4" id="submitVote">
             Submit Vote <i class="fas fa-paper-plane ms-1"></i>
        </button>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // 1. Visual Selection Logic
    document.querySelectorAll('.radio-choice').forEach(radio => {
        radio.addEventListener('change', function() {
            const section = this.closest('.row');
            section.querySelectorAll('.candidate-card').forEach(c => c.classList.remove('selected-card'));
            this.parentElement.querySelector('.candidate-card').classList.add('selected-card');
            // Hide alert if user selects something
            document.getElementById('validationAlert').style.display = 'none';
        });
    });

    // 2. Review & Validation Logic
    document.getElementById('reviewBtn').addEventListener('click', () => {
        const sections = document.querySelectorAll('.position-section');
        let missingVotes = [];
        let reviewHtml = '';
        
        // Loop through every Position Section
        sections.forEach(section => {
            const positionName = section.dataset.positionName;
            const hasCandidates = section.querySelectorAll('.radio-choice').length > 0;
            
            // Only validate if there are candidates to vote for
            if (hasCandidates) {
                const selectedOption = section.querySelector('.radio-choice:checked');
                
                if (!selectedOption) {
                    // No vote selected for this active position
                    missingVotes.push(positionName);
                } else {
                    // Vote exists, add to review HTML
                    const name = selectedOption.dataset.name;
                    reviewHtml += `
                        <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-2">
                            <span class="fw-bold text-dark">${positionName}</span>
                            <span class="text-primary fw-semibold">${name}</span>
                        </div>`;
                }
            }
        });

        // Check if there are missing votes
        if (missingVotes.length > 0) {
            const alertBox = document.getElementById('validationAlert');
            const list = document.getElementById('missingPositionsList');
            
            // Build the error list
            list.innerHTML = missingVotes.map(pos => `<li>${pos}</li>`).join('');
            
            // Show alert and scroll to top
            alertBox.style.display = 'block';
            window.scrollTo({ top: 0, behavior: 'smooth' });
            return; // Stop execution, do not open modal
        }

        // If all good, show modal
        if(reviewHtml === '') {
             // Edge case: All positions were empty
             reviewHtml = '<div class="alert alert-info">No candidates available in this election.</div>';
        }
        
        document.getElementById('confirmBody').innerHTML = reviewHtml;
        new bootstrap.Modal(document.getElementById('confirmModal')).show();
    });

    // 3. Submit Logic
    document.getElementById('submitVote').addEventListener('click', () => {
        document.getElementById('voteForm').submit();
    });
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>