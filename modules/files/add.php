
<?php
require_once __DIR__ . "/../../auth/check_auth.php";
require_once __DIR__ . "/../../config/database.php";

$message = "";
$messageType = "";

$allowedTypes = [
    "pdf"  => ["application/pdf"],
    "doc"  => ["application/msword"],
    "docx" => ["application/vnd.openxmlformats-officedocument.wordprocessingml.document"],
    "xls"  => ["application/vnd.ms-excel"],
    "xlsx" => ["application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"],
    "csv"  => ["text/plain", "text/csv", "application/csv", "application/vnd.ms-excel"],
    "png"  => ["image/png"],
    "jpg"  => ["image/jpeg"],
    "jpeg" => ["image/jpeg"]
];

$maxSize = 10 * 1024 * 1024;

function uploadErrorMessage($code) {
    $errors = [
        UPLOAD_ERR_INI_SIZE => "File exceeds PHP upload limit.",
        UPLOAD_ERR_FORM_SIZE => "File exceeds form upload limit.",
        UPLOAD_ERR_PARTIAL => "File was partially uploaded.",
        UPLOAD_ERR_NO_FILE => "No file selected.",
        UPLOAD_ERR_NO_TMP_DIR => "Temporary folder is missing.",
        UPLOAD_ERR_CANT_WRITE => "Failed to write file to disk.",
        UPLOAD_ERR_EXTENSION => "A PHP extension stopped the upload."
    ];

    return $errors[$code] ?? "Unknown upload error.";
}

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $file_number = trim($_POST["file_number"] ?? "");
    $subject = trim($_POST["subject"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $department_id = (int)($_POST["department_id"] ?? 0);
    $created_by = (int)$_SESSION["user_id"];

    if ($file_number === "" || $subject === "" || $department_id <= 0) {

        $message = "Please fill all required fields.";
        $messageType = "error";

    } else {

        try {

            // Register main file
            $stmt = $conn->prepare(
                "INSERT INTO files
                (file_number, subject, description, current_department_id, created_by)
                VALUES (?, ?, ?, ?, ?)"
            );

            $stmt->bind_param(
                "sssii",
                $file_number,
                $subject,
                $description,
                $department_id,
                $created_by
            );

            $stmt->execute();
            $file_id = $conn->insert_id;
            $stmt->close();

            $uploadedCount = 0;
            $uploadErrors = [];

            // Upload supporting documents
            if (isset($_FILES["documents"])) {

                $storagePath = "C:/xampp/private_uploads/file_attachments/";

                if (!is_dir($storagePath)) {
                    throw new Exception("Storage folder does not exist: " . $storagePath);
                }

                if (!is_writable($storagePath)) {
                    throw new Exception("Storage folder is not writable.");
                }

                if (!class_exists("finfo")) {
                    throw new Exception("PHP Fileinfo extension is not enabled.");
                }

                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $totalFiles = count($_FILES["documents"]["name"]);

                for ($key = 0; $key < $totalFiles; $key++) {

                    $originalName = $_FILES["documents"]["name"][$key];
                    $tempPath = $_FILES["documents"]["tmp_name"][$key];
                    $error = $_FILES["documents"]["error"][$key];
                    $fileSize = (int)$_FILES["documents"]["size"][$key];

                    if ($error === UPLOAD_ERR_NO_FILE) {
                        continue;
                    }

                    if ($error !== UPLOAD_ERR_OK) {
                        $uploadErrors[] = $originalName . ": " . uploadErrorMessage($error);
                        continue;
                    }

                    if (!is_uploaded_file($tempPath)) {
                        $uploadErrors[] = $originalName . ": Invalid upload.";
                        continue;
                    }

                    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

                    if (!isset($allowedTypes[$extension])) {
                        $uploadErrors[] = $originalName . ": File type not allowed.";
                        continue;
                    }

                    if ($fileSize <= 0 || $fileSize > $maxSize) {
                        $uploadErrors[] = $originalName . ": Maximum size is 10 MB.";
                        continue;
                    }

                    $mimeType = $finfo->file($tempPath);

                    if (
                        $mimeType === false ||
                        !in_array($mimeType, $allowedTypes[$extension], true)
                    ) {
                        $uploadErrors[] = $originalName . ": Invalid file content.";
                        continue;
                    }

                    $storedName = bin2hex(random_bytes(16)) . "." . $extension;
                    $destination = $storagePath . $storedName;

                    if (!move_uploaded_file($tempPath, $destination)) {
                        $uploadErrors[] = $originalName . ": Could not save document.";
                        continue;
                    }

                    try {

                        $attachmentStmt = $conn->prepare(
                            "INSERT INTO file_attachments
                            (file_id, original_name, stored_name, file_extension,
                            mime_type, file_size, uploaded_by)
                            VALUES (?, ?, ?, ?, ?, ?, ?)"
                        );

                        $attachmentStmt->bind_param(
                            "issssii",
                            $file_id,
                            $originalName,
                            $storedName,
                            $extension,
                            $mimeType,
                            $fileSize,
                            $created_by
                        );

                        $attachmentStmt->execute();
                        $attachmentStmt->close();

                        $uploadedCount++;

                    } catch (Throwable $attachmentError) {

                        if (file_exists($destination)) {
                            unlink($destination);
                        }

                        $uploadErrors[] = $originalName . ": Database error.";
                    }
                }
            }

            $message = "File registered successfully! File ID: " . $file_id;
            $message .= " | Documents uploaded: " . $uploadedCount;

            if (!empty($uploadErrors)) {

                $messageType = "warning";

                foreach ($uploadErrors as $uploadError) {
                    $message .= "\n" . $uploadError;
                }

            } else {
                $messageType = "success";
            }

        } catch (mysqli_sql_exception $error) {

            $message = "Database error: " . $error->getMessage();
            $messageType = "error";

        } catch (Throwable $error) {

            $message = "System error: " . $error->getMessage();
            $messageType = "error";
        }
    }
}

$departments = $conn->query(
    "SELECT id, department_name FROM departments ORDER BY department_name"
);
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Register New File | FileTrack</title>


        <link rel="stylesheet" href="/digital_file_tracking_system/assets/includes/header.css?v=38">

<link rel="stylesheet" href="/digital_file_tracking_system/assets/css/files/add.css?v=2">

</head>

<body class="ft-inner-page ft-add-file-page">
    <?php
$activePage = "tracking";
require_once __DIR__ . "/../../includes/header.php";
?>

<div class="container">

   

    <!-- PAGE TITLE -->

    <div class="page-heading">
        <h1>Register New File</h1>
        <p>Create a new company file record and upload supporting documents.</p>
    </div>

    <div class="content-grid">

        <!-- MAIN FORM -->

        <div class="form-card">

            <div class="card-heading">
                <h2>File Registration Form</h2>
                <p>Enter the required information to register a new file.</p>
            </div>

            <div class="form-body">

                <?php if ($message): ?>

                    <div class="message <?= e($messageType) ?>">
                        <?= e($message) ?>
                    </div>

                <?php endif; ?>

                <form method="POST" enctype="multipart/form-data" id="registrationForm">

                    <!-- SECTION 1 -->

                    <div class="form-section">

                        <div class="section-title">
                            <span class="section-number">01</span>
                            Basic File Information
                        </div>

                        <div class="form-grid">

                            <div class="form-group">

                                <label>
                                    File Number <span class="required">*</span>
                                </label>

                                <input
                                    type="text"
                                    name="file_number"
                                    placeholder="Example: SL-2026-003"
                                    value="<?= e($_POST["file_number"] ?? "") ?>"
                                    required
                                >

                                <span class="help-text">
                                    Enter a unique company file number.
                                </span>

                            </div>

                            <div class="form-group">

                                <label>
                                    File Subject <span class="required">*</span>
                                </label>

                                <input
                                    type="text"
                                    name="subject"
                                    placeholder="Enter file subject"
                                    value="<?= e($_POST["subject"] ?? "") ?>"
                                    required
                                >

                                <span class="help-text">
                                    Write a short title for this file.
                                </span>

                            </div>

                            <div class="form-group full">

                                <label>Description</label>

                                <textarea
                                    name="description"
                                    placeholder="Enter complete file details and description..."
                                ><?= e($_POST["description"] ?? "") ?></textarea>

                                <span class="help-text">
                                    Provide important information about this file.
                                </span>

                            </div>

                        </div>

                    </div>

                    <!-- SECTION 2 -->

                    <div class="form-section">

                        <div class="section-title">
                            <span class="section-number">02</span>
                            Division Assignment
                        </div>

                        <div class="form-group">

                            <label>
                                Select Division <span class="required">*</span>
                            </label>

                            <select name="department_id" required>

                                <option value="">Choose a Division</option>

                                <?php if ($departments): ?>

                                    <?php while ($dept = $departments->fetch_assoc()): ?>

                                        <option
                                            value="<?= (int)$dept["id"] ?>"
                                            <?= (int)($_POST["department_id"] ?? 0) === (int)$dept["id"] ? "selected" : "" ?>
                                        >
                                            <?= e($dept["department_name"]) ?>
                                        </option>

                                    <?php endwhile; ?>

                                <?php endif; ?>

                            </select>

                            <span class="help-text">
                                Select the department responsible for this file.
                            </span>

                        </div>

                    </div>

                    <!-- SECTION 3 -->

                    <div class="form-section">

                        <div class="section-title">
                            <span class="section-number">03</span>
                            Upload Supporting Documents
                        </div>

                        <div class="upload-area">

                            <div class="upload-icon">📁</div>

                            <div class="upload-title">
                                Upload File Documents
                            </div>

                            <div class="upload-description">
                                Select one or multiple documents from your computer.
                            </div>

                            <input
                                type="file"
                                name="documents[]"
                                id="documents"
                                multiple
                                accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.png,.jpg,.jpeg"
                            >

                            <div class="selected-files" id="selectedFiles">
                                No documents selected.
                            </div>

                        </div>

                        <span class="help-text">
                            Allowed: PDF, Word, Excel, CSV, PNG and JPG.
                            Maximum 10 MB per document.
                        </span>

                    </div>

                    <!-- BUTTONS -->

                    <div class="form-actions">

                        <button
                            type="reset"
                            class="btn btn-reset"
                            id="resetButton"
                        >
                            <span class="btn-icon">↻</span>
                            Reset Form
                        </button>

                        <button
                            type="submit"
                            class="btn btn-submit"
                            id="submitButton"
                        >
                            <span class="btn-icon">✓</span>
                            Register File
                            <span class="btn-icon">→</span>
                        </button>

                    </div>

                </form>

            </div>

        </div>

        <!-- SIDE COLUMN -->

        <div class="side-column">

            <div class="info-card">

                <div class="info-title">Registration Guide</div>

                <div class="info-item">
                    <div class="info-icon">01</div>
                    <div>
                        <strong>Enter File Details</strong>
                        <span>Provide file number, subject and description.</span>
                    </div>
                </div>

                <div class="info-item">
                    <div class="info-icon">02</div>
                    <div>
                        <strong>Select Department</strong>
                        <span>Choose the department responsible for the file.</span>
                    </div>
                </div>

                <div class="info-item">
                    <div class="info-icon">03</div>
                    <div>
                        <strong>Upload Documents</strong>
                        <span>Attach supporting documents if required.</span>
                    </div>
                </div>

                <div class="info-item">
                    <div class="info-icon">04</div>
                    <div>
                        <strong>Register File</strong>
                        <span>Submit the form to save the file record.</span>
                    </div>
                </div>

            </div>

            <div class="info-card">

                <div class="info-title">Upload Information</div>

                <div class="info-item">
                    <div class="info-icon">PDF</div>
                    <div>
                        <strong>PDF Documents</strong>
                        <span>Official reports and scanned documents.</span>
                    </div>
                </div>

                <div class="info-item">
                    <div class="info-icon">DOC</div>
                    <div>
                        <strong>Word Documents</strong>
                        <span>DOC and DOCX formats supported.</span>
                    </div>
                </div>

                <div class="info-item">
                    <div class="info-icon">XLS</div>
                    <div>
                        <strong>Excel & CSV</strong>
                        <span>Spreadsheet files are supported.</span>
                    </div>
                </div>

                <div class="info-item">
                    <div class="info-icon">IMG</div>
                    <div>
                        <strong>Images</strong>
                        <span>PNG and JPG formats supported.</span>
                    </div>
                </div>

            </div>

            <div class="security-box">

                <strong>🔒 Document Security</strong>

                <p>
                    Uploaded documents are stored in the configured private
                    storage folder. Only upload authorized company documents
                    for this demonstration system.
                </p>

            </div>

        </div>

    </div>

    <div class="footer">
        Digital File Tracking System | Corporate File Management
    </div>

</div>

<script>

const fileInput = document.getElementById("documents");
const selectedFiles = document.getElementById("selectedFiles");
const registrationForm = document.getElementById("registrationForm");
const submitButton = document.getElementById("submitButton");
const resetButton = document.getElementById("resetButton");

// Show selected document names and sizes
fileInput.addEventListener("change", function () {

    if (this.files.length === 0) {
        selectedFiles.textContent = "No documents selected.";
        return;
    }

    selectedFiles.replaceChildren();

    for (let i = 0; i < this.files.length; i++) {

        const sizeMB = (this.files[i].size / (1024 * 1024)).toFixed(2);

        const fileLine = document.createElement("div");

        fileLine.textContent =
            (i + 1) + ". " + this.files[i].name +
            " (" + sizeMB + " MB)";

        selectedFiles.appendChild(fileLine);
    }

});

// Reset file preview
resetButton.addEventListener("click", function () {

    selectedFiles.textContent = "No documents selected.";

});

// Submit animation
registrationForm.addEventListener("submit", function () {

    if (!registrationForm.checkValidity()) {
        return;
    }

    submitButton.classList.add("loading");

    submitButton.innerHTML = `
        <span class="spinner"></span>
        Registering File...
    `;

});

</script>

</body>
</html>

<?php
$conn->close();
?>


