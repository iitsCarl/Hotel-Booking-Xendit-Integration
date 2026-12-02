<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Extensions\Multiresorts\Booking\SearchRequest;
use DevCarl\Extensions\Multiresorts\Controllers\HotelsController;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;
use DevCarl\Extensions\Multiresorts\ViewHelper;

debug_backtrace() || die('Direct access not permitted');

/**
 * Stay search bar (GET). Without script, the dates are two date fields; the
 * script turns them into one range field with a calendar.
 *
 * @var SearchRequest $search
 * @var string $searchAction Path of the page showing the results.
 * @var array|null $searchDestinations Destinations offered (hotels page), null elsewhere.
 * @var array|null $searchFilters Filters of the hotels page (stars, budget, theme and the themes offered), null elsewhere.
 * @var array{full:string[],closed:string[]}|null $searchCalendar Nights that cannot be booked (hotel page), marked in the calendar.
 * @var string $searchKey Distinguishes two forms leading to the same page (a widget beside the form of the page).
 * @var bool $searchAutosubmit Whether choosing a destination sends the form (hotels page), true by default.
 * @var string $searchClass Classes added to the form, such as the variant of a widget.
 */
ViewHelper::addSearchAssets();
$searchToday = Stay::today();
$searchId = 'mr-search-' . substr(md5($searchAction . ($searchKey ?? '')), 0, 6);
$searchAutosubmitAttribute = ($searchAutosubmit ?? true) ? ' data-mr-autosubmit' : '';
$searchChildren = max($search->children, count($search->childrenAges));
$searchDestinations = $searchDestinations ?? null;
$searchFilters = $searchFilters ?? null;
$t = static function (string $key, string $fallback): string {
    return HtmlUtils::escape(ViewHelper::text($key, $fallback));
};
$searchCalendar = $searchCalendar ?? null;
$searchCalendarData = $searchCalendar !== null
    ? ' data-full-nights="' . HtmlUtils::escape((string) json_encode($searchCalendar['full'])) . '" data-closed-nights="' . HtmlUtils::escape((string) json_encode($searchCalendar['closed'])) . '"'
        . ' data-full="' . $t('MR_CALENDAR_FULL', 'Full') . '" data-closed="' . $t('MR_CALENDAR_CLOSED', 'Not for sale') . '" data-legend="' . $t('MR_CALENDAR_LEGEND', 'The marked nights cannot be booked; you can still leave on that day.') . '"'
    : '';
