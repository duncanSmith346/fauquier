<?php

require_once('dbinfo.php');

define('UPLOAD_DIR', dirname(__DIR__) . '/fileUploads/');
define('UPLOAD_MAX_BYTES', 5 * 1024 * 1024);

function upload_allowed_types() {
    return [
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'pdf'  => ['application/pdf'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                   'application/zip'],
    ];
}

// Find an application by its ID
function retrieve_application($id) {
    $con = connect();

    $sql = "SELECT * FROM dbApplication WHERE id = ?";
    $stmt = mysqli_prepare($con, $sql);

    mysqli_stmt_bind_param($stmt, "s", $id);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $application = mysqli_fetch_assoc($result);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $application;
}

// Save a new application to the database
function add_application($id, $applicant_id, $cycle_id, $name, $message) {
    $con = connect();

    $sql = "INSERT INTO dbApplication
            (id, applicant_id, cycle_id, answer1, answer2, submittedAt)
            VALUES (?, ?, ?, ?, ?, CURRENT_DATE)";

    $stmt = mysqli_prepare($con, $sql);

    mysqli_stmt_bind_param(
        $stmt,
        "sssss",
        $id,
        $applicant_id,
        $cycle_id,
        $name,
        $message
    );

    $success = mysqli_stmt_execute($stmt);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $success;
}

// Find an existing application for an applicant and cycle
function get_applicant_application($applicant_id, $cycle_id) {
    $con = connect();

    $sql = "SELECT * FROM dbApplication
            WHERE applicant_id = ? AND cycle_id = ?";

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt, "ss", $applicant_id, $cycle_id);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $application = mysqli_fetch_assoc($result);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $application ?: null;
}

function get_applicant_scholarship($application_id, $cycle_id) {
    $con = connect();

    $sql = "SELECT * FROM dbScholarships
            WHERE application_id = ? AND cycle_id = ?";

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt, "ss", $application_id, $cycle_id);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $application = mysqli_fetch_assoc($result);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $application ?: null;
}

// Find an existing scholarship
function get_scholarship($scholarship_id) {
    $con = connect();

    $sql = "SELECT * FROM dbScholarships
            WHERE scholarship_id = ?";
    
    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt, "s", $scholarship_id);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $scholarship = mysqli_fetch_assoc($result);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $scholarship ?: null;
}


function retrieve_undecided_applicantions_names($page) {
    $con = connect();

    $sql = "SELECT
                CONCAT(dbPersons.first_name, ' ', dbPersons.last_name) AS answer1,
                dbApplication.id,
                GROUP_CONCAT(
                    dbApplicationReviewers.reviewer_id
                    SEPARATOR ', '
                ) AS reviewer_ids
            FROM dbApplication
            INNER JOIN dbPersons
                ON dbApplication.applicant_id = dbPersons.id
            LEFT JOIN dbApplicationReviewers
                ON dbApplication.id = dbApplicationReviewers.application_id
            WHERE dbApplication.decisionStatus = 'undecided'
            GROUP BY dbApplication.id,
                     dbPersons.first_name,
                     dbPersons.last_name
            LIMIT 10 OFFSET ?";

    $stmt = mysqli_prepare($con, $sql);

    $lines = 10 * $page;

    mysqli_stmt_bind_param($stmt, "i", $lines);
    mysqli_stmt_execute($stmt);

    $results = mysqli_stmt_get_result($stmt);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $results ?: null;
}


function get_assigned_applications($reviewer_id, $page) {
    $con = connect();

    $sql = "SELECT
                CONCAT(p.first_name, ' ', p.last_name) AS answer1,
                a.id,
                GROUP_CONCAT(ar.reviewer_id SEPARATOR ', ') AS reviewer_ids
            FROM dbApplication a
            INNER JOIN dbPersons p
                ON a.applicant_id = p.id
            INNER JOIN dbApplicationReviewers assigned
                ON a.id = assigned.application_id
                AND assigned.reviewer_id = ?
            LEFT JOIN dbApplicationReviewers ar
                ON a.id = ar.application_id
            WHERE a.decisionStatus = 'undecided'
            GROUP BY a.id, p.first_name, p.last_name
            LIMIT 10 OFFSET ?";

    $stmt = mysqli_prepare($con, $sql);

    $lines = 10 * $page;

    mysqli_stmt_bind_param($stmt, "si", $reviewer_id, $lines);
    mysqli_stmt_execute($stmt);

    $results = mysqli_stmt_get_result($stmt);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $results ?: null;
}

//check reviewer assignments
function is_assigned_reviewer($application_id, $reviewer_id) {
    $con = connect();

    $sql = "SELECT 1
            FROM dbApplicationReviewers
            WHERE application_id = ?
              AND reviewer_id = ?
            LIMIT 1";

    $stmt = mysqli_prepare($con, $sql);

    mysqli_stmt_bind_param(
        $stmt,
        "ss",
        $application_id,
        $reviewer_id
    );

    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $assigned = mysqli_num_rows($result) > 0;

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $assigned;
}


// Assign up to three reviewers to an application
function update_reviewer($reviewer_id, $application_id) {
    $con = connect();

    try {
        mysqli_begin_transaction($con);

        // Lock the application to prevent simultaneous assignments
        $sql = "SELECT id FROM dbApplication WHERE id = ? FOR UPDATE";
        $stmt = mysqli_prepare($con, $sql);
        mysqli_stmt_bind_param($stmt, "s", $application_id);
        mysqli_stmt_execute($stmt);
        $application = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$application) {
            mysqli_rollback($con);
            return false;
        }

        // Check existing reviewer assignments
        $sql = "SELECT reviewer_id
                FROM dbApplicationReviewers
                WHERE application_id = ?";
        $stmt = mysqli_prepare($con, $sql);
        mysqli_stmt_bind_param($stmt, "s", $application_id);
        mysqli_stmt_execute($stmt);
        $reviewers = mysqli_fetch_all(
            mysqli_stmt_get_result($stmt),
            MYSQLI_ASSOC
        );
        mysqli_stmt_close($stmt);

        foreach ($reviewers as $reviewer) {
            if ($reviewer['reviewer_id'] === $reviewer_id) {
                mysqli_commit($con);
                return true;
            }
        }

        if (count($reviewers) >= 3) {
            mysqli_rollback($con);
            return false;
        }

        // Add the new reviewer
        $sql = "INSERT INTO dbApplicationReviewers
                (application_id, reviewer_id)
                VALUES (?, ?)";
        $stmt = mysqli_prepare($con, $sql);
        mysqli_stmt_bind_param(
            $stmt, "ss", $application_id, $reviewer_id
        );
        $success = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        if ($success) {
            mysqli_commit($con);
        } else {
            mysqli_rollback($con);
        }

        return $success;

    } catch (Throwable $e) {
        mysqli_rollback($con);
        error_log("Reviewer assignment failed: " . $e->getMessage());
        return false;
    } finally {
        mysqli_close($con);
    }
}


// Accept or reject an application
function update_choice($choice, $application_id) {
    $con = connect();

    $sql = "UPDATE dbApplication SET decisionStatus = ? WHERE id = ?";

    $stmt = mysqli_prepare($con, $sql);

    if (!$stmt) {
        die("Prepare failed: " . mysqli_error($con));
    }

    mysqli_stmt_bind_param($stmt, "ss", $choice, $application_id);

    if (!mysqli_stmt_execute($stmt)) {
        die("Execute failed: " . mysqli_stmt_error($stmt));
    }

    $success = mysqli_stmt_affected_rows($stmt);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $success;
}

//ties an application_id to a cohort.
function create_cohort($application_id) {
    $application = retrieve_application($application_id);

    if (!$application) {
        return false;
    }

    $con = connect();

    // Check whether this application already has a cohort record.
    $sql = "SELECT id FROM dbCohort WHERE Application_id = ?";
    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt, "s", $application_id);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $existing = mysqli_fetch_assoc($result);

    mysqli_stmt_close($stmt);

    if ($existing) {
       mysqli_close($con);
       return true;
    }

    $cohort_id = bin2hex(random_bytes(16));

    $sql = "INSERT INTO dbCohort
           (id, person_id, Application_id, dateAccepted,
           onboardingAppointment_id, Cycle_id)
           VALUES (?, ?, ?, CURRENT_DATE, NULL, ?)";

    $stmt = mysqli_prepare($con, $sql);

    mysqli_stmt_bind_param(
        $stmt,
        "ssss",
        $cohort_id,
        $application['applicant_id'],
        $application_id,
        $application['cycle_id']
    );

    $success = mysqli_stmt_execute($stmt);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $success;
}


