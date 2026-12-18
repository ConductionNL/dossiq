<?php

use OCP\Util;

$appId = OCA\Dossiq\AppInfo\Application::APP_ID;
// Shared splitChunks bundles (Vue / @nextcloud/vue / @conduction/nextcloud-vue);
// the -main entry depends on them, so they must load first.
Util::addScript($appId, $appId . '-shared-vendor');
Util::addScript($appId, $appId . '-shared-nc-vue');
// nextcloud-vue's stylesheet, copied to css/ by the build (webpack.config.js).
Util::addStyle($appId, 'nextcloud-vue');
// The bundles' own component styles, extracted to css/ by the build.
Util::addStyle($appId, $appId . '-shared-nc-vue');
Util::addStyle($appId, $appId . '-main');
Util::addScript($appId, $appId . '-main');
?>
<div id="content"></div>
