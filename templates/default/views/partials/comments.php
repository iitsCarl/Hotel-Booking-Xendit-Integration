<?php
debug_backtrace() || die ("Direct access not permitted");

use DevCarl\Common\Utils\DateUtils;
use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Core\Services\AssetsManager;

// Local placeholder: a third-party avatar service would receive every
// visitor's IP address for an image that never varies.
$commentAvatarUrl = UrlUtils::withTemplateAssetVersion(DOCBASE . 'assets/images/avatar.svg');

if($myView->object->comment){

    $commentRatings = (int) $myView->object->rating === 1;
    if ($commentRatings) {
        // The stars of the ratings, wherever the comments are shown: blog, article or page.
        AssetsManager::addCss(DOCBASE . 'assets/vendor/star-rating/star-rating-4.0.7.css');
        AssetsManager::addJs(DOCBASE . 'assets/vendor/star-rating/star-rating-4.0.7.js');
    }
    // The plugin draws Glyphicons, absent since Bootstrap 4: the stars are those of the icons of the theme.
    $ratingStars = ' data-filled-star="' . HtmlUtils::escape('<i class="fa-solid fa-star"></i>') . '" data-empty-star="' . HtmlUtils::escape('<i class="fa-light fa-star"></i>') . '"';

    if($myView->object->num_comments > 0){ ?>
        <section class="mt40">
            <h3 class="commentNumbers">
                <?php
                echo HtmlUtils::escape($siteContext->texts['COMMENTS'] ?? '')." ";
                if(PMS_RTL_DIR) echo "&rlm;";
                echo "(".(int) $myView->object->num_comments.")"; ?>
            </h3>
            <ul class="comments-item-list nostyle">
                <?php
                foreach($myView->object->itemComments as $i => $comment){ ?>
                    <li class="single-comment-item">
                        <div class="author-img">
                            <img src="<?php echo HtmlUtils::url($commentAvatarUrl); ?>" alt="" width="50" height="50" class="img-fluid" loading="lazy">
                        </div>
                        <div class="author-info-comment">
                            <div class="info">
                                <h5><?php echo htmlspecialchars($comment['name'], ENT_QUOTES, 'UTF-8'); ?></h5>
                                <div class="commentInfo"> <span><?php echo HtmlUtils::escape((!PMS_RTL_DIR) ? DateUtils::strftime(PMS_DATE_FORMAT, $comment['add_date']) : DateUtils::strftime("%F", $comment['add_date'])); ?></span><?php
                                    if ($commentRatings && $comment['rating'] > 0 && $comment['rating'] <= 5) { ?>
                                        <input type="hidden" class="rating" value="<?php echo (int) $comment['rating']; ?>" data-rtl="<?php echo PMS_RTL_DIR ? 'true' : 'false'; ?>" data-size="xs" readonly="true" data-show-clear="false" data-show-caption="false"<?php echo $ratingStars; ?>><?php
                                    } ?></div>
                            </div>
                            <div class="comment-text">
                                <?php echo nl2br(htmlspecialchars($comment['msg'], ENT_QUOTES, 'UTF-8')); ?>
                            </div>
                        </div>
                        </li>
                    <?php
                } ?>
            </ul>
        </section>
        <?php
    } ?>
    
    <!-- Comments -->
    <h3 class="mb10 mt30"><?php echo HtmlUtils::escape($siteContext->texts['LET_US_KNOW'] ?? ''); ?></h3>
    
    <div class="row">
        <form method="post" action="" class="ajax-form">

            <div class="alert alert-success" style="display:none;"></div>
            <div class="alert alert-danger" style="display:none;"></div>
        
            <input type="hidden" name="item_type" value="<?php echo HtmlUtils::escape($myView->type); ?>">
            <input type="hidden" name="item_id" value="<?php echo (int) $myView->object->id; ?>">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" id="g-recaptcha-response" name="g-recaptcha-response"> 
            <div class="col-sm-12">
                <div class="form-group mb-3">
                    <div class="input-group">
                        <span class="input-group-text"><i class="fa-light fa-fw fa-quote-left"></i></span>
                        <textarea class="form-control" name="msg" placeholder="<?php echo HtmlUtils::escape($siteContext->texts['COMMENT'] ?? ''); ?> *" rows="9"></textarea>
                    </div>
                    <div class="field-notice" rel="msg"></div>
                </div>
                <div class="form-group mb-3">
                    <div class="input-group">
                        <span class="input-group-text"><i class="fa-light fa-fw fa-user"></i></span>
                        <input type="text" class="form-control" name="name" value="" placeholder="<?php echo HtmlUtils::escape(($siteContext->texts['LASTNAME'] ?? '')." ".($siteContext->texts['FIRSTNAME'] ?? '')); ?> *">
                    </div>
                    <div class="field-notice" rel="name"></div>
                </div>
                <div class="form-group mb-3">
                    <div class="input-group">
                        <span class="input-group-text"><i class="fa-light fa-fw fa-envelope"></i></span>
                        <input type="email" class="form-control" name="email" value="" placeholder="<?php echo HtmlUtils::escape($siteContext->texts['EMAIL'] ?? ''); ?> *">
                    </div>
                    <div class="field-notice" rel="email"></div>
                </div>
                <?php
                if($commentRatings){ ?>
                    <div class="form-group form-inline">
                        <label for="rating"><?php echo HtmlUtils::escape($siteContext->text('YOUR_RATING', ['fr' => 'Votre note', 'en' => 'Your rating'])); ?></label>
                        <div class="input-group mb5">
                            <input type="hidden" name="rating" class="rating" value="0" data-rtl="<?php echo (PMS_RTL_DIR) ? 'true' : 'false'; ?>" min="1" max="5" data-step="1" data-size="xs" data-show-clear="false" data-show-caption="false"<?php echo $ratingStars; ?>>
                        </div>
                    </div>
                    <?php
                } ?>
                <div class="form-group row">
                    <span class="col-sm-12"><button type="button" data-action="xhr/action/send_comment" class="btn btn-primary sendAjaxForm" name="send_comment"><?php echo HtmlUtils::escape($siteContext->texts['SEND'] ?? ''); ?></button> <i> * <?php echo HtmlUtils::escape($siteContext->texts['REQUIRED_FIELD'] ?? ''); ?></i></span>
                </div>
            </div>
        </form>
    </div>
    <?php
} ?>
