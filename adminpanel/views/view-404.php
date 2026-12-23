<?php include Registry::get('IncludeAdminPath').'includes/header.php'; ?>

<div class="flash-message info centered">
    <div><?php echo I18n::locale('error-page-not-found'); ?></div>
    <a class="button-dark" onclick="history.back()"><?php echo I18n::locale('back'); ?></a>
</div>

<?php include Registry::get('IncludeAdminPath').'includes/footer.php'; ?>