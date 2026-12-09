<?php
session_start();
require_once __DIR__ . '/../resident/auth.php';

if (
    !isset($_SESSION['user_id']) ||
    (int)$_SESSION['user_id'] <= 0 ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'resident'
) {
    header("Location: ../index.php");
    exit();
}

if (!empty($_SESSION['must_change_password'])) {
    header("Location: ../resident/change_password.php");
    exit();
}

require_once "../dbconn.php";
require_once "../classes/applicant.php";
require_once "../classes/program_manager.php";
require_once "../classes/resident.php";
require_once "../classes/resident_profile.php";
require_once "../classes/notification.php";

$applicantManager = new Applicant($pdo);
$residentManager = new Resident($pdo);
$programManager = new ProgramManager($pdo);
$activePrograms = $programManager->fetch_active_programs();
$userId = (int)$_SESSION['user_id'];
$appliedProgramsStmt = $pdo->prepare("SELECT aid_type FROM application WHERE user_id = :user_id");
$appliedProgramsStmt->execute([':user_id' => $userId]);
$appliedProgramNames = $appliedProgramsStmt->fetchAll(PDO::FETCH_COLUMN);
$appliedProgramLookup = array_fill_keys($appliedProgramNames, true);
$row = $applicantManager->fetch_profile_data($userId);
if (!$row) {
    http_response_code(400);
    exit("Please complete your resident profile before applying.");
}

$eligibilityDate = ResidentProfile::aid_eligibility_date($row['move_in_date'] ?? null);
$isPermanentResident = ($row['residency_type'] ?? '') === 'Permanent Resident';
$isAidEligible = $isPermanentResident || ($eligibilityDate !== null && $eligibilityDate <= new DateTimeImmutable('today'));
$uploadError = null;
$profileValues = $row;
$requestedProgram = is_string($_GET['program'] ?? null) ? trim($_GET['program']) : '';
$aidType = ($requestedProgram !== '' && !isset($appliedProgramLookup[$requestedProgram]) && $programManager->is_active_program($requestedProgram)) ? $requestedProgram : '';
$selectedRequirements = [];
$alreadyApplied = false;
$duplicateMessage = '';


