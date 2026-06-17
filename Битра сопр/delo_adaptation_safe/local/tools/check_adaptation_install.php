<?php

require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php';

global $USER;

if (!$USER->IsAdmin())
{
    ShowError('Доступ только для администратора.');
    require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php';
    return;
}

require_once $_SERVER['DOCUMENT_ROOT'] . '/local/php_interface/custom/bootstrap.php';

if ($USER->IsAdmin() && class_exists('\Custom\Learning\Installer'))
{
    \Custom\Learning\Installer::finishSetup();
}

$checks = [];
$ok = true;

$files = [
    '/local/php_interface/custom/bootstrap.php',
    '/local/php_interface/classes/Custom/Hr/Adaptation.php',
    '/local/php_interface/classes/Custom/Learning/CourseAccess.php',
    '/local/php_interface/classes/Custom/Learning/CourseSeeder.php',
    '/local/php_interface/classes/Custom/Learning/Installer.php',
    '/local/php_interface/data/courses_export.json',
    '/adaptation/index.php',
    '/adaptation/hr/index.php',
    '/learning/course/index.php',
];

foreach ($files as $file)
{
    $path = $_SERVER['DOCUMENT_ROOT'] . $file;
    $exists = is_file($path);
    $checks[] = [$file, $exists ? 'OK' : 'НЕТ'];
    if (!$exists)
    {
        $ok = false;
    }
}

$initPath = $_SERVER['DOCUMENT_ROOT'] . '/local/php_interface/init.php';
$initHasBootstrap = is_file($initPath) && strpos((string)file_get_contents($initPath), 'custom/bootstrap.php') !== false;
$checks[] = ['init.php → bootstrap', $initHasBootstrap ? 'OK' : 'НЕТ'];
if (!$initHasBootstrap)
{
    $ok = false;
}

$dbconnPath = $_SERVER['DOCUMENT_ROOT'] . '/local/php_interface/dbconn.php';
if (is_file($dbconnPath))
{
    $dbconnContent = (string)file_get_contents($dbconnPath);
    $checks[] = ['dbconn.php содержит пароли БД', strpos($dbconnContent, 'DBPassword') !== false || strpos($dbconnContent, '$DBPassword') !== false ? 'OK' : 'ПРОВЕРЬТЕ'];
}

$menuExtPath = $_SERVER['DOCUMENT_ROOT'] . '/.top.menu_ext.php';
if (!is_file($menuExtPath))
{
    $checks[] = ['Меню Bitrix24 (.top.menu_ext.php)', 'НЕТ ФАЙЛА — восстановите из бэкапа'];
    $ok = false;
}
else
{
    $menuExtContent = (string)file_get_contents($menuExtPath);
    $menuExtSize = filesize($menuExtPath);
    $isSystemMenu = $menuExtSize > 5000
        && strpos($menuExtContent, 'SITE_TEMPLATE_ID') !== false
        && strpos($menuExtContent, 'GetMessage("TOP_MENU') !== false;
    $isBrokenAdaptMenu = strpos($menuExtContent, '/adaptation/hr/') !== false
        && strpos($menuExtContent, 'canViewHrDashboard') !== false;

    if ($isBrokenAdaptMenu)
    {
        $checks[] = ['Меню Bitrix24 (.top.menu_ext.php)', 'СЛОМАНО — восстановите из бэкапа'];
        $ok = false;
    }
    elseif ($isSystemMenu)
    {
        $checks[] = ['Меню Bitrix24 (.top.menu_ext.php)', 'OK'];
    }
    else
    {
        $checks[] = ['Меню Bitrix24 (.top.menu_ext.php)', 'ПРОВЕРЬТЕ (размер ' . (int)$menuExtSize . ' байт)'];
    }
}

if (class_exists('\Custom\Hr\Adaptation'))
{
    $courses = \Custom\Hr\Adaptation::getCoursesWithProgress((int)$USER->GetID());
    $checks[] = ['Глав в листе (без скрытых)', (string)count($courses)];
    $checks[] = ['ID курсов', implode(',', \Custom\Hr\Adaptation::getCourseIds())];
}

$APPLICATION->SetTitle('Проверка установки адаптации');
?>
<style>
    .adapt-check { max-width: 800px; margin: 20px auto; }
    .adapt-check table { width: 100%; border-collapse: collapse; }
    .adapt-check th, .adapt-check td { padding: 10px 14px; border-bottom: 1px solid #e5e9f0; text-align: left; }
    .adapt-check .is-ok { color: #1a8f4f; font-weight: 700; }
    .adapt-check .is-fail { color: #c0392b; font-weight: 700; }
</style>
<div class="adapt-check">
    <h1>Проверка модуля адаптации</h1>
    <p>Статус: <strong class="<?=$ok ? 'is-ok' : 'is-fail'?>"><?=$ok ? 'Готово к работе' : 'Есть проблемы'?></strong></p>
    <table>
        <thead><tr><th>Проверка</th><th>Результат</th></tr></thead>
        <tbody>
            <?php foreach ($checks as $check): ?>
                <tr>
                    <td><?=htmlspecialcharsbx($check[0])?></td>
                    <td class="<?=($check[1] === 'OK' || is_numeric($check[1]) || strpos($check[1], ',') !== false) ? 'is-ok' : ($check[1] === 'НЕТ' ? 'is-fail' : '')?>">
                        <?=htmlspecialcharsbx((string)$check[1])?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <p><a href="/adaptation/hr/">→ Контроль HR</a> · <a href="/adaptation/">→ Лист сотрудника</a></p>
</div>
<?php
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php';
