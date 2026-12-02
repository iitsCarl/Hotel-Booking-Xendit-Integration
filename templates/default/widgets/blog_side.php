<?php

use DevCarl\Common\Utils\DateUtils;
use DevCarl\Common\Utils\HtmlUtils;

debug_backtrace() || die ('Direct access not permitted');

$siteContext = DevCarl\Services\SiteContext::get();
$myPage = $siteContext->currentPage;

$months = $siteContext->getArticlesCountByMonth();

$articles = $siteContext->getArticles([
	'id_page' => $myPage->id,
	'limit' => 5,
	'excluded_ids' => [$siteContext->currentArticle->id ?? null],
]);

if(!empty($articles)){ ?>
	<div class="single-sidebar-widget">
        <h3 class="wid-title"><?php echo HtmlUtils::escape($siteContext->texts['RECENT_ARTICLES'] ?? ''); ?></h3>
		<div class="popular-posts">

			<?php
			foreach($articles as $article){ ?>

				<div class="single-post-item">
                    <div class="thumb bg-cover" style="background-image: url('<?php echo HtmlUtils::url($article->getMainImagePath('small'), ''); ?>')"></div>
					<div class="post-content">
                        <h5><a href="<?php echo HtmlUtils::url($article->path); ?>"><?php echo HtmlUtils::escape($article->title); ?></a></h5>
						<div class="post-date">
                            <i class="fa-light fa-calendar"></i><?php echo HtmlUtils::escape(DateUtils::strftime(PMS_DATE_FORMAT, $article->publish_date ?: $article->add_date)); ?>
						</div>
					</div>
				</div>

				<?php
			} ?>

		</div>
	</div>
	<?php
}

if (!empty($months)) { ?>
	<div class="single-sidebar-widget">
        <h3 class="wid-title"><?php echo HtmlUtils::escape($siteContext->texts['ARCHIVES'] ?? ''); ?></h3>

		<ul>
			<?php
			foreach ($months as $d => $count) { ?>
                <li><a href="<?php echo HtmlUtils::url($myPage->path . '?' . http_build_query(['month' => date('n', $d), 'year' => date('Y', $d)])); ?>"><?php echo HtmlUtils::escape(ucfirst(DateUtils::strftime('%B %Y', $d))) . ' (' . (int) $count . ')'; ?></a></li>
				<?php
			} ?>
		</ul>

	</div>
	<?php
}

if(!empty($myPage->tags)) { ?>

	<div class="single-sidebar-widget">
        <h3 class="wid-title"><?php echo HtmlUtils::escape($siteContext->texts['TAGS'] ?? ''); ?></h3>

		<?php
		foreach($myPage->tags as $tag){ ?>
            <a href="<?php echo HtmlUtils::url($myPage->path . '?tag=' . (int) $tag['id']); ?>" class="btn btn-secondary mb5"><?php echo HtmlUtils::escape($tag['value']); ?></a>
			<?php
		} ?>

	</div>

	<?php
}
