<?php
$escapeApplicationField = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<label class="pr-field">
    <span>Business or Organization Name</span>
    <input class="pr-input" name="business_name" required maxlength="150" placeholder="e.g. Sogod Pickleball Club" value="<?= $escapeApplicationField($applicationFields['business_name'] ?? '') ?>">
</label>

<div class="pr-form-grid-2">
    <label class="pr-field">
        <span>Applicant Type</span>
        <select class="pr-select" name="business_type" required>
            <?php foreach (['individual' => 'Individual', 'company' => 'Company', 'community' => 'Community group', 'other' => 'Other'] as $value => $label): ?>
                <option value="<?= $escapeApplicationField($value) ?>"<?= ($applicationFields['business_type'] ?? 'individual') === $value ? ' selected' : '' ?>><?= $escapeApplicationField($label) ?></option>
            <?php endforeach; ?>
        </select>
    </label>

    <label class="pr-field">
        <span>Contact Number</span>
        <input class="pr-input" name="contact_number" required maxlength="30" autocomplete="tel" placeholder="e.g. 0917 123 4567" value="<?= $escapeApplicationField($applicationFields['contact_number'] ?? '') ?>">
    </label>
</div>

<label class="pr-field">
    <span>Owner Address</span>
    <textarea class="pr-textarea" name="business_address" required maxlength="500" placeholder="Street address, barangay, and municipality"><?= $escapeApplicationField($applicationFields['business_address'] ?? '') ?></textarea>
    <small>For account verification. Enter each court’s public address separately when you add the court.</small>
</label>

<div class="pr-form-grid-2">
    <div class="pr-upload-zone">
        <label class="pr-field">
            <span>Business Document (JPG, PNG, or PDF &middot; max 5 MB)</span>
            <input class="pr-input" type="file" name="business_document" accept="image/jpeg,image/png,application/pdf" required>
        </label>
    </div>

    <div class="pr-upload-zone">
        <label class="pr-field">
            <span>Facility Document (JPG, PNG, or PDF &middot; max 5 MB)</span>
            <input class="pr-input" type="file" name="facility_document" accept="image/jpeg,image/png,application/pdf" required>
        </label>
    </div>
</div>

