<?php

require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/local/php_interface/custom/bootstrap.php';

global $APPLICATION, $USER;

$APPLICATION->SetTitle('Адаптационный лист');
\Bitrix\Main\UI\Extension::load(['ui.buttons', 'ui.alerts']);

if (!$USER->IsAuthorized())
{
    LocalRedirect('/auth/');
}

if ($USER->IsAdmin() && class_exists('\Custom\Learning\Installer'))
{
    \Custom\Learning\Installer::finishSetup();
}

$userId = (int)$USER->GetID();
$openChapterId = (int)($_GET['open_chapter'] ?? 0);
if ($openChapterId > 0)
{
    \Custom\Hr\Adaptation::ensureUser($userId);
    if (!\Custom\Hr\Adaptation::isCourseHiddenFromUi($openChapterId))
    {
        \Custom\Hr\Adaptation::markCourseOpened($userId, $openChapterId);
        LocalRedirect('/learning/course/index.php?COURSE_ID=' . $openChapterId . '&INDEX=Y');
    }

    LocalRedirect('/adaptation/');
}

\Custom\Hr\Adaptation::ensureUser($userId);
\Custom\Hr\Adaptation::syncProgressNotifications($userId);
$courses = \Custom\Hr\Adaptation::getCoursesWithProgress($userId);
?>

<style>
    .adaptation-page {
        max-width: 1100px;
        margin: 0 auto;
    }

    .adaptation-intro {
        margin: 0 0 18px;
        padding: 18px 20px;
        border-radius: 14px;
        background: #eef7ff;
        color: #1f3b57;
    }

    .adaptation-list {
        display: grid;
        gap: 14px;
    }

    .adaptation-card {
        padding: 18px 20px;
        border: 1px solid #e4ebf2;
        border-radius: 14px;
        background: #fff;
        box-shadow: 0 6px 18px rgba(31, 59, 87, 0.06);
    }

    .adaptation-card__head {
        display: flex;
        gap: 12px;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 10px;
    }

    .adaptation-card__title {
        margin: 0;
        font-size: 18px;
        font-weight: 600;
    }

    .adaptation-card__status {
        padding: 5px 10px;
        border-radius: 999px;
        background: #f0f4f8;
        color: #525c69;
        font-size: 12px;
        white-space: nowrap;
    }

    .adaptation-card__status.is-done {
        background: #e8f7ef;
        color: #1f7a43;
    }

    .adaptation-card__tests {
        margin: 12px 0 0;
        padding-left: 18px;
    }

    .adaptation-card__tests li {
        margin: 6px 0;
    }

    .adaptation-card__actions {
        margin-top: 14px;
    }
</style>

<div class="adaptation-page">
    <div class="adaptation-intro">
        <b>Ваш адаптационный лист</b><br>
        Все главы доступны сразу. Открывайте и изучайте материалы в удобном для вас порядке.
    </div>

    <?php if (!$courses): ?>
        <div class="ui-alert ui-alert-warning">
            <span class="ui-alert-message">Пока нет доступных глав адаптации.</span>
        </div>
    <?php else: ?>
        <div class="adaptation-list">
            <?php $displayIndex = 0; ?>
            <?php foreach ($courses as $index => $course): ?>
                <?php
                if (\Custom\Hr\Adaptation::isCourseHiddenFromUi((int)$course['ID']))
                {
                    continue;
                }
                $isOpened = !empty($course['OPENED']);
                $status = $isOpened ? 'Просмотрено' : 'Не просмотрено';
                ?>
                <section class="adaptation-card">
                    <div class="adaptation-card__head">
                        <h2 class="adaptation-card__title">
                            <?=($displayIndex + 1)?>. <?=htmlspecialcharsbx($course['NAME'])?>
                        </h2>
                        <span class="adaptation-card__status<?=($isOpened ? ' is-done' : '')?>"><?=htmlspecialcharsbx($status)?></span>
                    </div>

                    <?php if ($course['TESTS']): ?>
                        <ul class="adaptation-card__tests">
                            <?php foreach ($course['TESTS'] as $test): ?>
                                <li>
                                    <a href="<?=htmlspecialcharsbx($test['URL'])?>">
                                        <?=htmlspecialcharsbx($test['NAME'])?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <div class="adaptation-card__actions">
                        <a class="ui-btn ui-btn-primary ui-btn-sm" href="/adaptation/?open_chapter=<?=(int)$course['ID']?>">
                            Открыть главу
                        </a>
                    </div>
                </section>
                <?php $displayIndex++; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php
require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php');
