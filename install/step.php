<?php

declare(strict_types=1);

use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ModuleManager;

Loc::loadMessages(__FILE__);
?>
<div class="adm-info-message-wrap">
    <div class="adm-info-message">
        <?= htmlspecialcharsbx((string) Loc::getMessage('COLLABORA_DOCS_WOPI_INSTALL_DONE')) ?>
        <?php if (ModuleManager::isModuleInstalled('a4office.wopi')): ?>
            <br><?= htmlspecialcharsbx((string) Loc::getMessage('COLLABORA_DOCS_WOPI_LEGACY_NOTICE')) ?>
        <?php endif; ?>
    </div>
</div>
<form action="<?= htmlspecialcharsbx($APPLICATION->GetCurPage()) ?>">
    <input type="hidden" name="lang" value="<?= LANGUAGE_ID ?>">
    <input type="submit" value="<?= htmlspecialcharsbx((string) Loc::getMessage('MOD_BACK')) ?>">
</form>
