<?php
session_start();

require_once('database/dbPersons.php');
require_once('database/dbApplication.php');

// Only administrators can access this page.
if (!isset($_SESSION['_id'])) {
    header('Location: login.php');
    exit;
}

$admin = retrieve_person($_SESSION['_id']);

if (!$admin || !in_array('admin', (array) $admin->get_type(), true)) {
    header('Location: index.php');
    exit;
}

// Retrieve the selected applicant or cohort member.
$person_id = $_GET['id'] ?? '';
$member = retrieve_person($person_id);

if (!$member) {
    die('Person not found.');
}

//$cycle_id = '2026';
$cycle = getCurrentCohortYear();
$cycle_id = get_cohort_cycle_id($person_id) ?? ($cycle['id'] ?? null);

$commitment = get_applicant_commitment($person_id, $cycle_id);
$application = get_applicant_application($person_id, $cycle_id);
if ($application !== NULL) $scholarship = get_applicant_scholarship($application['id'], $cycle_id);
else $scholarship = NULL;
?>

<!DOCTYPE html>
<html>
<head>
    <?php require('universal.inc'); ?>
    <title>Profile - Leadership Fauquier</title>
</head>

    <body>
        <?php require('header.php'); ?>

        <h1>
            <?= htmlspecialchars($member->get_first_name()) ?>
            <?= htmlspecialchars($member->get_last_name()) ?>
        </h1>

        <main class="dashboard">
            <div class="navigation">
                <a href="index.php" class="navigation_button">Dashboard</a>
            </div>
            <div style="margin-left: 25rem; margin-bottom: 2rem;">
                <h2>Profile Information</h2>

                <p>First Name: <?= htmlspecialchars($member->get_first_name()) ?></p>
                <p>Last Name: <?= htmlspecialchars($member->get_last_name()) ?></p>
                <p>Role: <?= htmlspecialchars(implode(', ', (array) $member->get_type())) ?></p>
                <p>Date of Birth: <?= htmlspecialchars($member->get_birthday() ?: 'Not provided') ?></p>
                <p>Street Address: <?= htmlspecialchars($member->get_address() ?: 'Not provided') ?></p>
                <p>City: <?= htmlspecialchars($member->get_city() ?: 'Not provided') ?></p>
                <p>State: <?= htmlspecialchars($member->get_state() ?: 'Not provided') ?></p>
                <p>ZIP Code: <?= htmlspecialchars($member->get_zip() ?: 'Not provided') ?></p>
                <p>Email: <?= htmlspecialchars($member->get_email() ?: 'Not provided') ?></p>
                <p>T-Shirt Size: <?= htmlspecialchars($member->get_shirt_size() ?: 'Not selected') ?></p>
                <p>Application Submission Date: <?= htmlspecialchars($application['submittedAt'] ?? 'Not submitted') ?></p>

                <br>
                <h2>Forms</h2>
                <p>
                    Application:
                    <?php if ($application): ?>
                        <a href="Application.php?id=<?= urlencode($application['id']) ?>">
                            View Application
                        </a>
                    <?php else: ?>
                        Missing
                    <?php endif; ?>
                </p>
                <p>
                    Scholarship:
                    <?php if ($scholarship && $scholarship['submittedDate'] !== NULL): ?>
                        <a href="Scholarship.php?id=<?= urlencode($scholarship['scholarship_id']) ?>">
                            View Scholarship
                        </a>
                    <?php else: ?>
                        Missing
                    <?php endif; ?>
                </p>
                <p>
                    Commitment:
                    <?php if ($commitment && $commitment['submittedDate'] !== NULL): ?>
                        <a href="Commitment.php?id=<?= urlencode($commitment['commitment_id']) ?>">
                            View Commitment
                        </a>
                    <?php else: ?>
                        Missing
                    <?php endif; ?>
                </p>

                <?php
                $forms = [
                    'sampleallergy' => 'Allergy Information',
                    'sampleemergencycontact' => 'Emergency Contact',
                    'sampleonboardingappointment' => 'Onboarding Appointment',
                    'sampleselfassessment' => 'Self-Assessment'
                ];
                ?>

                <?php foreach ($forms as $form_type => $label): ?>

                    <?php
                    $form = get_cohort_form($person_id, $cycle_id, $form_type);
                    ?>

                <p>
                    <?= htmlspecialchars($label) ?>:

                    <?php if ($form && $form['submittedDate'] !== NULL): ?>

                        <a href="CohortForm.php?type=<?= urlencode($form_type) ?>&id=<?= urlencode($person_id) ?>">
                            Finished
                        </a>

                    <?php else: ?>

                        Unfinished

                    <?php endif; ?>
                </p>

                <?php endforeach; ?>

            </div>
            <form action='export.php' method='POST'>
                <input type='hidden' name='id' value='<?php echo $person_id; ?>' />
                <button style="text-align:center;" class="application_buttons" type='submit'>Export Profile</button>
            </form>
            <form action="resetPassword.php" method="GET">
                <input type="hidden" name="id" value="<?= htmlspecialchars($person_id) ?>">
                <button style="text-align:center;" class="application_buttons" type="submit">
                    Force Password Change
                </button>
            </form>
        </main>
    </body>
</html>