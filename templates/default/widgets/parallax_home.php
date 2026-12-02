<?php

use DevCarl\Common\Utils\HtmlUtils;

debug_backtrace() || die ("Direct access not permitted");

$img_path = $widget->getMainFile();

if(!empty($img_path)){ ?>

	<section class="parallax-wrap band" snake-parallax="hero" data-background="<?php echo HtmlUtils::url($img_path, ''); ?>">
		<div class="container">
				<div class="row justify-content-center">
					<div class="col-md-9 text-center">
						<?php echo HtmlUtils::sanitizeRichText($widget->content); ?>
					</div>
				</div>
			</div>
	</section>
	
	<?php
}
