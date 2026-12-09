<?php
session_start();
require_once __DIR__ . '/auth.php';

if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'worker'
) {
    header("Location: ../index.php");
    exit();
}

require_once "../dbconn.php";
require_once "../classes/resident.php";
require_once "../classes/applicant.php";
require_once "../classes/program_manager.php";
require_once "../classes/resident_profile.php";
require_once "../classes/resident_document.php";

$residentManager = new Resident($pdo);
$applicantManager = new Applicant($pdo);
$programManager = new ProgramManager($pdo);
$activePrograms = $programManager->fetch_active_programs();
$escape = function ($value) {
    return htmlspecialchars(is_scalar($value ?? null) ? (string)$value : '', ENT_QUOTES, 'UTF-8');
};
$search = trim((string)($_GET['q'] ?? ''));
$flash = $_SESSION['resident_flash'] ?? '';
unset($_SESSION['resident_flash']);
$error = '';
$duplicates = [];
$createApplication = ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['create_application'] ?? '') === '1');
$residentId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT);
$isEditing = $residentId !== false && $residentId !== null && $residentId > 0;
$resident = $isEditing ? $residentManager->find_resident($residentId) : null;

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'set_account_status'
) {
    $targetResidentId = filter_var($_POST['resident_id'] ?? null, FILTER_VALIDATE_INT);
    $accountStatus = $_POST['account_status'] ?? '';

    if (
        !$targetResidentId ||
        $targetResidentId <= 0 ||
        !in_array($accountStatus, ['Active', 'Inactive'], true)
    ) {
        $_SESSION['resident_flash'] = 'Invalid resident account status request.';
    } elseif ($residentManager->set_resident_account_status($targetResidentId, $accountStatus)) {
        $_SESSION['resident_flash'] = $accountStatus === 'Inactive'
            ? 'Resident account deactivated. Application and aid history were kept.'
            : 'Resident account reactivated.';
    } else {
        $_SESSION['resident_flash'] = 'No linked resident account was updated.';
    }

    $redirect = 'resident_management.php';
    $postedSearch = trim(is_string($_POST['q'] ?? null) ? $_POST['q'] : '');
    if ($postedSearch !== '') {
        $redirect .= '?q=' . urlencode($postedSearch);
    }
    header('Location: ' . $redirect);
    exit();
}

