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

if (!CModule::IncludeModule('iblock')) {
    die('Модуль iblock не подключен');
}

$iblockId = 3;
$csvPath = __DIR__ . '/vacancy.csv';

if (!file_exists($csvPath)) {
    die('Файл vacancy.csv не найден');
}

// Собираем ID вариантов для свойств типа "Список"
$enums = [];
$propRes = CIBlockPropertyEnum::GetList(['SORT' => 'ASC', 'ID' => 'ASC'], ['IBLOCK_ID' => $iblockId]);
while ($enum = $propRes->Fetch()) {
    $code = trim((string)$enum['PROPERTY_CODE']);
    $val = mb_strtolower(trim((string)$enum['VALUE']), 'UTF-8');
    if ($code !== '' && $val !== '') {
        $enums[$code][$val] = (int)$enum['ID'];
    }
}

function getEnumId(array $enums, string $code, string $value): ?int
{
    $key = mb_strtolower(trim($value), 'UTF-8');
    return $key !== '' && isset($enums[$code][$key]) ? $enums[$code][$key] : null;
}

function splitLines(string $text): array
{
    $text = str_replace(["\r\n", "\r", "•"], "\n", $text);
    $items = [];
    foreach (explode("\n", $text) as $line) {
        $line = trim($line, " \t\n\r\0\x0B;");
        if ($line !== '') {
            $items[] = $line;
        }
    }
    return $items;
}

// Чистим инфоблок перед загрузкой, чтобы не плодить дубли при повторном запуске
$existingRes = CIBlockElement::GetList([], ['IBLOCK_ID' => $iblockId], false, false, ['ID']);
while ($row = $existingRes->Fetch()) {
    CIBlockElement::Delete($row['ID']);
}

$handle = fopen($csvPath, 'r');
if (!$handle) {
    die('Не удалось открыть vacancy.csv');
}

$el = new CIBlockElement();
$lineNum = 0;
$added = 0;

while (($data = fgetcsv($handle, 0, ',')) !== false) {
    $lineNum++;
    if ($lineNum === 1) {
        continue; 
    }

    $name = trim((string)($data[3] ?? ''));
    if ($name === '') {
        continue;
    }

    // Разбор зарплаты простыми условиями
    $salaryRaw = trim((string)($data[7] ?? ''));
    $salaryTypeId = null;
    $salaryValue = '';

    if ($salaryRaw !== '' && $salaryRaw !== '-') {
        $lowerSalary = mb_strtolower($salaryRaw, 'UTF-8');
        if (mb_strpos($lowerSalary, 'договор') !== false) {
            $salaryTypeId = getEnumId($enums, 'SALARY_TYPE', 'Договорная');
        } elseif (mb_strpos($lowerSalary, 'от ') === 0) {
            $salaryTypeId = getEnumId($enums, 'SALARY_TYPE', 'ОТ');
            $salaryValue = trim(mb_substr($salaryRaw, 3));
        } elseif (mb_strpos($lowerSalary, 'до ') === 0) {
            $salaryTypeId = getEnumId($enums, 'SALARY_TYPE', 'ДО');
            $salaryValue = trim(mb_substr($salaryRaw, 3));
        } else {
            $salaryTypeId = getEnumId($enums, 'SALARY_TYPE', '=');
            $salaryValue = $salaryRaw;
        }
    }

    $props = [
        'OFFICE'       => getEnumId($enums, 'OFFICE', (string)($data[1] ?? '')),
        'LOCATION'     => getEnumId($enums, 'LOCATION', (string)($data[2] ?? '')),
        'REQUIRE'      => splitLines((string)($data[4] ?? '')),
        'DUTY'         => splitLines((string)($data[5] ?? '')),
        'CONDITIONS'   => splitLines((string)($data[6] ?? '')),
        'SALARY_TYPE'  => $salaryTypeId,
        'SALARY_VALUE' => $salaryValue,
        'TYPE'         => getEnumId($enums, 'TYPE', (string)($data[8] ?? '')),
        'ACTIVITY'     => getEnumId($enums, 'ACTIVITY', (string)($data[9] ?? '')),
        'SCHEDULE'     => getEnumId($enums, 'SCHEDULE', (string)($data[10] ?? '')),
        'FIELD'        => getEnumId($enums, 'FIELD', (string)($data[11] ?? '')),
        'EMAIL'        => trim((string)($data[12] ?? '')),
        'DATE'         => date('d.m.Y H:i:s'),
    ];

    $id = $el->Add([
        'MODIFIED_BY'       => (int)$USER->GetID(),
        'IBLOCK_SECTION_ID' => false,
        'IBLOCK_ID'         => $iblockId,
        'NAME'              => $name,
        'ACTIVE'            => 'Y',
        'PROPERTY_VALUES'   => $props,
    ]);

    if ($id) {
        $added++;
    } else {
        echo "Ошибка в строке {$lineNum} ({$name}): {$el->LAST_ERROR}\n";
    }
}

fclose($handle);
echo "Готово. Добавлено вакансий: {$added}\n";
