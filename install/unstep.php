<?php

declare(strict_types=1);

use Bitrix\Main\Localization\Loc;

Loc::loadMessages(__FILE__);
?>
<div class="adm-info-message-wrap">
    <div class="adm-info-message">
        <?= htmlspecialcharsbx((string) Loc::getMessage('COLLABORA_DOCS_WOPI_UNINSTALL_DONE')) ?>
    </div>
</div>
<form action="<?= htmlspecialcharsbx($APPLICATION->GetCurPage()) ?>">
    <input type="hidden" name="lang" value="<?= LANGUAGE_ID ?>">
    <input type="submit" value="<?= htmlspecialcharsbx((string) Loc::getMessage('MOD_BACK')) ?>">
</form>
