<?php

use DevCarl\Common\Utils\HtmlUtils;

debug_backtrace() || die('Direct access not permitted');

/**
 * Exchange rates of the currencies of the site: the rate of the European
 * Central Bank, the rate typed instead, and the rate used.
 *
 * @var string $rateMain Main currency of the site.
 * @var array<int,array{code:string,sign:string,main:bool,bank:?float,typed:?float,used:?float}> $rateRows
 * @var array{date:string,rates:array<string,float>,checked:int,error:string} $rateBank
 */
$text = static function ($key, $fallback) use ($adminContext) {
    $value = $adminContext->texts[$key] ?? '';
    return is_string($value) && $value !== '' ? $value : $fallback;
};
$e = static function ($value) {
    return HtmlUtils::escape((string) $value);
};
$number = static function (?float $rate): string {
    return $rate === null ? '' : rtrim(rtrim(number_format($rate, 6, '.', ''), '0'), '.');
};
?>
<div class="container-fluid mr-exchange-rates">
    <div class="row">
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-5">
            <?php
            ob_start(); ?>
                <a class="btn btn-outline-primary" href="module=currency&amp;view=list"><i class="fa-light fa-coins"></i> <?php echo $e($text('CURRENCIES', 'Currencies')); ?></a>
            <?php
            $contentHeaderActions = (string) ob_get_clean();
            $contentHeaderTitle = $text('MR_RATES_TITLE', 'Exchange rates');
            $contentHeaderIcon = 'coins';
            require SYSBASE . PMS_ADMIN_FOLDER . '/views/partials/content_header.php';
            ?>

            <div class="alert-container">
                <div class="alert alert-success alert-dismissible fade show" role="alert"></div>
                <div class="alert alert-warning alert-dismissible fade show" role="alert"></div>
                <div class="alert alert-danger alert-dismissible fade show" role="alert"></div>
            </div>

            <p class="text-muted small"><i class="fa-light fa-circle-info"></i> <?php echo $e(sprintf($text('MR_RATES_HELP', 'The prices of the site are in %1$s. A visitor who chooses another currency sees them converted at an indicative rate, and pays in %1$s. The rates come from the European Central Bank every working day; a rate typed here wins over it, and is the only one for a currency the Bank does not publish.'), $rateMain)); ?></p>

            <?php if (!$rateSelector): ?>
                <div class="alert alert-info"><?php echo $e($text('MR_RATES_SELECTOR_OFF', 'Visitors cannot choose a currency yet: turn on the choice of the currency in the Settings of the site.')); ?></div>
            <?php endif; ?>

            <?php if ($rateRows === []): ?>
                <p class="text-muted"><?php echo $e($text('MR_RATES_NONE', 'The site has only its main currency. Add the currencies to offer in the Currencies module.')); ?></p>
            <?php else: ?>
                <section class="card admin-panel-card mb-3">
                    <div class="card-body d-flex flex-wrap align-items-center gap-3">
                        <div class="flex-fill small">
                            <?php if ($rateBank['date'] !== ''): ?>
                                <strong><?php echo $e(sprintf($text('MR_RATES_BANK_DATE', 'Rates of the European Central Bank of %s'), $rateBank['date'])); ?></strong>
                                <?php if (!$rateBankRecent): ?>
                                    <span class="badge bg-warning text-dark ms-1"><?php echo $e($text('MR_RATES_BANK_OLD', 'Too old: not used')); ?></span>
                                <?php endif; ?>
                            <?php else: ?>
                                <strong><?php echo $e($text('MR_RATES_BANK_NEVER', 'The rates of the European Central Bank have not been read yet.')); ?></strong>
                            <?php endif; ?>
                            <?php if ($rateBank['checked'] > 0): ?>
                                <br><span class="text-muted"><?php echo $e(sprintf($text('MR_RATES_BANK_CHECKED', 'Last reading: %s'), date('Y-m-d H:i', $rateBank['checked']))); ?></span>
                            <?php endif; ?>
                            <?php if ($rateBank['error'] !== ''): ?>
                                <br><span class="text-danger"><i class="fa-light fa-triangle-exclamation"></i> <?php echo $e($text('MR_RATES_BANK_ERROR', 'The last reading failed: the host of the site may block the calls to the outside. The rates read before, or typed here, are used.')); ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if ($rateEdit): ?>
                            <form method="post" action="module=exchange_rate&amp;view=list&amp;action=refresh">
                                <input type="hidden" name="csrf_token" value="<?php echo $e($csrf_token); ?>">
                                <button type="submit" class="btn btn-outline-primary btn-sm"><i class="fa-light fa-arrows-rotate"></i> <?php echo $e($text('MR_RATES_REFRESH', 'Read the rates now')); ?></button>
                            </form>
                        <?php endif; ?>
                    </div>
                </section>

                <form method="post" action="module=exchange_rate&amp;view=list&amp;action=save">
                    <input type="hidden" name="csrf_token" value="<?php echo $e($csrf_token); ?>">
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead>
                                <tr>
                                    <th scope="col"><?php echo $e($text('MR_RATES_CURRENCY', 'Currency')); ?></th>
                                    <th scope="col"><?php echo $e($text('MR_RATES_BANK', 'Rate of the Bank')); ?></th>
                                    <th scope="col"><?php echo $e($text('MR_RATES_TYPED', 'Your rate')); ?></th>
                                    <th scope="col"><?php echo $e($text('MR_RATES_EXAMPLE', 'Price shown')); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($rateRows as $row):
                                    $id = 'rate-' . strtolower($row['code']); ?>
                                    <tr>
                                        <th scope="row"><?php echo $e($row['code']); ?> <span class="text-muted fw-normal"><?php echo $e($row['sign']); ?></span></th>
                                        <td><?php echo $row['bank'] !== null
                                            ? $e('1 ' . $rateMain . ' = ' . $number($row['bank']) . ' ' . $row['code'])
                                            : '<span class="text-muted">' . $e($text('MR_RATES_BANK_MISSING', 'Not published by the Bank')) . '</span>'; ?></td>
                                        <td style="min-width: 12rem">
                                            <label class="visually-hidden" for="<?php echo $e($id); ?>"><?php echo $e(sprintf($text('MR_RATES_TYPED_FOR', 'Your rate for %s'), $row['code'])); ?></label>
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text">1 <?php echo $e($rateMain); ?> =</span>
                                                <input type="text" inputmode="decimal" class="form-control" id="<?php echo $e($id); ?>" name="rate[<?php echo $e($row['code']); ?>]"
                                                    value="<?php echo $e($number($row['typed'])); ?>" placeholder="<?php echo $e($number($row['bank'])); ?>" maxlength="16"<?php echo $rateEdit ? '' : ' disabled'; ?>>
                                                <span class="input-group-text"><?php echo $e($row['code']); ?></span>
                                            </div>
                                        </td>
                                        <td>
                                            <?php if ($row['used'] !== null): ?>
                                                <?php echo $e('100 ' . $rateMain . ' → ' . number_format(100 * $row['used'], 2, '.', ' ') . ' ' . $row['code']); ?>
                                            <?php else: ?>
                                                <span class="text-danger small"><?php echo $e(sprintf($text('MR_RATES_NO_RATE', 'No rate: prices stay in %s'), $rateMain)); ?></span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <p class="small text-muted"><?php echo $e($text('MR_RATES_TYPED_HELP', 'Leave a rate empty to follow the Bank. Type your own to round it, or to add a margin for the cost of the exchange.')); ?></p>
                    <?php if ($rateEdit): ?>
                        <button type="submit" class="btn btn-primary"><i class="fa-light fa-floppy-disk"></i> <?php echo $e($text('MR_RATES_SAVE', 'Save the rates')); ?></button>
                    <?php endif; ?>
                </form>
            <?php endif; ?>
        </main>
    </div>
</div>
