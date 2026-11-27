<?php

if (php_sapi_name() === 'cli') {
    $_SERVER['DOCUMENT_ROOT'] = '/opt/www';
    define('NO_KEEP_STATISTIC', true);
    define('NOT_CHECK_PERMISSIONS', true);
}

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

if (php_sapi_name() === 'cli') {
    global $USER;
    if (!is_object($USER)) {
        $USER = new CUser();
    }
    $USER->Authorize(1);
} elseif (!$USER->IsAdmin()) {
    LocalRedirect('/');
}
use Bitrix\Main\Loader;

if (!Loader::includeModule('iblock')) {
    die('Модуль iblock не подключен');
}

$iblockId = 3;
$csvPath = __DIR__ . '/vacancy.csv';

if (!file_exists($csvPath)) {
    die('Файл vacancy.csv не найден: ' . $csvPath);
}

/**
 * Нормализует строку для сравнения значений списков.
 */
function normalizeListLabel(string $value): string
{
    $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $value = str_replace("\xC2\xA0", ' ', $value); 
    $value = preg_replace('/\s+/u', ' ', trim($value));
    return mb_strtolower($value, 'UTF-8');
}

/**
 * Загружает варианты свойств типа "Список" (L) для инфоблока.
 */
function loadIblockEnumMap(int $iblockId): array
{
    $map = [];
    $rsProp = CIBlockProperty::GetList(['SORT' => 'ASC', 'ID' => 'ASC'], [
        'IBLOCK_ID' => $iblockId,
        'PROPERTY_TYPE' => 'L',
    ]);

    while ($prop = $rsProp->Fetch()) {
        $code = trim((string) $prop['CODE']);
        if ($code === '') {
            continue;
        }
        $map[$code] = [
            'PROPERTY_ID' => (int) $prop['ID'],
            'ITEMS' => [],
        ];

        $rsEnum = CIBlockPropertyEnum::GetList(
            ['SORT' => 'ASC', 'VALUE' => 'ASC'],
            ['IBLOCK_ID' => $iblockId, 'PROPERTY_ID' => $prop['ID']]
        );
        while ($enum = $rsEnum->Fetch()) {
            $norm = normalizeListLabel((string) $enum['VALUE']);
            $map[$code]['ITEMS'][$norm] = (int) $enum['ID'];
        }
    }

    return $map;
}

/**
 * Возвращает ID варианта списка или создаёт новый, если его ещё нет.
 */
