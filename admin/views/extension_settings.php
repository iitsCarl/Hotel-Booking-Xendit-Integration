<?php

use DevCarl\Common\Utils\HtmlUtils;

debug_backtrace() || die('Direct access not permitted');

/**
 * Settings of an extension, drawn from the tabs and fields it declares
 * (ExtensionRegistry::settings()).
 *
 * @var \DevCarl\Common\Core\Extensions\SettingsSchema $settingsSchema
 * @var array<string,mixed> $settingsValues
 * @var array<string,string> $settingsErrors
 */
$text = static function ($key, $fallback = '') use ($adminContext) {
    $value = $adminContext->texts[$key] ?? '';
    return is_string($value) && $value !== '' ? $value : $fallback;
};
// Plain text, or "[TEXT_KEY]" of the administration texts; {currency} is the sign of the default currency.
$label = static function (string $value) use ($text): string {
    $value = preg_match('/^\[([A-Z0-9_]+)\]$/', $value, $match) ? $text($match[1], $match[1]) : $value;
    return strtr($value, ['{currency}' => defined('PMS_DEFAULT_CURRENCY_SIGN') ? (string) PMS_DEFAULT_CURRENCY_SIGN : '']);
};
$e = static function ($value): string {
    return HtmlUtils::escape((string) $value);
};
$tabs = $settingsSchema->tabs();
$values = $settingsValues;
$errors = $settingsErrors;
$tabErrors = [];
foreach ($tabs as $tabName => $tab) {
    $tabErrors[$tabName] = array_intersect_key($errors, $tab['fields']) !== [];
}
$action = 'module=extensions&view=settings&display=' . rawurlencode($extensionName);
?>

