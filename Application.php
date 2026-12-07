<?php
session_start();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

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
    foreach (getQuestions('sampleapplicatio') as $q) {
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
$questions = getQuestions('sampleapplicatio');

// Check whether this user already has an application for this cycle.
$existing_application = get_applicant_application(
    $_SESSION['_id'],  // ID of the logged-in user.
    $cycle_id         // Program cycle being checked.
);

$saved_answers = [];

if ($applicant && $existing_application &&
    $existing_application['submittedAt'] === null) {

    $saved_questions = getQuestions($existing_application['id']);

    foreach ($saved_questions as $question) {
        $saved_answers[$question['number']] = $question['answer'];
    }
}

$id = NULL;
$choice = NULL;
$success = NULL;
// Process the application when the form is submitted.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Admin removes an assigned reviewer
    if ($admin && isset($_POST['remove_reviewer'], $_POST['application_id'])) {

        if (
            !isset($_POST['csrf_token']) ||
            !is_string($_POST['csrf_token']) ||
            !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
        ) {
            http_response_code(403);
            exit("Invalid security token.");
        }
            $application_id = $_POST['application_id'];
            $reviewer_id = $_POST['remove_reviewer'];

            if (!remove_application_reviewer($application_id, $reviewer_id)) {
                $error = "Unable to remove reviewer.";
            } else {
                header("Location: Application.php?id=" . urlencode($application_id));
                exit;
            }
    }

    $files = get_uploaded_files();

        // Save an applicant's draft without submitting it
    if ($applicant && ($_POST['action'] ?? '') === 'save') {
        $answers = $_POST['answers'] ?? [];

        $success = save_draft_application(
            $_SESSION['_id'],
            $cycle_id,
            $answers,
            $files
        );

        if ($success) {
            header("Location: Application.php?saved=1");
            exit;
        } else {
            $error = "Unable to save application.";
        }
    }

    // Stop applicants from submitting twice in the same cycle.
    if ($applicant && ($_POST['action'] ?? '') === 'save') {
    // Save was already handled above.
    } elseif ($applicant && $existing_application && $existing_application['submittedAt'] !== null) {
        $error = "You have already submitted an application for this cycle.";

    } elseif ($applicant) {

    if ($applicant && $existing_application && $existing_application['submittedAt'] === null && $cycle_id !== NULL) {
        $answers = $_POST['answers'] ?? [];

        if (missing_required_file($files, $saved_answers)) {
            $error = "Please upload all required files.";
        } elseif(save_draft_application($_SESSION['_id'], $cycle_id, $answers,$files)
            && submit_saved_draft($existing_application['id'])) {
            header("Location: Application.php?submitted=1");
            exit;
        } else {
            $error = "Unable to submit application.";
        }
    } else {
        // Read the submitted form fields.
            if ($applicant && $cycle_id !== NULL) {
                $answers = $_POST['answers'] ?? [];

                // Make sure the applicant answered the questions.
                if (!is_array($answers) || empty($answers)) {
                    $error = "Please complete the application.";

                } elseif (count(array_filter($answers, function ($answer) {
                    if (is_array($answer)) {
                        return count(array_filter($answer, function ($value) {
                            return trim((string) $value) !== '';
                    })) > 0;
                }   
                return is_string($answer) && trim($answer) !== '';
                })) !== count($answers)) {
                $error = "Please answer every question.";

                } elseif (missing_required_file($files, [])) {
                    $error = "Please upload all required files.";
                } else 
                {
                    // Create a unique ID for this application.
                    $application_id = bin2hex(random_bytes(16));
                    $applicant_id = $_SESSION['_id'];

                    // Save the application and all answers together.
                    $success = submit_application_with_answers(
                        $application_id,
                        $applicant_id,
                        $cycle_id,
                        $answers,
                        $files
                    );

                    if ($success) {
                        header("Location: Application.php?submitted=1");
                        exit;
                    } else {
                        $error = "Unable to submit application.";
                    }
                }
            }
        }
    }

    if (
        $cm &&
        isset($_POST['application_id']) &&
        is_assigned_reviewer($_POST['application_id'], $_SESSION['_id'])
    ) {

            $application_id = $_POST['application_id'];
            $reviewer_id = $_SESSION['_id'];

            

            // Save this committee member's scores.
            if (isset($_POST['scores']) && is_array($_POST['scores'])) {
                $categories = getScoringCategoiesAll();
                $configured = [];

                while ($category = mysqli_fetch_assoc($categories)) {
                    $configured[$category['category']] = [
                        'maxScore' => (int) $category['score'],
                        'weight' => (int) $category['weight']
                    ];
                }

                foreach ($configured as $categoryName => $settings) {
                    if (!isset($_POST['scores'][$categoryName]) ||
                        filter_var($_POST['scores'][$categoryName], FILTER_VALIDATE_INT) === false ||
                        (int) $_POST['scores'][$categoryName] < 1 ||
                        (int) $_POST['scores'][$categoryName] > $settings['maxScore']) {

                        $error = "Please select a valid score for every scoring category.";
                        break;
                    }
                }
                if (!isset($error)) {
                    foreach ($_POST['scores'] as $categoryName => $submittedScore) {
                        if (!isset($configured[$categoryName])) {
                            continue;
                        }

                        $maxScore = $configured[$categoryName]['maxScore'];

                        if (
                            filter_var($submittedScore, FILTER_VALIDATE_INT) === false ||
                            (int) $submittedScore < 1 ||
                            (int) $submittedScore > $maxScore
                        ) {
                            continue;
                        }

                        save_reviewer_score(
                            $application_id,
                            $reviewer_id,
                            $categoryName,
                            (int) $submittedScore,
                            $configured[$categoryName]['weight']
                        );
                    }
                }
            }
            if (!isset($error)) {
                foreach (($_POST['answers'] ?? []) as $number => $comment) {
                    save_reviewer_comment(
                        trim($comment),
                        (int) $number,
                        $application_id,
                        $reviewer_id
                    );
                }
            }

    }
    
    
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if($admin) {
        $success = 0;
        $id = $_GET['id'] ?? null;
        $choice = null;
        $application_id = $_GET['id'];
        $application = retrieve_application($id);
        
        if (isset($_GET['CM']) && $_GET['CM'] !== '') {
            $reviewer_id = $_GET['CM'];
            $reviewersuccess = update_reviewer($reviewer_id, $application_id);
        }

        if (isset($_GET['reject'])) {
            $choice = 'reject';
        } elseif (isset($_GET['accept'])) {
            $choice = 'accept';
        }

        if ($id !== null && $choice !== null) {
            $success = update_choice($choice, $id);

            if ($choice == 'accept') {
                if (create_cohort($id)) {
                     update_type($application['applicant_id'], 'cohort');
                } else {
                     $success = false;
                }
            }
        }
        if ($success) {
            header("Location: index.php");
            exit;
        }
        if ($success) {
            header("Location: index.php");
            exit;
        }
    }
}