if ($isEditing && !$resident) {
    http_response_code(404);
    exit('Resident record not found.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    $postedId = filter_var($_POST['resident_id'] ?? null, FILTER_VALIDATE_INT);
    $isEditing = $postedId !== false && $postedId !== null && $postedId > 0;
    $residentId = $isEditing ? $postedId : null;
    $resident = [];
    if ($isEditing && !$residentManager->find_resident($residentId)) {
        http_response_code(404);
        exit('Resident record not found.');
    }
    // Education, health and family details belong to the aid application, not to the
    // resident record form: keep whatever is already stored for them.
    $existingResident = $isEditing ? ($residentManager->find_resident($residentId) ?: []) : [];
    $profilePost = $_POST;
    foreach (['education', 'occupation', 'school', 'yearlevel', 'course', 'enrolled', 'attained', 'monthly_income',
              'health_condition', 'soloparent', 'children', 'member', 'program', 'dependent', 'relationship', 'issues'] as $aidField) {
        $profilePost[$aidField] = (string)($existingResident[$aidField] ?? '');
    }
    foreach (['benefits', 'senior'] as $aidListField) {
        $storedList = json_decode((string)($existingResident[$aidListField] ?? ''), true);
        $profilePost[$aidListField] = is_array($storedList) ? $storedList : [];
    }
    $profileResult = ResidentProfile::from_post($profilePost);
    $resident = $profileResult['data'] ? array_merge($_POST, $profileResult['data']) : $_POST;
    $resident['resident_id'] = $residentId;
    $resident['landlord_doc_path'] = $existingResident['landlord_doc_path'] ?? null;
    $resident['landlord_doc_name'] = $existingResident['landlord_doc_name'] ?? null;
    $resident['email'] = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
    $error = $profileResult['error'] ?? '';
    $accountPassword = is_string($_POST['account_password'] ?? null) ? $_POST['account_password'] : '';
    $landlordDocument = null;
    if ($error === '' && ($resident['tenure_status'] ?? '') === 'Tenant') {
        if (ResidentDocument::wasSent('landlord_document')) {
            $documentError = null;
            $landlordDocument = ResidentDocument::store('landlord_document', $documentError);
            if (!$landlordDocument) {
                $error = $documentError;
            }
        } elseif (empty($existingResident['landlord_doc_path'])) {
            $error = 'Upload the landlord acknowledgment letter or lease contract for this tenant.';
        }
    }
    if ($error === '' && !$isEditing && $resident['email'] === '') {
        $error = 'Enter an email address for the resident account.';
    } elseif (
        $error === '' &&
        ($resident['email'] !== '' && (strlen($resident['email']) > 100 || !filter_var($resident['email'], FILTER_VALIDATE_EMAIL)))
    ) {
        $error = 'Enter a valid email address.';
    } elseif ($error === '' && !$isEditing && !preg_match('/^[0-9]$/', $accountPassword)) {
        $error = 'The temporary password must be exactly one digit.';
    }

    if ($error === '' && !$isEditing) {
        $emailCheck = $pdo->prepare(
            'SELECT 1 FROM user WHERE LOWER(email) = LOWER(:email) LIMIT 1'
        );
        $emailCheck->execute([':email' => $resident['email']]);
        if ($emailCheck->fetchColumn() !== false) {
            $error = 'This email address is already registered to an account. Use a different email address.';
        }
    }

    $addressParts = array_filter([
        $resident['housenumber'] ?? '', $resident['street'] ?? '',
        $resident['barangay'] ?? '', $resident['city'] ?? '',
        $resident['province'] ?? ''
    ], function ($part) {
        return is_string($part) && $part !== '';
    });
    $resident['address'] = implode(', ', $addressParts);

    if ($error === '') {
        $duplicates = $residentManager->find_possible_duplicates($resident, $residentId);
        if ($duplicates) {
            $error = 'A resident with the same name and contact number or address already exists. Review the matching record before continuing.';
        } else {
            $applicationData = [];
            $uploadedDocuments = [];

            if ($createApplication && $isEditing) {
                $error = 'An application can only be created while adding a new resident.';
            } elseif ($createApplication) {
                $postedApplication = $_POST['application'] ?? [];
                if (!is_array($postedApplication)) {
                    $postedApplication = [];
                    $error = 'Enter valid application details.';
                }

                $aidType = $postedApplication['aid_type'] ?? '';
                $applicationData = [
                    'gender' => $resident['gender'],
                    'civilstatus' => $resident['civilstatus'],
                    'education' => $resident['education'],
                    'soloparent' => $resident['soloparent'],
                    'children' => $resident['children'],
                    'member' => $resident['member'],
                    'program' => $resident['program'],
                    'dependent' => $resident['dependent'],
                    'relationship' => $resident['relationship'],
                    'birthplace' => $resident['birthplace'],
                    'occupation' => $resident['occupation'],
                    'school' => $resident['school'],
                    'yearlevel' => $resident['yearlevel'],
                    'course' => $resident['course'],
                    'benefits' => $resident['benefits'],
                    'enrolled' => $resident['enrolled'],
                    'attained' => $resident['attained'],
                    'senior' => $resident['senior'],
                    'issues' => $resident['issues'],
                    'aid_type' => is_string($aidType) ? trim($aidType) : '',
                ];

                if (
                    $error === '' &&
                    !in_array($applicationData['gender'], ['Male', 'Female', 'Other'], true)
                ) {
                    $error = 'Select a valid gender for the application.';
                } elseif (
                    $error === '' &&
                    !in_array($applicationData['civilstatus'], ['Single', 'Married', 'Widowed', 'Annulled'], true)
                ) {
                    $error = 'Select a civil status for the application.';
                } elseif (
                    $error === '' &&
                    !in_array($applicationData['education'], ['Elementary', 'High School', 'Senior High School', 'College', 'Graduate', 'Vocational'], true)
                ) {
                    $error = 'Select the highest educational attainment for the application.';
                } elseif (
                    $error === '' &&
                    $applicationData['birthplace'] === ''
                ) {
                    $error = 'Enter the applicant\'s place of birth.';
                } elseif (
                    $error === '' &&
                    $applicationData['occupation'] === ''
                ) {
                    $error = 'Enter the applicant’s occupation.';
                } elseif (
                    $error === '' &&
                    !$programManager->is_active_program($applicationData['aid_type'])
                ) {
                    $error = 'Select an active assistance program.';
                }

                $eligibilityDate = ResidentProfile::aid_eligibility_date($resident['move_in_date'] ?? null);
                if ($error === '' && ($eligibilityDate === null || $eligibilityDate > new DateTimeImmutable('today'))) {
                    $error = $eligibilityDate === null
                        ? 'Enter a valid move-in date before creating an aid application.'
                        : 'This resident can apply for financial aid after six months of residency, on ' . $eligibilityDate->format('F j, Y') . '.';
                }

                if ($error === '' && strlen($applicationData['aid_type']) > 150) {
                    $error = 'Select a valid assistance program.';
                }

                if ($error === '') {
                    $documentUpload = $_FILES['application_documents'] ?? null;
                    if (
                        !is_array($documentUpload) ||
                        !isset($documentUpload['error'], $documentUpload['name'], $documentUpload['tmp_name'], $documentUpload['size']) ||
                        !is_array($documentUpload['error']) ||
                        !is_array($documentUpload['name']) ||
                        !is_array($documentUpload['tmp_name']) ||
                        !is_array($documentUpload['size']) ||
                        count($documentUpload['error']) === 0
                    ) {
                        $error = 'Upload at least one supporting document for the application.';
                    } else {
                        $allowedTypes = [
                            'image/jpeg' => 'jpg',
                            'image/png' => 'png',
                            'image/webp' => 'webp',
                            'application/pdf' => 'pdf',
                        ];
                        $fileInfo = new finfo(FILEINFO_MIME_TYPE);

                        foreach ($documentUpload['error'] as $key => $uploadError) {
                            if (
                                $uploadError !== UPLOAD_ERR_OK ||
                                !isset($documentUpload['tmp_name'][$key], $documentUpload['size'][$key], $documentUpload['name'][$key])
                            ) {
                                $error = 'A supporting document could not be uploaded.';
                                break;
                            }

                            $temporaryName = $documentUpload['tmp_name'][$key];
                            $fileSize = $documentUpload['size'][$key];
                            if (
                                !is_string($temporaryName) ||
                                !is_uploaded_file($temporaryName) ||
                                !is_numeric($fileSize) ||
                                (int)$fileSize <= 0 ||
                                (int)$fileSize > 5 * 1024 * 1024
                            ) {
                                $error = 'Each supporting document must be a valid file no larger than 5 MB.';
                                break;
                            }

                            $mimeType = $fileInfo->file($temporaryName);
                            if (!isset($allowedTypes[$mimeType])) {
                                $error = 'Supporting documents must be JPEG, PNG, WebP, or PDF files.';
                                break;
                            }

                            $fileData = file_get_contents($temporaryName);
                            if ($fileData === false) {
                                $error = 'A supporting document could not be read.';
                                break;
                            }

                            $originalName = $documentUpload['name'][$key];
                            if (!is_string($originalName)) {
                                $error = 'A supporting document has an invalid filename.';
                                break;
                            }
                            $originalName = basename(str_replace('\\', '/', $originalName));
                            $originalName = preg_replace('/[\x00-\x1F\x7F]/', '', $originalName);
                            $originalName = substr(trim($originalName), 0, 255);
                            if ($originalName === '') {
                                $originalName = 'document.' . $allowedTypes[$mimeType];
                            }

                            $uploadedDocuments[] = [
                                'original_name' => $originalName,
                                'mime_type' => $mimeType,
                                'file_data' => $fileData,
                            ];
                        }
                    }
                }
            }

            if ($error === '') {
                try {
                    $pdo->beginTransaction();
                    if ($isEditing) {
                        $residentManager->update_resident($residentId, $resident);
                        $_SESSION['resident_flash'] = 'Resident information updated.';
                    } else {
                        $createAccount = $pdo->prepare(
                            "INSERT INTO user (firstname, lastname, email, password, role, must_change_password) VALUES (:firstname, :lastname, :email, :password, 'resident', 1)"
                        );
                        $createAccount->execute([
                            ':firstname' => $resident['firstname'],
                            ':lastname' => $resident['lastname'],
                            ':email' => $resident['email'],
                            ':password' => password_hash($accountPassword, PASSWORD_DEFAULT),
                        ]);
                        $newUserId = (int)$pdo->lastInsertId();
                        $residentId = $residentManager->create_resident($resident, $newUserId);
                        $_SESSION['resident_flash'] = 'Resident and login account created. The resident must change the temporary password at first login.';

                        if ($createApplication) {
                            $applicantManager->insert_data(
                                $resident['firstname'],
                                $resident['middlename'],
                                $resident['lastname'],
                                $resident['suffix'],
                                $resident['contact'],
                                $resident['email'] !== '' ? $resident['email'] : null,
                                $applicationData['gender'],
                                $applicationData['civilstatus'],
                                $applicationData['education'],
                                $applicationData['soloparent'] !== '' ? $applicationData['soloparent'] : null,
                                $applicationData['children'] !== '' ? $applicationData['children'] : null,
                                $applicationData['member'] !== '' ? $applicationData['member'] : null,
                                $applicationData['program'] !== '' ? $applicationData['program'] : null,
                                $applicationData['dependent'] !== '' ? $applicationData['dependent'] : null,
                                $applicationData['relationship'] !== '' ? $applicationData['relationship'] : null,
                                $resident['housenumber'],
                                $resident['street'],
                                $resident['barangay'],
                                $resident['city'],
                                $resident['province'],
                                $resident['zipcode'],
                                $applicationData['birthplace'],
                                $applicationData['occupation'],
                                $applicationData['school'] !== '' ? $applicationData['school'] : null,
                                $applicationData['yearlevel'] !== '' ? $applicationData['yearlevel'] : null,
                                $applicationData['course'] !== '' ? $applicationData['course'] : null,
                                $applicationData['benefits'],
                                $applicationData['enrolled'] !== '' ? $applicationData['enrolled'] : null,
                                $applicationData['attained'] !== '' ? $applicationData['attained'] : null,
                                $applicationData['senior'],
                                $applicationData['issues'] !== '' ? $applicationData['issues'] : null,
                                $applicationData['aid_type'],
                                $residentId,
                                null,
                                $uploadedDocuments
                            );
                            $_SESSION['resident_flash'] = 'Resident and pending application added successfully.';
                        }
                    }
                    if ($landlordDocument) {
                        ResidentDocument::attach($pdo, (int)$residentId, $landlordDocument);
                        ResidentDocument::discard($existingResident['landlord_doc_path'] ?? null ? ['path' => $existingResident['landlord_doc_path']] : null);
                        $landlordDocument = null;
                    }
                    $pdo->commit();
                    header('Location: resident_management.php?edit=' . urlencode((string)$residentId));
                    exit();
                } catch (PDOException $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    ResidentDocument::discard($landlordDocument);
                    $isDuplicateEmail = (int)($exception->errorInfo[1] ?? 0) === 1062
                        && strpos($exception->getMessage(), 'unique_email') !== false;
                    error_log($isDuplicateEmail
                        ? 'Worker-created resident account rejected because the email is already registered.'
                        : 'Unable to save worker-created resident/application: ' . $exception->getMessage());
                    $error = $isDuplicateEmail
                        ? 'This email address is already registered to an account. Use a different email address.'
                        : 'The resident and application could not be saved. No changes were kept; please review the details and try again.';
                }
            }
        }
    }
}

$residents = $residentManager->search_residents($search);
$formOpen = $isEditing || (($_GET['action'] ?? '') === 'add') || ($_SERVER['REQUEST_METHOD'] === 'POST');
$displayResident = is_array($resident) ? $resident : [];
$profileValues = $displayResident;
$postedApplication = $_POST['application'] ?? [];
if (!is_array($postedApplication)) {
    $postedApplication = [];
}
$postedAidType = is_string($postedApplication['aid_type'] ?? null) ? trim($postedApplication['aid_type']) : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manage Residents</title>
    <link rel="stylesheet" href="../theme.css?v=<?php echo (int)filemtime(__DIR__ . '/../theme.css'); ?>">
    <link rel="stylesheet" href="../application/application_style.css">
</head>
<body>
<div class="dashboard">
    <?php $activePage = 'residents'; require __DIR__ . '/sidebar.php'; ?>

    <main class="main-content">
        <div class="topbar">
            <div>
                <?php if ($formOpen): ?>
                    <nav class="breadcrumb" aria-label="Breadcrumb"><a href="resident_management.php"><i data-icon="arrowLeft"></i>All residents</a></nav>
                <?php endif; ?>
                <h2><?php echo $formOpen ? ($isEditing ? 'Resident Profile' : 'Add New Resident') : 'Manage Residents'; ?></h2>
                <p class="page-subtitle"><?php echo $formOpen ? 'Update the resident\'s details, then save.' : 'Search, view and update resident records and accounts.'; ?></p>
            </div>
            <?php if (!$formOpen): ?>
                <div class="topbar-actions"><a class="ui-btn" href="resident_management.php?action=add">Add New Resident</a></div>
            <?php elseif ($isEditing): ?>
                <div class="topbar-actions"><a class="ui-btn ui-btn-outline" href="resident_record.php?id=<?php echo urlencode((string)$residentId); ?>">Aid History</a></div>
            <?php endif; ?>
        </div>

        <?php if ($flash !== ''): ?><div class="panel resident-notice" role="status"><?php echo $escape($flash); ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="panel resident-notice" role="alert"><?php echo $escape($error); ?></div><?php endif; ?>

        <?php if (!$formOpen || $search !== ''): ?>
        <section class="panel">
            <div class="panel-header"><h3>Find a resident</h3><span class="muted"><?php echo count($residents); ?> record(s)</span></div>
            <form method="get" class="resident-search">
                <input class="search-input" type="search" name="q" value="<?php echo $escape($search); ?>" placeholder="Search name, ID, address, email or contact…">
                <button class="search-btn" type="submit">Search</button>
                <?php if ($search !== ''): ?><a class="search-clear" href="resident_management.php">Clear</a><?php endif; ?>
            </form>

            <?php if ($search !== '' || !$formOpen): ?>
                <div class="table-wrapper">
                    <table class="applicant-table">
                        <colgroup>
                            <col style="width: 22%">
                            <col style="width: 12%">
                            <col style="width: 25%">
                            <col style="width: 11%">
                            <col style="width: 9%">
                            <col style="width: 21%">
                        </colgroup>
                        <thead><tr><th scope="col">Resident</th><th scope="col">Contact</th><th scope="col">Address</th><th scope="col">Aid</th><th scope="col">Account</th><th scope="col" class="col-actions">Actions</th></tr></thead>
                        <tbody>
                        <?php foreach ($residents as $item): ?>
                            <?php $accountStatus = $item['account_status'] ?? 'Active'; ?>
                            <tr>
                                <td data-label="Resident">
                                    <span class="cell-main"><a href="resident_management.php?edit=<?php echo urlencode((string)$item['resident_id']); ?>"><?php echo $escape(trim(implode(' ', array_filter([$item['firstname'], $item['middlename'], $item['lastname'], $item['suffix']])))); ?></a></span>
                                    <span class="cell-sub">ID <?php echo $escape($item['resident_id']); ?><?php echo isset($item['age']) && $item['age'] !== '' ? ' · ' . $escape($item['age']) . ' yrs' : ''; ?></span>
                                </td>
                                <td data-label="Contact"><?php echo $escape($item['contact'] ?? '') ?: '<span class="muted">—</span>'; ?></td>
                                <td data-label="Address"><?php echo $escape($item['address'] ?? '') ?: '<span class="muted">—</span>'; ?></td>
                                <td data-label="Aid">
                                    <span class="badge <?php echo !empty($item['has_received_aid']) ? 'badge-yes' : 'unknown'; ?>"><?php echo !empty($item['has_received_aid']) ? 'Received' : 'None'; ?></span>
                                </td>
                                <td data-label="Account">
                                    <?php if (!empty($item['account_user_id'])): ?>
                                        <span class="account-status <?php echo strtolower($accountStatus) === 'inactive' ? 'inactive' : 'active'; ?>"><?php echo $escape($accountStatus); ?></span>
                                    <?php else: ?>
                                        <span class="history-empty">No account</span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Actions" class="col-actions">
                                    <div class="table-actions">
                                        <a class="ui-btn ui-btn-sm" href="resident_management.php?edit=<?php echo urlencode((string)$item['resident_id']); ?>">Edit</a>
                                        <a class="ui-btn ui-btn-sm ui-btn-outline" href="resident_record.php?id=<?php echo urlencode((string)$item['resident_id']); ?>">History</a>
                                        <?php if (!empty($item['account_user_id'])): ?>
                                            <form method="post" onsubmit="return confirm('Changing account status affects resident sign-in. Their records and aid history will remain.');">
                                                <input type="hidden" name="action" value="set_account_status">
                                                <input type="hidden" name="resident_id" value="<?php echo (int)$item['resident_id']; ?>">
                                                <input type="hidden" name="account_status" value="<?php echo $accountStatus === 'Inactive' ? 'Active' : 'Inactive'; ?>">
                                                <input type="hidden" name="q" value="<?php echo $escape($search); ?>">
                                                <button type="submit" class="ui-btn ui-btn-sm ui-btn-outline" title="<?php echo $accountStatus === 'Inactive' ? 'Reactivate account' : 'Deactivate account'; ?>"><?php echo $accountStatus === 'Inactive' ? 'Reactivate' : 'Deactivate'; ?></button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$residents): ?><tr><td class="empty-message" colspan="6"><?php echo $search !== '' ? 'No matching residents found.' : 'No resident records yet.'; ?></td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
        <?php endif; ?>
        <?php if ($formOpen): ?>
            <section class="panel">
                <div class="panel-header"><h3><?php echo $isEditing ? 'Resident Profile' : 'Add Resident'; ?></h3></div>
                <?php if ($duplicates): ?>
                    <p>Possible duplicate records:</p>
                    <ul>
                        <?php foreach ($duplicates as $duplicate): ?>
                            <li>
                                <?php echo $escape(trim(implode(' ', array_filter([$duplicate['firstname'], $duplicate['middlename'], $duplicate['lastname']])))); ?>
                                — Resident #<?php echo $escape($duplicate['resident_id']); ?>
                                (<a href="resident_management.php?edit=<?php echo urlencode((string)$duplicate['resident_id']); ?>">Review profile</a>)
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <form method="post" enctype="multipart/form-data" class="resident-form">
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="resident_id" value="<?php echo $escape($residentId); ?>">
                    <?php $hideAidExtras = true; $allowLandlordDocument = true; $landlordDocumentBase = '../'; ?>
                    <?php require "../application/resident_profile_fields.php"; ?>

                    <section class="application-form-section full-width" aria-labelledby="resident-contact-heading">
                        <h4 id="resident-contact-heading">Resident Contact</h4>
                        <div class="application-fields-grid">
                            <label>Email address
                                <input class="form-control" type="email" name="email" maxlength="100" value="<?php echo $escape($displayResident['email'] ?? ''); ?>" <?php echo !$isEditing ? 'required' : ''; ?>>
                            </label>
                            <?php if (!$isEditing): ?>
                                <label>Temporary password
                                    <input class="form-control" type="password" name="account_password" minlength="1" maxlength="1" pattern="[0-9]" inputmode="numeric" title="Enter exactly one digit (0–9)." autocomplete="new-password" required>
                                </label>
                                <p class="application-help">Enter exactly one digit (0–9). The resident will be required to create a new password of at least 8 characters on the first login.</p>
                            <?php endif; ?>
                        </div>
                    </section>

                    <div class="form-actions full-width">
                        <a class="ui-btn ui-btn-outline" href="resident_management.php">Cancel</a>
                        <button type="submit" class="ui-btn">Save Resident</button>
                    </div>
                </form>
            </section>
        <?php endif; ?>
    </main>
</div>

</body>
</html>
