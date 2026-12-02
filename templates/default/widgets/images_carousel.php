<?php

use DevCarl\Common\Utils\HtmlUtils;

debug_backtrace() || die ("Direct access not permitted");

$siteContext = DevCarl\Services\SiteContext::get();
$imgs = $widget->getImages();

if(!empty($imgs)){ ?>

	<section>
		<div class="container">
				<div class="row">
					<div class="col">
						<div class="owl-carousel owlWrapper" data-dots="true" data-items="3" data-margin="20" data-dot-label="<?php echo HtmlUtils::escape($siteContext->texts['IMAGE'] ?? 'Image'); ?>" role="region" aria-roledescription="carousel" aria-label="<?php echo HtmlUtils::escape($widget->title ?: ($siteContext->texts['IMAGES'] ?? 'Images')); ?>">
							<?php
							foreach($imgs as $i =>$img) { ?>
								<div>
									<figure class="image img-container md">
										<img src="<?php echo HtmlUtils::url($img['url']); ?>" alt="<?php echo HtmlUtils::escape($img['label']); ?>"<?php if (!empty($img['width']) && !empty($img['height'])) echo ' width="' . (int) $img['width'] . '" height="' . (int) $img['height'] . '"'; ?> loading="lazy" decoding="async">
									</figure>
								</div>
								<?php
							} ?>
						</div>
					</div>
				</div>
			</div>
	</section>
	
	<?php
}