<div class="container-fluid settings-screen extension-settings-screen">
    <div class="row">
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-5">
            <form id="form" class="form-horizontal" role="form" action="<?php echo $e($action); ?>" method="post" novalidate data-extension-settings>
                <input type="hidden" name="csrf_token" value="<?php echo $e($csrf_token); ?>">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="tab" value="<?php echo $e($settingsTab); ?>" data-settings-tab>
                <?php
                ob_start();
                ?>
                <a class="btn btn-secondary" href="module=extensions">
                    <i class="fa-light fa-arrow-left"></i> <?php echo $e($text('BACK_TO_EXTENSIONS', 'Back to the extensions')); ?>
                </a>
                <button type="submit" class="btn btn-success">
                    <i class="fa-light fa-save"></i> <?php echo $e($text('SAVE', 'Save')); ?>
                </button>
                <?php
                $contentHeaderActions = (string) ob_get_clean();
                $contentHeaderTitle = sprintf($text('EXTENSION_SETTINGS_TITLE', '%s settings'), $extensionTitle);
                $contentHeaderIcon = 'sliders';
                require __DIR__ . '/partials/content_header.php';
                ?>

                <div class="alert-container">
                    <div class="alert alert-success alert-dismissible fade show" role="alert"></div>
                    <div class="alert alert-warning alert-dismissible fade show" role="alert"></div>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert"></div>
                </div>

                <div class="card admin-panel-card mb-3">
                    <div class="card-header admin-panel-tabs-header">
                        <ul class="nav nav-tabs card-header-tabs admin-panel-tabs" role="tablist">
                            <?php foreach ($tabs as $tabName => $tab): ?>
                                <li class="nav-item">
                                    <a class="nav-link<?php echo $tabName === $settingsTab ? ' active' : ''; ?>" data-bs-toggle="tab" href="#<?php echo $e($tabName); ?>" data-tab="<?php echo $e($tabName); ?>">
                                        <i class="fa-light fa-<?php echo HtmlUtils::classNames($tab['icon']); ?>"></i> <?php echo $e($label($tab['label'])); ?>
                                        <?php if ($tabErrors[$tabName]): ?><i class="fa-light fa-circle-exclamation text-danger ms-1" aria-hidden="true"></i><?php endif; ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>

                    <div class="card-body tab-content">
                        <?php foreach ($tabs as $tabName => $tab): ?>
                            <div id="<?php echo $e($tabName); ?>" class="tab-pane fade<?php echo $tabName === $settingsTab ? ' show active' : ''; ?>" role="tabpanel">
                                <?php foreach ($tab['fields'] as $name => $field):
                                    $id = 'setting-' . $name;
                                    $value = $values[$name] ?? null;
                                    $error = $errors[$name] ?? null;
                                    $invalid = $error !== null ? ' is-invalid' : '';
                                    $condition = $field['show_if'] !== null ? ' data-show-if="' . $e(json_encode($field['show_if'])) . '"' : '';
                                    $placeholder = $field['placeholder'] !== '' ? ' placeholder="' . $e($label($field['placeholder'])) . '"' : '';

                                    if ($field['type'] === 'heading'): ?>
                                        <div class="extension-settings-heading" data-setting-name="<?php echo $e($name); ?>"<?php echo $condition; ?>>
                                            <h3 class="h6 text-uppercase text-muted mt-4 mb-1"><?php echo $e($label($field['label'])); ?></h3>
                                            <?php if ($field['notice'] !== ''): ?>
                                                <p class="form-text text-muted mt-0"><?php echo $e($label($field['notice'])); ?></p>
                                            <?php endif; ?>
                                        </div>
                                        <?php continue;
                                    endif; ?>

                                    <div class="mb-3 row" data-setting-name="<?php echo $e($name); ?>" data-setting-type="<?php echo $e($field['type']); ?>"<?php echo $condition; ?>>
                                        <label class="col-lg-3 col-form-label" for="<?php echo $e($id); ?>">
                                            <?php echo $e($label($field['label'])); ?>
                                            <?php if ($field['required']): ?><span class="text-danger">*</span><?php endif; ?>
                                        </label>
                                        <div class="col-lg-9 col-xxl-6">
                                            <?php switch ($field['type']):
                                                case 'textarea': ?>
                                                    <textarea class="form-control<?php echo $invalid; ?>" id="<?php echo $e($id); ?>" name="<?php echo $e($name); ?>" rows="4" maxlength="<?php echo (int) $field['maxlength']; ?>"<?php echo $placeholder; ?>><?php echo $e($value); ?></textarea>
                                                    <?php break;

                                                case 'select': ?>
                                                    <select class="form-select<?php echo $invalid; ?>" id="<?php echo $e($id); ?>" name="<?php echo $e($name); ?>">
                                                        <?php if (!$field['required']): ?><option value="">-</option><?php endif; ?>
                                                        <?php foreach ($field['options'] as $optionValue => $optionLabel): ?>
                                                            <option value="<?php echo $e($optionValue); ?>"<?php echo (string) $value === (string) $optionValue ? ' selected' : ''; ?>><?php echo $e($label($optionLabel)); ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                    <?php break;

                                                case 'radio': ?>
                                                    <div id="<?php echo $e($id); ?>">
                                                        <?php foreach ($field['options'] as $optionValue => $optionLabel): ?>
                                                            <div class="form-check form-check-inline mt-1">
                                                                <input class="form-check-input<?php echo $invalid; ?>" type="radio" id="<?php echo $e($id . '-' . $optionValue); ?>" name="<?php echo $e($name); ?>" value="<?php echo $e($optionValue); ?>"<?php echo (string) $value === (string) $optionValue ? ' checked' : ''; ?>>
                                                                <label class="form-check-label" for="<?php echo $e($id . '-' . $optionValue); ?>"><?php echo $e($label($optionLabel)); ?></label>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    </div>
                                                    <?php break;

                                                case 'toggle': ?>
                                                    <div class="form-check form-switch mt-2">
                                                        <input type="hidden" name="<?php echo $e($name); ?>" value="0">
                                                        <input class="form-check-input<?php echo $invalid; ?>" type="checkbox" role="switch" id="<?php echo $e($id); ?>" name="<?php echo $e($name); ?>" value="1"<?php echo $value === true ? ' checked' : ''; ?>>
                                                    </div>
                                                    <?php break;

                                                case 'checkboxes': ?>
                                                    <div id="<?php echo $e($id); ?>" class="pt-1">
                                                        <?php foreach ($field['options'] as $optionValue => $optionLabel): ?>
                                                            <div class="form-check">
                                                                <input class="form-check-input<?php echo $invalid; ?>" type="checkbox" id="<?php echo $e($id . '-' . $optionValue); ?>" name="<?php echo $e($name); ?>[]" value="<?php echo $e($optionValue); ?>"<?php echo is_array($value) && in_array((string) $optionValue, array_map('strval', $value), true) ? ' checked' : ''; ?>>
                                                                <label class="form-check-label" for="<?php echo $e($id . '-' . $optionValue); ?>"><?php echo $e($label($optionLabel)); ?></label>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    </div>
                                                    <?php break;

                                                case 'secret':
                                                    $stored = is_string($value) && $value !== ''; ?>
                                                    <input class="form-control<?php echo $invalid; ?>" type="password" id="<?php echo $e($id); ?>" name="<?php echo $e($name); ?>" value="" autocomplete="new-password" spellcheck="false"
                                                        placeholder="<?php echo $e($stored ? $text('SETTING_SECRET_KEPT', 'Saved: leave empty to keep it') : $label($field['placeholder'])); ?>">
                                                    <?php if ($stored): ?>
                                                        <div class="form-check mt-1">
                                                            <input class="form-check-input" type="checkbox" id="<?php echo $e($id); ?>-clear" name="<?php echo $e($name); ?>__clear" value="1">
                                                            <label class="form-check-label small" for="<?php echo $e($id); ?>-clear"><?php echo $e($text('SETTING_SECRET_CLEAR', 'Delete the saved value')); ?></label>
                                                        </div>
                                                    <?php endif; ?>
                                                    <?php break;

                                                default:
                                                    $type = ['number' => 'number', 'email' => 'email', 'url' => 'url', 'time' => 'time'][$field['type']] ?? 'text';
                                                    $attributes = $type === 'number'
                                                        ? ($field['min'] !== null ? ' min="' . $e($field['min']) . '"' : '') . ($field['max'] !== null ? ' max="' . $e($field['max']) . '"' : '') . ' step="' . $e($field['step']) . '"'
                                                        : ' maxlength="' . (int) $field['maxlength'] . '"';
                                                    $input = '<input class="form-control' . $invalid . '" type="' . $type . '" id="' . $e($id) . '" name="' . $e($name) . '" value="' . $e(is_float($value) ? rtrim(rtrim(sprintf('%.4F', $value), '0'), '.') : $value) . '"' . $attributes . $placeholder . '>';
                                                    if ($field['suffix'] !== ''): ?>
                                                        <div class="input-group" style="max-width: 16rem">
                                                            <?php echo $input; ?>
                                                            <span class="input-group-text"><?php echo $e($label($field['suffix'])); ?></span>
                                                        </div>
                                                    <?php else:
                                                        echo $input;
                                                    endif;
                                            endswitch; ?>
                                            <?php if ($error !== null): ?>
                                                <div class="invalid-feedback d-block"><?php echo $e($error); ?></div>
                                            <?php endif; ?>
                                            <?php if ($field['notice'] !== ''): ?>
                                                <div class="form-text text-muted"><?php echo $e($label($field['notice'])); ?></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </form>
        </main>
    </div>
