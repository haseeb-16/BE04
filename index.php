<?php

// 1. START SESSION

session_start();

$_SESSION["user_name"] = $_SESSION["user_name"] ?? "Haseeb";

if (!isset($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$errors = [];
$message = $_SESSION["flash_message"] ?? "";

unset($_SESSION["flash_message"]);

// 2. FILE LOCATION

$file = __DIR__ . "/data/tasks.json";

// 3. HELPER FUNCTIONS

// Safely display HTML
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

// Read tasks from JSON file
function loadTasks($file) {

    // Create JSON file if it does not exist
    if (!file_exists($file)) {

        if (file_put_contents($file, "[]", LOCK_EX) === false) {
            return null;
        }
    }

    // Read file contents
    $json = file_get_contents($file);

    if ($json === false) {
        return null;
    }

    // Convert JSON into PHP array
    $tasks = json_decode($json, true);

    // Handle invalid JSON
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($tasks)) {
        return null;
    }

    return $tasks;
}

// Save tasks into JSON file
function saveTasks($file, $tasks) {

    $json = json_encode(
        $tasks,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
    );

    if ($json === false) {
        return false;
    }

    return file_put_contents($file, $json, LOCK_EX) !== false;
}

// Find a task using its ID
function findTask($tasks, $id) {

    foreach ($tasks as $task) {

        if (($task["id"] ?? "") === $id) {
            return $task;
        }
    }

    return null;
}

// Redirect after processing
function redirect() {
    header("Location: index.php");
    exit;
}

// 4. HANDLE FORM SUBMISSIONS

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Verify CSRF token
    $submittedToken = $_POST["csrf_token"] ?? "";

    if (
        !is_string($submittedToken) ||
        !hash_equals($_SESSION["csrf_token"], $submittedToken)
    ) {
        $_SESSION["flash_message"] = "Invalid request. Please try again.";
        redirect();
    }

    $tasks = loadTasks($file);

    // Do not overwrite invalid or unreadable JSON
    if ($tasks === null) {
        $_SESSION["flash_message"] =
            "Unable to read tasks.json. Please check the file.";
        redirect();
    }

    $action = $_POST["action"] ?? "";

    // ADD TASK

    if ($action === "add" || $action === "update") {

        $title = trim($_POST["title"] ?? "");
        $description = trim($_POST["description"] ?? "");
        $dueDate = trim($_POST["due_date"] ?? "");
        $priority = $_POST["priority"] ?? "";

        // Required field validation
        if ($title === "") {
            $errors[] = "Task title is required.";
        }

        if ($description === "") {
            $errors[] = "Task description is required.";
        }

        // Date validation
        $dateObject = DateTime::createFromFormat("!Y-m-d", $dueDate);

        if (
            !$dateObject ||
            $dateObject->format("Y-m-d") !== $dueDate
        ) {
            $errors[] = "Please enter a valid due date.";
        }

        // Priority validation
        $allowedPriorities = ["Low", "Medium", "High"];

        if (!in_array($priority, $allowedPriorities, true)) {
            $errors[] = "Please select a valid priority.";
        }

        // UPDATE EXISTING TASK

        if ($action === "update") {

            $id = $_POST["id"] ?? "";

            if (!is_string($id) || findTask($tasks, $id) === null) {
                $errors[] = "Task not found.";
            }
        }

        // SAVE IF NO ERRORS

        if (empty($errors)) {

            if ($action === "add") {

                $tasks[] = [
                    "id" => bin2hex(random_bytes(8)),
                    "title" => $title,
                    "description" => $description,
                    "due_date" => $dueDate,
                    "priority" => $priority,
                    "status" => "Pending",
                    "created_at" => date("Y-m-d H:i:s")
                ];

                $message = "Task created successfully!";

            } else {

                $id = $_POST["id"];

                foreach ($tasks as &$task) {

                    if ($task["id"] === $id) {

                        $task["title"] = $title;
                        $task["description"] = $description;
                        $task["due_date"] = $dueDate;
                        $task["priority"] = $priority;

                        break;
                    }
                }

                unset($task);

                $message = "Task updated successfully!";
            }

            if (saveTasks($file, $tasks)) {
                $_SESSION["flash_message"] = $message;
            } else {
                $_SESSION["flash_message"] = "Unable to save tasks.";
            }

            redirect();
        }
    }

    // DELETE TASK

    elseif ($action === "delete") {

        $id = $_POST["id"] ?? "";

        $originalCount = count($tasks);

        $tasks = array_values(array_filter(
            $tasks,
            fn($task) => ($task["id"] ?? "") !== $id
        ));

        if (count($tasks) < $originalCount) {

            if (saveTasks($file, $tasks)) {
                $_SESSION["flash_message"] = "Task deleted successfully!";
            } else {
                $_SESSION["flash_message"] = "Unable to delete task.";
            }

        } else {
            $_SESSION["flash_message"] = "Task not found.";
        }

        redirect();
    }

    // MARK TASK COMPLETED / PENDING

    elseif ($action === "toggle") {

        $id = $_POST["id"] ?? "";
        $found = false;

        foreach ($tasks as &$task) {

            if (($task["id"] ?? "") === $id) {

                $task["status"] =
                    ($task["status"] === "Completed")
                    ? "Pending"
                    : "Completed";

                $found = true;
                break;
            }
        }

        unset($task);

        if ($found) {

            if (saveTasks($file, $tasks)) {
                $_SESSION["flash_message"] = "Task status updated!";
            } else {
                $_SESSION["flash_message"] = "Unable to update task.";
            }

        } else {
            $_SESSION["flash_message"] = "Task not found.";
        }

        redirect();
    }
}