// Save an applicant's answers to dynamic questions
function save_application_answers($application_id, $answers) {
    $con = connect();


    foreach ($answers as $number => $answer) {
        $number = (int) $number;
        $answer = trim($answer);
        $question = getQuestion('sampleapplicatio', $number);
        $sql = "INSERT INTO dbQuestions (number, application_id, answer, question, type)
            VALUES (?, ?, ?, ?, ?)";

        $stmt = mysqli_prepare($con, $sql);
        mysqli_stmt_bind_param($stmt, "issss", $number, $application_id, $answer, $question['question'], $question['type']);

        if (!mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            mysqli_close($con);
            return false;
        }
    }

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return true;
}


 // Save the application and all its answers together
function submit_application_with_answers($id, $applicant_id, $cycle_id, $answers, $files) {
    $con = connect();
    $new_files = [];
    $old_files = [];

    mysqli_begin_transaction($con);

    try {
        // Create the application record
        $sql = "INSERT INTO dbApplication
                (id, applicant_id, cycle_id, answer1, answer2, submittedAt)
                VALUES (?, ?, ?, '', '', CURRENT_DATE)";

        $stmt = mysqli_prepare($con, $sql);

        if (!$stmt) {
            throw new Exception(mysqli_error($con));
        }

        mysqli_stmt_bind_param($stmt, "sss", $id, $applicant_id, $cycle_id);

        if (!mysqli_stmt_execute($stmt)) {
            throw new Exception(mysqli_stmt_error($stmt));
        }

        mysqli_stmt_close($stmt);
        
        // Save each answer using the same connection
        if (!$stmt) {
            throw new Exception(mysqli_error($con));
        }

        foreach ($answers as $number => $answer) {
            $number = (int) $number;
            if (is_array($answer)) {
                $answer = implode(", ", array_filter($answer, function ($value) {
                return $value !== ''; 
                }));
            }

            $answer = trim((string) $answer);
            
            $question = getQuestion('sampleapplicatio', $number);
            if ($question['type'] === 'file') continue;
            $sql = "INSERT INTO dbQuestions (number, application_id, answer, question, type)
                VALUES (?, ?, ?, ?, ?)";

            $stmt = mysqli_prepare($con, $sql);
            mysqli_stmt_bind_param($stmt, "issss", $number, $id, $answer, $question['question'], $question['type']);

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception(mysqli_stmt_error($stmt));
            }
        }
        
        claimSavedDisappearingChoices($con, $id, 'sampleapplicatio');
        save_uploaded_files($con, $id, $files, $new_files, $old_files, 'sampleapplicatio');

        mysqli_stmt_close($stmt);

        mysqli_commit($con);
        mysqli_close($con);

        return true;

    } catch (Throwable $e) {
        mysqli_rollback($con);
        mysqli_close($con);

        error_log("Application submission failed: " . $e->getMessage());
        return false;
    }
}
function submit_Scholarship_with_answers($scholarship_id, $application_id, $cycle_id, $answers, $files) {
    $con = connect();
    $new_files = [];
    $old_files = [];

    mysqli_begin_transaction($con);

    try {
        // Create the application record
        $sql = "INSERT INTO dbScholarships
                (scholarship_id, application_id, cycle_id, submittedDate, scholarshipStatus)
                VALUES (?, ?, ?, CURRENT_DATE, 'undecided')";

        $stmt = mysqli_prepare($con, $sql);

        if (!$stmt) {
            throw new Exception(mysqli_error($con));
        }

        mysqli_stmt_bind_param($stmt, "sss", $scholarship_id, $application_id, $cycle_id);

        if (!mysqli_stmt_execute($stmt)) {
            throw new Exception(mysqli_stmt_error($stmt));
        }

        mysqli_stmt_close($stmt);
        
        // Save each answer using the same connection
        if (!$stmt) {
            throw new Exception(mysqli_error($con));
        }

        foreach ($answers as $number => $answer) {
            $number = (int) $number;
            
            if (is_array($answer)) {
                $answer = implode(", ", array_filter($answer, function ($value) {
                return $value !== ''; 
                }));
            }
            $answer = trim((string) $answer);

            $question = getQuestion('samplescholarshi', $number);
            if ($question['type'] === 'file') continue;
            $sql = "INSERT INTO dbQuestions (number, application_id, answer, question, type)
                VALUES (?, ?, ?, ?, ?)";

            $stmt = mysqli_prepare($con, $sql);
            mysqli_stmt_bind_param($stmt, "issss", $number, $scholarship_id, $answer, $question['question'], $question['type']);

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception(mysqli_stmt_error($stmt));
            }
        }
        claimSavedDisappearingChoices($con, $scholarship_id, 'samplescholarshi');

        save_uploaded_files($con, $scholarship_id, $files, $new_files, $old_files, 'samplescholarshi');

        mysqli_stmt_close($stmt);

        mysqli_commit($con);
        mysqli_close($con);

        return true;

    } catch (Throwable $e) {
        mysqli_rollback($con);
        mysqli_close($con);

        error_log("Scholarship submission failed: " . $e->getMessage());
        return false;
    }
}


// Retrieve all submitted answers for one application
function get_application_answers($application_id) {
    $con = connect();

    $sql = "SELECT number, answer
            FROM dbAnswers
            WHERE application_id = ?
              AND (isSample = 0 OR isSample IS NULL)
            ORDER BY number";     

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt, "s", $application_id);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $answers = mysqli_fetch_all($result, MYSQLI_ASSOC);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $answers;
}

// Save an application without submitting it
function save_draft_application($applicant_id, $cycle_id, $answers, $files) {
    $con = connect();
    mysqli_begin_transaction($con);
    $new_files = [];
    $old_files = [];

    try {
        // Check whether the applicant already has an application
        $sql = "SELECT id, submittedAt
                FROM dbApplication
                WHERE applicant_id = ? AND cycle_id = ?
                FOR UPDATE";

        $stmt = mysqli_prepare($con, $sql);
        mysqli_stmt_bind_param($stmt, "ss", $applicant_id, $cycle_id);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        $application = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);

        if ($application) {
            // Prevent changes after final submission
            if ($application['submittedAt'] !== null) {
                throw new Exception("Application already submitted.");
            }

            // Reuse the existing application ID
            $id = $application['id'];

            // Update the last saved date
            $sql = "UPDATE dbApplication
                    SET applicationSaved = CURRENT_DATE
                    WHERE id = ?";

            $stmt = mysqli_prepare($con, $sql);
            mysqli_stmt_bind_param($stmt, "s", $id);

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception(mysqli_stmt_error($stmt));
            }

            mysqli_stmt_close($stmt);

        } else {
            // Create a new draft application
            $id = bin2hex(random_bytes(16));

            $sql = "INSERT INTO dbApplication
                    (id, applicant_id, cycle_id, applicationSaved)
                    VALUES (?, ?, ?, CURRENT_DATE)";

            $stmt = mysqli_prepare($con, $sql);
            mysqli_stmt_bind_param(
                $stmt,
                "sss",
                $id,
                $applicant_id,
                $cycle_id
            );

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception(mysqli_stmt_error($stmt));
            }

            mysqli_stmt_close($stmt);
        }

        // Save every answer, including empty answers
        foreach ($answers as $number => $answer) {
            $number = (int) $number;

            // Convert the answer to a string
            if (is_array($answer)) {
                $answer = implode(", ", array_filter($answer, function ($value) {
                    return is_scalar($value) && trim((string) $value) !== '';
                }));
            }

            $answer = trim((string) $answer);

            // Retrieve the original question
            $question = getQuestion('sampleapplicatio', $number);

            if (!$question) {
                throw new Exception("Question not found: " . $number);
            }
            if ($question['type'] === 'file') continue;
            // Check whether this answer already exists
            $sql = "SELECT number
                    FROM dbQuestions
                    WHERE application_id = ? AND number = ?";

            $stmt = mysqli_prepare($con, $sql);
            mysqli_stmt_bind_param($stmt, "si", $id, $number);
            mysqli_stmt_execute($stmt);

            $result = mysqli_stmt_get_result($stmt);
            $existing_answer = mysqli_fetch_assoc($result);
            mysqli_stmt_close($stmt);

            if ($existing_answer) {
                // Update the existing answer
                // Do not change the committee's comment
                $sql = "UPDATE dbQuestions
                        SET answer = ?
                        WHERE application_id = ? AND number = ?";

                $stmt = mysqli_prepare($con, $sql);
                mysqli_stmt_bind_param(
                    $stmt,
                    "ssi",
                    $answer,
                    $id,
                    $number
                );

            } else {
                // Insert an answer that has not been saved before
                $sql = "INSERT INTO dbQuestions
                        (number, application_id, answer, question, type)
                        VALUES (?, ?, ?, ?, ?)";

                $stmt = mysqli_prepare($con, $sql);
                mysqli_stmt_bind_param(
                    $stmt,
                    "issss",
                    $number,
                    $id,
                    $answer,
                    $question['question'],
                    $question['type']
                );
            }

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception(mysqli_stmt_error($stmt));
            }

            mysqli_stmt_close($stmt);
        }

        save_uploaded_files($con, $id, $files, $new_files, $old_files, 'sampleapplicatio');

        // Commit all changes together
        mysqli_commit($con);
        mysqli_close($con);

        return true;

    } catch (Throwable $e) {
        // Undo changes if anything fails
        mysqli_rollback($con);
        mysqli_close($con);

        error_log("Draft save failed: " . $e->getMessage());

        return false;
    }
}

