<?php
$profileValues = isset($profileValues) && is_array($profileValues) ? $profileValues : [];
$profileValue = function ($field) use ($profileValues) {
    $value = $profileValues[$field] ?? '';
    return htmlspecialchars(is_scalar($value) ? (string)$value : '', ENT_QUOTES, 'UTF-8');
};
$profileSelections = function ($field) use ($profileValues) {
    $value = $profileValues[$field] ?? [];
    if (is_string($value)) {
        $decoded = json_decode($value, true);
        $value = is_array($decoded) ? $decoded : [];
    }
    return is_array($value) ? $value : [];
};
$profileChecked = function ($field, $value) use ($profileSelections) {
    return in_array($value, $profileSelections($field), true) ? 'checked' : '';
};
$lockResidentProfileFields = !empty($lockResidentProfileFields);
?>
<section class="application-form-section" aria-labelledby="personal-heading">
    <h4 id="personal-heading">Personal Information</h4>
    <div class="application-fields-grid">
        <label>First name *
            <input class="form-control" type="text" name="firstname" maxlength="100" value="<?= $profileValue('firstname') ?>" required>
        </label>
        <label>Middle name
            <input class="form-control" type="text" name="middlename" maxlength="100" value="<?= $profileValue('middlename') ?>">
        </label>
        <label>Last name *
            <input class="form-control" type="text" name="lastname" maxlength="100" value="<?= $profileValue('lastname') ?>" required>
        </label>
        <label>Suffix
            <input class="form-control" type="text" name="suffix" maxlength="20" placeholder="Jr., Sr., III" value="<?= $profileValue('suffix') ?>">
        </label>
        <label>Date of birth *
            <input class="form-control" type="date" id="resident-birthdate" name="birthdate" max="<?= date('Y-m-d') ?>" value="<?= $profileValue('birthdate') ?>" required <?= $lockResidentProfileFields ? 'disabled' : '' ?>>
            <?php if ($lockResidentProfileFields): ?>
                <span class="application-help">Date of birth and age are managed by barangay staff.</span>
            <?php endif; ?>
        </label>
        <label>Age (calculated)
            <input class="form-control" type="number" id="resident-age" value="<?= $profileValue('age') ?>" readonly aria-readonly="true">
        </label>
        <label>Gender *
            <select class="form-control" name="gender" required>
                <option value="">Select gender</option>
                <?php foreach (['Male', 'Female', 'Other'] as $option): ?>
                    <option value="<?= $option ?>" <?= ($profileValues['gender'] ?? '') === $option ? 'selected' : '' ?>><?= $option ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Civil status *
            <select class="form-control" name="civilstatus" required>
                <option value="">Select civil status</option>
                <?php foreach (['Single', 'Married', 'Widowed', 'Annulled'] as $option): ?>
                    <option value="<?= $option ?>" <?= ($profileValues['civilstatus'] ?? '') === $option ? 'selected' : '' ?>><?= $option ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Contact number *
            <input class="form-control" type="text" name="contact" minlength="11" maxlength="11" pattern="[0-9]{11}" inputmode="numeric" oninput="this.value = this.value.replace(/\D/g, '').slice(0, 11)" title="Contact number must contain exactly 11 digits." value="<?= $profileValue('contact') ?>" required>
        </label>
        <label>Place of birth *
            <input class="form-control" type="text" name="birthplace" maxlength="100" value="<?= $profileValue('birthplace') ?>" required>
        </label>
    </div>
</section>

<script>
    const residentBirthdate = document.getElementById('resident-birthdate');
    const residentAge = document.getElementById('resident-age');
    if (residentBirthdate && residentAge) {
        const updateResidentAge = () => {
            if (!residentBirthdate.value) {
                residentAge.value = '';
                return;
            }
            const [year, month, day] = residentBirthdate.value.split('-').map(Number);
            const today = new Date();
            let age = today.getFullYear() - year;
            if (
                today.getMonth() + 1 < month ||
                (today.getMonth() + 1 === month && today.getDate() < day)
            ) {
                age -= 1;
            }
            residentAge.value = String(age);
        };
        residentBirthdate.addEventListener('input', updateResidentAge);
        updateResidentAge();
    }
