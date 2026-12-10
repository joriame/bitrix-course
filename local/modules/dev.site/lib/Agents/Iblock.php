<?php

namespace Only\Site\Agents;


class Iblock
{
    public static function clearOldLogs()
    {
        // Агент который оставляет только 10 последних записей журнала
        \CModule::IncludeModule('iblock');
        $logIblock = \CIBlock::GetList(
            [],
            [
                'CODE' => 'LOG',
                'CHECK_PERMISSIONS' => 'N'
            ]
        )->Fetch();

        if ($logIblock) {
            $rsLogs = \CIBlockElement::GetList(
                [
                    'DATE_ACTIVE_FROM' => 'DESC',
                    'ID' => 'DESC'
                ],
                [
                    'IBLOCK_ID' => $logIblock['ID'],
                    'CHECK_PERMISSIONS' => 'N'
                ],
                false,
                false,
                ['ID']
            );
            $count = 0;
            $deleteIds = [];

            while ($log = $rsLogs->Fetch()) {
                $count++;


                if ($count > 10) {
                    $deleteIds[] = $log['ID'];
                }
            }
            foreach ($deleteIds as $id) {
                \CIBlockElement::Delete($id);
            }
        }
        return '\\' . __CLASS__ . '::' . __FUNCTION__ . '();';
    }

    public static function example()
    {
        global $DB;
        if (\Bitrix\Main\Loader::includeModule('iblock')) {
            $iblockId = \Only\Site\Helpers\IBlock::getIblockID('QUARRIES_SEARCH', 'SYSTEM');
            $format = $DB->DateFormatToPHP(\CLang::GetDateFormat('SHORT'));
            $rsLogs = \CIBlockElement::GetList(['TIMESTAMP_X' => 'ASC'], [
                'IBLOCK_ID' => $iblockId,
                '<TIMESTAMP_X' => date($format, strtotime('-1 months')),
            ], false, false, ['ID', 'IBLOCK_ID']);
            while ($arLog = $rsLogs->Fetch()) {
                \CIBlockElement::Delete($arLog['ID']);
            }
        }
        return '\\' . __CLASS__ . '::' . __FUNCTION__ . '();';
    }
}