function getOrCreateEnumId(array &$enumMap, string $propCode, string $rawValue): ?int
{
    $cleanValue = trim(preg_replace('/\s+/u', ' ', str_replace("\xC2\xA0", ' ', html_entity_decode($rawValue, ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
    if ($cleanValue === '' || !isset($enumMap[$propCode])) {
        return null;
    }

    $norm = normalizeListLabel($cleanValue);
    if (isset($enumMap[$propCode]['ITEMS'][$norm])) {
        return $enumMap[$propCode]['ITEMS'][$norm];
    }

    $enumId = (new CIBlockPropertyEnum())->Add([
        'PROPERTY_ID' => $enumMap[$propCode]['PROPERTY_ID'],
        'VALUE' => $cleanValue,
        'XML_ID' => mb_strtoupper(substr(md5($propCode . '_' . $norm), 0, 12), 'UTF-8'),
    ]);

    if ($enumId) {
        $enumMap[$propCode]['ITEMS'][$norm] = (int) $enumId;
        return (int) $enumId;
    }

    return null;
}

/**
 * Разбивает многострочный текст / маркированный список на массив строк.
 */
function splitMultiValue(string $raw): array
{
    $raw = str_replace(["\r\n", "\r"], "\n", trim($raw));
    if ($raw === '') {
        return [];
    }

    if (mb_strpos($raw, '•') !== false) {
        $parts = explode('•', $raw);
    } else {
        $parts = explode("\n", $raw);
    }

    $result = [];
    foreach ($parts as $part) {
        $item = trim($part, " \t\n\r\0\x0B;");
        if ($item !== '') {
            $result[] = $item;
        }
    }

    return $result;
}

/**
 * Разбирает строку зарплаты на тип (SALARY_TYPE) и значение (SALARY_VALUE).
 */
function parseSalary(string $rawSalary, array &$enumMap): array
{
    $salary = trim(preg_replace('/\s+/u', ' ', str_replace("\xC2\xA0", ' ', $rawSalary)));
    if ($salary === '' || $salary === '-') {
        return ['typeId' => null, 'value' => ''];
    }

    $lower = mb_strtolower($salary, 'UTF-8');
    if (mb_strpos($lower, 'договор') !== false) {
        return [
            'typeId' => getOrCreateEnumId($enumMap, 'SALARY_TYPE', 'Договорная'),
            'value' => '',
        ];
    }

    if (preg_match('/^(от|до)\s+(.+)$/ui', $salary, $matches)) {
        $prefix = mb_strtolower($matches[1], 'UTF-8') === 'от' ? 'ОТ' : 'ДО';
        return [
            'typeId' => getOrCreateEnumId($enumMap, 'SALARY_TYPE', $prefix),
            'value' => trim($matches[2]),
        ];
    }

    return [
        'typeId' => getOrCreateEnumId($enumMap, 'SALARY_TYPE', '='),
        'value' => $salary,
    ];
}

// По желанию: очистить старые элементы инфоблока перед загрузкой
$rsExisting = CIBlockElement::GetList([], ['IBLOCK_ID' => $iblockId], false, false, ['ID']);
while ($existing = $rsExisting->Fetch()) {
    CIBlockElement::Delete($existing['ID']);
}

$enumMap = loadIblockEnumMap($iblockId);
$el = new CIBlockElement();

$handle = fopen($csvPath, 'r');
if ($handle === false) {
    die('Не удалось открыть файл vacancy.csv');
}

$rowIndex = 0;
$addedCount = 0;

while (($data = fgetcsv($handle, 0, ',')) !== false) {
    $rowIndex++;
    if ($rowIndex === 1) {
        continue; 
    }

    $name = trim((string) ($data[3] ?? ''));
    if ($name === '') {
        echo "Строка {$rowIndex}: пропущена (пустое название должности)<br>";
        continue;
    }

    $salaryParsed = parseSalary((string) ($data[7] ?? ''), $enumMap);

    $props = [
        'OFFICE' => getOrCreateEnumId($enumMap, 'OFFICE', (string) ($data[1] ?? '')),
        'LOCATION' => getOrCreateEnumId($enumMap, 'LOCATION', (string) ($data[2] ?? '')),
        'REQUIRE' => splitMultiValue((string) ($data[4] ?? '')),
        'DUTY' => splitMultiValue((string) ($data[5] ?? '')),
        'CONDITIONS' => splitMultiValue((string) ($data[6] ?? '')),
        'SALARY_TYPE' => $salaryParsed['typeId'],
        'SALARY_VALUE' => $salaryParsed['value'],
        'TYPE' => getOrCreateEnumId($enumMap, 'TYPE', (string) ($data[8] ?? '')),
        'ACTIVITY' => getOrCreateEnumId($enumMap, 'ACTIVITY', (string) ($data[9] ?? '')),
        'SCHEDULE' => getOrCreateEnumId($enumMap, 'SCHEDULE', (string) ($data[10] ?? '')),
        'FIELD' => getOrCreateEnumId($enumMap, 'FIELD', (string) ($data[11] ?? '')),
        'EMAIL' => trim((string) ($data[12] ?? '')),
        'DATE' => date('d.m.Y H:i:s'),
    ];

    $fields = [
        'MODIFIED_BY' => (int) $USER->GetID(),
        'IBLOCK_SECTION_ID' => false,
        'IBLOCK_ID' => $iblockId,
        'NAME' => $name,
        'ACTIVE' => 'Y',
        'PROPERTY_VALUES' => $props,
    ];

    $elementId = $el->Add($fields);
    if ($elementId) {
        $addedCount++;
    } else {
        echo "Ошибка в строке {$rowIndex} ({$name}): " . $el->LAST_ERROR . "<br>";
    }
}

fclose($handle);
echo "<br>Готово. Добавлено вакансий: {$addedCount}";