</script>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const residencyType = document.getElementById('residency-type');
        const moveInDateField = document.getElementById('move-in-date-field');
        const moveInDateInput = document.getElementById('move-in-date');

        if (!residencyType || !moveInDateField || !moveInDateInput) return;

        const updateMoveInDateVisibility = () => {
            const isTemporary = residencyType.value === 'Temporary Resident';
            moveInDateField.hidden = !isTemporary;
            moveInDateField.style.display = isTemporary ? 'flex' : 'none';
            moveInDateInput.required = isTemporary;
            moveInDateInput.disabled = !isTemporary;
            if (!isTemporary) moveInDateInput.value = '';
        };

        residencyType.addEventListener('change', updateMoveInDateVisibility);
        updateMoveInDateVisibility();
    });
</script>

<section class="application-form-section" aria-labelledby="address-heading">
    <h4 id="address-heading">Residential Address</h4>
    <?php if ($lockResidentProfileFields): ?>
        <p class="application-help">Address changes must be requested through barangay staff.</p>
    <?php endif; ?>
    <div class="application-fields-grid">
        <label>House / lot number *
            <input class="form-control" type="text" name="housenumber" maxlength="50" value="<?= $profileValue('housenumber') ?>" required <?= $lockResidentProfileFields ? 'readonly aria-readonly="true"' : '' ?>>
        </label>
        <label>Street
            <input class="form-control" type="text" name="street" maxlength="100" value="<?= $profileValue('street') ?>" <?= $lockResidentProfileFields ? 'readonly aria-readonly="true"' : '' ?>>
        </label>
        <label>Barangay *
            <input class="form-control" type="text" name="barangay" maxlength="100" value="<?= $profileValue('barangay') ?>" required <?= $lockResidentProfileFields ? 'readonly aria-readonly="true"' : '' ?>>
        </label>
        <label>Residency type *
            <select class="form-control" name="residency_type" id="residency-type" required>
                <option value="">Select residency type</option>
                <?php foreach (['Permanent Resident', 'Temporary Resident'] as $option): ?>
                    <option value="<?= $option ?>" <?= ($profileValues['residency_type'] ?? '') === $option ? 'selected' : '' ?>><?= $option ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label id="move-in-date-field" class="application-full" <?= ($profileValues['residency_type'] ?? '') !== 'Temporary Resident' ? 'hidden' : '' ?>>Date moved into this barangay *
            <input class="form-control" type="date" name="move_in_date" id="move-in-date" max="<?= date('Y-m-d') ?>" value="<?= $profileValue('move_in_date') ?>" <?= !empty($requireAidProfileFields) ? 'readonly' : '' ?> <?= ($profileValues['residency_type'] ?? '') === 'Temporary Resident' ? 'required' : '' ?>>
            <?php if (!empty($requireAidProfileFields)): ?>
                <span class="application-help">This date is used to assess your six-month residency requirement.</span>
            <?php endif; ?>
        </label>
        <label>City / municipality *
            <input class="form-control" type="text" name="city" maxlength="100" value="<?= $profileValue('city') ?>" required <?= $lockResidentProfileFields ? 'readonly aria-readonly="true"' : '' ?>>
        </label>
        <label>Province *
            <input class="form-control" type="text" name="province" maxlength="100" value="<?= $profileValue('province') ?>" required <?= $lockResidentProfileFields ? 'readonly aria-readonly="true"' : '' ?>>
        </label>
        <label>ZIP code *
            <input class="form-control" type="text" name="zipcode" maxlength="4" pattern="[0-9]{4}" inputmode="numeric" value="<?= $profileValue('zipcode') ?>" required <?= $lockResidentProfileFields ? 'readonly aria-readonly="true"' : '' ?>>
        </label>
    </div>
</section>

<section class="application-form-section" aria-labelledby="education-heading">
    <h4 id="education-heading">Education and Livelihood</h4>
    <div class="application-fields-grid">
        <label>Highest educational attainment
            <select class="form-control" name="education" data-application-required <?= !empty($requireAidProfileFields) ? 'required' : '' ?>>
                <option value="">Select attainment</option>
                <?php foreach (['Elementary', 'High School', 'Senior High School', 'College', 'Graduate', 'Vocational'] as $option): ?>
                    <option value="<?= $option ?>" <?= ($profileValues['education'] ?? '') === $option ? 'selected' : '' ?>><?= $option ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Course / major
            <input class="form-control" type="text" name="course" maxlength="100" value="<?= $profileValue('course') ?>">
        </label>
        <label>Occupation
            <input class="form-control" type="text" name="occupation" maxlength="100" value="<?= $profileValue('occupation') ?>" data-application-required <?= !empty($requireAidProfileFields) ? 'required' : '' ?>>
        </label>
        <label>Monthly income (PHP)
            <input class="form-control" type="number" name="monthly_income" min="0" step="0.01" value="<?= $profileValue('monthly_income') ?>">
        </label>
    </div>