?>
<form class="mr-search<?php echo isset($searchClass) && $searchClass !== '' ? ' ' . HtmlUtils::escape($searchClass) : ''; ?>" method="get" action="<?php echo HtmlUtils::url($searchAction); ?>" data-mr-search novalidate>
    <?php if ($search->errors !== []): ?>
        <div class="alert alert-warning mb-3" role="alert">
            <?php foreach ($search->errors as $searchError): ?>
                <div><?php echo $t($searchError, $searchError); ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <div class="mr-search__bar">
        <?php if ($searchDestinations !== null): ?>
            <div class="mr-field mr-field--destination">
                <label for="<?php echo $searchId; ?>-destination"><i class="fa-light fa-location-dot" aria-hidden="true"></i> <?php echo $t('MR_DESTINATION', 'Destination'); ?></label>
                <select id="<?php echo $searchId; ?>-destination" name="destination"<?php echo $searchAutosubmitAttribute; ?>>
                    <option value=""><?php echo $t('MR_ALL_DESTINATIONS', 'All destinations'); ?></option>
                    <?php foreach ($searchDestinations as $destination): ?>
                        <option value="<?php echo (int) $destination->id; ?>"<?php echo (int) $destination->id === (int) ($searchFilters['destination'] ?? 0) ? ' selected' : ''; ?>><?php echo HtmlUtils::escape($destination->title); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <div class="mr-field mr-field--dates" data-mr-dates data-locale="<?php echo HtmlUtils::escape(defined('PMS_LANG_TAG') ? (string) PMS_LANG_TAG : 'en'); ?>" data-nights="<?php echo $t('MR_N_NIGHTS', '%d nights'); ?>" data-night="<?php echo $t('MR_N_NIGHT', '%d night'); ?>" data-placeholder="<?php echo $t('MR_CHOOSE_STAY_DATES', 'Arrival – departure'); ?>"<?php echo $searchCalendarData; ?>>
            <label for="<?php echo $searchId; ?>-arrival"><i class="fa-light fa-calendar" aria-hidden="true"></i> <?php echo $t('MR_STAY_DATES', 'Dates of stay'); ?></label>
            <div class="mr-field__pair">
                <input type="date" id="<?php echo $searchId; ?>-arrival" name="arrival" value="<?php echo HtmlUtils::escape($search->arrival); ?>" min="<?php echo HtmlUtils::escape($searchToday); ?>" aria-label="<?php echo $t('MR_CHECK_IN', 'Check-in'); ?>" required data-mr-arrival>
                <span class="mr-field__arrow" aria-hidden="true">→</span>
                <input type="date" name="departure" value="<?php echo HtmlUtils::escape($search->departure); ?>" min="<?php echo HtmlUtils::escape(Stay::addDays($searchToday, 1)); ?>" aria-label="<?php echo $t('MR_CHECK_OUT', 'Check-out'); ?>" required data-mr-departure>
            </div>
        </div>
        <div class="mr-field mr-field--small">
            <label for="<?php echo $searchId; ?>-adults"><i class="fa-light fa-user" aria-hidden="true"></i> <?php echo $t('MR_ADULTS', 'Adults'); ?></label>
            <select id="<?php echo $searchId; ?>-adults" name="adults">
                <?php for ($count = 1; $count <= SearchRequest::MAX_ADULTS; $count++): ?>
                    <option value="<?php echo $count; ?>"<?php echo $count === $search->adults ? ' selected' : ''; ?>><?php echo $count; ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <div class="mr-field mr-field--small">
            <label for="<?php echo $searchId; ?>-children"><i class="fa-light fa-child-reaching" aria-hidden="true"></i> <?php echo $t('MR_CHILDREN', 'Children'); ?></label>
            <select id="<?php echo $searchId; ?>-children" name="children" data-mr-children>
                <?php for ($count = 0; $count <= SearchRequest::MAX_CHILDREN; $count++): ?>
                    <option value="<?php echo $count; ?>"<?php echo $count === $searchChildren ? ' selected' : ''; ?>><?php echo $count; ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-primary mr-search__submit"><i class="fa-light fa-magnifying-glass" aria-hidden="true"></i> <?php echo $t('MR_SEARCH_SUBMIT', 'Search'); ?></button>
    </div>
    <div class="mr-search__ages<?php echo $searchChildren === 0 ? ' d-none' : ''; ?>" data-mr-ages data-label="<?php echo $t('MR_CHILD_AGE', 'Age of child %d'); ?>" data-placeholder="<?php echo $t('MR_AGE', 'Age'); ?>" data-years="<?php echo $t('MR_AGE_YEARS', '%d years'); ?>" data-max-age="<?php echo Stay::MAX_CHILD_AGE; ?>">
        <span class="mr-search__ages-hint"><?php echo $t('MR_AGES_HINT', 'Age of the children at the end of the stay:'); ?></span>
        <?php for ($index = 0; $index < $searchChildren; $index++):
            $selectedAge = $search->childrenAges[$index] ?? null; ?>
            <label class="mr-search__age">
                <span class="visually-hidden"><?php echo HtmlUtils::escape(sprintf(ViewHelper::text('MR_CHILD_AGE', 'Age of child %d'), $index + 1)); ?></span>
                <select name="ages[]" required>
                    <option value=""><?php echo $t('MR_AGE', 'Age'); ?></option>
                    <?php for ($age = 0; $age <= Stay::MAX_CHILD_AGE; $age++): ?>
                        <option value="<?php echo $age; ?>"<?php echo $selectedAge === $age ? ' selected' : ''; ?>><?php echo HtmlUtils::escape(sprintf(ViewHelper::text('MR_AGE_YEARS', '%d years'), $age)); ?></option>
                    <?php endfor; ?>
                </select>
            </label>
        <?php endfor; ?>
    </div>
    <?php if ($searchFilters !== null): ?>
        <div class="mr-search__filters">
            <label>
                <span><i class="fa-light fa-star" aria-hidden="true"></i> <?php echo $t('MR_FILTER_STARS', 'Stars'); ?></span>
                <select name="stars" data-mr-autosubmit>
                    <option value=""><?php echo $t('MR_ALL_CATEGORIES', 'All categories'); ?></option>
                    <?php for ($stars = 2; $stars <= 5; $stars++): ?>
                        <option value="<?php echo $stars; ?>"<?php echo $stars === $searchFilters['stars'] ? ' selected' : ''; ?>><?php echo HtmlUtils::escape(sprintf(ViewHelper::text('MR_STARS_MIN', '%d stars and more'), $stars)); ?></option>
                    <?php endfor; ?>
                </select>
            </label>
            <label>
                <span><i class="fa-light fa-coins" aria-hidden="true"></i> <?php echo $t('MR_FILTER_BUDGET', 'Budget per night'); ?></span>
                <select name="budget" data-mr-autosubmit>
                    <option value=""><?php echo $t('MR_ANY_BUDGET', 'Any budget'); ?></option>
                    <?php foreach (HotelsController::BUDGETS as $budget): ?>
                        <option value="<?php echo $budget; ?>"<?php echo $budget === $searchFilters['budget'] ? ' selected' : ''; ?>><?php echo HtmlUtils::escape(sprintf(ViewHelper::text('MR_BUDGET_MAX', 'Up to %s'), strip_tags(ViewHelper::price((float) $budget)))); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <?php if (($searchFilters['themes'] ?? []) !== []): ?>
                <label>
                    <span><i class="fa-light fa-tag" aria-hidden="true"></i> <?php echo $t('MR_FILTER_THEME', 'Theme'); ?></span>
                    <select name="tag" data-mr-autosubmit>
                        <option value=""><?php echo $t('MR_ALL_THEMES', 'All themes'); ?></option>
                        <?php foreach ($searchFilters['themes'] as $themeId => $themeName): ?>
                            <option value="<?php echo (int) $themeId; ?>"<?php echo (int) $themeId === (int) ($searchFilters['tag'] ?? 0) ? ' selected' : ''; ?>><?php echo HtmlUtils::escape($themeName); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</form>
