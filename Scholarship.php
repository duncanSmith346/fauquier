<?php
session_start();
ob_start();
require_once('database/dbPersons.php');
require_once('database/dbApplication.php');
require_once('database/dbQuestions.php');
// Require the user to be logged in.
if (!isset($_SESSION['_id'])) {
    header("Location: login.php");
    exit;
}

function get_uploaded_files($field = 'files') {
    $out = [];
    if (empty($_FILES[$field]['name']) || !is_array($_FILES[$field]['name'])) {
        return $out;
    }
    foreach ($_FILES[$field]['name'] as $number => $name) {
        $out[(int) $number] = [
            'name'     => $name,
            'tmp_name' => $_FILES[$field]['tmp_name'][$number],
            'error'    => $_FILES[$field]['error'][$number],
            'size'     => $_FILES[$field]['size'][$number],
        ];
    }
    return $out;
} 

// True if any required file question has neither a new upload nor a saved file.
function missing_required_file($files, $saved_answers) {
    foreach (getQuestions('samplescholarshi') as $q) {
        if ($q['type'] !== 'file') continue;
        $n = (int) $q['number'];
        $hasNew   = isset($files[$n]) && $files[$n]['error'] === UPLOAD_ERR_OK;
        $hasSaved = !empty($saved_answers[$n]);
        if (!$hasNew && !$hasSaved) return true;
    }
    return false;
}


$person = retrieve_person($_SESSION['_id']);

$notRoot = $person->get_id() != 'vmsroot';
$admin = $person->get_type()[0] == 'admin';
$applicant = in_array('applicant', $person->get_type(), true);
$cm = $person->get_type()[0] == 'cm';
$cohort = $person->get_type()[0] == 'cohort';

// Set the current application cycle.
$cycle = getCurrentCohortYear();
if ($cycle) $cycle_id = $cycle['id'];
else $cycle_id = NULL;


// Retrieve the current application questions from the database,
// including any questions added or removed by the administrator.
$questions = getQuestions('samplescholarshi');

// Check whether this user already has an application for this cycle.
$applicant_id = $_SESSION['_id'];
if ($applicant && $cycle_id !== NULL) {
    $application_id = get_applicant_application($applicant_id, $cycle_id);

    // Require an application before accessing scholarships.
    if (!$application_id) {
        header("Location: index.php");
        exit;
    }

    $existing_Scholarship = get_applicant_scholarship(
        $application_id['id'],
        $cycle_id
    );
} else $existing_Scholarship = NULL;

$saved_answers = [];
if ($applicant && $existing_Scholarship &&
    $existing_Scholarship['submittedDate'] === null) {

    $saved_questions = getQuestions($existing_Scholarship['scholarship_id']);

    foreach ($saved_questions as $question) {
        $saved_answers[$question['number']] = $question['answer'];
    }
}

