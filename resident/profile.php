<?php
    session_start();
    require_once __DIR__ . "/auth.php";

    if (!isset($_SESSION['user_id'])) {
        header("Location: ../index.php");
        exit();
    }

    if (!empty($_SESSION['must_change_password'])) {
        header("Location: change_password.php");
        exit();
    }

    require_once "../dbconn.php";
    require_once "../classes/resident.php";
    require_once "../classes/resident_profile.php";

    $conn = new Resident($pdo);

    $user_id = $_SESSION['user_id'];

    $row = $conn->show_update_data($user_id);

    $resident_id = $row['resident_id'];
    $calculatedAge = ResidentProfile::calculate_age($row['birthdate'] ?? null);

    if(isset($_POST['save_btn'])){

        $firstname = trim($_POST['firstname']);
        $middlename = trim($_POST['middlename']);
        $lastname = trim($_POST['lastname']);
        $suffix = trim($_POST['suffix']);
        $gender = $_POST['gender'];
        $contact = trim($_POST['contact']);
        $email = trim($_POST['email']);

        if (!preg_match('/^[0-9]{11}$/', $contact)) {
            http_response_code(422);
            exit('Contact number must contain exactly 11 digits.');
        }

        $conn->update_data($resident_id, $firstname, $middlename, $lastname, $suffix, $gender, $contact, $email);

        header("Location: profile.php");
        exit();
    }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>My Profile</title>

    <link rel="stylesheet" href="../theme.css?v=<?= (int)filemtime(__DIR__ . '/../theme.css') ?>">
</head>

<body>

<div class="dashboard">

    <?php $activePage = 'profile'; require __DIR__ . '/sidebar.php'; ?>
    <main class="main-content">
        <div class="topbar">

            <h2>My Profile</h2>

            <div class="user-label">
                Resident &#9662;
            </div>

        </div>
        <div class="resident-profile-content">
            <section class="panel">

                <h3>Personal Information</h3>

                <form method="post">
                    <div class="resident-profile-grid">
                        <div class="resident-profile-column">

                            <div class="form-group">
                                <label>Firstname</label>
                                <input
                                    type="text"
                                    name="firstname"
                                    class="form-control"
                                    placeholder="Firstname"
                                    value="<?= htmlspecialchars((string)($row['firstname'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
                                    required>
                            </div>

                            <div class="form-group">
                                <label>Middlename</label>
                                <input
                                    type="text"
                                    name="middlename"
                                    class="form-control"
                                    placeholder="Middlename"
                                    value="<?= htmlspecialchars((string)($row['middlename'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
                                    required>
                            </div>

                            <div class="form-group">
                                <label>Lastname</label>
                                <input
                                    type="text"
                                    name="lastname"
                                    class="form-control"
                                    placeholder="Lastname"
                                    value="<?= htmlspecialchars((string)($row['lastname'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
                                    required>
                            </div>

                            <div class="form-group">
                                <label>Suffix</label>
                                <input
                                    type="text"
                                    name="suffix"
                                    class="form-control"
                                    placeholder="Suffix"
                                    value="<?= htmlspecialchars((string)($row['suffix'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                            </div>

                            <div class="form-group">
                                <label>Age (calculated from date of birth)</label>
                                <input
                                    type="text"
                                    class="form-control"
                                    value="<?= htmlspecialchars($calculatedAge === null ? 'Not recorded' : (string)$calculatedAge, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
                                    readonly
                                    aria-readonly="true">
                            </div>

                            <div class="form-group">
                                <label>Gender</label>

                                <select name="gender" class="form-control" required>
                                    <option value="" disabled selected>Gender</option>
                                    <option value="Male" <?= ($row['gender'] ?? '') == 'Male' ? 'selected' : '' ?>>Male</option>
                                    <option value="Female" <?= ($row['gender'] ?? '') == 'Female' ? 'selected' : '' ?>>Female</option>
                                    <option value="Other" <?= ($row['gender'] ?? '') == 'Other' ? 'selected' : '' ?>>Other</option>
                                </select>
                            </div>

                        </div>
                        <div class="resident-profile-column">
                            <div class="form-group">
                                <label>Contact Number</label>
                                <input
                                    type="text"
                                    name="contact"
                                    minlength="11"
                                    maxlength="11"
                                    pattern="[0-9]{11}"
                                    inputmode="numeric"
                                    oninput="this.value = this.value.replace(/\D/g, '').slice(0, 11)"
                                    title="Contact number must contain exactly 11 digits."
                                    class="form-control"
                                    placeholder="Contact Number"
                                    value="<?= htmlspecialchars((string)($row['contact'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
                                    required>
                            </div>

                            <div class="form-group">
                                <label>Email</label>
                                <input
                                    type="email"
                                    name="email"
                                    class="form-control"
                                    placeholder="Email"
                                    value="<?= htmlspecialchars((string)($row['email'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
                                    required>
                            </div>

                            <div class="form-group resident-profile-address">
                                <label>Address</label>
                                <p class="page-subtitle">Address changes must be requested through barangay staff.</p>
                                <div class="resident-profile-address-grid">
                                    <input type="text" class="form-control" placeholder="House Number" value="<?= htmlspecialchars((string)($row['housenumber'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" readonly aria-readonly="true">
                                    <input type="text" class="form-control" placeholder="Street" value="<?= htmlspecialchars((string)($row['street'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" readonly aria-readonly="true">
                                    <input type="text" class="form-control" placeholder="Barangay" value="<?= htmlspecialchars((string)($row['barangay'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" readonly aria-readonly="true">
                                    <input type="text" class="form-control" placeholder="City" value="<?= htmlspecialchars((string)($row['city'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" readonly aria-readonly="true">
                                    <input type="text" class="form-control" placeholder="Province" value="<?= htmlspecialchars((string)($row['province'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" readonly aria-readonly="true">
                                    <input type="text" class="form-control" placeholder="Zip Code" value="<?= htmlspecialchars((string)($row['zipcode'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" readonly aria-readonly="true">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="form-actions">

                        <button
                            type="submit"
                            name="save_btn"
                            class="btn-primary">
                            Save Profile
                        </button>

                        <a href="index.php" class="btn-secondary">
                            Cancel
                        </a>

                    </div>

                </form>

            </section>
        </div>
    </main>

</div>

</body>
</html>
