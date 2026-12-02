<?php

use DevCarl\Common\Utils\UrlUtils;

?>
<section id="page">

    <?php
    require_once UrlUtils::getFromTemplate('views/partials/page_header.php', false); ?>
    
    <section class="content section-padding">
        <div class="container">

            <?php echo $myPage->text; ?>
            
        </div>
    </section>
</section>