if (isset($_POST['apply_btn']) && $isAidEligible) {
    $profilePost = $_POST;
    foreach (['birthdate', 'housenumber', 'street', 'barangay', 'city', 'province', 'zipcode'] as $lockedField) {
        $profilePost[$lockedField] = (string)($row[$lockedField] ?? '');
    }
    // Home ownership and landlord details are kept by barangay staff.
    foreach (['residency_type', 'move_in_date', 'tenure_status', 'landlord_name', 'landlord_contact'] as $lockedField) {
        $profilePost[$lockedField] = (string)($row[$lockedField] ?? '');
    }
    $profileResult = ResidentProfile::from_post($profilePost, true);
    $profileValues = array_merge($profilePost, $profileResult['data']);
    $aidType = is_string($_POST['aid_type'] ?? null) ? trim($_POST['aid_type']) : '';
    $uploadedFiles = [];
    $uploadError = $profileResult['error'];

    if ($uploadError === null && $aidType !== '') {
        $duplicateCheck = $pdo->prepare("SELECT COUNT(*) FROM application WHERE user_id = :user_id AND aid_type = :aid_type");
        $duplicateCheck->execute([':user_id' => $userId, ':aid_type' => $aidType]);
        $alreadyApplied = (int)$duplicateCheck->fetchColumn() > 0;
        if ($alreadyApplied) {
            $uploadError = "You have already applied for this program. You cannot submit another application for the same program.";
        }
    }

    if ($uploadError === null && !$programManager->is_active_program($aidType)) {
        $uploadError = "Select an active assistance program.";
    }
    if ($uploadError === null) {
        $selectedRequirements = $programManager->fetch_requirements_for_program($aidType);
        if (count($selectedRequirements) === 0) {
            $uploadError = "The selected program has no document requirements configured. Please contact the barangay office.";
        }
    }
    if ($uploadError === null && $profileResult['data']['education'] === '') {
        $uploadError = "Select the highest educational attainment.";
    } elseif ($uploadError === null && $profileResult['data']['birthplace'] === '') {
        $uploadError = "Enter the place of birth.";
    } elseif ($uploadError === null && $profileResult['data']['occupation'] === '') {
        $uploadError = "Enter the occupation.";
    }

    $documentsUpload = $_FILES['documents'] ?? null;
    if ($uploadError === null && (
        !is_array($documentsUpload) ||
        !isset($documentsUpload['error'], $documentsUpload['name'], $documentsUpload['tmp_name'], $documentsUpload['size']) ||
        !is_array($documentsUpload['error']) ||
        !is_array($documentsUpload['name']) ||
        !is_array($documentsUpload['tmp_name']) ||
        !is_array($documentsUpload['size'])
    )) {
        $uploadError = "Please upload every document required by the selected program.";
    }

    if ($uploadError === null) {
        $allowedTypes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
        ];
        $finfo = new finfo(FILEINFO_MIME_TYPE);

        foreach ($selectedRequirements as $index => $requirement) {
            $error = $documentsUpload['error'][$index] ?? UPLOAD_ERR_NO_FILE;
            if ($error !== UPLOAD_ERR_OK) {
                $uploadError = "Please upload the required document: " . $requirement . ".";
                break;
            }

            $tmpName = $documentsUpload['tmp_name'][$index] ?? '';
            $fileSize = $documentsUpload['size'][$index] ?? 0;
            if (!is_string($tmpName) || !is_uploaded_file($tmpName) || !is_numeric($fileSize) || (int)$fileSize <= 0 || (int)$fileSize > 5 * 1024 * 1024) {
                $uploadError = $requirement . " must be a valid file no larger than 5 MB.";
                break;
            }

            $fileType = $finfo->file($tmpName);
            if (!isset($allowedTypes[$fileType])) {
                $uploadError = $requirement . " must be a JPEG, PNG, WebP, or PDF file.";
                break;
            }

            $fileData = file_get_contents($tmpName);
            if ($fileData === false) {
                $uploadError = "The required document could not be read: " . $requirement . ".";
                break;
            }

            $originalName = $documentsUpload['name'][$index] ?? '';
            if (!is_string($originalName)) {
                $uploadError = "Invalid filename for " . $requirement . ".";
                break;
            }
            $originalName = basename(str_replace('\\', '/', $originalName));
            $originalName = preg_replace('/[\x00-\x1F\x7F]/', '', $originalName);
            $originalName = substr(trim($originalName), 0, 255);
            if ($originalName === '') {
                $originalName = 'document.' . $allowedTypes[$fileType];
            }

            $uploadedFiles[] = [
                'requirement_label' => $requirement,
                'original_name' => $originalName,
                'mime_type' => $fileType,
                'file_data' => $fileData,
            ];
        }
    }

    if ($uploadError === null && count($uploadedFiles) > 0) {
        $profile = $profileResult['data'];
        $profile['email'] = $row['account_email'];
        $pdo->beginTransaction();
        try {
            $residentManager->update_profile($userId, $profile);
            $applicantManager->insert_data(
                $profile['firstname'], $profile['middlename'], $profile['lastname'], $profile['suffix'],
                $profile['contact'], $row['account_email'], $profile['gender'], $profile['civilstatus'],
                $profile['education'], $profile['soloparent'], $profile['children'], $profile['member'],
                $profile['program'], $profile['dependent'], $profile['relationship'],
                $profile['housenumber'], $profile['street'], $profile['barangay'], $profile['city'],
                $profile['province'], $profile['zipcode'], $profile['birthplace'], $profile['occupation'],
                $profile['school'], $profile['yearlevel'], $profile['course'], $profile['benefits'],
                $profile['enrolled'], $profile['attained'], $profile['senior'], $profile['issues'],
                $aidType, $row['resident_id'], $userId, $uploadedFiles
            );
            $pdo->commit();
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        $applicantName = trim($profile['firstname'] . ' ' . $profile['lastname']);
        Notification::toRole($pdo, 'worker', 'New application: ' . $aidType, $applicantName . ' submitted a new application for assessment.', 'worker/manage_applications.php', 'Application');
        Notification::toUser($pdo, $userId, 'Application submitted', 'Your ' . $aidType . ' application was received. Barangay staff will review your documents.', 'resident/index.php', 'Application');

        header("Location: ../resident/index.php");
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Apply for Financial Aid</title>
    <link rel="stylesheet" href="../theme.css?v=<?= (int)filemtime(__DIR__ . '/../theme.css') ?>">
    <link rel="stylesheet" href="application_style.css?v=<?= (int)filemtime(__DIR__ . '/application_style.css') ?>">
</head>
<body>
<div class="dashboard">
<?php $residentBase = '../resident/'; $activePage = 'application'; require __DIR__ . '/../resident/sidebar.php'; ?>
<main class="main-content application-page">
    <div class="topbar">
        <div>
            <h2>Apply for Financial Aid</h2>
            <p class="page-subtitle">Confirm your details, choose a program and upload its required documents. You will get a reference number after you submit.</p>
        </div>
    </div>

    <?php if ($uploadError !== null): ?>
        <p class="ui-alert ui-alert-error" role="alert"><?= htmlspecialchars($uploadError, ENT_QUOTES, 'UTF-8') ?></p>
    <?php elseif ($requestedProgram !== '' && isset($appliedProgramLookup[$requestedProgram])): ?>
        <p class="ui-alert ui-alert-warning" role="status">You have already applied for <?= htmlspecialchars($requestedProgram, ENT_QUOTES, 'UTF-8') ?>. You cannot apply for the same program twice.</p>
    <?php endif; ?>

    <?php if (!$isAidEligible): ?>
        <p class="ui-alert ui-alert-warning" role="status">
            <?php if ($eligibilityDate === null): ?>
                Your move-in date is not recorded. Contact the barangay office to update your resident record before applying.
            <?php else: ?>
                Your account is under residency assessment. You can apply for aid after six months, on <?= htmlspecialchars($eligibilityDate->format('F j, Y'), ENT_QUOTES, 'UTF-8') ?>.
            <?php endif; ?>
        </p>
    <?php else: ?>
        <p class="ui-alert ui-alert-success">
            You meet the six-month residency requirement and are eligible to apply for aid.
        </p>
    <?php endif; ?>

    <form class="resident-form-card" method="post" enctype="multipart/form-data">
        <p class="application-help">
            Signed in as <?= htmlspecialchars($row['account_email'] ?? '', ENT_QUOTES, 'UTF-8') ?>.
            Fill in your education, health and family details below. They are used to assess this application.
        </p>

        <?php $requireAidProfileFields = true; ?>
        <?php $lockResidentProfileFields = true; ?>
        <?php require "resident_profile_fields.php"; ?>

        <section class="application-form-section" aria-labelledby="aid-heading">
            <h4 id="aid-heading">Financial Assistance Application</h4>
            <div class="application-fields-grid">
                <label class="application-full">Assistance program *
                    <select class="form-control" id="aidTypeSelect" name="aid_type" required>
                        <option value="">Select an active assistance program</option>
                        <?php foreach ($activePrograms as $activeProgram): ?>
                            <option value="<?= htmlspecialchars($activeProgram['program_name'], ENT_QUOTES, 'UTF-8') ?>" data-requirements="<?= htmlspecialchars(json_encode(array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)$activeProgram['description']))))), ENT_QUOTES, 'UTF-8') ?>" <?= $aidType === $activeProgram['program_name'] ? 'selected' : '' ?> <?= isset($appliedProgramLookup[$activeProgram['program_name']]) ? 'disabled' : '' ?>>
                                <?= htmlspecialchars($activeProgram['program_name'], ENT_QUOTES, 'UTF-8') ?><?= isset($appliedProgramLookup[$activeProgram['program_name']]) ? ' (Already applied)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <?php if (empty($activePrograms)): ?>
                    <p class="no-program-message application-full" role="status">There are no active assistance programs available right now.</p>
                <?php endif; ?>
                <div class="application-full" id="requiredDocumentsContainer">
                    <strong>Required documents</strong>
                    <p class="application-help">Select a program to see its required documents. Upload JPEG, PNG, WebP, or PDF files, up to 5 MB each.</p>
                    <div id="requiredDocumentInputs"><p class="application-help">Choose an assistance program first.</p></div>
                </div>
            </div>
        </section>

        <div class="form-actions">
            <a class="ui-btn ui-btn-outline" href="../resident/index.php">Cancel</a>
            <button class="ui-btn" type="submit" name="apply_btn" <?= empty($activePrograms) || !$isAidEligible ? 'disabled' : '' ?>>Submit Application</button>
        </div>
    </form>
</main>
</div>
<script>
(function () {
    const select = document.getElementById('aidTypeSelect');
    const container = document.getElementById('requiredDocumentInputs');
    if (!select || !container) return;

    function renderRequirements() {
        container.replaceChildren();
        const option = select.options[select.selectedIndex];
        let requirements = [];
        try { requirements = JSON.parse(option?.dataset.requirements || '[]'); } catch (error) { requirements = []; }
        if (!requirements.length) {
            const message = document.createElement('p');
            message.className = 'application-help';
            message.textContent = select.value ? 'No document requirements have been configured for this program.' : 'Choose an assistance program first.';
            container.appendChild(message);
            return;
        }
        requirements.forEach((requirement, index) => {
            const label = document.createElement('label');
            label.className = 'application-full';
            label.style.display = 'block';
            label.style.marginTop = '12px';
            label.textContent = requirement + ' *';
            const input = document.createElement('input');
            input.className = 'application-file';
            input.type = 'file';
            input.name = 'documents[' + index + ']';
            input.accept = '.jpg,.jpeg,.png,.webp,.pdf';
            input.required = true;
            label.appendChild(input);
            container.appendChild(label);
        });
    }
    select.addEventListener('change', renderRequirements);
    renderRequirements();
})();
</script>
</body>
</html>