?>

<!DOCTYPE html>
<html>
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <link rel="stylesheet" href="css/base.css" type="text/css" />
        <link rel="icon" type="image/x-icon" href="https://leadershipfauquier.org/wp-content/uploads/2022/09/LeadershipFauquierLogo-404x236-1.png">
        <style>
            .reviewer-card {
                display: flex;
                justify-content: space-between;
                align-items: center;
                padding: 4px 8px;
                margin-bottom: 4px;
                border: 1px solid #ddd;
                border-radius: 6px;
                background-color: #fff;
            }

            .reviewer-name {
                font-weight: bold;
            }

            .reviewer-remove {
                background-color: #272e77;
                color: white;
                border: none;
                border-radius: 4px;
                padding: 4px 6px;
                font-size: 12px;
                width: auto;
                cursor: pointer;
            }

            .reviewer-remove:hover {
                background-color: #8b2929;
            }
        </style>

       
        <title>Manage Application - Leadership Fauquier</title>
    </head>
    <body>
        <nav class="nav_application"></nav>
        <h2 class="application_header">
            <img src="https://leadershipfauquier.org/wp-content/uploads/2022/09/LeadershipFauquierLogo-404x236-1.png" alt="leadership fauquier" class="application_header_img"> COHORT APPLICATION
        </h2>
        <main>
            <div class="application_main">
                <?php
                    if ($applicant || $cohort) :
                    if (isset($error)):
                ?>
                <!-- Display an error if the application could not be submitted. -->
                <p style="color: red;">
                    <?php echo htmlspecialchars($error); ?>
                </p>
                <?php endif; ?>

                <?php if ($existing_application && $existing_application['submittedAt'] !== null): ?>
                    <!-- Show the status of an existing application. -->
                    <h2 style="text-align:center;">Application Status</h2>
                    <br>
                    <?php
                    // Get the decision recorded in the database.
                    $status = $existing_application['decisionStatus'];

                    // Translate database values into readable statuses.
                    if ($status === 'accept') {
                        echo "<p style=text-align:center;>Accepted</p>";
                    } elseif ($status === 'reject') {
                        echo "<p style=text-align:center;>Rejected</p>";
                    } else {
                        echo "<p style=text-align:center;>Pending Review</p>";
                    }

                elseif ($cycle_id === NULL): ?>
                    <h2 style="text-align:center;">Application Cycle Closed</h2>
                    <?php 
                    echo "<p style=text-align:center;>Application window is closed</p>";
                ?> 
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
                                required><?php echo htmlspecialchars($saved_answers[$question['number']] ?? ''); ?></textarea>

                        <?php elseif($question['type'] === 'checkbox'): 
                            $ans = getAnswers($question['number'],'sampleapplicatio');
                        ?>   
                            <input type="hidden" name="answers[<?php echo $question['number']; ?>][]" value="">
                        <?php foreach($ans as $an):
                            ?>
                                <br>
                                <input type="checkbox"
                                    id="question_<?php echo $question['number']; ?>"
                                    name="answers[<?php echo $question['number']; ?>][]"
                                    value="<?php echo htmlspecialchars($an['answer']); ?>"
                                    <?php echo in_array($an['answer'], explode(', ', $saved_answers[$question['number']] ?? '')) ? 'checked' : ''; ?>>
                                <?php echo htmlspecialchars($an['answer']); ?>

                            <?php endforeach; ?>
                        <?php elseif($question['type'] === 'multipleChoice' ||
                                     $question['type'] === 'disappearingMultipleChoice'):
                            $ans = getAnswers($question['number'],'sampleapplicatio'); ?>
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
                            <?php $ans = getAnswers($question['number'],'sampleapplicatio'); ?>
                            <?php foreach($ans as $an): ?>
                                <a href="<?php echo $an['answer']; ?>" target="_blank" rel="noopener noreferrer"><?php echo $an['answer']; ?></a>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <input type="<?php echo $question['type'];?>" 
                            id="question_<?php echo $question['number'];?>"
                            name="answers[<?php echo $question['number'];?>]"
                            value="<?php echo htmlspecialchars($saved_answers[$question['number']] ?? '');?>"
                            ></input>
                        <?php endif; ?>
                        <br><br>
                        <?php endwhile; ?>
                        <br><br>

                        <button class="application_buttons" type="submit" name="action" value="save" formnovalidate
                            <?php if (isset($_GET['saved']) && $_GET['saved'] === '1'): ?>
                                style="background-color: grey; color: white;"
                            <?php endif; ?>>
                            Save Application
                        </button>

                        <button class="application_buttons" type="submit" name="action" value="submit">
                            Submit Application
                        </button>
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
                        $result = retrieve_application($id);
                        $all_scores = get_all_reviewer_scores($id);

                        $scores_by_reviewer = [];

                        foreach ($all_scores as $score) {
                            $scores_by_reviewer[$score['reviewer_id']][] = $score;
                        }

                        $reviewer_totals = [];

                        $category_max_scores = [];
                        $scoring_categories = getScoringCategoiesAll();

                        while ($category = mysqli_fetch_assoc($scoring_categories)) {
                            $category_max_scores[$category['category']] = (int) $category['score'];
                        }
                        foreach ($all_scores as $score) {
                            $reviewer_id = $score['reviewer_id'];
                            $category_name = $score['category'];
                            $max_score = $category_max_scores[$category_name] ?? 0;

                            if ($max_score <= 0) {
                                continue;
                            }

                            $weighted_points = ((int) $score['score'] / $max_score)
                                * (int) $score['weight'];

                            if (!isset($reviewer_totals[$reviewer_id])) {
                                $reviewer_totals[$reviewer_id] = [
                                    'points' => 0,
                                    'weight' => 0
                                ];
                            }

                            $reviewer_totals[$reviewer_id]['points'] += $weighted_points;
                            $reviewer_totals[$reviewer_id]['weight'] += (int) $score['weight'];
                        }

                        foreach ($reviewer_totals as $reviewer_id => $total) {
                            $reviewer_totals[$reviewer_id]['percentage'] =
                                $total['weight'] > 0
                                    ? ($total['points'] / $total['weight']) * 100
                                    : null;
                        }

                        $valid_totals = array_filter(
                            array_column($reviewer_totals, 'percentage'),
                            fn($percentage) => $percentage !== null
                        );

                        $overall_score = count($valid_totals) > 0
                            ? array_sum($valid_totals) / count($valid_totals)
                            : null;

                            ?>
                        <?php $answers = getQuestions($id); ?>

                    <?php foreach ($answers as $answer):?>
                        <p style="padding: 0.3rem;"><strong>
                            <?php echo htmlspecialchars($answer['question']); ?>
                        </strong></p>
                        <p class="application_responses">
                            <?php if (($answer['type'] ?? '') === 'file' && $answer['answer'] !== ''): ?>
                                <a href="downloadFile.php?file=<?php echo urlencode($answer['answer']); ?>">Download file</a>
                            <?php else: ?>
                                <?php echo htmlspecialchars($answer['answer']); ?>
                            <?php endif; ?>
                        </p>

                    
                        <?php
                        $all_comments = get_all_reviewer_comments(
                        $id,
                            $answer['number']
                        );
                        foreach ($all_comments as $review):
                        ?>
                            <div style="margin-left: 2rem;">
                                <p>
                                    <strong>
                                        <?php echo htmlspecialchars(
                                            $review['first_name'] . ' ' . $review['last_name']
                                        ); ?>:
                                    </strong>
                                    <?php echo nl2br(htmlspecialchars($review['comment'] ?? '')); ?>
                                </p>
                            </div>
                        <?php endforeach; ?>
                    <br>
                    <?php endforeach; ?>

                <h3>Reviewer Scores</h3>
                <div style="margin-left: 2rem;">
                    <?php if (empty($all_scores)): ?>
                        <p>No scores submitted yet.</p>
                    <?php else: ?>
                    <?php foreach ($scores_by_reviewer as $reviewer_id => $reviewer_scores): ?>
                        
                            <h4>
                                <?php
                                $reviewer = get_name_from_id($reviewer_id);

                                echo htmlspecialchars(
                                    $reviewer
                                        ? $reviewer['first_name'] . ' ' . $reviewer['last_name']
                                        : $reviewer_id
                                );
                                ?>
                            </h4>

                            <?php foreach ($reviewer_scores as $score): ?>
                            <p>
                                <strong>
                                    <?php echo htmlspecialchars($score['category']); ?>:
                                </strong>
                                <?php echo (int) $score['score']; ?>
                                (Weight: <?php echo (int) $score['weight']; ?>%)
                            </p>
                        <?php endforeach; ?>

                        <?php $total = $reviewer_totals[$reviewer_id] ?? ['percentage' => null]; ?>
                        <p>
                        
                            <strong>Total Score:</strong>

                            <?php
                            echo $total['percentage'] !== null
                                ? number_format($total['percentage'], 2) . '%'
                                : 'N/A';
                            ?>
                        </p>
                    <hr>
                    <?php endforeach; ?>

                    <?php endif; ?>
                </div>
                <h3>Overall Application Score: 
                    <strong>
                        <?php
                        echo $overall_score !== null
                            ? number_format($overall_score, 2) . '%'
                            : 'No scores available yet.';
                        ?>
                    </strong>
                </h3>
                <br><br>

                

                <?php
                $assigned_reviewers = get_application_reviewers($id);

                echo '<p><strong>Assigned Reviewers:</strong></p>';

                if (empty($assigned_reviewers)) {
                    echo '<p>None</p>';
                } else {
                    foreach ($assigned_reviewers as $assigned) {
                        $reviewer = get_name_from_id($assigned['reviewer_id']);

                       if ($reviewer) {
                           $name = htmlspecialchars(
                               $reviewer['first_name'] . ' ' . $reviewer['last_name']
                            );

                            echo '<form class="reviewer-card" method="POST" action="Application.php?id=' .
                                    urlencode($id) .
                                    '" onsubmit="return confirm(\'Remove this reviewer and permanently delete their comments and scores?\');">';

                            echo '<input type="hidden" name="application_id" value="' .
                                    htmlspecialchars($id) . '">';

                            echo '<input type="hidden" name="csrf_token" value="' .
                                    htmlspecialchars($_SESSION['csrf_token']) . '">';

                            echo '<span class="reviewer-name">' . $name . '</span>';

                            echo '<button type="submit" name="remove_reviewer" value="' .
                                    htmlspecialchars($assigned['reviewer_id']) .
                                    '" class="reviewer-remove">Remove</button>';

                            echo '</form>';
                        }
                    }
                }
                ?>
            <br>
                <form action="Application.php" method='GET'>
                    <div class="application_labels">
                        <label for="CM">Reviewer:</label>
                        
                        <select name="CM" id="CM" class="application_list_select">
                            <option value="">Select a reviewer</option>

                            <?php
                            $reviewers = get_cms();

                            foreach ($reviewers as $reviewer):
                                if (!is_assigned_reviewer($id, $reviewer['id'])):
                            ?>
                                <option value="<?php echo htmlspecialchars($reviewer['id']); ?>">
                                    <?php echo htmlspecialchars(
                                        $reviewer['first_name'] . ' ' . $reviewer['last_name']
                                    ); ?>
                                </option>
                            <?php
                                endif;
                            endforeach;
                            ?>
                        </select>

                    </div>
                    <input type='hidden' name='id' value='<?= htmlspecialchars($_GET['id']);?>'/>
                    <button class="application_buttons" type='submit'>Update Reviewer</button>
                </form>

                <br>
                <?php
                    $scholarship = get_applicant_scholarship($result['id'], $cycle_id);
                    if ($scholarship !== NULL): 
                ?>
                        <form action='Scholarship.php' method='GET'>
                            <button class="application_buttons" type='submit' name='id' value='<?php echo $scholarship['scholarship_id'] ?>'>View Scholarship</button>
                        </form>
                    <?php endif; ?>
                <br>

                <p style="text-align:center"><strong>Decision Status:</strong> <?php echo $result['decisionStatus'] ?></p>
                <br>
                <form action="Application.php" method="GET">
                    <input type='hidden' name='id' value='<?php echo $result['id'] ?>' />
                    <button class="application_buttons" type='submit' name='accept' value='accept'>Accept</button>
                    <button class="application_buttons removeButton" type='submit' name='reject' value='reject'>Reject</button>
                </form>


                    <?php elseif($cm):
                            $id = 0;
                            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                                $id = $_POST['application_id'];
                            } else {
                                $id = $_GET['id'];
                            }
                            $result = retrieve_application($id);
                            $questions = getQuestions($id);

                            
                            if (is_assigned_reviewer($id, $_SESSION['_id'])):
                        ?>
                    <!-- Display each question currently defined by the administrator. -->
                    <?php if (isset($error)): ?>
                        <p style="color: red; font-weight: bold;">
                            <?php echo htmlspecialchars($error); ?>
                        </p>
                    <?php endif; ?>
                    <form action="Application.php" method='POST'>
                        <?php while ($question = mysqli_fetch_assoc($questions)):
                        ?>
                            <p style="padding: 0.3rem;"><strong><?php echo htmlspecialchars($question['question']); ?></strong></p>
                            <p class="application_responses">
                                <?php if (($question['type'] ?? '') === 'file' && $question['answer'] !== ''): ?>
                                    <a href="downloadFile.php?file=<?php echo urlencode($question['answer']); ?>">Download file</a>
                                <?php else: ?>
                                    <?php echo htmlspecialchars($question['answer']); ?>
                                <?php endif; ?>
                            </p>
                            <label for="question_<?php echo $question['number']; ?>">
                            Comment:
                            </label>
                            
                        
                            <textarea
                                id="question_<?php echo $question['number']; ?>"
                                name="answers[<?php echo $question['number']; ?>]"
                                rows="4"
                                
                            ><?php
                                echo htmlspecialchars(
                                    get_reviewer_comment(
                                        $id,
                                        $question['number'],
                                        $_SESSION['_id']
                                    )
                                );
                            ?></textarea>


                            <?php
                            $all_comments = get_all_reviewer_comments(
                                $id,
                                $question['number']
                            );

                            foreach ($all_comments as $review) {
                                if ($review['reviewer_id'] != $_SESSION['_id']) {
                                    echo '<p><strong>' .
                                        htmlspecialchars($review['first_name'] . ' ' . $review['last_name']) .
                                        ':</strong> ' .
                                        nl2br(htmlspecialchars($review['comment'] ?? '')) .
                                        '</p>';
                                }
                            }
                            ?>

                        <!-- <h3><?php echo htmlspecialchars($question['question']); ?></h3> -->

                        <?php
                        /*
                        if (isset($result[$answerField])) {
                        echo "<p>" . nl2br(htmlspecialchars($result[$answerField])) . "</p>";
                        }
                        */
                            ?>

                        <br><br>



                        <?php
                        if($_SESSION['type'] == 'Applicant' && !empty($question['comment']))
                        {
                        ?>
                            <label for="comments"><strong>Comment</strong></label><br>

                        <?php echo nl2br(htmlspecialchars($question['comment'])); ?>
                            
                        <?php
                        }
                        ?>

                        <?php endwhile; ?>

                        <h3>Application Scorecard</h3>

                        <?php
                        $saved_scores = get_reviewer_scores($id, $_SESSION['_id']);
                        $scoring_categories = getScoringCategoiesAll();

                        while ($category = mysqli_fetch_assoc($scoring_categories)):
                        ?>
                            <div style="margin-bottom: 15px;">
                                <label>
                                    <strong>
                                        <?php echo htmlspecialchars($category['category']); ?>
                                    </strong>
                                    (Weight: <?php echo (int) $category['weight']; ?>%)
                                </label>

                                <select name="scores[<?php echo htmlspecialchars($category['category']); ?>]" required>    
                                    <option value="">Select Score</option>

                                    <?php for ($score = 1; $score <= (int) $category['score']; $score++): ?>
                                        <option value="<?php echo $score; ?>"
                                            <?php echo (($saved_scores[$category['category']] ?? null) === $score) ? 'selected' : ''; ?>>
                                            <?php echo $score; ?>
                                        </option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                        <?php endwhile; ?>
                            <input type="hidden" name="application_id" value="<?php echo htmlspecialchars($id); ?>">
                            
                            <button class="application_buttons" type="submit">Save Review</button>

                    </form>
                    
                        <?php else:?>
                            <?php while ($question = mysqli_fetch_assoc($questions)):
                            ?>
                            <p style="padding: 0.3rem;"><strong><?php echo htmlspecialchars($question['question']); ?></strong></p>
                            <p class="application_responses">
                                <?php if (($question['type'] ?? '') === 'file' && $question['answer'] !== ''): ?>
                                    <a href="downloadFile.php?file=<?php echo urlencode($question['answer']); ?>">Download file</a>
                                <?php else: ?>
                                    <?php echo htmlspecialchars($question['answer']); ?>
                                <?php endif; ?>
                            </p>

                            
                            <?php
                            $all_comments = get_all_reviewer_comments(
                                $id,
                                $question['number']
                            );

                            foreach ($all_comments as $review):
                            ?>
                               <div style="margin-left: 2rem;">
                                    <p>
                                        <strong>
                                           <?php echo htmlspecialchars(
                                                $review['first_name'] . ' ' . $review['last_name']
                                            ); ?>:
                                        </strong>
                                        <?php echo nl2br(htmlspecialchars($review['comment'] ?? '')); ?>
                                    </p>
                                </div>
                            <?php endforeach; ?>

                            <br>
                            <!-- <h3><?php echo htmlspecialchars($question['question']); ?></h3> -->

                            <?php
                            /*
                            if (isset($result[$answerField])) {
                            echo "<p>" . nl2br(htmlspecialchars($result[$answerField])) . "</p>";
                            }
                            */
                                ?>


                                <?php
                            if($_SESSION['type'] == 'cm' || $_SESSION['type'] == 'Admin')
                            {
                            ?>
                            <?php
                            }
                            ?>

                            <?php
                            if($_SESSION['type'] == 'Applicant' && !empty($question['comment']))
                            {
                            ?>
                                <label for="comments"><strong>Comment</strong></label><br>

                            <?php echo nl2br(htmlspecialchars($question['comment'])); ?>
                                
                            <?php
                            }
                            ?>
                            <?php endwhile; ?>
                            <br>
                        <?php endif;?>
                    <?php endif;?>
                <div class="application_returnLink">
                    <?php if ($admin): ?>
                        <p><strong><a href="CohortProfile.php?id=<?= urlencode($application['applicant_id']) ?>" style="color: #01488e;">Back to Applicant Profile</a></strong></p>
                        <br>
                    <?php endif; ?>
                    <p><strong><a href="index.php" style="color: #01488e;">Back to Dashboard</a></strong></p>
                </div>
            </div>
        </main>
    </body>
</html>