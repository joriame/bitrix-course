<?php

namespace Only\Site\Handlers;


class Iblock
{
    public function addLog(&$arFields)
    {



        \CModule::IncludeModule('iblock');
        $iblockId = $arFields['IBLOCK_ID'];

        // Находим инфоблок LOG
        $logIblock = \CIBlock::GetList(
            [],
            ['CODE' => 'LOG']
        )->Fetch();

        if (!$logIblock) {
            return;
        }


        if ($iblockId == $logIblock['ID']) {
            return;
        }

        // Получение данных исходного инфоблока
        $sourceIblock = \CIBlock::GetById($iblockId)->Fetch();

        $iblockName = $sourceIblock['NAME'];
        $iblockCode = $sourceIblock['CODE'];


        // Ищем раздел 
        $section = \CIBlockSection::GetList(
            [],
            [
                'IBLOCK_ID' => $logIblock['ID'],
                'CODE' => $iblockCode
            ]
        )->Fetch();

        // Проверяем, нашли ли раздел
        if (!$section) {
            $section = new \CIBlockSection();

            $sectionId = $section->Add([
                'IBLOCK_ID' => $logIblock['ID'],
                'NAME' => $iblockName,
                'CODE' => $iblockCode,
                'ACTIVE' => 'Y'
            ]);
            if (!$sectionId) {
                return;
            }
        } else {
            $sectionId = $section['ID'];
        }


        // Получение данных изменённого элемента

        $element = \CIBlockElement::GetByID($arFields['ID'])->Fetch();
        if (!$element) {
            return;
        }

        $elementName = $element['NAME'];
        $elementDate = $element['TIMESTAMP_X'];
        $elementSectionId = $element['IBLOCK_SECTION_ID'];

        $sectionPath = $this->getSectionPath($elementSectionId);
        $sectionPathText = implode(' -> ', $sectionPath);


        $previewText = $iblockName;

        if ($sectionPathText) {
            $previewText .= ' -> ' . $sectionPathText;
        }

        $previewText .= ' -> ' . $elementName;

        // Cоздание и обновление записи в LOG
        $logElement = \CIBlockElement::GetList(
            [],
            [
                'IBLOCK_ID' => $logIblock['ID'],
                'IBLOCK_SECTION_ID' => $sectionId,
                'NAME' => $arFields['ID']
            ],
            false,
            false,
            ['ID']
        )->Fetch();


        $logFields = [
            'IBLOCK_ID' => $logIblock['ID'],
            'IBLOCK_SECTION_ID' => $sectionId,
            'NAME' => $arFields['ID'],
            'DATE_ACTIVE_FROM' => $elementDate,
            'PREVIEW_TEXT' => $previewText,
            'PREVIEW_TEXT_TYPE' => 'text',
            'ACTIVE' => 'Y'
        ];

        $logElementObject = new \CIBlockElement();

        if ($logElement) {
            $logElementObject->Update($logElement['ID'], $logFields);

        } else {
            $logElementObject->Add($logFields);
        }

    }

    // Собираем путь разделов от родительского к дочернему
    private function getSectionPath($sectionId)
    {
        if (!$sectionId) {
            return [];
        }

        $section = \CIBlockSection::GetByID($sectionId)->Fetch();

        if (!$section) {
            return [];
        }

        $path = $this->getSectionPath($section['IBLOCK_SECTION_ID']);

        $path[] = $section['NAME'];

        return $path;
    }

