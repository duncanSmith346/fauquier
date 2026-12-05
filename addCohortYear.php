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
    $valid = true;
    include_once('database/dbApplication.php');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $year = $_POST['year'];
        $applicationOpen = $_POST['applicationOpen'];
        $applicationDeadline = $_POST['applicationDeadline'];
        if (isset($_POST['id'])) {
            $id = $_POST['id'];
        } else {
            $id = bin2hex(random_bytes(16));
        }
        if ($applicationDeadline < $applicationOpen) $valid = false;
        if (checkYearOverlap($applicationOpen, $applicationDeadline, $id) !== NULL) $valid = false;
        if (checkNameOverlap($year, $id) !== NULL) $valid = false;
        if ($valid) {
            $success = addCohortYear($year, $applicationOpen, $applicationDeadline, $id);
            if ($success) {
                header("Location: viewCohortYear.php");
                exit;
            }
        }
        
    } else if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        if (isset($_GET['id'])) {
            $id = $_GET['id'];    
            $cohortyear = getCohortYear($id);
            $year = $cohortyear['year'];
            $applicationOpen = $cohortyear['applicationOpen'];
            $applicationDeadline = $cohortyear['applicationDeadline'];
        }
    }
?>

<!DOCTYPE html>
<html>
    <head>
        <?php require('universal.inc'); ?>
        <title>Add Cohort Year - Leadership Fauquier</title>
    </head>
    <body>
        <h1>Add Cohort Year</h1>
        <main>
            <div class="question-container">
                <form action='addCohortYear.php' method='POST'>
                    <?php
                        if (!$valid) {
                            echo '<span class="error">The dates are out of order or the new cohort year overlaps with an existing cohort year.</span>';
                        }
                    ?>
                    <br>
                    <?php if ($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['id'])):?>
                        <label for="year">Year:</label>
                        <input type="text" id="year" name="year"  value='<?php echo $year; ?>'required/>
                        <label for="applicationOpen">Application Opens:</label>
                        <input type='date' id='applicationOpen' name='applicationOpen' value='<?php echo $applicationOpen; ?>' required/>
                        <label for='applicationDeadline'>Application Deadline:</label>
                        <input type='date' id='applicationDeadline' name='applicationDeadline' value='<?php echo $applicationDeadline; ?>' required/>
                        <button type='submit' id='id' name='id' value='<?php echo $id; ?>'>Add Cohort Year</button>
                    <?php else:?>
                        <label for="year">Year:</label>
                        <input type="text" id="year" name="year" required/>
                        <label for="applicationOpen">Application Opens:</label>
                        <input type='date' id='applicationOpen' name='applicationOpen' required/>
                        <label for='applicationDeadline'>Application Deadline:</label>
                        <input type='date' id='applicationDeadline' name='applicationDeadline' required/>
                        <button type='submit'>Add Cohort Year</button>
                    <?php endif;?>
                </form>
            </div>
        </main>
    </body>
</html>