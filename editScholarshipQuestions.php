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
        <title>Edit Scholarship Questions - Leadership Fauquier</title>
    </head>
    <body>
        <h1>Edit Scholarship</h1>
        <main class='dashboard'>
            <div class="forms_dashboard">
                <div class="navigation">
                    <a style="text-align:center;" href="addQuestion.php?form=samplescholarshi" class='navigation_button'> Add Question</a>
                    <a style="text-align:center;" href='index.php' class='navigation_button'> Home</a>
                    <a style="text-align:center;" href="forms.php" class="navigation_button"> Forms</a>
                    <a style="text-align:center;" href="index.php" class="navigation_button"> Committee Members</a>
                    <a style="text-align:center;" href="personSearch.php" class="navigation_button"> Person Search</a>
                    <a style="text-align:center;" href="logout.php" class="navigation_button"> Log out</a>
                </div>
                <div class='question_list'>
                    <?php
                        $questions = getQuestions('samplescholarshi');
                        foreach($questions as $question):
                    ?>
                    <div class='question_card'>
                        <?php
                        echo $question['number'];
                        echo ". ";
                        echo $question['question'];
                        echo " -- ";
                        echo $question['type'];
                        if ($question['type'] === "multipleChoice" || 
                            $question['type'] === "checkbox" || 
                            $question['type'] === "disappearingMultipleChoice" ||
                            $question['type'] === 'link'):
                        ?>
                        <?php if ($question['type'] !== 'link') : ?>
                        <p>Possible answers include:</p>
                        <?php endif; ?>
                        <ul>
                            <?php
                            $answers = getAnswers($question['number'],'samplescholarshi');
                            foreach($answers as $answer):
                            ?>
                            <li>
                                <a class='remove_answer_link' href='removeAnswer.php?question=<?php echo $answer['number']; ?>
                                &answer=<?php echo $answer['answer']; ?>
                                &form=samplescholarshi'>
                                    <?php echo $answer['answer'] ?>
                                </a>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                        <form action="addAnswer.php" Method='GET'>
                            <input type='hidden' name='form' value='samplescholarshi'/>
                            <?php if ($question['type'] === 'link'): ?>
                            <button type='submit' name='number' value='<?php echo $question['number']; ?>'>Swap Answer</button>
                            <?php else: ?>
                            <button type='submit' name='number' value='<?php echo $question['number']; ?>'>Add Choices</button>
                            <?php endif; ?>
                        </form>
                        <?php endif; ?>
                        <form action="removeQuestion.php" Method='GET'>
                            <input type='hidden' name='form' value='samplescholarshi'/>
                            <button class="removeButton" type='submit' name='number' value='<?php echo $question['number']; ?>'>Remove</button>
                        </form>
                    </div>
                    <?php endforeach ?>
                </div>
            </div>
        </main>
    </body>
</html>