// Save a scholarship without submitting it
function save_draft_scholarship($application_id, $cycle_id, $answers, $files) {
    $con = connect();
    mysqli_begin_transaction($con);
    $new_files = [];
    $old_files = [];

    try {
        // Check whether the applicant already has filled a scholarship form
        $sql = "SELECT scholarship_id, submittedDate
                FROM dbScholarships
                WHERE application_id = ? AND cycle_id = ?
                FOR UPDATE";

        $stmt = mysqli_prepare($con, $sql);
        mysqli_stmt_bind_param($stmt, "ss", $application_id, $cycle_id);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        $scholarship = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);

        if ($scholarship) {
            // Prevent changes after final submission
            if ($scholarship['submittedDate'] !== null) {
                throw new Exception("Scholarship form already submitted.");
            }

            // Reuse the existing scholarship ID
            $scholarship_id = $scholarship['scholarship_id'];

            // Update the last saved date
            $sql = "UPDATE dbScholarships
                    SET createdAt = CURRENT_DATE
                    WHERE scholarship_id = ?";

            $stmt = mysqli_prepare($con, $sql);
            mysqli_stmt_bind_param($stmt, "s", $scholarship_id);

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception(mysqli_stmt_error($stmt));
            }

            mysqli_stmt_close($stmt);

        }
        else {
            // Create a new draft scholarship form
            $scholarship_id = bin2hex(random_bytes(16));

            $sql = "INSERT INTO dbScholarships
                    (scholarship_id, application_id, cycle_id, savedAt)
                    VALUES (?, ?, ?, CURRENT_DATE)";

            $stmt = mysqli_prepare($con, $sql);
            mysqli_stmt_bind_param(
                $stmt,
                "sss",
                $scholarship_id,
                $application_id,
                $cycle_id
            );

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception(mysqli_stmt_error($stmt));
            }

            mysqli_stmt_close($stmt);
        }
        // Save every answer, including empty answers
        foreach ($answers as $number => $answer) {
            $number = (int) $number;
            
            // Convert the answer to a string
            if (is_array($answer)) {
                $answer = implode(", ", array_filter($answer, function ($value) {
                    return is_scalar($value) && trim((string) $value) !== '';
                }));
            }

            $answer = trim((string) $answer);

            // Retrieve the original question
            $question = getQuestion('samplescholarshi', $number);

            if (!$question) {
                throw new Exception("Question not found: " . $number);
            }
            if ($question['type'] === 'file') continue;
            // Check whether this answer already exists
            $sql = "SELECT number
                    FROM dbQuestions
                    WHERE application_id = ? AND number = ?";

            $stmt = mysqli_prepare($con, $sql);
            mysqli_stmt_bind_param($stmt, "si", $scholarship_id, $number);
            mysqli_stmt_execute($stmt);

            $result = mysqli_stmt_get_result($stmt);
            $existing_answer = mysqli_fetch_assoc($result);
            mysqli_stmt_close($stmt);
            
            if ($existing_answer) {
                // Update the existing answer
                // Do not change the committee's comment
                $sql = "UPDATE dbQuestions
                        SET answer = ?
                        WHERE application_id = ? AND number = ?";

                $stmt = mysqli_prepare($con, $sql);
                mysqli_stmt_bind_param(
                    $stmt,
                    "ssi",
                    $answer,
                    $scholarship_id,
                    $number
                );

            } else {
                // Insert an answer that has not been saved before
                $sql = "INSERT INTO dbQuestions
                        (number, application_id, answer, question, type)
                        VALUES (?, ?, ?, ?, ?)";

                $stmt = mysqli_prepare($con, $sql);
                mysqli_stmt_bind_param(
                    $stmt,
                    "issss",
                    $number,
                    $scholarship_id,
                    $answer,
                    $question['question'],
                    $question['type']
                );
            }

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception(mysqli_stmt_error($stmt));
            }

            mysqli_stmt_close($stmt);
        }
        save_uploaded_files($con, $scholarship_id, $files, $new_files, $old_files, 'samplescholarshi');

        // Commit all changes together
        mysqli_commit($con);
        mysqli_close($con);

        return true;
    }
    catch (Throwable $e) {
        // Undo changes if anything fails
        mysqli_rollback($con);
        mysqli_close($con);

        error_log("Scholarship draft save failed: " . $e->getMessage());

        return false;
    }
}

// Mark an existing saved draft as submitted
function submit_saved_draft($application_id) {
    $con = connect();

    try {
        mysqli_begin_transaction($con);

        $sql = "UPDATE dbApplication
                SET submittedAt = CURRENT_DATE
                WHERE id = ?
                AND submittedAt IS NULL";

        $stmt = mysqli_prepare($con, $sql);
        mysqli_stmt_bind_param($stmt, "s", $application_id);

        if (!mysqli_stmt_execute($stmt) ||
            mysqli_stmt_affected_rows($stmt) !== 1) {
            throw new Exception("Application submission failed.");
        }

        mysqli_stmt_close($stmt);

        claimSavedDisappearingChoices(
            $con, $application_id, 'sampleapplicatio'
        );

        mysqli_commit($con);

        return true;

    } catch (Throwable $e) {
        mysqli_rollback($con);
        error_log("Application submission failed: " . $e->getMessage());

        return false;

    } finally {
        mysqli_close($con);
    }
}

// Mark an existing saved scholarship as submitted
function submit_saved_scholarship($scholarship_id) {
    $con = connect();

    try {
        mysqli_begin_transaction($con);

        $sql = "UPDATE dbScholarships
                SET submittedDate = CURRENT_DATE
                WHERE scholarship_id = ?
                AND submittedDate IS NULL";

        $stmt = mysqli_prepare($con, $sql);
        mysqli_stmt_bind_param($stmt, "s", $scholarship_id);

        if (!mysqli_stmt_execute($stmt) ||
            mysqli_stmt_affected_rows($stmt) !== 1) {
            throw new Exception("Scholarship submission failed.");
        }

        mysqli_stmt_close($stmt);

        claimSavedDisappearingChoices(
            $con, $scholarship_id, 'samplescholarshi'
        );

        mysqli_commit($con);

        return true;

    } catch (Throwable $e) {
        mysqli_rollback($con);
        error_log("Scholarship submission failed: " . $e->getMessage());

        return false;

    } finally {
        mysqli_close($con);
    }
}

function update_application_payment($application_id, $status) {
    $con = connect();

    $sql = "UPDATE dbApplication
            SET paymentStatus = ?
            WHERE id = ?";

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt, "is", $status, $application_id);

    $success = mysqli_stmt_execute($stmt);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $success;
}

function update_tuition_payment($commitment_id, $status) {
    $con = connect();

    $sql = "UPDATE dbCommitment
            SET tuitionStatus = ?
            WHERE commitment_id = ?";

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt, "is", $status, $commitment_id);

    $success = mysqli_stmt_execute($stmt);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $success;
}

function Admin_list($page) {
    $con = connect();

    $sql = "SELECT CONCAT(dbPersons.first_name, ' ', dbPersons.last_name) AS fullname, 
            dbApplication.id AS appid, 
            dbPersons.type AS person_type,
            dbPersons.id AS person_id,
            dbCommitment.commitment_id AS commitment, 
            dbCommitment.submittedDate,
            dbApplication.submittedAt,
            dbApplication.decisionStatus AS decisionStatus,
            dbApplication.reviewStatus AS reviewStatus,
            dbApplication.paymentStatus AS applicationFee,
            dbCommitment.tuitionStatus AS tuition,
            dbCohortForms.form_id AS onboarding_form_id,
            dbCohortForms.completedAt AS onboarding_completed_at
            FROM dbPersons
            LEFT JOIN dbApplication ON dbApplication.applicant_id=dbPersons.id
            LEFT JOIN dbCohort ON dbCohort.person_id=dbPersons.id
            LEFT JOIN dbCommitment ON dbCohort.id=dbCommitment.cohort_id
            LEFT JOIN dbCohortForms
                ON dbCohortForms.cohort_id = dbCohort.id
                AND dbCohortForms.form_type = 'sampleonboardingappointment'
            WHERE dbPersons.type='applicant' OR dbPersons.type='cohort'
            LIMIT 10 OFFSET ?";
    
    $stmt = mysqli_prepare($con, $sql);
    $lines = 10 * $page;
    mysqli_stmt_bind_param($stmt, "i", $lines);

    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $answers = mysqli_fetch_all($result, MYSQLI_ASSOC);

    mysqli_stmt_close($stmt);
    mysqli_close($con);
    return $answers;
}