// 5. LOAD TASKS FOR DISPLAY

$tasks = loadTasks($file);

if ($tasks === null) {
    $errors[] = "The JSON file is invalid or cannot be read. Fix tasks.json before modifying tasks.";
    $tasks = [];
}

// 6. TASK SUMMARY

$totalTasks = count($tasks);

$completedTasks = 0;

foreach ($tasks as $task) {

    if (($task["status"] ?? "") === "Completed") {
        $completedTasks++;
    }
}

$pendingTasks = $totalTasks - $completedTasks;

// 7. EDIT MODE

$editingTask = null;

$editId = $_GET["edit"] ?? "";

if ($editId !== "") {
    $editingTask = findTask($tasks, $editId);

    if ($editingTask === null) {
        $errors[] = "The selected task was not found.";
    }
}

// 8. SORT TASKS BY DUE DATE

usort($tasks, function ($a, $b) {
    return strtotime($a["due_date"]) <=> strtotime($b["due_date"]);
});

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Task Manager | FlowDesk</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>

<div class="container">

    <header>
        <h1>FlowDesk Task Manager</h1>
        <p>
            Welcome,
            <strong><?= e($_SESSION["user_name"]) ?></strong>
        </p>
        <p class="date">
            <?= date("l, F j, Y") ?>
        </p>
    </header>

    <!--     FLASH MESSAGE -->

    <?php if ($message !== ""): ?>
        <div class="success">
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <!-- ERROR MESSAGES -->

    <?php if (!empty($errors)): ?>
        <div class="error">
            <strong>Please fix the following:</strong>
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= e($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <!-- TASK SUMMARY -->

    <section class="summary">
        <div class="summary-card">
            <h3>Total Tasks</h3>
            <p><?= $totalTasks ?></p>
        </div>
        <div class="summary-card completed">
            <h3>Completed</h3>
            <p><?= $completedTasks ?></p>
        </div>
        <div class="summary-card pending">
            <h3>Pending</h3>
            <p><?= $pendingTasks ?></p>
        </div>
    </section>

    <!-- CREATE / EDIT TASK FORM -->

    <section class="form-section">
        <h2>
            <?= $editingTask ? "Edit Task" : "Create New Task" ?>
        </h2>
        <form action="index.php" method="POST">
            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION["csrf_token"]) ?>"
            >
            <input
                type="hidden"
                name="action"
                value="<?= $editingTask ? "update" : "add" ?>"
            >
            <?php if ($editingTask): ?>
                <input
                    type="hidden"
                    name="id"
                    value="<?= e($editingTask["id"]) ?>"
                >
            <?php endif; ?>
            <label for="title">Task Title</label>
            <input
                type="text"
                id="title"
                name="title"
                placeholder="Enter task title"
                maxlength="100"
                value="<?= e($editingTask["title"] ?? "") ?>"
                required
            >
            <label for="description">Description</label>
            <textarea
                id="description"
                name="description"
                placeholder="Describe your task"
                maxlength="1000"
                required
            ><?= e($editingTask["description"] ?? "") ?></textarea>
            <label for="due_date">Due Date</label>
            <input
                type="date"
                id="due_date"
                name="due_date"
                value="<?= e($editingTask["due_date"] ?? "") ?>"
                required
            >
            <label for="priority">Priority</label>
            <select id="priority" name="priority" required>
                <option value="">Select Priority</option>
                <?php foreach (["Low", "Medium", "High"] as $level): ?>
                    <option
                        value="<?= e($level) ?>"
                        <?= ($editingTask["priority"] ?? "") === $level ? "selected" : "" ?>
                    >
                        <?= e($level) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit">
                <?= $editingTask ? "Update Task" : "Add Task" ?>
            </button>
            <?php if ($editingTask): ?>
                <a class="cancel" href="index.php">Cancel Editing</a>
            <?php endif; ?>
        </form>

    </section>


    <!-- DISPLAY ALL TASKS -->

    <section class="tasks-section">
        <h2>All Tasks</h2>
        <?php if (empty($tasks)): ?>
            <p class="empty">No tasks available. Create your first task!</p>
        <?php else: ?>
            <?php foreach ($tasks as $task): ?>
                <article class="task-card">
                    <div class="task-header">
                        <h3><?= e($task["title"]) ?></h3>
                        <span class="status <?= strtolower(e($task["status"])) ?>">
                            <?= e($task["status"]) ?>
                        </span>
                    </div>
                    <p><?= nl2br(e($task["description"])) ?></p>
                    <div class="task-details">
                        <span>
                            <strong>Due:</strong>
                            <?= e(date("d M Y", strtotime($task["due_date"]))) ?>
                        </span>
                        <span>
                            <strong>Priority:</strong>
                            <?= e($task["priority"]) ?>
                        </span>
                    </div>
                    <div class="task-actions">

                        <!-- EDIT -->

                        <a
                            class="edit"
                            href="index.php?edit=<?= urlencode($task["id"]) ?>" >
                            Edit
                        </a>


                        <!-- COMPLETE / PENDING -->

                        <form action="index.php" method="POST">
                            <input type="hidden" name="csrf_token"
                                value="<?= e($_SESSION["csrf_token"]) ?>">
                            <input type="hidden" name="action" value="toggle">
                            <input type="hidden" name="id"
                                value="<?= e($task["id"]) ?>">
                            <button type="submit" class="complete">
                                <?= $task["status"] === "Completed"
                                    ? "Mark Pending"
                                    : "Complete" ?>
                            </button>

                        </form>


                        <!-- DELETE -->

                        <form
                            action="index.php"
                            method="POST"
                            onsubmit="return confirm('Are you sure you want to delete this task?');">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_token"]) ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= e($task["id"]) ?>">
                            <button type="submit" class="delete">
                                Delete
                            </button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>
    <footer>
        &copy; <?= date("Y") ?> FlowDesk Task Manager
    </footer>
</div>
</body>
</html>
