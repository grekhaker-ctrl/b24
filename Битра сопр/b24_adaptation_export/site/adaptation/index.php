<?php

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php');

global $APPLICATION, $USER;

$APPLICATION->SetTitle('Адаптационный лист');
\Bitrix\Main\UI\Extension::load(['ui.buttons', 'ui.alerts']);

if (!$USER->IsAuthorized())
{
    LocalRedirect('/auth/');
}

\Custom\Hr\Adaptation::ensureUser((int)$USER->GetID());
\Custom\Hr\Adaptation::syncProgressNotifications((int)$USER->GetID());
$courses = \Custom\Hr\Adaptation::getCoursesWithProgress((int)$USER->GetID());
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

    .adaptation-card.is-locked {
        opacity: .62;
        background: #f8fafc;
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
        Проходите главы по порядку. Следующая глава откроется только после сдачи тестов в предыдущей.
    </div>

    <?php if (isset($_GET['blocked'])): ?>
        <div class="ui-alert ui-alert-danger">
            <span class="ui-alert-message">
                Эта глава пока закрыта. Сначала сдайте тесты в предыдущей доступной главе.
            </span>
        </div>
    <?php endif; ?>

    <?php if (!$courses): ?>
        <div class="ui-alert ui-alert-warning">
            <span class="ui-alert-message">Пока нет доступных глав адаптации.</span>
        </div>
    <?php else: ?>
        <div class="adaptation-list">
            <?php foreach ($courses as $index => $course): ?>
                <?php
                $isLocked = !empty($course['LOCKED']);
                $status = $isLocked ? 'Закрыто' : 'Доступно';
                ?>
                <section class="adaptation-card<?=($isLocked ? ' is-locked' : '')?>">
                    <div class="adaptation-card__head">
                        <h2 class="adaptation-card__title">
                            <?=($index + 1)?>. <?=htmlspecialcharsbx($course['NAME'])?>
                        </h2>
                        <span class="adaptation-card__status"><?=htmlspecialcharsbx($status)?></span>
                    </div>

                    <?php if ($course['TESTS']): ?>
                        <ul class="adaptation-card__tests">
                            <?php foreach ($course['TESTS'] as $test): ?>
                                <li>
                                    <?php if ($isLocked): ?>
                                        <?=htmlspecialcharsbx($test['NAME'])?>
                                    <?php else: ?>
                                        <a href="<?=htmlspecialcharsbx($test['URL'])?>">
                                            <?=htmlspecialcharsbx($test['NAME'])?>
                                        </a>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <div class="adaptation-card__actions">
                        <?php if ($isLocked): ?>
                            <span class="ui-btn ui-btn-light-border ui-btn-sm ui-btn-disabled">
                                Сначала сдайте предыдущий тест
                            </span>
                        <?php else: ?>
                            <a class="ui-btn ui-btn-primary ui-btn-sm" href="<?=htmlspecialcharsbx($course['URL'])?>">
                                Открыть главу
                            </a>
                        <?php endif; ?>
                    </div>
                </section>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php
require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php');
