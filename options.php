<?php

declare(strict_types=1);

use Bitrix\Main\Config\Option;
use Bitrix\Main\Localization\Loc;

$module_id = 'collabora.docs';
Loc::loadMessages(__FILE__);

global $APPLICATION, $USER;
if (!$USER->IsAdmin()) {
    $APPLICATION->AuthForm(Loc::getMessage('ACCESS_DENIED'));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && check_bitrix_sessid()) {
    foreach (['discovery_url', 'public_base'] as $field) {
        Option::set($module_id, $field, trim((string) ($_POST[$field] ?? '')));
    }
    Option::set($module_id, 'verify_proof', isset($_POST['verify_proof']) ? 'Y' : 'N');
    $onlyCollabora = isset($_POST['only_collabora_in_menu']);
    Option::set($module_id, 'only_collabora_in_menu', $onlyCollabora ? 'Y' : 'N');
    \Collabora\Docs\Bitrix\Options::updateOnlyCollaboraInMenu($onlyCollabora);
    LocalRedirect($APPLICATION->GetCurPage() . '?mid=' . urlencode($module_id) . '&lang=' . LANGUAGE_ID . '&saved=Y');
}

$discovery = htmlspecialcharsbx((string) Option::get(
    $module_id,
    'discovery_url',
    'https://collabora.example.com/hosting/discovery'
));
$public = htmlspecialcharsbx((string) Option::get($module_id, 'public_base', ''));
$proof = Option::get($module_id, 'verify_proof', 'Y') === 'Y';
$onlyCollabora = Option::get($module_id, 'only_collabora_in_menu', 'N') === 'Y';
$documentsEnabled = Option::get('disk', 'documents_enabled', 'Y') === 'Y';
$cloudEditing = Option::get('disk', 'disk_allow_create_file_by_cloud', 'Y') === 'Y';
?>
<?php if (!$cloudEditing || !$documentsEnabled): ?>
<div class="adm-info-message-wrap adm-info-message-red"><div class="adm-info-message">
    <?= Loc::getMessage(!$cloudEditing ? 'COLLABORA_DOCS_WOPI_OPT_CLOUD_OFF' : 'COLLABORA_DOCS_WOPI_OPT_DOCUMENTS_OFF') ?>
</div></div>
<?php endif; ?>
<form method="post" action="<?= htmlspecialcharsbx($APPLICATION->GetCurPage()) ?>?mid=<?= urlencode($module_id) ?>&amp;lang=<?= LANGUAGE_ID ?>">
    <?= bitrix_sessid_post() ?>
    <table class="adm-detail-content-table edit-table">
        <tr><td width="40%"><?= Loc::getMessage('COLLABORA_DOCS_WOPI_OPT_DISCOVERY') ?></td><td><input type="text" size="60" name="discovery_url" value="<?= $discovery ?>"></td></tr>
        <tr><td><?= Loc::getMessage('COLLABORA_DOCS_WOPI_OPT_PROOF') ?></td><td><input type="checkbox" name="verify_proof" value="Y"<?= $proof ? ' checked' : '' ?>></td></tr>
        <tr><td><?= Loc::getMessage('COLLABORA_DOCS_WOPI_OPT_ONLY_COLLABORA') ?></td><td><input type="checkbox" name="only_collabora_in_menu" value="Y"<?= $onlyCollabora ? ' checked' : '' ?>></td></tr>
        <tr><td><?= Loc::getMessage('COLLABORA_DOCS_WOPI_OPT_PUBLIC') ?></td><td><input type="text" size="60" name="public_base" value="<?= $public ?>"></td></tr>
    </table>
    <input type="submit" class="adm-btn-save" value="<?= Loc::getMessage('MAIN_SAVE') ?>">
</form>
