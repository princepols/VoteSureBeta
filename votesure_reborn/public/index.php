<?php
require_once __DIR__ . '/../config.php';
session_start();

$page_title = 'Voter Station';
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $student_id = trim($_POST['student_id'] ?? '');

    if ($student_id === '') {
        $message = 'Please enter or scan your Student ID.';
    } else {
        // 🔍 Check if student ID exists in the registered_voters list (admin-registered)
        $stmt = $pdo->prepare('SELECT * FROM registered_voters WHERE TRIM(student_id) = TRIM(?)');
        $stmt->execute([$student_id]);
        $reg = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$reg) {
            $message = 'This Student ID is not registered.';
        } else {
            // ✅ Student is registered — check if already in students table
            // NOTE: The 'students' table tracking is redundant if 'votes' is checked in vote.php, but maintained for current logic.
            $stmt2 = $pdo->prepare('SELECT * FROM students WHERE TRIM(student_id) = TRIM(?)');
            $stmt2->execute([$student_id]);
            $student = $stmt2->fetch(PDO::FETCH_ASSOC);

            // If not found, insert student record for tracking votes
            if (!$student) {
                $ins = $pdo->prepare('INSERT INTO students (student_id, name, voted) VALUES (?, ?, 0)');
                $ins->execute([$student_id, $reg['student_name'] ?? null]);
                $student = ['student_id' => $student_id, 'voted' => 0];
            }

            // Check if already voted (based on redundant 'students' table check)
            if (!empty($student['voted']) && $student['voted'] == 1) {
                $message = 'This Student ID has already voted. Access refused.';
            } else {
                $_SESSION['voter_student_id'] = $student_id;
                header('Location: vote.php');
                exit;
            }
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>

<style>
    /* Theme Variables */
    :root {
        --theme-orange: #ff7b00;
        --theme-dark-orange: #cc4400;
        --theme-light-orange: #fff5eb;
        --theme-maroon: #800000; /* Original color for contact button */
    }

    body { background-color: #f8f9fa; }

    /* Main Login Card */
    .card-login {
        border: none;
        border-top: 6px solid var(--theme-dark-orange);
        border-radius: 12px;
        box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
    }

    /* Primary Action Button (Start Voting) */
    .btn-orange-action {
        background: linear-gradient(135deg, var(--theme-orange), var(--theme-dark-orange));
        color: white;
        border: none;
        padding: 12px 35px;
        border-radius: 50px;
        font-weight: 600;
        transition: transform 0.2s;
    }
    .btn-orange-action:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 15px rgba(255, 123, 0, 0.4);
        color: white;
    }
    
    /* Input Field Focus */
    .form-control-lg:focus {
        border-color: var(--theme-orange);
        box-shadow: 0 0 0 0.25rem rgba(255, 123, 0, 0.25);
    }

    /* Info Card & Contact Button */
    .card-info {
        border: 1px solid #ddd;
        border-radius: 12px;
    }
    .card-info h5 {
        color: var(--theme-dark-orange);
        font-weight: 700;
    }

    /*SEND MESSAGE BUTTON IN CONTACT */
    .btn-maroon-action { /* Retaining original color for Contact button */
        background: linear-gradient(135deg, var(--theme-orange), var(--theme-dark-orange));
        color: white;
        border: none;
        padding: 12px 35px;
        border-radius: 50px;
        font-weight: 600;
        transition: transform 0.2s;
    }
    .btn-maroon-action:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 15px #ff7b0066;
        color: white;
    }

    .small-muted { color: #6c757d; }
    
</style>

<div class="row justify-content-center pt-5">
    <div class="col-md-6">
        <div class="card card-login p-4 shadow-lg mb-4">
            <h4 class="mb-1 text-center fw-bold" style="color: var(--theme-dark-orange);">
                <i class="fas fa-fingerprint me-2"></i> Voter Authentication
            </h4>
            <p class="small-muted text-center mb-3">
                Please enter your Student ID to start voting.<br>
                <span class="text-danger fw-semibold">Only IDs registered by the administrator are valid.</span>
            </p>

            <?php if ($message): ?>
                <div class="alert alert-danger text-center"><i class="fas fa-times-circle me-1"></i> <?php echo htmlspecialchars($message); ?></div>
            <?php endif; ?>

            <form method="post" class="row g-3" id="idForm">
                <div class="col-12">
                    <label class="form-label fw-bold">Student ID</label>
                    <input class="form-control form-control-lg"
                            id="student_id"
                            name="student_id"
                            autofocus
                            required
                            placeholder="Scan or type your Student ID here...">
                </div>
                <div class="col-12 text-center mt-4">
                    <button class="btn btn-orange-action btn-lg px-5" type="submit">
                        <i class="fas fa-vote-yea me-2"></i> Start Voting
                    </button>
                </div>
            </form>
        </div>

        <div class="card card-info p-4 mt-4">
            <h5 class="mb-2"><i class="fas fa-info-circle me-1"></i> About VoteSure</h5>
            <p class="small-muted">VoteSure's main objective is to prioritize the <b>voter experience</b> first. This is achieved by making sure the system is user-friendly and lightweight, enabling voters to cast their ballots fast and effortlessly. Because of the emphasis on usability, voters need little assistance or technical support to use the platform effectively. VoteSure promotes greater participation rates in Students Government Council and small organizational elections by streamlining the voting process.</p>

            <div class="mt-3">
                <h6 class="text-secondary fw-bold">How to Vote</h6>
                <ol class="small-muted">
                    <li>Register your Student ID from Administrators.</li>
                    <li>Enter or scan your Student ID in the field above and click "Start Voting".</li>
                    <li>Select one candidate for each party list/position.</li>
                    <li>Review your choices and submit. A confirmation screen will appear when your vote is recorded.</li>
                </ol>

                <h6 class="text-secondary fw-bold mt-4">Credits</h6>
                <p class="small-muted mb-1">Group 10 Researchers:</p>
                <ul class="small-muted ps-3">
                    <li>Adrian Manuel Gaspe</li>
                    <li>Prince Ryan Policianos</li>
                    <li>Mon Calix Lucena</li>
                    <li>Nathalie Suzynne Hemelian</li>
                </ul>
                <p class="small-muted mb-0">Research Adviser: Dr. Archie S. Gonzaga, MAEDITI, LPT</p>
            </div>

            <div class="mt-3 small-muted border-top pt-3">
                <strong class="text-danger">Note:</strong> If your Student ID is not registered or you encounter issues, contact the election administrator. For technical problems, report to the support team.
            </div>
        </div>


        <div class="card card-info p-4 mt-4" id="contact">
            <h5 class="mb-2"><i class="fas fa-headset me-1"></i> Need help? Contact us!</h5>
            <p class="small-muted">Use this form to send a message to us. Provide your information and a message about your concern. Please do not flood the message. Thank you!</p>

            <?php if (!empty($_SESSION['flash_message'])): 
                $fm = $_SESSION['flash_message']; 
                echo '<div class="alert alert-' . htmlspecialchars($fm['type']) . '">' . htmlspecialchars($fm['message']) . '</div>';
                unset($_SESSION['flash_message']);
            endif; ?>

            <form method="post" action="contact_submit.php" class="row g-3">
                <input type="hidden" name="contact_submit" value="1">
                <div class="col-md-6">
                    <label class="form-label">Student ID</label>
                    <input class="form-control" name="student_id" placeholder="Student ID (optional)">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Full Name</label>
                    <input class="form-control" name="name" placeholder="Your full name (optional)">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Course</label>
                    <input class="form-control" name="course" placeholder="Course (optional)">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Year</label>
                    <input class="form-control" name="year_level" placeholder="Year level (optional)">
                </div>
                <div class="col-12">
                    <label class="form-label">Message</label>
                    <textarea class="form-control" name="message" rows="4" placeholder="Write your message here..." required></textarea>
                </div>
                <div class="col-12 text-end">
                    <button class="btn btn-maroon-action">Send Message</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.getElementById('student_id').addEventListener('keyup', function(e) {
    if (e.key === 'Enter') {
        e.preventDefault();
        document.getElementById('idForm').submit();
    }
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>