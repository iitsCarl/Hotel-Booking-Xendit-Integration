<?php

use DevCarl\Common\Utils\HtmlUtils;

debug_backtrace() || die ("Direct access not permitted");

$img_path = $widget->getMainFile(); ?>

<section class="banner-wrap band pt40 pb40" data-bg="<?php if(!empty($img_path)) echo HtmlUtils::url($img_path, ''); ?>">
	<div class="container">
			<div class="row justify-content-center align-items-center">
				<div class="col-md-8 text-center text-white">
					<?php echo HtmlUtils::sanitizeRichText($widget->content); ?>
				</div>
			</div>
		</div>
</section>
