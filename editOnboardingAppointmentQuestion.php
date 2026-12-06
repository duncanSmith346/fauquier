<?php
// Template for new VMS pages. Base your new page on this one

// Make session information accessible, allowing us to associate
// data with the logged-in user.
    session_cache_expire(30);
    session_start();
    ini_set("display_errors", 1);
    error_reporting(E_ALL);

    $loggedIn = false;
    $accessLevel = 0;
    $userID = null;
    if (isset($_SESSION['_id'])) {
        $loggedIn = true;
        // 0 = not logged in, 1 = standard user, 2 = manager (Admin), 3 = super admin (TBI)
        $accessLevel = $_SESSION['access_level'];
        $userID = $_SESSION['_id'];
    } 
    // Require admin privileges
    if ($accessLevel < 2) {
        header('Location: login.php');
        echo 'bad access level';
        die();
    }
    require_once('database/dbQuestions.php');
?>
<!DOCTYPE html>
<html>
    <head>
        <?php require('universal.inc'); ?>
        <title>Edit Onboarding Appointment Questions - Leadership Fauquier</title>
    </head>
    <body>
        <h1>Edit Onboarding Appointment</h1>
        <main class='dashboard'>
            <div class="forms_dashboard">
                <div class="navigation">
                    <a href="addQuestion.php?form=sampleonboardingappointment" class='navigation_button'> Add Question</a>
                    <a href='index.php' class='navigation_button'> Home</a>
                    <a href="forms.php" class="navigation_button"> Forms</a>
                    <a href="index.php" class="navigation_button"> Committee Members</a>
                    <a href="personSearch.php" class="navigation_button"> Person Search</a>
                    <a href="logout.php" class="navigation_button"> Log out</a>
                </div>
                <div class='question_list'>
                    <?php
                        $questions = getQuestions('sampleonboardingappointment');
                        foreach($questions as $question):
                    ?>
                    <div class='question_card'>
                        <?php
                        echo $question['number'];
                        echo ". ";
                        echo $question['question'];
                        echo " -- ";
                        echo $question['type'];
                      //  echo $question['type'];
                        //echo '[' . htmlspecialchars($question['type']) . ']';
                        //echo ' Length: ' . strlen($question['type']);
                        if ($question['type'] !== 'disappearingMultipleChoice') {                            echo "[" . htmlspecialchars($question['type']) . "] Length: " .
                                strlen($question['question']);
                        }
                        if ($question['type'] === "multipleChoice" ||
                            $question['type'] === "checkbox" ||
                            $question['type'] === "disappearingMultipleChoice" ||                            $question['type'] === "link"):
                        ?>
                        <p>Possible answers include:</p>
                        <ul>
                            <?php
                            $answers = getAnswers($question['number'],'sampleonboardingappointment');
                            foreach($answers as $answer):
                            ?>
                            <li>
                                <a class='remove_answer_link' href='removeAnswer.php?question=<?php echo $answer['number']; ?>
                                &answer=<?php echo $answer['answer']; ?>
                                &form=sampleonboardingappointment'>
                                    <?php echo $answer['answer'] ?>
                                </a>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                        <form action="addAnswer.php" Method='GET'>
                            <input type='hidden' name='form' value='sampleonboardingappointment'/>
                            <button type='submit' name='number' value='<?php echo $question['number']; ?>'>Add Choices</button>
                        </form>
                        <?php endif; ?>
                        <form action="removeQuestion.php" Method='GET'>
                            <input type='hidden' name='form' value='sampleonboardingappointment'/>
                            <button class="removeButton" type='submit' name='number' value='<?php echo $question['number']; ?>'>Remove</button>
                        </form>
                    </div>
                    <?php endforeach ?>
                </div>
            </div>
        </main>
    </body> 
</html>