</div>

<script>
    (function () {
        'use strict';

        var form = document.querySelector('[data-extension-settings]');
        if (!form) {
            return;
        }
        var tabInput = form.querySelector('[data-settings-tab]');

        // The tab shown is kept when saving and in the address.
        form.querySelectorAll('[data-tab]').forEach(function (link) {
            link.addEventListener('shown.bs.tab', function () {
                tabInput.value = link.getAttribute('data-tab');
                history.replaceState(null, '', '#' + tabInput.value);
            });
        });
        var hash = window.location.hash.slice(1);
        var fromHash = hash !== '' ? form.querySelector('[data-tab="' + CSS.escape(hash) + '"]') : null;
        if (fromHash && window.bootstrap && window.bootstrap.Tab) {
            window.bootstrap.Tab.getOrCreateInstance(fromHash).show();
            tabInput.value = hash;
        }

        function row(name) {
            return form.querySelector('[data-setting-name="' + CSS.escape(name) + '"]');
        }

        function valueOf(name) {
            var element = row(name);
            if (!element) {
                return null;
            }
            switch (element.getAttribute('data-setting-type')) {
                case 'toggle':
                    return element.querySelector('input[type="checkbox"]').checked;
                case 'checkboxes':
                    return Array.prototype.map.call(element.querySelectorAll('input:checked'), function (input) {
                        return input.value;
                    });
                case 'radio':
                    var checked = element.querySelector('input:checked');
                    return checked ? checked.value : '';
                default:
                    var field = element.querySelector('input, select, textarea');
                    return field ? field.value : '';
            }
        }

        function isShown(name, depth) {
            var element = row(name);
            if (!element || depth > 10) {
                return true;
            }
            var condition = element.getAttribute('data-show-if');
            if (!condition) {
                return true;
            }
            condition = JSON.parse(condition);
            if (!isShown(condition.field, depth + 1)) {
                return false;
            }
            var value = valueOf(condition.field);
            return condition.values.some(function (expected) {
                return Array.isArray(value) ? value.indexOf(String(expected)) >= 0 : value === expected || String(value) === String(expected);
            });
        }

        function refresh() {
            form.querySelectorAll('[data-show-if]').forEach(function (element) {
                element.hidden = !isShown(element.getAttribute('data-setting-name'), 0);
            });
        }

        form.addEventListener('change', refresh);
        refresh();
    })();
</script>
