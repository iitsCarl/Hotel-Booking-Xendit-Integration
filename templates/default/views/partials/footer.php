<?php

use Pandao\Common\Utils\HtmlUtils;
use Pandao\Common\Utils\UrlUtils;

debug_backtrace() || die('Direct access not permitted'); ?>

<footer class="footer-2 footer-wrap">
    <div class="footer-widgets-wrapper text-white">
        <div class="container">
            <!-- FOOTER WIDGETS -->
            <div class="row">
                <?php $hasFourthFooterColumn = !empty($myPage->widgets['footer_col_4']); ?>
                <!-- / FOOTER WIDGET COL 1 -->
                <div class="col-sm-6 col-12 <?php echo $hasFourthFooterColumn ? 'col-xl-3' : 'col-xl-3 pe-xl-0'; ?>">
                    <div class="single-footer-wid site_info_widget">

                        <?php $myPage->renderWidgets('footer_col_1'); ?>

                    </div>
                </div>
                <!-- / FOOTER WIDGET COL 2 -->
                <div class="col-sm-6 col-12 <?php echo $hasFourthFooterColumn ? 'col-xl-3' : 'offset-xl-1 col-xl-3 ps-xl-5'; ?>">
                    <div class="single-footer-wid site_info_widget">

                        <?php $myPage->renderWidgets('footer_col_2'); ?>

                    </div>
                </div>
                <!-- / FOOTER WIDGET COL 3 -->
                <div class="col-sm-6 col-12 <?php echo $hasFourthFooterColumn ? 'col-xl-3' : 'col-xl-4 offset-xl-1'; ?>">
                    <div class="single-footer-wid site_info_widget">

                        <?php $myPage->renderWidgets('footer_col_3'); ?>

                    </div>
                </div>
                <?php
                if ($hasFourthFooterColumn) { ?>
                    <!-- / FOOTER WIDGET COL 4 -->
                    <div class="col-sm-6 col-xl-3 col-12">
                        <div class="single-footer-wid site_info_widget">

                            <?php $myPage->renderWidgets('footer_col_4'); ?>

                        </div>
                    </div>
                    <?php
                } ?>
            </div>
            <!-- / FOOTER WIDGETS -->
        </div>
    </div>
    <div class="footer-bottom">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-12 text-center">
                    <div class="copyright-info">
                        <p>
                            <?php

                            echo '&copy; ' . date('Y') . ' ' . HtmlUtils::escape(PMS_OWNER) . ' — '
                                . HtmlUtils::escape($siteContext->texts['ALL_RIGHTS_RESERVED'] ?? '') . '. '
                                . HtmlUtils::escape($siteContext->texts['CREATION'] ?? ''); ?>

                            <a href="https://www.pandao.eu" target="_blank" rel="noopener"><img data-src="<?php echo HtmlUtils::url(UrlUtils::withTemplateAssetVersion(DOCBASE . 'assets/images/pandao-creation-icon.png')); ?>" alt="PANDAO" width="100" height="20" class="lazy"></a>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</footer>

<?php include(__DIR__ . '/popup.php'); ?>

<a href="#" id="toTop" aria-label="Go to top"><i class="fa-light fa-fw fa-angle-up"></i></a>