function Admin_list_Year($page, $year) {
    $con = connect();

    $sql = "SELECT CONCAT(dbPersons.first_name, ' ', dbPersons.last_name) AS fullname, 
            dbApplication.id AS appid, 
            dbPersons.type AS person_type,
            dbPersons.id AS person_id,
            dbCommitment.commitment_id AS commitment, 
            dbCommitment.submittedDate,
            dbApplication.submittedAt,
            dbApplication.decisionStatus AS decisionStatus,
            dbApplication.reviewStatus AS reviewStatus,
            dbApplication.paymentStatus AS applicationFee,
            dbCommitment.tuitionStatus AS tuition,
            dbCohortForms.form_id AS onboarding_form_id,
            dbCohortForms.completedAt AS onboarding_completed_at
            FROM dbPersons
            LEFT JOIN dbApplication ON dbApplication.applicant_id=dbPersons.id
            LEFT JOIN dbCohort ON dbCohort.person_id=dbPersons.id
            LEFT JOIN dbCommitment ON dbCohort.id=dbCommitment.cohort_id
            LEFT JOIN dbCohortForms
                ON dbCohortForms.cohort_id = dbCohort.id
                AND dbCohortForms.form_type = 'sampleonboardingappointment'
            INNER JOIN dbCohortYear ON dbApplication.cycle_id=dbCohortYear.id AND dbCohortYear.year = ?
            WHERE dbPersons.type='applicant' OR dbPersons.type='cohort' 
            LIMIT 10 OFFSET ?";
    
    $stmt = mysqli_prepare($con, $sql);
    $lines = 10 * $page;
    mysqli_stmt_bind_param($stmt, "si", $year, $lines);

    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $answers = mysqli_fetch_all($result, MYSQLI_ASSOC);

    mysqli_stmt_close($stmt);
    mysqli_close($con);
    return $answers;
}

function get_count_admin_list() {
    $con = connect();

    $sql = "SELECT count(dbPersons.id)
            FROM dbPersons
            LEFT JOIN dbApplication ON dbApplication.applicant_id=dbPersons.id
            LEFT JOIN dbCohort ON dbCohort.person_id=dbPersons.id
            LEFT JOIN dbCommitment ON dbCohort.id=dbCommitment.cohort_id
            WHERE dbPersons.type='applicant' OR dbPersons.type='cohort'";
    
    $stmt = mysqli_prepare($con, $sql);

    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $number = mysqli_fetch_assoc($result);

    mysqli_stmt_close($stmt);
    mysqli_close($con);
    return $number;
}

function get_count_admin_list_Year($year) {
    $con = connect();

    $sql = "SELECT count(dbPersons.id)
            FROM dbPersons
            LEFT JOIN dbApplication ON dbApplication.applicant_id=dbPersons.id
            LEFT JOIN dbCohort ON dbCohort.person_id=dbPersons.id
            LEFT JOIN dbCommitment ON dbCohort.id=dbCommitment.cohort_id
            INNER JOIN dbCohortYear ON dbApplication.cycle_id=dbCohortYear.id AND dbCohortYear.year = ?
            WHERE dbPersons.type='applicant' OR dbPersons.type='cohort'";
    
    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt, "s", $year);

    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $number = mysqli_fetch_assoc($result);

    mysqli_stmt_close($stmt);
    mysqli_close($con);
    return $number;
}

function export_list($id) {
    $con = connect();

    $sql = "SELECT CONCAT(dbPersons.first_name, ' ', dbPersons.last_name) AS fullname, 
            dbPersons.email AS email,
            dbPersons.phone1 AS phone,
            dbPersons.shirt_size, 
            dbApplication.createdAt,
            dbApplication.cycle_id AS cycle,
            dbApplication.paymentStatus AS applicationFee,
            dbApplication.submittedAt,
            dbApplication.reviewStatus AS reviewStatus,
            dbApplication.decisionDate,
            dbApplication.decisionStatus AS decisionStatus,
            dbScholarships.submittedDate,
            dbScholarships.scholarshipStatus,
            dbScholarships.amountAwarded,
            dbCommitment.tuitionStatus AS tuition,
            dbCommitment.submittedDate
            FROM dbPersons
            LEFT JOIN dbApplication ON dbApplication.applicant_id=dbPersons.id
            LEFT JOIN dbCohort ON dbCohort.person_id=dbPersons.id
            LEFT JOIN dbCommitment ON dbCohort.id=dbCommitment.cohort_id
            LEFT JOIN dbScholarships ON dbApplication.id=dbScholarships.application_id
            WHERE dbPersons.id=? AND (dbPersons.type='applicant' OR dbPersons.type='cohort')";
    
    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt, "s", $id);
    
    mysqli_stmt_execute($stmt);

    $results = mysqli_stmt_get_result($stmt);
    $result = mysqli_fetch_assoc($results);
    

    mysqli_stmt_close($stmt);
    mysqli_close($con);
    return $result;
}

function formIds($id) {
    $con = connect();

    $sql = "SELECT dbApplication.id, dbScholarships.scholarship_id, dbCommitment.commitment_id,
            allergy.form_id AS allergy_id, 
            emergencycontact.form_id AS emergencycontact_id, 
            onboarding.form_id AS onboarding_id
            FROM dbPersons
            LEFT JOIN dbApplication ON dbApplication.applicant_id=dbPersons.id
            LEFT JOIN dbCohort ON dbCohort.person_id=dbPersons.id
            LEFT JOIN dbCommitment ON dbCohort.id=dbCommitment.cohort_id
            LEFT JOIN dbScholarships ON dbApplication.id=dbScholarships.application_id
            LEFT JOIN dbCohortForms allergy ON dbCohort.id=allergy.cohort_id AND allergy.form_type='sampleallergy'
            LEFT JOIN dbCohortForms emergencycontact ON dbCohort.id=emergencycontact.cohort_id AND emergencycontact.form_type='sampleemergencycontact'
            LEFT JOIN dbCohortForms onboarding ON dbCohort.id=onboarding.cohort_id AND onboarding.form_type='sampleonboardingappointment'
            WHERE dbPersons.id=? AND (dbPersons.type='applicant' OR dbPersons.type='cohort')";
    
    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt, "s", $id);
    
    mysqli_stmt_execute($stmt);

    $results = mysqli_stmt_get_result($stmt);
    $result = mysqli_fetch_assoc($results);

    mysqli_stmt_close($stmt);
    mysqli_close($con);
    return $result;
}

function get_applicant_commitment($person_id, $cycle_id) {
    $con = connect();

    $sql = "SELECT dbCommitment.*
            FROM dbCommitment
            INNER JOIN dbCohort
                ON dbCommitment.cohort_id = dbCohort.id
            WHERE dbCohort.person_id = ?
              AND dbCommitment.cycle_id = ?";

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt, "ss", $person_id, $cycle_id);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $commitment = mysqli_fetch_assoc($result);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $commitment ?: null;
}


