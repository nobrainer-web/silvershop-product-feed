<?php

/**
 * PHPUnit bootstrap for running this module's tests from the module folder.
 *
 * SilverShop's Product extends Page, which a site normally provides. The stub Page/PageController in
 * tests/app (excluded from the manifest, so they never clash with a site's Page when a site runs its
 * own tests) are copied to the git-ignored folder testapp/ here, where the class manifest finds them.
 * The folder is removed again when the test run ends: a leftover testapp/ would clash with the site's
 * own Page class when this module is installed as a composer path repo (symlink).
 */
$root = dirname(__DIR__);
$target = $root . '/testapp';
if (!is_dir($target)) {
    mkdir($target, 0777, true);
}
foreach (['Page.php', 'PageController.php'] as $file) {
    copy(__DIR__ . '/app/' . $file, $target . '/' . $file);
}
register_shutdown_function(static function () use ($target) {
    foreach (glob($target . '/*') ?: [] as $file) {
        unlink($file);
    }
    @rmdir($target);
});

require $root . '/vendor/silverstripe/framework/tests/bootstrap.php';