</section>

<section class="application-form-section" aria-labelledby="health-heading">
    <h4 id="health-heading">Health Information</h4>
    <div class="application-fields-grid">
        <label class="application-full">Health conditions (if any)
            <textarea class="form-control" name="health_condition" rows="3" maxlength="2000" placeholder="List any conditions or enter None"><?= $profileValue('health_condition') ?></textarea>
        </label>
    </div>
</section>

<section class="application-form-section" aria-labelledby="assistance-heading">
    <h4 id="assistance-heading">Family and Assistance Information</h4>
    <div class="application-fields-grid">
        <label>Solo parent?
            <select class="form-control" name="soloparent">
                <option value="">Select an answer</option>
                <?php foreach (['Yes', 'No'] as $option): ?>
                    <option value="<?= $option ?>" <?= ($profileValues['soloparent'] ?? '') === $option ? 'selected' : '' ?>><?= $option ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Number of children
            <input class="form-control" type="number" name="children" min="0" max="99" value="<?= $profileValue('children') ?>">
        </label>
        <label>4Ps member?
            <select class="form-control" name="member">
                <option value="">Select an answer</option>
                <?php foreach (['Yes', 'No'] as $option): ?>
                    <option value="<?= $option ?>" <?= ($profileValues['member'] ?? '') === $option ? 'selected' : '' ?>><?= $option ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>4Ps program / set
            <input class="form-control" type="text" name="program" maxlength="255" value="<?= $profileValue('program') ?>">
        </label>
        <label>OFW dependent?
            <select class="form-control" name="dependent">
                <option value="">Select an answer</option>
                <?php foreach (['Yes', 'No'] as $option): ?>
                    <option value="<?= $option ?>" <?= ($profileValues['dependent'] ?? '') === $option ? 'selected' : '' ?>><?= $option ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Relationship to OFW
            <input class="form-control" type="text" name="relationship" maxlength="100" value="<?= $profileValue('relationship') ?>">
        </label>
        <div class="application-full">
            <span class="application-label">Educational assistance / benefits</span>
            <div class="application-choice-list">
                <?php foreach (['LGU', 'DSWD', 'CSWDO', 'CHED', 'NGO', 'Athlete', 'Scholar'] as $option): ?>
                    <label><input type="checkbox" name="benefits[]" value="<?= $option ?>" <?= $profileChecked('benefits', $option) ?>><?= $option ?></label>
                <?php endforeach; ?>
            </div>
        </div>
        <label>School
            <input class="form-control" type="text" name="school" maxlength="150" value="<?= $profileValue('school') ?>">
        </label>
        <label>Year level / grade
            <input class="form-control" type="text" name="yearlevel" maxlength="50" value="<?= $profileValue('yearlevel') ?>">
        </label>
        <label>Last year enrolled (out-of-school youth)
            <input class="form-control" type="text" name="enrolled" maxlength="50" value="<?= $profileValue('enrolled') ?>">
        </label>
        <label>Last year attained
            <input class="form-control" type="text" name="attained" maxlength="100" value="<?= $profileValue('attained') ?>">
        </label>
        <div class="application-full">
            <span class="application-label">Senior citizen programs acquired</span>
            <div class="application-choice-list">
                <?php foreach (['LGU', 'DSWD / SOCPEN', 'CSWDO', 'SSS', 'GSIS', 'PAGIBIG', 'Private Agency', 'Insurance'] as $option): ?>
                    <label><input type="checkbox" name="senior[]" value="<?= $option ?>" <?= $profileChecked('senior', $option) ?>><?= $option ?></label>
                <?php endforeach; ?>
            </div>
        </div>
        <label class="application-full">Issues and concerns
            <textarea class="form-control" name="issues" rows="3" maxlength="5000"><?= $profileValue('issues') ?></textarea>
        </label>
    </div>
</section>
