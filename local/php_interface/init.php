<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

if (!\Bitrix\Main\Loader::includeModule('dev.site')) {
    return;
}

// Подключаем обработчики
$iblockHandler = new \Only\Site\Handlers\Iblock();

AddEventHandler(
    'iblock',
    'OnAfterIBlockElementAdd',
    [$iblockHandler, 'addLog']
);

AddEventHandler(
    'iblock',
    'OnAfterIBlockElementUpdate',
    [$iblockHandler, 'addLog']
);

// Регистрируем агент
$agentName = '\Only\Site\Agents\Iblock::clearOldLogs();';

$agent = \CAgent::GetList(
    [],
    ['NAME' => $agentName]
)->Fetch();

if (!$agent) {
    \CAgent::AddAgent(
        $agentName,
        'dev.site',
        'N',
        3600,
        ConvertTimeStamp(time() + 3600, 'FULL'),
        'Y'
    );
}