// Submit a cohort commitment form and its answers.
function submit_commitment_with_answers($commitment_id, $person_id, $cycle_id, $answers, $files) {
    $con = connect();
    $new_files = [];
    $old_files = [];

    try {
        mysqli_begin_transaction($con);

        // Find this person's cohort record for the current cycle.
        $sql = "SELECT id FROM dbCohort
                WHERE person_id = ? 
                LIMIT 1";

        $stmt = mysqli_prepare($con, $sql);
        mysqli_stmt_bind_param($stmt, "s", $person_id);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        $cohort = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);

        if (!$cohort) {
            throw new Exception("No cohort record found.");
        }

        $cohort_id = $cohort['id'];

        // Create the commitment record.
        $sql = "INSERT INTO dbCommitment
                (commitment_id, cohort_id, commitmentStatus,
                 submittedDate, createdAt, cycle_id)
                VALUES (?, ?, 'submitted', CURRENT_DATE,
                        CURRENT_DATE, ?)";

        $stmt = mysqli_prepare($con, $sql);
        mysqli_stmt_bind_param(
            $stmt, "sss", $commitment_id, $cohort_id, $cycle_id
        );

        if (!mysqli_stmt_execute($stmt)) {
            throw new Exception(mysqli_stmt_error($stmt));
        }

        mysqli_stmt_close($stmt);

        // Save each answer.
        foreach ($answers as $number => $answer) {
            $number = (int) $number;

            if (is_array($answer)) {
                $answer = implode(", ", array_filter(
                    $answer,
                    static function ($value) {
                        return is_scalar($value)
                            && trim((string) $value) !== '';
                    }
                ));
            }

            $answer = trim((string) $answer);
            $question = getQuestion('samplecommitment', $number);
            if ($question['type'] === 'file') continue;

            if (!$question) {
                throw new Exception("Question not found: " . $number);
            }

            $sql = "INSERT INTO dbQuestions
                    (number, application_id, answer, question, type)
                    VALUES (?, ?, ?, ?, ?)";

            $stmt = mysqli_prepare($con, $sql);
            mysqli_stmt_bind_param(
                $stmt,
                "issss",
                $number,
                $commitment_id,
                $answer,
                $question['question'],
                $question['type']
            );

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception(mysqli_stmt_error($stmt));
            }

            mysqli_stmt_close($stmt);
        }

        claimSavedDisappearingChoices($con, $commitment_id, 'samplecommitment');
        save_uploaded_files($con, $commitment_id, $files, $new_files, $old_files, 'samplecommitment');

        mysqli_commit($con);
        mysqli_close($con);
        return true;

    } catch (Throwable $e) {
        mysqli_rollback($con);
        mysqli_close($con);

        error_log("Commitment submission failed: " . $e->getMessage());
        return false;
    }
}

function save_draft_commitment($person_id, $cycle_id, $answers, $files) {
    $con = connect();
    mysqli_begin_transaction($con);
    $new_files = [];
    $old_files = [];

    try {
        //get cohort record
        $sql = "SELECT id
                FROM dbCohort
                WHERE person_id = ?
                AND Cycle_id = ?";

        $stmt = mysqli_prepare($con, $sql);
        mysqli_stmt_bind_param($stmt, "ss", $person_id, $cycle_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $cohort = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);

        if (!$cohort) {
            throw new Exception("No cohort found.");
        }

        $cohort_id = $cohort['id'];

        // Check whether the commitment form already exists
        $sql = "SELECT commitment_id, submittedDate
                FROM dbCommitment
                WHERE cohort_id = ? AND cycle_id = ?
                FOR UPDATE";

        $stmt = mysqli_prepare($con, $sql);
        mysqli_stmt_bind_param($stmt, "ss", $cohort_id, $cycle_id);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        $commitment_frm = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);

        if ($commitment_frm) {
            // Prevent changes after final submission
            if ($commitment_frm['submittedDate'] !== null) {
                throw new Exception("Commitment form already submitted.");
            }

            // Reuse the existing commitment form ID
            $commitment_id = $commitment_frm['commitment_id'];

            // Update the last saved date
            $sql = "UPDATE dbCommitment
                    SET createdAt = CURRENT_DATE
                    WHERE commitment_id = ?";

            $stmt = mysqli_prepare($con, $sql);
            mysqli_stmt_bind_param($stmt, "s", $commitment_id);

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception(mysqli_stmt_error($stmt));
            }

            mysqli_stmt_close($stmt);

        } else {
            // Create a new draft commitment form
            $commitment_id = bin2hex(random_bytes(16));

            $sql = "INSERT INTO dbCommitment
                    (commitment_id, cohort_id, cycle_id, savedAt)
                    VALUES (?, ?, ?, CURRENT_DATE)";

            $stmt = mysqli_prepare($con, $sql);
            mysqli_stmt_bind_param(
                $stmt,
                "sss",
                $commitment_id,
                $cohort_id,
                $cycle_id
            );

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception(mysqli_stmt_error($stmt));
            }

            mysqli_stmt_close($stmt);
        }

        // Save every answer, including empty answers
        foreach ($answers as $number => $answer) {
            $number = (int) $number;

            // Convert the answer to a string
            if (is_array($answer)) {
                $answer = implode(", ", array_filter($answer, function ($value) {
                    return is_scalar($value) && trim((string) $value) !== '';
                }));
            }

            $answer = trim((string) $answer);

            // Retrieve the original question
            $question = getQuestion('samplecommitment', $number);

            if (!$question) {
                throw new Exception("Question not found: " . $number);
            }
            if ($question['type'] === 'file') continue;
            // Check whether this answer already exists
            $sql = "SELECT number
                    FROM dbQuestions
                    WHERE application_id = ? AND number = ?";

            $stmt = mysqli_prepare($con, $sql);
            mysqli_stmt_bind_param($stmt, "si", $commitment_id, $number);
            mysqli_stmt_execute($stmt);

            $result = mysqli_stmt_get_result($stmt);
            $existing_answer = mysqli_fetch_assoc($result);
            mysqli_stmt_close($stmt);

            if ($existing_answer) {
                // Update the existing answer
                // Do not change the committee's comment
                $sql = "UPDATE dbQuestions
                        SET answer = ?
                        WHERE application_id = ? AND number = ?";

                $stmt = mysqli_prepare($con, $sql);
                mysqli_stmt_bind_param(
                    $stmt,
                    "ssi",
                    $answer,
                    $commitment_id,
                    $number
                );

            } else {
                // Insert an answer that has not been saved before
                $sql = "INSERT INTO dbQuestions
                        (number, application_id, answer, question, type)
                        VALUES (?, ?, ?, ?, ?)";

                $stmt = mysqli_prepare($con, $sql);
                mysqli_stmt_bind_param(
                    $stmt,
                    "issss",
                    $number,
                    $commitment_id,
                    $answer,
                    $question['question'],
                    $question['type']
                );
            }

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception(mysqli_stmt_error($stmt));
            }

            mysqli_stmt_close($stmt);
        }

        save_uploaded_files($con, $commitment_id, $files, $new_files, $old_files, 'samplecommitment');

        // Commit all changes together
        mysqli_commit($con);
        mysqli_close($con);

        return true;

    } catch (Throwable $e) {
        // Undo changes if anything fails
        mysqli_rollback($con);
        mysqli_close($con);

        error_log("Draft save failed: " . $e->getMessage());

        return false;
    }
}

function submit_saved_commitment($commitment_id) {
    $con = connect();

    try {
        mysqli_begin_transaction($con);

        $sql = "UPDATE dbCommitment
                SET submittedDate = CURRENT_DATE,
                    commitmentStatus = 'submitted'
                WHERE commitment_id = ?
                AND submittedDate IS NULL";

        $stmt = mysqli_prepare($con, $sql);
        mysqli_stmt_bind_param($stmt, "s", $commitment_id);

        if (!mysqli_stmt_execute($stmt) ||
            mysqli_stmt_affected_rows($stmt) !== 1) {
            throw new Exception("Commitment submission failed.");
        }

        mysqli_stmt_close($stmt);

        claimSavedDisappearingChoices(
            $con, $commitment_id, 'samplecommitment'
        );

        mysqli_commit($con);

        return true;

    } catch (Throwable $e) {
        mysqli_rollback($con);
        error_log("Commitment submission failed: " . $e->getMessage());

        return false;

    } finally {
        mysqli_close($con);
    }
}

// Validates and stores one upload. Returns the stored filename, or null if no file was chosen.
// Throws on any problem so the caller's transaction rolls back.
function process_file_upload(array $file) {
    if ($file['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception("Upload failed with error code " . $file['error']);
    }
    if ($file['size'] > UPLOAD_MAX_BYTES) throw new Exception("File is too large (max 5MB).");
    if (!is_uploaded_file($file['tmp_name'])) throw new Exception("Invalid upload.");

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowed = upload_allowed_types();
    if (!isset($allowed[$ext])) throw new Exception("Invalid file type: " . $ext);

    // Check the real content, not just the extension.
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!in_array($mime, $allowed[$ext], true)) throw new Exception("File content does not match type: " . $mime);

    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0755, true)) {
        throw new Exception("Could not create upload directory.");
    }

    $stored = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . $stored)) {
        throw new Exception("Could not store uploaded file.");
    }
    return $stored;
}