<?php
// Texts of the cookie banner: those of the Texts module (COOKIES_*), else
// French or English after the language of the page.
$cookieContext = $siteContext ?? Pandao\Services\SiteContext::get();
$cookieText = static function (string $name, string $fr, string $en) use ($cookieContext): string {
    return HtmlUtils::escape($cookieContext->text($name, ['fr' => $fr, 'en' => $en]));
};
// The privacy policy page (page model "privacy"), unless the site gives another address.
$cookiePolicyUrl = $cookieContext->text('COOKIES_POLICY_URL');
if ($cookiePolicyUrl === '') {
    $cookiePolicyUrl = $cookieContext->pagePath('privacy');
}
if (PMS_ENABLE_COOKIES_NOTICE == 1) { ?>

    <div id="cookie-banner" class="cookie-banner d-none" role="dialog" aria-live="polite" aria-label="<?php echo $cookieText('COOKIES_BANNER_LABEL', 'Bandeau cookies', 'Cookie banner'); ?>">
        <div class="container pt-3 pb-3">
            <p>
                <?php echo $cookieText('COOKIES_BANNER_TEXT', 'Nous utilisons des cookies pour mesurer l’audience et personnaliser le contenu. Vous pouvez accepter, refuser ou personnaliser vos choix.', 'We use cookies to measure our audience and personalise content. You can accept, refuse or customise your choices.'); ?>
                <?php if ($cookiePolicyUrl !== ''): ?>
                    <a href="<?php echo HtmlUtils::url($cookiePolicyUrl); ?>" target="_blank" rel="noopener"><?php echo $cookieText('COOKIES_MORE_INFO', 'En savoir plus', 'Learn more'); ?></a>.
                <?php endif; ?>
            </p>
            <div class="cookie-actions">
                <button type="button" id="cookie-accept-all" class="btn"><?php echo $cookieText('COOKIES_ACCEPT_ALL', 'Tout accepter', 'Accept all'); ?></button>
                <?php // Refusing is as easy as accepting (CNIL, EDPB): same place, same look. ?>
                <button type="button" id="cookie-reject-all" class="btn"><?php echo $cookieText('COOKIES_REJECT_ALL', 'Tout refuser', 'Reject all'); ?></button>
                <button type="button" id="cookie-customize" class="btn"><?php echo $cookieText('COOKIES_CUSTOMIZE', 'Personnaliser', 'Customise'); ?></button>
            </div>
        </div>
    </div>

    <div id="cookie-modal" class="cookie-modal d-none" role="dialog" aria-modal="true" aria-labelledby="cookie-modal-title">
        <div class="cookie-modal__panel">
            <h2 id="cookie-modal-title"><?php echo $cookieText('COOKIES_PREFERENCES', 'Préférences cookies', 'Cookie preferences'); ?></h2>

            <div class="cookie-group">
                <label class="cookie-switch">
                    <input type="checkbox" checked disabled>
                    <span><?php echo $cookieText('COOKIES_NECESSARY', 'Nécessaires', 'Necessary'); ?></span>
                </label>
                <p class="cookie-help"><?php echo $cookieText('COOKIES_NECESSARY_HELP', 'Indispensables au fonctionnement du site (toujours actifs).', 'Required for the site to work (always on).'); ?></p>
            </div>

            <div class="cookie-group">
                <label class="cookie-switch">
                    <input type="checkbox" id="consent-analytics">
                    <span><?php echo $cookieText('COOKIES_STATISTICS', 'Statistiques', 'Statistics'); ?></span>
                </label>
                <p class="cookie-help"><?php echo $cookieText('COOKIES_STATISTICS_HELP', 'Mesure d’audience (ex. Google Analytics).', 'Audience measurement (e.g. Google Analytics).'); ?></p>
            </div>

            <div class="cookie-group">
                <label class="cookie-switch">
                    <input type="checkbox" id="consent-marketing">
                    <span><?php echo $cookieText('COOKIES_MARKETING', 'Marketing', 'Marketing'); ?></span>
                </label>
                <p class="cookie-help"><?php echo $cookieText('COOKIES_MARKETING_HELP', 'Personnalisation, retargeting (ex. Meta Pixel).', 'Personalisation, retargeting (e.g. Meta Pixel).'); ?></p>
            </div>

            <div class="cookie-modal__actions">
                <button type="button" id="cookie-save" class="btn btn-accept"><?php echo $cookieText('COOKIES_SAVE', 'Enregistrer', 'Save'); ?></button>
                <button type="button" id="cookie-cancel" class="btn btn-secondary"><?php echo $cookieText('COOKIES_CANCEL', 'Annuler', 'Cancel'); ?></button>
            </div>
        </div>
    </div>
    <?php
} ?>
<button type="button" id="cookie-open" class="cookie-open d-none" aria-haspopup="dialog"><i class="fa-light fa-cog"></i> <?php echo $cookieText('COOKIES_OPEN', 'Cookies', 'Cookies'); ?></button>

<?php
// Self-hosted, pinned libraries. bootstrap.bundle.min.js already contains Popper.
foreach ([
    'assets/vendor/jquery/jquery-3.7.1.min.js',
    'assets/vendor/js-cookie/js.cookie-3.0.5.min.js',
    'assets/vendor/jquery-lazy/jquery.lazy-1.7.11.min.js',
    'assets/js/bootstrap.bundle.min.js',
    'assets/vendor/magnific-popup/jquery.magnific-popup-1.2.0.min.js',
    'assets/vendor/jquery-appear/jquery.appear-0.4.1.min.js',
    'assets/vendor/jquery-matchheight/jquery.matchHeight-0.7.2.min.js',
    'assets/js/plugins/meanmenu/meanmenu.min.js',
    'assets/vendor/imagesloaded/imagesloaded-5.0.0.pkgd.min.js',
    'assets/js/plugins/imagefill/js/jquery-imagefill.min.js'
] as $script) { ?>
<script src="<?php echo HtmlUtils::url(UrlUtils::withTemplateAssetVersion(DOCBASE . $script)); ?>"></script>
<?php } ?>

<?php foreach (Pandao\Core\Services\AssetsManager::getJs() as $js) echo '<script src="' . HtmlUtils::url(UrlUtils::withTemplateAssetVersion($js)) . '"></script>' . "\n"; ?>

<script src="<?php echo HtmlUtils::url(UrlUtils::withTemplateAssetVersion(DOCBASE . 'common/js/utils.min.js')); ?>"></script>
<script src="<?php echo HtmlUtils::url(UrlUtils::withTemplateAssetVersion(DOCBASE . 'assets/js/main.min.js')); ?>"></script>

<script>
    $(function() {
        const errorMessage = <?php echo json_encode((string) ($msg_error ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const successMessage = <?php echo json_encode((string) ($msg_success ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const fieldNotices = <?php echo json_encode((array) ($field_notice ?? []), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

        if (errorMessage) {
            $('.alert-danger').text(errorMessage).slideDown();
            setTimeout(function() {
                $('html, body').animate({
                    scrollTop: ($('.alert-danger').position().top - 230) + 'px'
                })
            }, 800);
        }
        if (successMessage) {
            $('.alert-success').text(successMessage).slideDown();
            setTimeout(function() {
                $('html, body').animate({
                    scrollTop: ($('.alert-success').position().top - 230) + 'px'
                })
            }, 800);
        }
        Object.keys(fieldNotices).forEach(function(field) {
            $('.field-notice').filter(function() {
                return $(this).attr('rel') === field;
            }).text(fieldNotices[field]).fadeIn('slow').parent().addClass('error')
                .find('.form-control, .form-select').addClass('is-invalid');
        });
    });
</script>
<?php Pandao\Common\Core\Extensions\Hooks::dispatch('front.footer', $siteContext ?? Pandao\Services\SiteContext::get()); ?>
</body>

</html>