    function OnBeforeIBlockElementAddHandler(&$arFields)
    {
        $iQuality = 95;
        $iWidth = 1000;
        $iHeight = 1000;
        /*
         * Получаем пользовательские свойства
         */
        $dbIblockProps = \Bitrix\Iblock\PropertyTable::getList(array(
            'select' => array('*'),
            'filter' => array('IBLOCK_ID' => $arFields['IBLOCK_ID'])
        ));
        /*
         * Выбираем только свойства типа ФАЙЛ (F)
         */
        $arUserFields = [];
        while ($arIblockProps = $dbIblockProps->Fetch()) {
            if ($arIblockProps['PROPERTY_TYPE'] == 'F') {
                $arUserFields[] = $arIblockProps['ID'];
            }
        }
        /*
         * Перебираем и масштабируем изображения
         */
        foreach ($arUserFields as $iFieldId) {
            foreach ($arFields['PROPERTY_VALUES'][$iFieldId] as &$file) {
                if (!empty($file['VALUE']['tmp_name'])) {
                    $sTempName = $file['VALUE']['tmp_name'] . '_temp';
                    $res = \CAllFile::ResizeImageFile(
                        $file['VALUE']['tmp_name'],
                        $sTempName,
                        array("width" => $iWidth, "height" => $iHeight),
                        BX_RESIZE_IMAGE_PROPORTIONAL_ALT,
                        false,
                        $iQuality
                    );
                    if ($res) {
                        rename($sTempName, $file['VALUE']['tmp_name']);
                    }
                }
            }
        }

        if ($arFields['CODE'] == 'brochures') {
            $RU_IBLOCK_ID = \Only\Site\Helpers\IBlock::getIblockID('DOCUMENTS', 'CONTENT_RU');
            $EN_IBLOCK_ID = \Only\Site\Helpers\IBlock::getIblockID('DOCUMENTS', 'CONTENT_EN');
            if ($arFields['IBLOCK_ID'] == $RU_IBLOCK_ID || $arFields['IBLOCK_ID'] == $EN_IBLOCK_ID) {
                \CModule::IncludeModule('iblock');
                $arFiles = [];
                foreach ($arFields['PROPERTY_VALUES'] as $id => &$arValues) {
                    $arProp = \CIBlockProperty::GetByID($id, $arFields['IBLOCK_ID'])->Fetch();
                    if ($arProp['PROPERTY_TYPE'] == 'F' && $arProp['CODE'] == 'FILE') {
                        $key_index = 0;
                        while (isset($arValues['n' . $key_index])) {
                            $arFiles[] = $arValues['n' . $key_index++];
                        }
                    } elseif ($arProp['PROPERTY_TYPE'] == 'L' && $arProp['CODE'] == 'OTHER_LANG' && $arValues[0]['VALUE']) {
                        $arValues[0]['VALUE'] = null;
                        if (!empty($arFiles)) {
                            $OTHER_IBLOCK_ID = $RU_IBLOCK_ID == $arFields['IBLOCK_ID'] ? $EN_IBLOCK_ID : $RU_IBLOCK_ID;
                            $arOtherElement = \CIBlockElement::GetList(
                                [],
                                [
                                    'IBLOCK_ID' => $OTHER_IBLOCK_ID,
                                    'CODE' => $arFields['CODE']
                                ],
                                false,
                                false,
                                ['ID']
                            )
                                ->Fetch();
                            if ($arOtherElement) {
                                /** @noinspection PhpDynamicAsStaticMethodCallInspection */
                                \CIBlockElement::SetPropertyValues($arOtherElement['ID'], $OTHER_IBLOCK_ID, $arFiles, 'FILE');
                            }
                        }
                    } elseif ($arProp['PROPERTY_TYPE'] == 'E') {
                        $elementIds = [];
                        foreach ($arValues as &$arValue) {
                            if ($arValue['VALUE']) {
                                $elementIds[] = $arValue['VALUE'];
                                $arValue['VALUE'] = null;
                            }
                        }
                        if (!empty($arFiles && !empty($elementIds))) {
                            $rsElement = \CIBlockElement::GetList(
                                [],
                                [
                                    'IBLOCK_ID' => \Only\Site\Helpers\IBlock::getIblockID('PRODUCTS', 'CATALOG_' . $RU_IBLOCK_ID == $arFields['IBLOCK_ID'] ? '_RU' : '_EN'),
                                    'ID' => $elementIds
                                ],
                                false,
                                false,
                                ['ID', 'IBLOCK_ID', 'NAME']
                            );
                            while ($arElement = $rsElement->Fetch()) {
                                /** @noinspection PhpDynamicAsStaticMethodCallInspection */
                                \CIBlockElement::SetPropertyValues($arElement['ID'], $arElement['IBLOCK_ID'], $arFiles, 'FILE');
                            }
                        }
                    }
                }
            }
        }
    }

}
