<?php

require_once('dbinfo.php');

function addQuestion($question, $type, $form) {
    $number = getNextQuestionNumber($form);    

    $con = connect();

    $sql = "INSERT INTO dbQuestions
            (" . "number" . ", application_id, " . "type" . ", question)
            VALUES (?,?,?, ?)";

    $stmt = mysqli_prepare($con, $sql);

    mysqli_stmt_bind_param(
        $stmt,
        "isss",
        $number,
        $form,
        $type,
        $question
    );

    $success = mysqli_stmt_execute($stmt);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $success;
}

function addAnswer($question,$answer,$form) {
    $con = connect();

    $sql = "INSERT INTO dbAnswers
            (" . "number" . ", isSample, answer,application_id)
            VALUES (?,1,?,?)";

    $stmt = mysqli_prepare($con, $sql);

    mysqli_stmt_bind_param(
        $stmt,
        "iss",
        $question,
        $answer,
        $form
    );

    $success = mysqli_stmt_execute($stmt);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $success;
}

function removeQuestion($removeNumber,$form) {
    //fist needs to remove answers from the ansers table
    //remove the question from the questions table
    //shift the answers in the answer table down
    //shift the questions in the questions table down
    $maxnumber = getNextQuestionNumber($form);
    $con = connect();

    $sql = "DELETE FROM dbAnswers WHERE " . "number" . "=? AND isSample=1 and application_id=?";

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt,"is",$removeNumber,$form);
    $success = mysqli_stmt_execute($stmt);

    for ($i = $removeNumber + 1; $i < $maxnumber; $i = $i + 1) {
        $sql = "UPDATE dbAnswers SET " . "number" . "= ? WHERE " . "number" . " = ? and application_id=?";

        $stmt = mysqli_prepare($con, $sql);
        $x = $i-1;
        mysqli_stmt_bind_param($stmt,"iis",$x,$i,$form);
        $success1 = mysqli_stmt_execute($stmt);
    }

    $sql = "DELETE FROM dbQuestions WHERE " . "number" . "=? AND application_id=?";

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt,"is",$removeNumber,$form);
    $success = mysqli_stmt_execute($stmt);

    for ($i = $removeNumber + 1; $i < $maxnumber; $i = $i + 1) {
        $sql = "UPDATE dbQuestions SET " . "number" . "= ? WHERE " . "number" . " = ? AND application_id=?";

        $stmt = mysqli_prepare($con, $sql);
        $x = $i-1;
        mysqli_stmt_bind_param($stmt,"iis",$x,$i,$form);
        $success = mysqli_stmt_execute($stmt);
    }

    mysqli_stmt_close($stmt);
    mysqli_close($con);
    return $success;
}

function getNextQuestionNumber($form) {
    $con = connect();

    $sql = "SELECT DISTINCT " . "number" . " FROM dbQuestions WHERE application_id=? ORDER BY " . "number" . " DESC LIMIT 1";

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt,"s", $form);

    $success = mysqli_stmt_execute($stmt);
    
    $result = mysqli_stmt_get_result($stmt);
    $number = mysqli_fetch_assoc($result);
    
    if ($number === NULL) {
        $number = 1;
    } else {
        $number = $number['number'] + 1;
    }

    mysqli_stmt_close($stmt);
    mysqli_close($con);
    return $number;
}

function getQuestions($application_id) {
    $con = connect();

    $sql = "SELECT * FROM dbQuestions WHERE application_id=?";

    $stmt = mysqli_prepare($con, $sql);

    mysqli_stmt_bind_param(
        $stmt,
        "s",
        $application_id
    );

    mysqli_stmt_execute($stmt);

    $results = mysqli_stmt_get_result($stmt);
    

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $results ?: null;
}

function getQuestionsExport($application_id) {
    $con = connect();

    $sql = "SELECT question,answer,type FROM dbQuestions WHERE application_id=?";

    $stmt = mysqli_prepare($con, $sql);

    mysqli_stmt_bind_param(
        $stmt,
        "s",
        $application_id
    );

    mysqli_stmt_execute($stmt);

    $results = mysqli_stmt_get_result($stmt);
    

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $results ?: null;
}

