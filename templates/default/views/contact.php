<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\UrlUtils;

$mapLocations = [];
foreach ($locations as $location) {
    $mapLocations[] = [
        (string) $location->name,
        (string) $location->address,
        is_numeric($location->lat) ? (float) $location->lat : null,
        is_numeric($location->lng) ? (float) $location->lng : null
    ];
}
?>
<section id="page">
    
    <?php
    require_once UrlUtils::getFromTemplate('views/partials/page_header.php', false);
        
    //-----------------------------------
    // Widgets before the main content
    $myPage->renderWidgets('main_before'); ?>
    
    <div class="content section-padding">
        <div class="container">
            
            <?php
            if(!empty($myPage->text)){ ?>
                <div class="clearfix mb20"><?php echo $myPage->text; ?></div>
                <?php
            } ?>
            
            <div class="row">
                <form method="post" action="<?php echo HtmlUtils::url($myPage->path); ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo HtmlUtils::escape($csrf_token); ?>">
                    <input type="hidden" name="captchaHoney" value="" class="hide">
                    <div class="col-sm-6 offset-sm-3">

                        <div class="alert alert-success" style="display:none;"></div>
                        <div class="alert alert-danger" style="display:none;"></div>

                        <div class="form-group mb-3">
                            <div class="input-group">
                                <span class="input-group-text"><i class="fa-light fa-fw fa-user"></i></span>
                                <input type="text" class="form-control" name="name" value="<?php echo htmlspecialchars($contactForm->name, ENT_QUOTES, 'UTF-8'); ?>" placeholder="<?php echo htmlspecialchars($siteContext->texts['LASTNAME']." ".$siteContext->texts['FIRSTNAME'], ENT_QUOTES, 'UTF-8'); ?> *">
                            </div>
                            <div class="field-notice" rel="name"></div>
                        </div>
                        <div class="form-group mb-3">
                            <div class="input-group">
                                <span class="input-group-text"><i class="fa-light fa-fw fa-envelope"></i></span>
                                <input type="text" class="form-control" name="email" value="<?php echo htmlspecialchars($contactForm->email, ENT_QUOTES, 'UTF-8'); ?>" placeholder="<?php echo htmlspecialchars($siteContext->texts['EMAIL'], ENT_QUOTES, 'UTF-8'); ?> *">
                            </div>
                            <div class="field-notice" rel="email"></div>
                        </div>
                        <div class="form-group mb-3">
                            <div class="input-group">
                                <span class="input-group-text"><i class="fa-light fa-fw fa-home"></i></span>
                                <textarea class="form-control" name="address" placeholder="<?php echo htmlspecialchars($siteContext->texts['ADDRESS'].", ".$siteContext->texts['POSTCODE'].", ".$siteContext->texts['CITY'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($contactForm->address, ENT_QUOTES, 'UTF-8'); ?></textarea>
                            </div>
                            <div class="field-notice" rel="address"></div>
                        </div>
                        <div class="form-group mb-3">
                            <div class="input-group">
                                <span class="input-group-text"><i class="fa-light fa-fw fa-phone"></i></span>
                                <input type="text" class="form-control" name="phone" value="<?php echo htmlspecialchars($contactForm->phone, ENT_QUOTES, 'UTF-8'); ?>" placeholder="<?php echo htmlspecialchars($siteContext->texts['PHONE'], ENT_QUOTES, 'UTF-8'); ?>">
                            </div>
                            <div class="field-notice" rel="phone"></div>
                        </div>
                        <div class="form-group mb-3">
                            <div class="input-group">
                                <span class="input-group-text"><i class="fa-light fa-fw fa-circle-question"></i></span>
                                <input type="text" class="form-control" name="subject" value="<?php echo htmlspecialchars($contactForm->subject, ENT_QUOTES, 'UTF-8'); ?>" placeholder="<?php echo htmlspecialchars($siteContext->texts['SUBJECT'], ENT_QUOTES, 'UTF-8'); ?>">
                            </div>
                            <div class="field-notice" rel="subject"></div>
                        </div>
                        <div class="form-group mb-3">
                            <div class="input-group">
                                <span class="input-group-text"><i class="fa-light fa-fw fa-quote-left"></i></span>
                                <textarea class="form-control" name="msg" placeholder="<?php echo htmlspecialchars($siteContext->texts['MESSAGE'], ENT_QUOTES, 'UTF-8'); ?> *" rows="4"><?php echo htmlspecialchars($contactForm->msg, ENT_QUOTES, 'UTF-8'); ?></textarea>
                            </div>
                            <div class="field-notice" rel="msg"></div>
                        </div>
                        <div class="form-group mb-3">
                            <input class="form-check-input" type="checkbox" name="privacy_agreement" value="1"<?php if($contactForm->privacy_agreement) echo ' checked="checked"'; ?>> <?php echo HtmlUtils::sanitizeRichText($siteContext->texts['PRIVACY_POLICY_AGREEMENT'] ?? ''); ?>
                            <div class="field-notice" rel="privacy_agreement"></div>
                        </div>
                        <input type="hidden" id="g-recaptcha-response" name="g-recaptcha-response"> 
                        <div class="form-group row">
                            <span class="col-sm-12 text-center">
                                <button type="submit" class="btn btn-primary" name="send" value="1"><?php echo HtmlUtils::escape($siteContext->texts['SEND'] ?? ''); ?></button><br><br>
                                <i> * <?php echo HtmlUtils::escape($siteContext->texts['REQUIRED_FIELD'] ?? ''); ?></i>
                            </span>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</section>

<script>
    const pms_locations = <?php echo json_encode($mapLocations, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>

<?php
if(!empty($locations) && PMS_GMAPS_API_KEY) { ?>

    <div id="contact-map-wrap"></div><div id="map-marker"></div>

    <?php
} ?>
