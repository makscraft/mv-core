<?php
I18n::setRegion('en');
$deploy = new Deploy();
$error = $deploy -> loadConfigSettings();

if($admin_panel -> user -> getId() !== 1 || $error !== true)
{
    $interal_error_text = $admin_panel -> user -> getId() !== 1 ? I18n::locale('error-no-rights') : $error;
	include Registry::get('IncludeAdminPath').'controls/internal-error.php';

    return;
}

$back_path = Registry::get('AdminPanelPath').'?view=user-settings';
$path = Registry::get('AdminPanelPath').'?system=deploy';
$errors = [];

if(Http::isPostRequest() && Http::fromPost('deploy_csrf_token') !== $admin_panel -> createCSRFToken())
{
    FlashMessages::add('error', I18n::locale('error-wrong-token'));
    Http::reload('system=deploy');
}

$token = Http::fromPost('deploy_token');

if('delete-backup' === Http::fromPost('deploy_action'))
{
    foreach($deploy -> listBackups() as $backup)
        if($backup['hash'] === $token)
        {
            $path = $deploy -> getStateFieldValue('settings')['backup_path'].$backup['file'];
            Filemanager::removeDirectory($path);
            FlashMessages::add('success', 'Backup '.$backup['file'].' has been successfully deleted.');
        }

    Http::reload('system=deploy');
}

if(true !== $error = $deploy -> checkWorkDirectories())
    $errors[] = $error;

$update = $deploy -> findCurrentUpdateContents();

if($update === false)
    $errors[] = 'The directory with current update is empty.<br>'.$deploy -> getStateFieldValue('settings')['update_path'];

$deploy -> findNewMigrations();

if('run-deploy' === Http::fromPost('deploy_action') && empty($errors))
{
    if($deploy -> generateSecurityHash() === $token)
    {
        $deploy -> backup();

        $deploy -> runEventCallback('beforeDeploy') -> runDeploy() -> runEventCallback('afterDeploy');

        FlashMessages::add('success', 'Deployment has been successfully completed.<br>Last backup has been saved.');
    }
    else
        FlashMessages::add('error', I18n::locale('error-wrong-token'));

    Http::reload('system=deploy');
}

$has_errors = !empty($errors);
$has_update = $update !== false;
$has_migrations = $deploy -> migrations -> getMigrationsQuantity();

$current_build = $deploy -> getStateFieldValue('build');
$next_build = $deploy -> findBuildNumberOfCurrentUpdate();
$backups = $deploy -> listBackups();

CacheMedia::addJavaScriptFile(Registry::get('AdminFolder').'/interface/js/file-manager.js');
CacheMedia::addCssFile(Registry::get('AdminFolder').'/interface/css/style-filemanager.css');

include Registry::get('IncludeAdminPath').'includes/header.php'; 
?>
<div id="columns-wrapper">
	<div id="model-form" class="one-column">
		<h3 class="column-header with-navigation">Deploy
            <?php if($has_update): ?>
                <span class="header-info">new update available</span>
            <?php endif; ?>
            <span id="header-navigation"></span>
		</h3>        

        <div class="system-sections">
            <section>
                <?php echo FlashMessages::displayAndClear(); ?>
                <h3>Current update</h3>
                    <?php if($has_update && !$has_errors): ?>
                    <ul class="info green">
                        <li>Build: <?php echo $current_build.' -> '.$next_build;  ?></li>
                        <li>Size: <?php echo I18n::convertFileSize($deploy -> getStateFieldValue('size')); ?></li>
                        <li>Migrations: <?php echo $has_migrations; ?></li>
                        <li>Contents: 
                            <ul>
                                <?php foreach($update as $one): ?>
                                    <li> - <?php echo basename($one); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </li>
                    </ul>
                    <?php else: ?>
                        <div class="flash-message">
                            <?php foreach($errors as $error): ?>
                                <p><?php echo $error; ?></p>
                            <?php endforeach; ?>
                        </div>
                    <?php
                        endif;

                        if($has_migrations):
                    ?>
                        <h3>Migrations</h3>                
                        <ol class="deploy-migrations">
                            <?php foreach($deploy -> migrations -> getMigrationsList() as $one): ?>
                                <li><?php echo $one; ?></li>
                            <?php endforeach; ?>            
                        </ol>
                    <?php endif; ?>
                <form method="post" id="deploy-action-buttons" action="<?php echo $path ?>">
                    <?php if($has_update && !$has_errors): ?>
                        <button class="button-light" id="run-current-deploy" type="button" data="<?php echo $deploy -> generateSecurityHash(); ?>">Run current deploy</button>
                    <?php endif; ?>
                    <a class="button-light button-back" href="<?php echo $back_path; ?>">Back</a>
                    <input type="hidden" name="deploy_action" value="">
                    <input type="hidden" name="deploy_token" value="">
                    <input type="hidden" name="deploy_csrf_token" value="<?php echo $admin_panel -> createCSRFToken(); ?>">
                </form>
            </section>
            <section>
                <h3>Backups</h3>
                <div class="backups-list">
                    <?php foreach($backups as $one): ?>
                        <div>
                            <div class="name"><?php echo $one['file'].' ('.I18n::convertFileSize($one['size']).')'; ?></div>
                            <div class="date"><?php echo I18n::formatDate($one['date']); ?></div>
                            <button class="button-light" type="button" data="<?php echo $one['hash']; ?>">Delete</button>
                        </div>
                    <?php
                        endforeach;

                        if(empty($backups)):
                    ?>
                        <p>The directory with backups is empty.<br>
                        <?php echo $deploy -> getStateFieldValue('settings')['backup_path']; ?></p>
                    <?php endif; ?>                    
                </div>
            </section>
        </div>

    </div>
</div>
<?php include Registry::get('IncludeAdminPath').'includes/footer.php'; ?>        