function getQuestion($application_id, $number) {
    $con = connect();

    $sql = "SELECT * FROM dbQuestions WHERE application_id=? and " . "number" . " = ?";

    $stmt = mysqli_prepare($con, $sql);

    mysqli_stmt_bind_param(
        $stmt,
        "si",
        $application_id,
        $number
    );

    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $question = mysqli_fetch_assoc($result);
    

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $question ?: null;
    }

function getAnswers($number,$form) {
    $con = connect();

    $sql = "SELECT * FROM dbAnswers WHERE isSample=1 and " . "number" . " = ? and application_id=?";

    $stmt = mysqli_prepare($con, $sql);

    mysqli_stmt_bind_param(
        $stmt,
        "is",
        $number,
        $form
    );

    mysqli_stmt_execute($stmt);

    $results = mysqli_stmt_get_result($stmt);
    

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $results ?: null;
}
function removeAnswer($question, $answer, $form) {
    $con = connect();

    $sql = "DELETE FROM dbAnswers WHERE " . "number" . "=? AND isSample=1 AND answer= ? and application_id=?";

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt,"iss",$question,$answer,$form);
    $success = mysqli_stmt_execute($stmt);

    mysqli_stmt_close($stmt);
    mysqli_close($con);
    return $success;
}

// deletes the question anaswer for onboarding appointments upon submition
function claimOnboardingTime($con, $question, $answer) {
    $form = 'sampleonboardingappointment';

    $sql = "DELETE FROM dbAnswers
            WHERE number = ?
            AND isSample = 1
            AND answer = ?
            AND application_id = ?";

    $stmt = mysqli_prepare($con, $sql);

    mysqli_stmt_bind_param(
        $stmt,
        "iss",
        $question,
        $answer,
        $form
    );

    $success = mysqli_stmt_execute($stmt);

    $claimed = $success && mysqli_stmt_affected_rows($stmt) === 1;

    mysqli_stmt_close($stmt);

    return $claimed;
}

// Add a committee member's comment
function add_comment($comment, $question_number, $application_id) {
    $con = connect();

    $sql = "UPDATE dbQuestions SET comment = ? WHERE application_id = ? AND " . "number" . " = ? ";

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt, "ssi", $comment, $application_id, $question_number);

    $success = mysqli_stmt_execute($stmt);


    $sql = "UPDATE dbApplication SET reviewStatus = 1 WHERE id = ?";

    $stmt = mysqli_prepare($con, $sql);
    mysqli_stmt_bind_param($stmt, "s", $application_id);

    $success = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $success;
}

//Save individual reviewer comments
//Each comment is associated with three things: 
//the application, the question, and the reviewer.
function save_reviewer_comment($comment, $question_number, $application_id, $reviewer_id) {
    $con = connect();

    $sql = "INSERT INTO dbReviewerComments
                (application_id, question_number, reviewer_id, comment)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE comment = VALUES(comment)";

    $stmt = mysqli_prepare($con, $sql);

    mysqli_stmt_bind_param(
        $stmt,
        "siss",
        $application_id,
        $question_number,
        $reviewer_id,
        $comment
    );

    $success = mysqli_stmt_execute($stmt);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $success;
}

//retrieve reviewer comments
function get_reviewer_comment($application_id, $question_number, $reviewer_id) {
    $con = connect();

    $sql = "SELECT comment
            FROM dbReviewerComments
            WHERE application_id = ?
              AND question_number = ?
              AND reviewer_id = ?";

    $stmt = mysqli_prepare($con, $sql);

    mysqli_stmt_bind_param(
        $stmt,
        "sis",
        $application_id,
        $question_number,
        $reviewer_id
    );

    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($result);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $row['comment'] ?? '';
}


// Get all reviewer comments for one question
function get_all_reviewer_comments($application_id, $question_number) {
    $con = connect();

    $sql = "SELECT
                rc.reviewer_id,
                rc.comment,
                p.first_name,
                p.last_name
            FROM dbReviewerComments rc
            INNER JOIN dbPersons p
                ON rc.reviewer_id = p.id
            WHERE rc.application_id = ?
              AND rc.question_number = ?
            ORDER BY p.last_name, p.first_name";

    $stmt = mysqli_prepare($con, $sql);

    mysqli_stmt_bind_param(
        $stmt,
        "si",
        $application_id,
        $question_number
    );

    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $comments = mysqli_fetch_all($result, MYSQLI_ASSOC);

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    return $comments;
}