$id = NULL;
$choice = NULL;
$success = NULL;
// Process the application when the form is submitted.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $files = get_uploaded_files();

    if ($applicant && ($_POST['action'] ?? '') === 'save' && $cycle_id !== NULL) {
        $answers = $_POST['answers'] ?? [];

        $success = save_draft_scholarship(
            $application_id['id'],
            $cycle_id,
            $answers,
            $files
        );

        if ($success) {
            header("Location: Scholarship.php?saved=1");
            exit;
        } else {
            $error = "Unable to save scholarship form.";
        }
    }

    // Stop applicants from submitting twice in the same cycle.
    if ($applicant && ($_POST['action'] ?? '') === 'save') {
    // Save was already handled above.
    } 
    elseif ($applicant && $existing_Scholarship && $existing_Scholarship['submittedDate'] !== null) {
        $error = "You have already submitted a scholarship for this cycle.";
    } 
    elseif ($applicant) {

        if ($applicant && $existing_Scholarship && $existing_Scholarship['submittedDate'] === null) {
            $answers = $_POST['answers'] ?? [];

            if (missing_required_file($files, $saved_answers)) {
                $error = "Please upload all required files.";
            } elseif(save_draft_scholarship($application_id['id'], $cycle_id, $answers,$files)
                && submit_saved_scholarship($existing_Scholarship['scholarship_id'])) {
                header("Location: Scholarship.php?submitted=1");
                exit;
            } else {
                $error = "Unable to submit scholarship form.";
            }
        } 
        else {
            // Read the submitted form fields.
            if ($applicant) {
                $answers = $_POST['answers'] ?? [];
                $files = [];

                if (!is_array($answers)) {
                    $answers = [];
                }

                // Collect uploaded files.
                foreach ($_FILES['files']['name'] ?? [] as $number => $name) {
                    $files[(int) $number] = [
                        'name' => $name,
                        'tmp_name' => $_FILES['files']['tmp_name'][$number],
                        'error' => $_FILES['files']['error'][$number],
                        'size' => $_FILES['files']['size'][$number]
                    ];
                }

                // Validate every question.
                $valid = !empty($questions);
                $validated_answers = [];
                $validated_files = [];

                foreach ($questions as $question) {
                    $number = (int) $question['number'];
                    $type = $question['type'];

                    if ($type === 'file') {

                        if (!isset($files[$number]) ||
                            $files[$number]['error'] !== UPLOAD_ERR_OK) {
                            $valid = false;
                            break;
                        }

                        $validated_files[$number] = $files[$number];

                    } else if ($type === 'link') {
                        continue;
                    } else {

                        $answer = $answers[$number] ?? '';

                        if ($type === 'checkbox') {

                            if (!is_array($answer)) {
                                $valid = false;
                                break;
                            }

                            $answer = array_filter(
                                $answer,
                                static function ($value) {
                                    return is_string($value)
                                        && trim($value) !== '';
                                }
                            );

                            if (empty($answer)) {
                                $valid = false;
                                break;
                            }

                        } elseif (!is_string($answer) ||
                                trim($answer) === '') {
                            $valid = false;
                            break;
                        }

                        // Verify selected answers.
                        if ($type === 'checkbox' ||
                            $type === 'multipleChoice' ||
                            $type === 'disappearingMultipleChoice') {

                            $allowed = [];

                            foreach (getAnswers($number, 'samplescholarshi') as $option) {
                                $allowed[] = $option['answer'];
                            }

                            foreach ((array) $answer as $value) {
                                if (!in_array($value, $allowed, true)) {
                                    $valid = false;
                                    break 2;
                                }
                            }
                        }

                        $validated_answers[$number] = $answer;
                    }
                }

                if (!$valid) {
                    $error = 'Please complete every question and required file upload.';
                } else {
                    // Create a unique ID for this application.
                    $scholarship_id = bin2hex(random_bytes(16));
                    $applicant_id = $_SESSION['_id'];
                    $application_id = get_applicant_application($applicant_id, $cycle_id);
                    // Save the application and all answers together.
                    $success = submit_Scholarship_with_answers(
                        $scholarship_id,
                        $application_id['id'],
                        $cycle_id,
                        $answers,
                        $files
                    );

                    if ($success) {
                        header("Location: Scholarship.php?submitted=1");
                        exit;
                    } else {
                        $error = "Unable to submit Scholarship.";
                    }
                }
            }
            if ($cm) {
                header("Location: index.php");
                exit;
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <link rel="stylesheet" href="css/base.css" type="text/css" />
        <link rel="icon" type="image/x-icon" href="https://leadershipfauquier.org/wp-content/uploads/2022/09/LeadershipFauquierLogo-404x236-1.png">
        <title>Manage Scholarship - Leadership Fauquier</title>
    </head>
    <body>
        <nav class="nav_application"></nav>
        <h2 class="application_header">
            <img src="https://leadershipfauquier.org/wp-content/uploads/2022/09/LeadershipFauquierLogo-404x236-1.png" alt="leadership fauquier" class="application_header_img"> COHORT SCHOLARSHIP
        </h2>
        <main>
            <div class="application_main">
                <?php
                    if ($applicant) :
                    if (isset($error)):
                ?>
                <!-- Display an error if the application could not be submitted. -->
                <p style="color: red;">
                    <?php echo htmlspecialchars($error); ?>
                </p>
                <?php endif; ?>
                <?php if ($existing_Scholarship && $existing_Scholarship['submittedDate'] !== null): ?>
                    <!-- Show the status of an existing application. -->
                    <h2 style="text-align:center;">Application Status</h2>
                    <br>
                    <p style="text-align:center;">submitted</p><br>
                <?php elseif ($cycle_id === NULL) : ?>
                    <h2 style="text-align:center;">Application Cycle Closed</h2>
                    <br>
                <?php else: ?>

                <!-- No application exists yet, so show the form. -->

                <form method="POST" enctype='multipart/form-data'>
                    <?php
                // Display each question currently defined by the administrator.
                    while ($question = mysqli_fetch_assoc($questions)):
                    ?>
                        <label for="question_<?php echo $question['number']; ?>">
                        <?php echo htmlspecialchars($question['question']); ?>
                        </label>

                        <?php if ($question['type'] === 'textarea'): ?>
                            <textarea
                                id="question_<?php echo $question['number']; ?>"
                                name="answers[<?php echo $question['number']; ?>]"
                                rows="4"
                                required
                            ><?php echo htmlspecialchars($saved_answers[$question['number']] ?? ''); ?></textarea>
                        <?php elseif($question['type'] === 'checkbox'): 
                            $ans = getAnswers($question['number'],'samplescholarshi'); ?>
                            <input type="hidden" name="answers[<?php echo $question['number']; ?>][]" value="">
                        <?php foreach($ans as $an):
                            ?>
                                <br>
                                <input type="checkbox" id="question_<?php echo $question['number']; ?>" name="answers[<?php echo $question['number']; ?>][]" value="<?php echo $an['answer'];?>"
                                <?php echo in_array($an['answer'], explode(', ', $saved_answers[$question['number']] ?? '')) ? 'checked' : ''; ?>><?php echo $an['answer'];?>
                            <?php endforeach; ?>
                        <?php elseif($question['type'] === 'multipleChoice' ||
                                     $question['type'] === 'disappearingMultipleChoice'):
                            $ans = getAnswers($question['number'],'samplescholarshi'); ?>
                            <Select id="question_<?php echo $question['number']; ?>" name="answers[<?php echo $question['number']; ?>]">
                                <?php foreach($ans as $an): ?>
                                    <option value="<?php echo htmlspecialchars($an['answer']); ?>"
                                            <?php echo (($saved_answers[$question['number']] ?? '') === $an['answer']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($an['answer']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </Select>
                        <?php elseif ($question['type'] === 'file'): ?>
                            <input type="file"
                                id="question_<?php echo $question['number']; ?>"
                                name="files[<?php echo $question['number']; ?>]"
                                accept=".jpg,.jpeg,.png,.pdf,.docx">
                            <?php if (!empty($saved_answers[$question['number']])): ?>
                                <br><small>A file is already saved. Choose a new one only to replace it.</small>
                            <?php endif; ?>
                        <?php elseif ($question['type'] === 'link'): ?>
                            <?php $ans = getAnswers($question['number'],'samplescholarshi'); ?>
                            <?php foreach($ans as $an): ?>
                                <a href="<?php echo $an['answer']; ?>" target="_blank" rel="noopener noreferrer"><?php echo $an['answer']; ?></a>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <input type="<?php echo $question['type']; ?>" 
                            id="question_<?php echo $question['number']; ?>" 
                            name="answers[<?php echo $question['number']; ?>]" 
                            value="<?php echo htmlspecialchars($saved_answers[$question['number']] ?? '');?>"
                            ></input>
                        <?php endif; ?>
                        <br><br>
                    <?php endwhile; ?>
                    <br><br>
                    <button class="application_buttons" type="submit" name="action" value="save" formnovalidate
                        <?php if (isset($_GET['saved']) && $_GET['saved'] === '1'): ?>
                            style="background-color: grey; color: white;"
                        <?php endif; ?>
                        >Save Scholarship</button>

                    <button class="application_buttons" type="submit" name="action" value="submit">Submit Scholarship</button>

                </form>

                <script>
                    const form = document.querySelector('form[method="POST"]');
                    const saveButton = form.querySelector('button[value="save"]');

                    form.addEventListener('input', function () {
                        saveButton.style.backgroundColor = '';
                        saveButton.style.color = '';
                    });

                    form.addEventListener('change', function () {
                        saveButton.style.backgroundColor = '';
                        saveButton.style.color = '';
                    });
                </script>

                <?php 
                    endif;
                    elseif($admin):
                        $id = $_GET['id'];
                        $scholarship = get_scholarship($id);
                ?>
                
                <?php
                $answers = getQuestions($id);

                foreach ($answers as $answer):
                ?>
                <p style="padding: 0.3rem;"><strong>
                    <?php echo htmlspecialchars($answer['question']); ?>
                </p></strong>
                <p class="application_responses">
                    <?php if (($answer['type'] ?? '') === 'file' && $answer['answer'] !== ''): ?>
                        <a href="downloadFile.php?file=<?php echo urlencode($answer['answer']); ?>">Download file</a>
                    <?php else: ?>
                        <?php echo htmlspecialchars($answer['answer']); ?>
                    <?php endif; ?>
                </p>
                <br>
                <?php endforeach; ?>
                <?php endif; ?>

                <?php if ($admin): ?>
                    <br>
                    <form action='Application.php' method='GET'>
                        <button class="application_buttons" style="width:35%;" type='submit' name='id' value='<?= $scholarship['application_id'] ?>'>Back to Main Application</button>
                    </form>
                <?php endif; ?>
                <div class="application_returnLink">
                    <p><strong><a href="index.php">Back to Dashboard</a></strong></p>
                </div>
            </div>
        </main>
    </body>
</html>
