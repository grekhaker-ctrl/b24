<?php

require_once $_SERVER['DOCUMENT_ROOT'] . '/local/php_interface/custom/bootstrap.php';
require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');

global $USER;

if (!$USER->IsAdmin())
{
    ShowError('Доступ только для администратора.');
    require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_after.php');
    return;
}

$courseAccessClass = $_SERVER['DOCUMENT_ROOT'] . '/local/php_interface/classes/Custom/Learning/CourseAccess.php';
if (!is_file($courseAccessClass))
{
    ShowError('Не найден класс Custom\\Learning\\CourseAccess.');
    require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_after.php');
    return;
}

require_once($courseAccessClass);

$message = null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && check_bitrix_sessid())
{
    try
    {
        $coursesUpdated = \Custom\Learning\CourseAccess::repairCourseActiveDates();
        \Custom\Learning\CourseAccess::ensureUserAccess((int)$USER->GetID());

        if (function_exists('BXClearCache'))
        {
            BXClearCache(true);
        }

        $message = 'Сроки действия обновлены для ' . (int)$coursesUpdated . ' курсов. Доступ текущего пользователя восстановлен.';
    }
    catch (Throwable $exception)
    {
        $error = 'Не удалось выполнить восстановление: ' . $exception->getMessage();
    }
}

$APPLICATION->SetTitle('Восстановление курсов обучения');
require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_after.php');
?>

<div style="max-width: 760px; margin: 24px auto; padding: 24px; border: 1px solid #e6edf5; border-radius: 16px; background: #fff;">
    <h1 style="margin-top: 0;">Восстановление курсов обучения</h1>
    <p style="color: #6b778c;">
        Утилита снимает просроченные даты <code>ACTIVE_FROM</code> / <code>ACTIVE_TO</code> у курсов адаптации
        и восстанавливает доступ текущему пользователю к урокам.
    </p>

    <?php if ($message): ?>
        <div style="margin: 16px 0; padding: 12px 14px; border-radius: 10px; background: #e7f8ee; color: #1a8f4f;">
            <?=htmlspecialcharsbx($message)?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div style="margin: 16px 0; padding: 12px 14px; border-radius: 10px; background: #fde8e8; color: #b42318;">
            <?=htmlspecialcharsbx($error)?>
        </div>
    <?php endif; ?>

    <form method="post" style="margin-top: 20px;">
        <?=bitrix_sessid_post()?>
        <button type="submit" style="padding: 10px 18px; border: 0; border-radius: 10px; background: #2f80ed; color: #fff; font-weight: 700; cursor: pointer;">
            Восстановить курсы
        </button>
    </form>
</div>

<?php
require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog.php');