// Inserts or updates the dbQuestions row for a file answer.
// Returns the previously stored filename ('' if none) so the caller can delete it after commit.
function save_file_answer($con, $id, $number, $question, $stored) {
    $stmt = mysqli_prepare($con,
        "SELECT answer FROM dbQuestions WHERE application_id = ? AND number = ?");
    mysqli_stmt_bind_param($stmt, "si", $id, $number);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if ($row) {
        $stmt = mysqli_prepare($con,
            "UPDATE dbQuestions SET answer = ? WHERE application_id = ? AND number = ?");
        mysqli_stmt_bind_param($stmt, "ssi", $stored, $id, $number);
    } else {
        $stmt = mysqli_prepare($con,
            "INSERT INTO dbQuestions (number, application_id, answer, question, type)
             VALUES (?, ?, ?, ?, ?)");
        mysqli_stmt_bind_param($stmt, "issss", $number, $id, $stored,
            $question['question'], $question['type']);
    }
    if (!mysqli_stmt_execute($stmt)) {
        $err = mysqli_stmt_error($stmt);
        mysqli_stmt_close($stmt);
        throw new Exception($err);
    }
    mysqli_stmt_close($stmt);

    return $row['answer'] ?? '';
}

// Handles every uploaded file for an application. Fills $new_files / $old_files for cleanup.
function save_uploaded_files($con, $id, array $files, array &$new_files, array &$old_files, $form) {
    foreach ($files as $number => $file) {
        $number = (int) $number;
        $question = getQuestion($form, $number);
        if (!$question || $question['type'] !== 'file') {
            throw new Exception("Not a file question: " . $number);
        }

        $stored = process_file_upload($file);
        if ($stored === null) continue;          // nothing chosen: keep any saved file
        $new_files[] = $stored;

        $old = save_file_answer($con, $id, $number, $question, $stored);
        if ($old !== '') $old_files[] = $old;
    }
}

function get_cohort_form($person_id, $cycle_id, $form_type) {
    $con = connect();

    $sql = "SELECT dbCohortForms.*
            FROM dbCohortForms
            INNER JOIN dbCohort
                ON dbCohortForms.cohort_id = dbCohort.id
            WHERE dbCohort.person_id = ?
            AND dbCohortForms.cycle_id = ?
            AND dbCohortForms.form_type = ?";

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt, "sss", $person_id, $cycle_id, $form_type);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $form = mysqli_fetch_assoc($result);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $form ?: null;
}

function submit_cohort_form($form_id, $person_id, $cycle_id,
                            $form_type, $answers, $files,
                            $appointment_id = null) {

    require_once(__DIR__ . '/dbQuestions.php');

   

    $con = connect();
    $new_files = [];
    $old_files = [];

    try {
        mysqli_begin_transaction($con);

        // Verify the form type.
        if (!in_array($form_type, [
            'sampleallergy',
            'sampleemergencycontact',
            'sampleselfassessment',
            'sampleonboardingappointment'
        ], true)) {
            throw new Exception("Invalid form type.");
        }

        // Find the cohort member.
        $sql = "SELECT id FROM dbCohort
                WHERE person_id = ? AND Cycle_id = ?
                LIMIT 1";

        $stmt = mysqli_prepare($con, $sql);
        mysqli_stmt_bind_param($stmt, "ss", $person_id, $cycle_id);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        $cohort = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);

        if (!$cohort) {
            throw new Exception("No cohort record found.");
        }

        $cohort_id = $cohort['id'];

        // Create the submitted form record.
        $sql = "INSERT INTO dbCohortForms
                (form_id, cohort_id, form_type, cycle_id,
                 createdAt, submittedDate)
                VALUES (?, ?, ?, ?, CURRENT_DATE, CURRENT_DATE)";

        $stmt = mysqli_prepare($con, $sql);
        mysqli_stmt_bind_param(
            $stmt, "ssss",
            $form_id, $cohort_id, $form_type, $cycle_id
        );

        if (!mysqli_stmt_execute($stmt)) {
            throw new Exception(mysqli_stmt_error($stmt));
        }

        mysqli_stmt_close($stmt);

        // Track how many appointment times are selected.
      //  $appointmentCount = 0;

        // Save each answer.
        foreach ($answers as $number => $answer) {
            $number = (int) $number;

            if (is_array($answer)) {
                $answer = implode(", ", array_filter(
                    $answer,
                    static function ($value) {
                        return is_scalar($value)
                            && trim((string) $value) !== '';
                    }
                ));
            }

            $answer = trim((string) $answer);
            $question = getQuestion($form_type, $number);

            if (!$question) {
                throw new Exception("Question not found.");
            }

           /*
            if ($question['type'] === 'disappearingMultipleChoice') {
                if ($answer === '') {
                    throw new Exception("Please select an available choice.");
                }

                if (!claimDisappearingChoice($con, $number, $answer, $form_type)) {
                    throw new Exception(
                        "That choice is no longer available."
                    );
                }

                //$appointmentCount++;
            }
            */

            if ($question['type'] === 'file') {
                continue;
            }

            $sql = "INSERT INTO dbQuestions
                    (number, application_id, answer, question, type)
                    VALUES (?, ?, ?, ?, ?)";

            $stmt = mysqli_prepare($con, $sql);
            mysqli_stmt_bind_param(
                $stmt,
                "issss",
                $number,
                $form_id,
                $answer,
                $question['question'],
                $question['type']
            );

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception(mysqli_stmt_error($stmt));
            }

            mysqli_stmt_close($stmt);
        }

        // Onboarding forms must reserve exactly one appointment.
       // if ($form_type === 'sampleonboardingappointment' && $appointmentCount !== 1) 
       // {
       //     throw new Exception(
       //        "You must select exactly one onboarding appointment."
       //     );
       // }

        claimSavedDisappearingChoices($con, $form_id, $form_type);

        // Save uploaded files.
        save_uploaded_files(
            $con, $form_id, $files,
            $new_files, $old_files, $form_type
        );

        mysqli_commit($con);
        mysqli_close($con);

        return true;

    } catch (Throwable $e) {
        mysqli_rollback($con);
        mysqli_close($con);

        error_log("Cohort form submission failed: " . $e->getMessage());
        die("Cohort form submission failed: " . $e->getMessage());
        return false;
    }
}
function save_draft_form($person_id, $cycle_id, $form_type, $answers, $files, $appointment_id = null) {
    require_once(__DIR__ . '/dbQuestions.php');
    $con = connect();
    mysqli_begin_transaction($con);
    $new_files = [];
    $old_files = [];

    try {
        // Verify the form type.
        if (!in_array($form_type, [
            'sampleallergy',
            'sampleemergencycontact',
            'sampleselfassessment',
            'sampleonboardingappointment'
        ], true)) {
            throw new Exception("Invalid form type.");
        }

        //get cohort record
        $sql = "SELECT id
                FROM dbCohort
                WHERE person_id = ?
                AND Cycle_id = ?";

        $stmt = mysqli_prepare($con, $sql);
        mysqli_stmt_bind_param($stmt, "ss", $person_id, $cycle_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $cohort = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);

        if (!$cohort) {
            throw new Exception("No cohort found.");
        }

        $cohort_id = $cohort['id'];

        // Check whether the form already exists
        $sql = "SELECT form_id, submittedDate
                FROM dbCohortForms
                WHERE cohort_id = ? AND form_type = ? AND cycle_id = ?
                FOR UPDATE";

        $stmt = mysqli_prepare($con, $sql);
        mysqli_stmt_bind_param($stmt, "sss", $cohort_id, $form_type, $cycle_id);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        $form = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);
        
        if ($form) {
            // Prevent changes after final submission
            if ($form['submittedDate'] !== null) {
                throw new Exception("Form already submitted.");
            }

            // Reuse the existing form ID
            $form_id = $form['form_id'];

            // Update the last saved date
            $sql = "UPDATE dbCohortForms
                    SET createdAt = CURRENT_DATE
                    WHERE form_id = ?";

            $stmt = mysqli_prepare($con, $sql);
            mysqli_stmt_bind_param($stmt, "s", $form_id);

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception(mysqli_stmt_error($stmt));
            }

            mysqli_stmt_close($stmt);
        }
        else {
            // Create a new draft commitment form
            $form_id = bin2hex(random_bytes(16));

            $sql = "INSERT INTO dbCohortForms
                    (form_id, cohort_id, form_type, cycle_id, savedAt)
                    VALUES (?, ?, ?, ?, CURRENT_DATE)";

            $stmt = mysqli_prepare($con, $sql);
            mysqli_stmt_bind_param(
                $stmt,
                "ssss",
                $form_id, $cohort_id, $form_type, $cycle_id
            );

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception(mysqli_stmt_error($stmt));
            }

            mysqli_stmt_close($stmt);
            
        }
        
        // Track how many appointment times are selected.
       // $appointmentCount = 0;

        // Save every answer, including empty answers
        foreach ($answers as $number => $answer) {
            $number = (int) $number;

            // Convert the answer to a string
            if (is_array($answer)) {
                $answer = implode(", ", array_filter($answer, function ($value) {
                    return is_scalar($value) && trim((string) $value) !== '';
                }));
            }

            $answer = trim((string) $answer);

            // Retrieve the original question
            $question = getQuestion($form_type, $number);

            if (!$question) {
                throw new Exception("Question not found: " . $number);
            }

            /*
            if ($form_type === 'sampleonboardingappointment' && $question['type'] === 'onboardingDateTime') 
            {
                if ($answer === '') {
                    throw new Exception("Please select an appointment time.");
                }

               // require_once('dbQuestions.php');

                if (!claimOnboardingTime($con, $number, $answer)) {
                    throw new Exception(
                        "That appointment time is no longer available."
                    );
                }
                $appointmentCount++;
            }
            */

            if ($question['type'] === 'file') continue;
            // Check whether this answer already exists
            $sql = "SELECT number
                    FROM dbQuestions
                    WHERE application_id = ? AND number = ?";

            $stmt = mysqli_prepare($con, $sql);
            mysqli_stmt_bind_param($stmt, "si", $form_id, $number);
            mysqli_stmt_execute($stmt);

            $result = mysqli_stmt_get_result($stmt);
            $existing_answer = mysqli_fetch_assoc($result);
            mysqli_stmt_close($stmt);

            if ($existing_answer) {
                // Update the existing answer
                // Do not change the committee's comment
                $sql = "UPDATE dbQuestions
                        SET answer = ?
                        WHERE application_id = ? AND number = ?";

                $stmt = mysqli_prepare($con, $sql);
                mysqli_stmt_bind_param(
                    $stmt,
                    "ssi",
                    $answer,
                    $form_id,
                    $number
                );

            } else {
                // Insert an answer that has not been saved before
                $sql = "INSERT INTO dbQuestions
                        (number, application_id, answer, question, type)
                        VALUES (?, ?, ?, ?, ?)";

                $stmt = mysqli_prepare($con, $sql);
                mysqli_stmt_bind_param(
                    $stmt,
                    "issss",
                    $number,
                    $form_id,
                    $answer,
                    $question['question'],
                    $question['type']
                );
            }

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception(mysqli_stmt_error($stmt));
            }

            mysqli_stmt_close($stmt);
        }
        /*
        // Onboarding forms must reserve exactly one appointment.
        if ($form_type === 'sampleonboardingappointment' && $appointmentCount !== 1) 
        {
            throw new Exception(
               "You must select exactly one onboarding appointment."
            );
        }
        */
        save_uploaded_files($con, $form_id, $files, $new_files, $old_files, $form_type);

        // Commit all changes together
        mysqli_commit($con);
        mysqli_close($con);

        return true;
    }
    catch (Throwable $e) {
        // Undo changes if anything fails
        mysqli_rollback($con);
        mysqli_close($con);

        error_log("Draft save failed: " . $e->getMessage());
        die("Draft save failed: " . $e->getMessage());
        return false;
    }
}

