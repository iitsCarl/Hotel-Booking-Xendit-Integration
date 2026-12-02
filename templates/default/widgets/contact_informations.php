<?php

use DevCarl\Common\Utils\HtmlUtils;

debug_backtrace() || die ('Direct access not permitted');

$siteContext = DevCarl\Services\SiteContext::get(); ?>

<div itemscope itemtype="http://schema.org/Corporation">
    <meta itemprop="name" content="<?php echo HtmlUtils::escape(PMS_OWNER); ?>">
    <div class="wid-title">
        <h3><?php echo HtmlUtils::escape($siteContext->texts['GET_IN_TOUCH'] ?? ''); ?></h3>
    </div>
    <address>
        <div class="contact-us">
            <?php
            if(PMS_PHONE != '' || PMS_MOBILE != ''){ ?>
                <div class="single-contact-info">
                    <div class="icon">
                        <i class="fal fa-phone"></i>
                    </div>
                    <div class="contact-info"> 
                        <?php if(PMS_PHONE != ''){ ?>
                            <p><a href="tel:<?php echo HtmlUtils::escape(preg_replace('/[^0-9+]/', '', (string) PMS_PHONE)); ?>" itemprop="telephone" dir="ltr"><?php echo HtmlUtils::escape(PMS_PHONE); ?></a></p>
                        <?php }
                        if(PMS_MOBILE != ''){ ?>
                            <p><a href="tel:<?php echo HtmlUtils::escape(preg_replace('/[^0-9+]/', '', (string) PMS_MOBILE)); ?>" itemprop="telephone" dir="ltr"><?php echo HtmlUtils::escape(PMS_MOBILE); ?></a></p>
                        <?php } ?>
                    </div>
                </div>
                <?php
            }
            if(PMS_EMAIL != ''){ ?>
                <div class="single-contact-info">
                    <div class="icon">
                        <i class="fal fa-envelope"></i>
                    </div>
                    <div class="contact-info">
                        <p><a itemprop="email" dir="ltr" href="<?php echo HtmlUtils::url('mailto:' . PMS_EMAIL); ?>"><?php echo HtmlUtils::escape(PMS_EMAIL); ?></a></p>
                    </div>
                </div>
                <?php
            }
            if(PMS_ADDRESS != ''){ ?>
                <div class="single-contact-info">
                    <div class="icon">
                        <i class="fal fa-map-marker-alt"></i>
                    </div>
                    <div class="contact-info">
                        <p itemprop="address" itemscope itemtype="https://schema.org/PostalAddress"><?php echo nl2br(HtmlUtils::escape(PMS_ADDRESS)); ?></p>
                    </div>
                </div>
                <?php
            } ?>
        </div>
    </address>
</div>

<?php
foreach($siteContext->socials as $s){ ?>
    <a href="<?php echo HtmlUtils::url($s['url']); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo HtmlUtils::escape($s['type']); ?>">
        <i class="fa-brands me-3 fa-<?php echo HtmlUtils::classNames($s['type']); ?>"></i>
    </a> 
    <?php
} ?>
