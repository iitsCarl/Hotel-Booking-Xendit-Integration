<?php

use DevCarl\Common\Utils\HtmlUtils;

debug_backtrace() || die('Direct access not permitted');
?>
<!DOCTYPE html>
<html lang="<?php echo HtmlUtils::escape(PMS_LANG_TAG); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?php echo HtmlUtils::escape($this->adminContext->texts['PREVIEW']); ?></title>

    <link rel="stylesheet" href="<?php echo HtmlUtils::url(DOCBASE . 'assets/css/' . (PMS_RTL_DIR ? 'bootstrap.rtl.min.css' : 'bootstrap.min.css')); ?>">
    <link rel="stylesheet" href="<?php echo HtmlUtils::url(DOCBASE . 'assets/css/helpers.min.css'); ?>">
    <link rel="stylesheet" href="<?php echo HtmlUtils::url(DOCBASE . 'assets/css/style.min.css'); ?>">
    <link rel="stylesheet" href="<?php echo HtmlUtils::url(DOCBASE . 'assets/css/custom.css'); ?>">
</head>
<body id="page-<?php echo (int) $preview['id']; ?>" class="body-wrapper"<?php if (PMS_RTL_DIR) echo ' dir="rtl"'; ?>>
    <section id="page">
        <div class="content section-padding" itemprop="text">
            <?php echo $preview['text']; ?>
        </div>
    </section>
</body>
</html>