function claimSavedDisappearingChoices($con, $id, $form_type) {
    require_once(__DIR__ . '/dbQuestions.php');

    $sql = "SELECT q.number, a.answer
            FROM dbQuestions q
            LEFT JOIN dbQuestions a
                ON a.number = q.number
                AND a.application_id = ?
            WHERE q.application_id = ?
            AND q.type = 'disappearingMultipleChoice'";

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt, "ss", $id, $form_type);
    mysqli_stmt_execute($stmt);

    $answers = mysqli_fetch_all(
        mysqli_stmt_get_result($stmt),
        MYSQLI_ASSOC
    );

    mysqli_stmt_close($stmt);

    foreach ($answers as $answer) {
        if (trim((string) $answer['answer']) === '') {
            throw new Exception("Please select an available choice.");
        }

        if (!claimDisappearingChoice(
            $con,
            $answer['number'],
            $answer['answer'],
            $form_type
        )) {
            throw new Exception("That choice is no longer available.");
        }
    }
}

function submit_saved_form($form_id) {
    require_once(__DIR__ . '/dbQuestions.php');

    $con = connect();

    try {
        mysqli_begin_transaction($con);

        // Retrieve and lock the saved form.
        $sql = "SELECT form_type FROM dbCohortForms
                WHERE form_id = ?
                AND submittedDate IS NULL
                FOR UPDATE";

        $stmt = mysqli_prepare($con, $sql);
        mysqli_stmt_bind_param($stmt, "s", $form_id);
        mysqli_stmt_execute($stmt);

        $form = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$form) {
            throw new Exception("No unsubmitted form found.");
        }

        $form_type = $form['form_type'];

        claimSavedDisappearingChoices($con, $form_id, $form_type);

        // Mark the form as submitted.
        $sql = "UPDATE dbCohortForms
                SET submittedDate = CURRENT_DATE
                WHERE form_id = ?
                AND submittedDate IS NULL";

        $stmt = mysqli_prepare($con, $sql);
        mysqli_stmt_bind_param($stmt, "s", $form_id);

        if (!mysqli_stmt_execute($stmt) ||
            mysqli_stmt_affected_rows($stmt) !== 1) {
            throw new Exception("Form submission failed.");
        }

        mysqli_stmt_close($stmt);
        mysqli_commit($con);

        return true;

    } catch (Throwable $e) {
        mysqli_rollback($con);
        error_log("Form submission failed: " . $e->getMessage());

        return false;

    } finally {
        mysqli_close($con);
    }
}

function create_onboarding_appointment($cycle_id, $meetingAt) {
    $con = connect();

    $appointment_id = bin2hex(random_bytes(16));

    $sql = "INSERT INTO dbOnboardingAppointments
            (appointment_id, cycle_id, meetingAt)
            VALUES (?, ?, ?)";

    $stmt = mysqli_prepare($con, $sql);

    mysqli_stmt_bind_param(
        $stmt, "sss",
        $appointment_id, $cycle_id, $meetingAt
    );

    $success = mysqli_stmt_execute($stmt);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $success;
}

function get_available_onboarding_appointments($cycle_id) {
    $con = connect();

    $sql = "SELECT *
            FROM dbOnboardingAppointments
            WHERE cycle_id = ?
            AND cohort_id IS NULL
            AND completedAt IS NULL
            AND meetingAt > NOW()
            ORDER BY meetingAt ASC";

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt, "s", $cycle_id);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $appointments = mysqli_fetch_all($result, MYSQLI_ASSOC);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $appointments;
}

function get_onboarding_appointment($person_id, $cycle_id) {
    $con = connect();

    $sql = "SELECT dbOnboardingAppointments.*
            FROM dbOnboardingAppointments
            INNER JOIN dbCohort
                ON dbOnboardingAppointments.cohort_id = dbCohort.id
            WHERE dbCohort.person_id = ?
            AND dbOnboardingAppointments.cycle_id = ?";

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt, "ss", $person_id, $cycle_id);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $appointment = mysqli_fetch_assoc($result);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $appointment ?: null;
}

function reserve_onboarding_appointment($person_id, $cycle_id, $appointment_id) {
    $con = connect();

    $sql = "UPDATE dbOnboardingAppointments
            INNER JOIN dbCohort
                ON dbCohort.person_id = ?
                AND dbCohort.Cycle_id = ?
            SET dbOnboardingAppointments.cohort_id = dbCohort.id
            WHERE dbOnboardingAppointments.appointment_id = ?
            AND dbOnboardingAppointments.cycle_id = ?
            AND dbOnboardingAppointments.cohort_id IS NULL
            AND dbOnboardingAppointments.completedAt IS NULL
            AND dbOnboardingAppointments.meetingAt > NOW()";

    try {
        $stmt = mysqli_prepare($con, $sql);

        mysqli_stmt_bind_param(
            $stmt, "ssss",
            $person_id, $cycle_id, $appointment_id, $cycle_id
        );

        mysqli_stmt_execute($stmt);

        $success = mysqli_stmt_affected_rows($stmt) === 1;

        mysqli_stmt_close($stmt);
        mysqli_close($con);

        return $success;

    } catch (Throwable $e) {
        mysqli_close($con);
        return false;
    }
}

function complete_onboarding_appointment($appointment_id, $cycle_id) {
    $con = connect();

    $sql = "UPDATE dbOnboardingAppointments
            SET completedAt = NOW()
            WHERE appointment_id = ?
            AND cycle_id = ?
            AND cohort_id IS NOT NULL
            AND completedAt IS NULL";

    $stmt = mysqli_prepare($con, $sql);

    mysqli_stmt_bind_param(
        $stmt, "ss",
        $appointment_id, $cycle_id
    );

    mysqli_stmt_execute($stmt);

    $success = mysqli_stmt_affected_rows($stmt) === 1;

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $success;
}

