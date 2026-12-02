<?php

use DevCarl\Common\Utils\HtmlUtils;

defined('SYSBASE') || die('Direct access not permitted');

$errors = is_array($state['errors'] ?? null) ? $state['errors'] : [];
$values = is_array($state['values'] ?? null) ? $state['values'] : [];
$status = (string) ($state['status'] ?? '');
$message = (string) ($state['message'] ?? '');
$requiredLabel = (string) ($texts['REQUIRED_FIELD'] ?? 'Required field');

$fieldValue = static function (string $name, $fallback = '') use ($values) {
    return array_key_exists($name, $values) ? $values[$name] : $fallback;
};
?>
<div class="dynamic-form" id="<?php echo HtmlUtils::escape($instanceId); ?>">
    <?php if ($definition['title'] !== '') { ?>
        <h3><?php echo HtmlUtils::escape($definition['title']); ?></h3>
    <?php } ?>

    <?php if ($message !== '') { ?>
        <div class="alert alert-<?php echo $status === 'success' ? 'success' : 'danger'; ?>" role="alert">
            <?php echo nl2br(HtmlUtils::escape($message)); ?>
        </div>
    <?php } ?>

    <?php if ($status !== 'success') { ?>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?php echo HtmlUtils::escape($csrfToken); ?>">
            <input type="hidden" name="_pms_form" value="<?php echo HtmlUtils::escape($definition['slug']); ?>">

            <div class="visually-hidden" aria-hidden="true">
                <label for="<?php echo HtmlUtils::escape($instanceId); ?>-website">Website</label>
                <input
                    type="text"
                    id="<?php echo HtmlUtils::escape($instanceId); ?>-website"
                    name="_pms_form_website"
                    value=""
                    tabindex="-1"
                    autocomplete="off"
                >
            </div>

            <?php foreach ($fields as $field) {
                $name = $field['name'];
                $inputId = $instanceId . '-' . $name;
                $error = (string) ($errors[$name] ?? '');
                $describedBy = $error !== '' ? $inputId . '-error' : '';
                $required = (int) $field['required'] === 1;
                $value = $fieldValue($name, $field['type'] === 'checkbox' ? [] : '');
                ?>
                <div class="mb-3">
                    <?php if (!in_array($field['type'], ['checkbox', 'radio'], true)) { ?>
                        <label class="form-label" for="<?php echo HtmlUtils::escape($inputId); ?>">
                            <?php echo HtmlUtils::escape($field['label']); ?>
                            <?php if ($required) { ?><span class="text-danger" aria-label="<?php echo HtmlUtils::escape($requiredLabel); ?>">*</span><?php } ?>
                        </label>
                    <?php } ?>

                    <?php if (in_array($field['type'], ['text', 'email', 'tel', 'number', 'date'], true)) { ?>
                        <input
                            type="<?php echo HtmlUtils::escape($field['type']); ?>"
                            class="form-control<?php echo $error !== '' ? ' is-invalid' : ''; ?>"
                            id="<?php echo HtmlUtils::escape($inputId); ?>"
                            name="form[<?php echo HtmlUtils::escape($name); ?>]"
                            value="<?php echo HtmlUtils::escape(is_scalar($value) ? (string) $value : ''); ?>"
                            <?php if ($field['placeholder'] !== '') { ?>placeholder="<?php echo HtmlUtils::escape($field['placeholder']); ?>"<?php } ?>
                            <?php if ($required) { ?>required<?php } ?>
                            <?php if ($describedBy !== '') { ?>aria-describedby="<?php echo HtmlUtils::escape($describedBy); ?>" aria-invalid="true"<?php } ?>
                        >
                    <?php } elseif ($field['type'] === 'textarea') { ?>
                        <textarea
                            class="form-control<?php echo $error !== '' ? ' is-invalid' : ''; ?>"
                            id="<?php echo HtmlUtils::escape($inputId); ?>"
                            name="form[<?php echo HtmlUtils::escape($name); ?>]"
                            rows="5"
                            <?php if ($field['placeholder'] !== '') { ?>placeholder="<?php echo HtmlUtils::escape($field['placeholder']); ?>"<?php } ?>
                            <?php if ($required) { ?>required<?php } ?>
                            <?php if ($describedBy !== '') { ?>aria-describedby="<?php echo HtmlUtils::escape($describedBy); ?>" aria-invalid="true"<?php } ?>
                        ><?php echo HtmlUtils::escape(is_scalar($value) ? (string) $value : ''); ?></textarea>
                    <?php } elseif ($field['type'] === 'select') { ?>
                        <select
                            class="form-select<?php echo $error !== '' ? ' is-invalid' : ''; ?>"
                            id="<?php echo HtmlUtils::escape($inputId); ?>"
                            name="form[<?php echo HtmlUtils::escape($name); ?>]"
                            <?php if ($required) { ?>required<?php } ?>
                            <?php if ($describedBy !== '') { ?>aria-describedby="<?php echo HtmlUtils::escape($describedBy); ?>" aria-invalid="true"<?php } ?>
                        >
                            <option value=""><?php echo HtmlUtils::escape($field['placeholder']); ?></option>
                            <?php foreach ($field['choices'] as $choiceValue => $choiceLabel) { ?>
                                <option
                                    value="<?php echo HtmlUtils::escape($choiceValue); ?>"
                                    <?php if (is_scalar($value) && (string) $value === (string) $choiceValue) { ?>selected<?php } ?>
                                ><?php echo HtmlUtils::escape($choiceLabel); ?></option>
                            <?php } ?>
                        </select>
                    <?php } elseif ($field['type'] === 'checkbox') {
                        $selectedValues = is_array($value) ? array_map('strval', $value) : [];
                        ?>
                        <fieldset<?php if ($describedBy !== '') { ?> aria-describedby="<?php echo HtmlUtils::escape($describedBy); ?>"<?php } ?>>
                            <legend class="form-label">
                                <?php echo HtmlUtils::escape($field['label']); ?>
                                <?php if ($required) { ?><span class="text-danger" aria-label="<?php echo HtmlUtils::escape($requiredLabel); ?>">*</span><?php } ?>
                            </legend>
                            <?php foreach ($field['choices'] as $choiceIndex => $choiceLabel) {
                                $choiceId = $inputId . '-' . substr(hash('sha256', (string) $choiceIndex), 0, 8);
                                ?>
                                <div class="form-check">
                                    <input
                                        class="form-check-input<?php echo $error !== '' ? ' is-invalid' : ''; ?>"
                                        type="checkbox"
                                        id="<?php echo HtmlUtils::escape($choiceId); ?>"
                                        name="form[<?php echo HtmlUtils::escape($name); ?>][]"
                                        value="<?php echo HtmlUtils::escape($choiceIndex); ?>"
                                        <?php if (in_array((string) $choiceIndex, $selectedValues, true)) { ?>checked<?php } ?>
                                        <?php if ($required && count($field['choices']) === 1) { ?>required<?php } ?>
                                    >
                                    <label class="form-check-label" for="<?php echo HtmlUtils::escape($choiceId); ?>">
                                        <?php echo HtmlUtils::escape($choiceLabel); ?>
                                    </label>
                                </div>
                            <?php } ?>
                        </fieldset>
                    <?php } elseif ($field['type'] === 'radio') { ?>
                        <fieldset<?php if ($describedBy !== '') { ?> aria-describedby="<?php echo HtmlUtils::escape($describedBy); ?>"<?php } ?>>
                            <legend class="form-label">
                                <?php echo HtmlUtils::escape($field['label']); ?>
                                <?php if ($required) { ?><span class="text-danger" aria-label="<?php echo HtmlUtils::escape($requiredLabel); ?>">*</span><?php } ?>
                            </legend>
                            <?php foreach ($field['choices'] as $choiceIndex => $choiceLabel) {
                                $choiceId = $inputId . '-' . substr(hash('sha256', (string) $choiceIndex), 0, 8);
                                ?>
                                <div class="form-check">
                                    <input
                                        class="form-check-input<?php echo $error !== '' ? ' is-invalid' : ''; ?>"
                                        type="radio"
                                        id="<?php echo HtmlUtils::escape($choiceId); ?>"
                                        name="form[<?php echo HtmlUtils::escape($name); ?>]"
                                        value="<?php echo HtmlUtils::escape($choiceIndex); ?>"
                                        <?php if (is_scalar($value) && (string) $value === (string) $choiceIndex) { ?>checked<?php } ?>
                                        <?php if ($required) { ?>required<?php } ?>
                                    >
                                    <label class="form-check-label" for="<?php echo HtmlUtils::escape($choiceId); ?>">
                                        <?php echo HtmlUtils::escape($choiceLabel); ?>
                                    </label>
                                </div>
                            <?php } ?>
                        </fieldset>
                    <?php } ?>

                    <?php if ($error !== '') { ?>
                        <div class="invalid-feedback d-block" id="<?php echo HtmlUtils::escape($inputId); ?>-error">
                            <?php echo HtmlUtils::escape($error); ?>
                        </div>
                    <?php } ?>
                </div>
            <?php } ?>

            <button type="submit" class="btn btn-primary">
                <?php echo HtmlUtils::escape($definition['submit_label'] ?: ($texts['SEND'] ?? 'Send')); ?>
            </button>
        </form>
    <?php } ?>
</div>