function get_all_onboarding_appointments($cycle_id) {
    $con = connect();

    $sql = "SELECT dbOnboardingAppointments.*,
                   CONCAT(dbPersons.first_name, ' ',
                          dbPersons.last_name) AS fullname
            FROM dbOnboardingAppointments
            LEFT JOIN dbCohort
                ON dbOnboardingAppointments.cohort_id = dbCohort.id
            LEFT JOIN dbPersons
                ON dbCohort.person_id = dbPersons.id
            WHERE dbOnboardingAppointments.cycle_id = ?
            ORDER BY meetingAt ASC";

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt, "s", $cycle_id);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $appointments = mysqli_fetch_all($result, MYSQLI_ASSOC);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $appointments;
}


function addScoringCategory ($name, $maxScore, $weight) {
    $con = connect();
    if (getScoringCategory($name) === NULL) {
        $sql = "INSERT INTO dbScoring
                (category, score, weight, application_id, reviewer_id)
            VALUES (?, ?, ?, 'sampleapplicatio', '')";

        $stmt = mysqli_prepare($con, $sql);

        mysqli_stmt_bind_param(
            $stmt, "sii",
            $name, $maxScore, $weight
        );

        $success = mysqli_stmt_execute($stmt);

        mysqli_stmt_close($stmt);
        mysqli_close($con);

        return $success;
    }
    return false;
}

function removeScoringCategory ($name) {
    $con = connect();

    $sql = "DELETE FROM dbScoring WHERE category=? and application_id='sampleapplicatio'";

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt,"s",$name);
    $success = mysqli_stmt_execute($stmt);

    mysqli_stmt_close($stmt);
    mysqli_close($con);
    return $success;

}

function getScoringCategory ($name) {
    $con = connect();

    $sql = "SELECT distinct category
            FROM dbScoring WHERE category=?";

    $stmt = mysqli_prepare($con, $sql);
    
    mysqli_stmt_bind_param(
        $stmt, "s", $name
    );

    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $exists = mysqli_fetch_assoc($result);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $exists ?: null;
}

function getScoringCategoies () {
        $con = connect();

    $sql = "SELECT distinct category
            FROM dbScoring";

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);


    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $result ?: null;
}

function getScoringCategoiesAll () {
        $con = connect();

    $sql = "SELECT *
            FROM dbScoring
            WHERE application_id='sampleapplicatio'";

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);


    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $result ?: null;
}


// Get all reviewers assigned to an application
function get_application_reviewers($application_id) {
    $con = connect();

    $sql = "SELECT reviewer_id
            FROM dbApplicationReviewers
            WHERE application_id = ?";

    $stmt = mysqli_prepare($con, $sql);

    mysqli_stmt_bind_param(
        $stmt,
        "s",
        $application_id
    );

    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $reviewers = mysqli_fetch_all($result, MYSQLI_ASSOC);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $reviewers;
}

// Remove a reviewer and their contributions to an application
function remove_application_reviewer($application_id, $reviewer_id) {
    $con = connect();

    try {
        mysqli_begin_transaction($con);

        // Delete this reviewer's scores for this application
        $sql = "DELETE FROM dbScoring
                WHERE application_id = ? AND reviewer_id = ?";
        $stmt = mysqli_prepare($con, $sql);
        mysqli_stmt_bind_param($stmt, "ss", $application_id, $reviewer_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        // Remove assignment; reviewer comments are deleted by ON DELETE CASCADE
        $sql = "DELETE FROM dbApplicationReviewers
                WHERE application_id = ? AND reviewer_id = ?";
        $stmt = mysqli_prepare($con, $sql);
        mysqli_stmt_bind_param($stmt, "ss", $application_id, $reviewer_id);
        mysqli_stmt_execute($stmt);
        $removed = mysqli_stmt_affected_rows($stmt) === 1;
        mysqli_stmt_close($stmt);

        mysqli_commit($con);
        return $removed;

    } catch (Throwable $e) {
        mysqli_rollback($con);
        error_log("Reviewer removal failed: " . $e->getMessage());
        return false;
    } finally {
        mysqli_close($con);
    }
}

function save_reviewer_score($application_id, $reviewer_id, $category, $score, $weight) {
    $con = connect();

    $sql = "INSERT INTO dbScoring
            (application_id, reviewer_id, category, score, weight)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                score = VALUES(score),
                weight = VALUES(weight)";

    $stmt = mysqli_prepare($con, $sql);

    mysqli_stmt_bind_param(
        $stmt,
        "sssii",
        $application_id,
        $reviewer_id,
        $category,
        $score,
        $weight
    );

    $success = mysqli_stmt_execute($stmt);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $success;
}

// Retrieve scores submitted by one reviewer for one application.
function get_reviewer_scores($application_id, $reviewer_id) {
    $con = connect();

    $sql = "SELECT category, score
            FROM dbScoring
            WHERE application_id = ?
              AND reviewer_id = ?";

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt, "ss", $application_id, $reviewer_id);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $scores = [];

    while ($row = mysqli_fetch_assoc($result)) {
        $scores[$row['category']] = (int) $row['score'];
    }

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $scores;
}

// Retrieve all reviewer scores for one application.
function get_all_reviewer_scores($application_id) {
    $con = connect();

    $sql = "SELECT reviewer_id, category, score, weight
            FROM dbScoring
            WHERE application_id = ?
            ORDER BY reviewer_id, category";

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt, "s", $application_id);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $scores = [];

    while ($row = mysqli_fetch_assoc($result)) {
        $scores[] = $row;
    }

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $scores;
}

//check review completion
function is_application_fully_reviewed($application_id) {
    $reviewers = get_application_reviewers($application_id);

    if (count($reviewers) !== 3) {
        return false;
    }

    $categories = getScoringCategoiesAll();
    $required_categories = [];

    while ($category = mysqli_fetch_assoc($categories)) {
        $required_categories[] = $category['category'];
    }

    if (empty($required_categories)) {
        return false;
    }

    foreach ($reviewers as $reviewer) {
        $scores = get_reviewer_scores(
            $application_id,
            $reviewer['reviewer_id']
        );

        foreach ($required_categories as $category) {
            if (!isset($scores[$category])) {
                return false;
            }
        }
    }

    return true;
}

function getCohortYear($id) {
    $con = connect();

    $sql = "SELECT *
            FROM dbCohortYear
            WHERE id = ?";

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt, "s", $id);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    
    $row = mysqli_fetch_assoc($result);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $row;
}

function getCohortYears() {
    $con = connect();

    $sql = "SELECT * FROM dbCohortYear";

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $result;
}

function addCohortYear($year, $opendate, $deadline, $id) {
    $con = connect();

    $sql = "INSERT INTO dbCohortYear
            (year, applicationOpen, applicationDeadline, id)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                applicationOpen = VALUES(applicationOpen),
                applicationDeadline = VALUES(applicationDeadline),
                year = VALUES(year)";

    $stmt = mysqli_prepare($con, $sql);

    mysqli_stmt_bind_param(
        $stmt,
        "ssss",
        $year,
        $opendate,
        $deadline,
        $id,
    );

    $success = mysqli_stmt_execute($stmt);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $success;
}

function checkYearOverlap($open, $close, $id) {
    $con = connect();

    $sql = "SELECT *
        FROM dbCohortYear
        WHERE id != ? AND applicationOpen <= ? 
        AND applicationDeadline >= ?";

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt, "sss", $id, $close, $open);
    mysqli_stmt_execute($stmt);

    $results = mysqli_stmt_get_result($stmt);
    $result = mysqli_fetch_assoc($results);

    mysqli_stmt_close($stmt);
    mysqli_close($con);
    return $result;
}

function get_cohort_cycle_id($person_id) {
    $con = connect();

    $sql = "SELECT Cycle_id FROM dbCohort
            WHERE person_id = ?
            ORDER BY dateAccepted DESC, id DESC
            LIMIT 1";

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt, "s", $person_id);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($result);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $row['Cycle_id'] ?? null;
}

function getCurrentCohortYear() {
    $con = connect();

    $sql = "SELECT *
        FROM dbCohortYear
        WHERE CURRENT_DATE BETWEEN applicationOpen AND applicationDeadline";

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_execute($stmt);

    $results = mysqli_stmt_get_result($stmt);
    $result = mysqli_fetch_assoc($results);

    mysqli_stmt_close($stmt);
    mysqli_close($con);
    return $result;
}

function checkNameOverlap ($year, $id) {
    $con = connect();

    $sql = "SELECT *
        FROM dbCohortYear
        WHERE id != ? AND year = ?";

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt, "ss", $id, $year);
    mysqli_stmt_execute($stmt);

    $results = mysqli_stmt_get_result($stmt);
    $result = mysqli_fetch_assoc($results);

    mysqli_stmt_close($stmt);
    mysqli_close($con);
    return $result;
}