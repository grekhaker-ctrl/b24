<?php

require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/local/php_interface/custom/bootstrap.php';

global $APPLICATION, $USER;

$APPLICATION->SetTitle('Контроль адаптации');
\Bitrix\Main\UI\Extension::load(['ui.buttons', 'ui.alerts']);

if (!$USER->IsAuthorized())
{
    LocalRedirect('/auth/');
}

if (!\Custom\Hr\Adaptation::canViewHrDashboard((int)$USER->GetID()))
{
    ShowError('Раздел доступен только HR и администраторам.');
    require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php');
    return;
}

if ($USER->IsAdmin() && class_exists('\Custom\Learning\Installer'))
{
    \Custom\Learning\Installer::finishSetup();
}

$assignedUser = null;
$assignError = null;
$repairedAccessCount = null;
$removedUser = null;
$removeError = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && check_bitrix_sessid())
{
    if (($_POST['ACTION'] ?? '') === 'ASSIGN_USER')
    {
        $assignUserId = (int)($_POST['USER_ID'] ?? 0);
        if ($assignUserId > 0 && \Custom\Hr\Adaptation::assignUser($assignUserId))
        {
            $assignedUser = $assignUserId;
        }
        else
        {
            $assignError = 'Не удалось назначить адаптацию выбранному сотруднику.';
        }
    }
    elseif (($_POST['ACTION'] ?? '') === 'REPAIR_ACCESS')
    {
        $repairedAccessCount = \Custom\Hr\Adaptation::repairLearningAccessForAssigned();
    }
    elseif (($_POST['ACTION'] ?? '') === 'REMOVE_USER')
    {
        $removeUserId = (int)($_POST['USER_ID'] ?? 0);
        if ($removeUserId > 0 && \Custom\Hr\Adaptation::removeUserFromAdaptation($removeUserId))
        {
            $removedUser = $removeUserId;
        }
        else
        {
            $removeError = 'Не удалось удалить сотрудника из адаптации.';
        }
    }
}

$assignUsers = \Custom\Hr\Adaptation::getUsersForAssignment();
$rows = \Custom\Hr\Adaptation::getEmployeesProgress();
$total = count($rows);
$done = 0;
$inProgress = 0;
$withoutTask = 0;

foreach ($rows as $row)
{
    if (!empty($row['SUMMARY']['COMPLETE']))
    {
        $done++;
    }
    else
    {
        $inProgress++;
    }

    if (empty($row['TASK']))
    {
        $withoutTask++;
    }
}
?>

<style>
    body {
        background: #f4f8fc;
    }

    .hr-adaptation {
        max-width: 1280px;
        min-height: 720px;
        margin: 0 auto;
        padding: 8px 10px 32px;
        color: #1d2733;
    }

    .hr-adaptation-hero {
        position: relative;
        overflow: hidden;
        margin-bottom: 20px;
        padding: 28px 30px;
        border-radius: 22px;
        background:
            radial-gradient(circle at 85% 10%, rgba(255, 255, 255, .32) 0, rgba(255, 255, 255, 0) 28%),
            linear-gradient(135deg, #0b63ce 0%, #08b4d8 100%);
        color: #fff;
        box-shadow: 0 18px 40px rgba(18, 104, 205, .24);
    }

    .hr-adaptation-hero:before {
        content: "";
        position: absolute;
        right: -80px;
        bottom: -120px;
        width: 320px;
        height: 320px;
        border-radius: 50%;
        background: rgba(255, 255, 255, .13);
    }

    .hr-adaptation-hero h1 {
        margin: 0 0 8px;
        color: #fff;
        font-size: 28px;
        line-height: 1.2;
        font-weight: 700;
    }

    .hr-adaptation-hero p {
        max-width: 780px;
        margin: 0;
        color: rgba(255, 255, 255, .92);
        font-size: 15px;
        line-height: 1.55;
    }

    .hr-adaptation-stats {
        display: grid;
        grid-template-columns: repeat(4, minmax(160px, 1fr));
        gap: 16px;
        margin-bottom: 20px;
    }

    .hr-adaptation-stat {
        position: relative;
        overflow: hidden;
        padding: 20px;
        border: 1px solid #eaf0f6;
        border-radius: 18px;
        background: #fff;
        box-shadow: 0 10px 26px rgba(31, 59, 87, .07);
    }

    .hr-adaptation-stat:after {
        content: "";
        position: absolute;
        right: 16px;
        top: 18px;
        width: 10px;
        height: 10px;
        border-radius: 50%;
        background: #2f80ed;
    }

    .hr-adaptation-stat b {
        display: block;
        margin-bottom: 7px;
        color: #172b4d;
        font-size: 30px;
        line-height: 1;
    }

    .hr-adaptation-stat span {
        color: #6b778c;
        font-size: 13px;
        font-weight: 600;
    }

    .hr-adaptation-assign {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        gap: 16px;
        align-items: end;
        margin-bottom: 20px;
        padding: 20px;
        border: 1px solid #e6edf5;
        border-radius: 20px;
        background: #fff;
        box-shadow: 0 12px 30px rgba(31, 59, 87, .08);
    }

    .hr-adaptation-assign__title {
        margin: 0 0 6px;
        color: #172b4d;
        font-size: 18px;
        font-weight: 800;
    }

    .hr-adaptation-assign__hint {
        margin-bottom: 12px;
        color: #7b8798;
        font-size: 13px;
    }

    .hr-adaptation-picker {
        position: relative;
    }

    .hr-adaptation-search {
        width: 100%;
        height: 42px;
        padding: 0 12px;
        border: 1px solid #d7e1ec;
        border-radius: 10px;
        background: #f8fbff;
        color: #172b4d;
        font-size: 14px;
        box-sizing: border-box;
    }

    .hr-adaptation-picker__list {
        display: none;
        position: absolute;
        z-index: 20;
        top: 48px;
        right: 0;
        left: 0;
        max-height: 310px;
        overflow-y: auto;
        padding: 8px;
        border: 1px solid #d7e1ec;
        border-radius: 14px;
        background: #fff;
        box-shadow: 0 16px 34px rgba(31, 59, 87, .18);
    }

    .hr-adaptation-picker.is-open .hr-adaptation-picker__list {
        display: block;
    }

    .hr-adaptation-picker__item {
        display: flex;
        align-items: center;
        justify-content: space-between;
        width: 100%;
        padding: 10px 12px;
        border: 0;
        border-radius: 10px;
        background: transparent;
        color: #172b4d;
        text-align: left;
        cursor: pointer;
    }

    .hr-adaptation-picker__item:hover {
        background: #f1f7ff;
    }

    .hr-adaptation-picker__item.is-assigned {
        cursor: not-allowed;
        opacity: .48;
    }

    .hr-adaptation-picker__name {
        display: block;
        font-weight: 800;
    }

    .hr-adaptation-picker__email {
        display: block;
        margin-top: 3px;
        color: #7b8798;
        font-size: 12px;
    }

    .hr-adaptation-picker__tag {
        flex: 0 0 auto;
        margin-left: 12px;
        padding: 4px 8px;
        border-radius: 999px;
        background: #eef5ff;
        color: #2f80ed;
        font-size: 11px;
        font-weight: 800;
    }

    .hr-adaptation-picker__empty {
        display: none;
        padding: 14px;
        color: #7b8798;
        text-align: center;
        font-size: 13px;
    }

    .hr-adaptation-assign__button {
        height: 42px;
        padding: 0 20px;
        border: 0;
        border-radius: 10px;
        background: linear-gradient(135deg, #16c2dc, #2f80ed);
        color: #fff;
        font-weight: 800;
        cursor: pointer;
        box-shadow: 0 10px 20px rgba(47, 128, 237, .22);
    }

    .hr-adaptation-table {
        overflow: hidden;
        border: 1px solid #e6edf5;
        border-radius: 20px;
        background: #fff;
        box-shadow: 0 12px 30px rgba(31, 59, 87, .08);
    }

    .hr-adaptation-table table {
        width: 100%;
        table-layout: fixed;
        border-collapse: collapse;
    }

    .hr-adaptation-table col.col-employee { width: 18%; }
    .hr-adaptation-table col.col-pending { width: 30%; }
    .hr-adaptation-table col.col-progress { width: 18%; }
    .hr-adaptation-table col.col-task { width: 14%; }
    .hr-adaptation-table col.col-actions { width: 20%; }

    .hr-adaptation-table th,
    .hr-adaptation-table td {
        padding: 14px 16px;
        border-bottom: 1px solid #edf1f5;
        text-align: left;
        vertical-align: top;
    }

    .hr-adaptation-table th {
        background: #f8fbff;
        color: #758195;
        font-size: 11px;
        font-weight: 700;
        letter-spacing: .04em;
        text-transform: uppercase;
        white-space: nowrap;
    }

    .hr-adaptation-table td.hr-adaptation-td--actions {
        text-align: right;
        vertical-align: top;
    }

    .hr-adaptation-table tbody tr {
        transition: background .18s ease;
    }

    .hr-adaptation-table tbody tr:hover {
        background: #f9fcff;
    }

    .hr-adaptation-table tbody tr:last-child td {
        border-bottom: 0;
    }

    .hr-adaptation-user {
        font-weight: 700;
        color: #172b4d;
        font-size: 14px;
    }

    .hr-adaptation-muted {
        margin-top: 4px;
        color: #7b8798;
        font-size: 12px;
    }

    .hr-adaptation-progress {
        width: 100%;
    }

    .hr-adaptation-progress__bar {
        height: 8px;
        overflow: hidden;
        border-radius: 999px;
        background: #e8eef6;
    }

    .hr-adaptation-progress__fill {
        height: 100%;
        border-radius: 999px;
        background: #2f80ed;
    }

    .hr-adaptation-progress__text {
        margin-top: 6px;
        color: #52606d;
        font-size: 12px;
        font-weight: 600;
        line-height: 1.3;
        white-space: nowrap;
    }

    .hr-adaptation-badge {
        display: inline-block;
        padding: 6px 11px;
        border-radius: 999px;
        background: #eef5ff;
        color: #2066c2;
        font-size: 12px;
        font-weight: 700;
    }

    .hr-adaptation-badge.is-done {
        background: #e7f8ee;
        color: #1a8f4f;
    }

    .hr-adaptation-badge.is-warning {
        background: #fff4de;
        color: #b36b00;
    }

    .hr-adaptation-tag {
        display: inline-block;
        padding: 5px 10px;
        border-radius: 6px;
        font-size: 12px;
        font-weight: 700;
        line-height: 1.2;
        white-space: nowrap;
    }

    .hr-adaptation-tag--ok {
        background: #e7f8ee;
        color: #1a8f4f;
    }

    .hr-adaptation-tag--pending {
        background: #eef3fa;
        color: #2f5fa8;
    }

    .hr-adaptation-pending-line {
        margin-top: 8px;
        color: #52606d;
        font-size: 12px;
        font-weight: 500;
        line-height: 1.45;
        word-break: break-word;
    }

    .hr-adaptation-actions {
        display: flex;
        flex-direction: column;
        align-items: flex-end;
        gap: 6px;
    }

    .hr-adaptation-actions .ui-btn,
    .hr-adaptation-actions form {
        width: 100%;
        max-width: 118px;
        margin: 0;
    }

    .hr-adaptation-actions .ui-btn,
    .hr-adaptation-actions button {
        display: block;
        width: 100%;
        box-sizing: border-box;
        text-align: center;
    }

    .hr-adaptation-table .ui-btn {
        margin: 2px;
        border-radius: 8px;
        font-weight: 700;
    }

    .hr-adaptation-remove {
        border: 0;
        background: #fff1f1;
        color: #c0392b;
        cursor: pointer;
    }

    .hr-adaptation-remove:hover {
        background: #fde2e2;
    }

    @media (max-width: 900px) {
        .hr-adaptation-stats {
            grid-template-columns: repeat(2, minmax(160px, 1fr));
        }

        .hr-adaptation-table {
            overflow-x: auto;
        }

        .hr-adaptation-table table {
            min-width: 920px;
        }

        .hr-adaptation-actions .ui-btn,
        .hr-adaptation-actions form {
            max-width: none;
        }

        .hr-adaptation-assign {
            grid-template-columns: 1fr;
        }
    }
</style>

<div class="hr-adaptation">
    <section class="hr-adaptation-hero">
        <h1>Контроль адаптации сотрудников</h1>
        <p>Здесь HR видит, кому назначен адаптационный лист, какие главы сотрудник ещё не просмотрел, общий прогресс и статус задачи.</p>
    </section>

    <?php if ($assignedUser !== null): ?>
        <div class="ui-alert ui-alert-success">
            <span class="ui-alert-message">Адаптация назначена выбранному сотруднику.</span>
        </div>
    <?php elseif ($assignError !== null): ?>
        <div class="ui-alert ui-alert-danger">
            <span class="ui-alert-message"><?=htmlspecialcharsbx($assignError)?></span>
        </div>
    <?php endif; ?>

    <?php if ($removedUser !== null): ?>
        <div class="ui-alert ui-alert-success">
            <span class="ui-alert-message">Сотрудник удалён из адаптации. Задача завершена автоматически.</span>
        </div>
    <?php elseif ($removeError !== null): ?>
        <div class="ui-alert ui-alert-danger">
            <span class="ui-alert-message"><?=htmlspecialcharsbx($removeError)?></span>
        </div>
    <?php endif; ?>

    <?php if ($repairedAccessCount !== null): ?>
        <div class="ui-alert ui-alert-success">
            <span class="ui-alert-message">
                Доступ к курсам обучения обновлён для <?=(int)$repairedAccessCount?> сотрудников.
            </span>
        </div>
    <?php endif; ?>

    <form class="hr-adaptation-assign" method="post">
        <?=bitrix_sessid_post()?>
        <input type="hidden" name="ACTION" value="ASSIGN_USER">
        <div>
            <h2 class="hr-adaptation-assign__title">Назначить адаптацию сотруднику</h2>
            <div class="hr-adaptation-assign__hint">
                Начните вводить имя или email, затем выберите сотрудника из списка.
            </div>
            <input type="hidden" name="USER_ID" id="hr-adaptation-user-id" required>
            <div class="hr-adaptation-picker" id="hr-adaptation-picker">
                <input class="hr-adaptation-search" id="hr-adaptation-search" type="text" placeholder="Например: Иванова или ivanova@..." autocomplete="off">
                <div class="hr-adaptation-picker__list" id="hr-adaptation-list">
                    <?php foreach ($assignUsers as $assignUser): ?>
                        <button
                            class="hr-adaptation-picker__item<?=($assignUser['ASSIGNED'] ? ' is-assigned' : '')?>"
                            type="button"
                            data-user-id="<?=(int)$assignUser['ID']?>"
                            data-search="<?=htmlspecialcharsbx(mb_strtolower($assignUser['NAME'] . ' ' . $assignUser['EMAIL']))?>"
                            <?=($assignUser['ASSIGNED'] ? 'disabled' : '')?>
                        >
                            <span>
                                <span class="hr-adaptation-picker__name"><?=htmlspecialcharsbx($assignUser['NAME'])?></span>
                                <?php if ($assignUser['EMAIL']): ?>
                                    <span class="hr-adaptation-picker__email"><?=htmlspecialcharsbx($assignUser['EMAIL'])?></span>
                                <?php endif; ?>
                            </span>
                            <?php if ($assignUser['ASSIGNED']): ?>
                                <span class="hr-adaptation-picker__tag">уже назначено</span>
                            <?php endif; ?>
                        </button>
                    <?php endforeach; ?>
                    <div class="hr-adaptation-picker__empty" id="hr-adaptation-empty">Ничего не найдено</div>
                </div>
            </div>
        </div>
        <button class="hr-adaptation-assign__button" type="submit">
            Назначить
        </button>
    </form>

    <form class="hr-adaptation-assign" method="post" style="margin-top: -8px;">
        <?=bitrix_sessid_post()?>
        <input type="hidden" name="ACTION" value="REPAIR_ACCESS">
        <div>
            <h2 class="hr-adaptation-assign__title">Восстановить доступ к курсам</h2>
            <div class="hr-adaptation-assign__hint">
                Если в обучении появляется «Курс не найден или доступ запрещён», нажмите эту кнопку для всех сотрудников в адаптации.
            </div>
        </div>
        <button class="hr-adaptation-assign__button" type="submit">
            Обновить доступ
        </button>
    </form>

    <div class="hr-adaptation-stats">
        <div class="hr-adaptation-stat">
            <b><?=$total?></b>
            <span>Сотрудников в адаптации</span>
        </div>
        <div class="hr-adaptation-stat">
            <b><?=$inProgress?></b>
            <span>В процессе</span>
        </div>
        <div class="hr-adaptation-stat">
            <b><?=$done?></b>
            <span>Завершили</span>
        </div>
        <div class="hr-adaptation-stat">
            <b><?=$withoutTask?></b>
            <span>Без задачи</span>
        </div>
    </div>

    <?php if (!$rows): ?>
        <div class="ui-alert ui-alert-warning">
            <span class="ui-alert-message">Пока нет сотрудников в адаптации.</span>
        </div>
    <?php else: ?>
        <div class="hr-adaptation-table">
            <table>
                <colgroup>
                    <col class="col-employee">
                    <col class="col-pending">
                    <col class="col-progress">
                    <col class="col-task">
                    <col class="col-actions">
                </colgroup>
                <thead>
                    <tr>
                        <th>Сотрудник</th>
                        <th>Не просмотрено</th>
                        <th>Прогресс</th>
                        <th>Задача</th>
                        <th>Действия</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $user = $row['USER'];
                        $summary = $row['SUMMARY'];
                        $task = $row['TASK'];
                        $fullName = trim($user['LAST_NAME'] . ' ' . $user['NAME']);
                        if ($fullName === '')
                        {
                            $fullName = $user['LOGIN'];
                        }
                        $pendingCourses = $summary['PENDING_COURSES'] ?? [];
                        $pendingCount = count($pendingCourses);
                        $pendingNames = array_map(static function (array $course): string {
                            return (string)$course['NAME'];
                        }, $pendingCourses);
                        $pendingListText = implode(' · ', $pendingNames);
                        $badgeClass = !empty($summary['COMPLETE']) ? ' is-done' : '';
                        ?>
                        <tr>
                            <td>
                                <div class="hr-adaptation-user"><?=htmlspecialcharsbx($fullName)?></div>
                                <div class="hr-adaptation-muted"><?=htmlspecialcharsbx($user['EMAIL'])?></div>
                            </td>
                            <td>
                                <?php if ($pendingCount === 0): ?>
                                    <span class="hr-adaptation-tag hr-adaptation-tag--ok">Всё просмотрено</span>
                                <?php else: ?>
                                    <span class="hr-adaptation-tag hr-adaptation-tag--pending">
                                        <?=$pendingCount?> <?=($pendingCount === 1 ? 'глава' : ($pendingCount < 5 ? 'главы' : 'глав'))?>
                                    </span>
                                    <div class="hr-adaptation-pending-line" title="<?=htmlspecialcharsbx($pendingListText)?>">
                                        <?=htmlspecialcharsbx($pendingListText)?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="hr-adaptation-progress">
                                    <div class="hr-adaptation-progress__bar">
                                        <div class="hr-adaptation-progress__fill" style="width: <?=(int)$summary['PERCENT']?>%"></div>
                                    </div>
                                    <div class="hr-adaptation-progress__text">
                                        <?=(int)($summary['OPENED_CHAPTERS'] ?? 0)?> из <?=(int)($summary['TOTAL_CHAPTERS'] ?? 0)?> · <?=(int)$summary['PERCENT']?>%
                                    </div>
                                </div>
                            </td>
                            <td>
                                <?php if ($task): ?>
                                    <span class="hr-adaptation-badge<?=$badgeClass?>">
                                        <?=htmlspecialcharsbx($task['STATUS_NAME'])?>
                                    </span>
                                    <div class="hr-adaptation-muted">#<?=(int)$task['ID']?></div>
                                <?php else: ?>
                                    <span class="hr-adaptation-badge is-warning">Не создана</span>
                                <?php endif; ?>
                            </td>
                            <td class="hr-adaptation-td--actions">
                                <div class="hr-adaptation-actions">
                                    <a class="ui-btn ui-btn-light-border ui-btn-xs" href="/company/personal/user/<?=(int)$user['ID']?>/">
                                        Профиль
                                    </a>
                                    <?php if ($task): ?>
                                        <a class="ui-btn ui-btn-primary ui-btn-xs" href="/company/personal/user/<?=(int)$user['ID']?>/tasks/task/view/<?=(int)$task['ID']?>/">
                                            Задача
                                        </a>
                                    <?php endif; ?>
                                    <form method="post" onsubmit="return confirm('Удалить сотрудника из адаптации? Задача будет завершена автоматически.');">
                                        <?=bitrix_sessid_post()?>
                                        <input type="hidden" name="ACTION" value="REMOVE_USER">
                                        <input type="hidden" name="USER_ID" value="<?=(int)$user['ID']?>">
                                        <button class="ui-btn ui-btn-xs hr-adaptation-remove" type="submit">
                                            Удалить
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<script>
    (function () {
        var picker = document.getElementById('hr-adaptation-picker');
        var search = document.getElementById('hr-adaptation-search');
        var hidden = document.getElementById('hr-adaptation-user-id');
        var empty = document.getElementById('hr-adaptation-empty');
        var items = Array.prototype.slice.call(document.querySelectorAll('.hr-adaptation-picker__item'));

        if (!picker || !search || !hidden) {
            return;
        }

        function normalize(value) {
            return String(value || '').toLowerCase().trim();
        }

        function filterItems() {
            var query = normalize(search.value);
            var visible = 0;

            items.forEach(function (item) {
                var matches = query.length === 0 || item.getAttribute('data-search').indexOf(query) !== -1;
                item.style.display = matches ? 'flex' : 'none';
                if (matches) {
                    visible++;
                }
            });

            if (empty) {
                empty.style.display = visible === 0 ? 'block' : 'none';
            }
        }

        search.addEventListener('focus', function () {
            picker.classList.add('is-open');
            filterItems();
        });

        search.addEventListener('input', function () {
            hidden.value = '';
            picker.classList.add('is-open');
            filterItems();
        });

        items.forEach(function (item) {
            item.addEventListener('click', function () {
                if (item.disabled) {
                    return;
                }

                hidden.value = item.getAttribute('data-user-id');
                search.value = item.querySelector('.hr-adaptation-picker__name').textContent.trim();
                picker.classList.remove('is-open');
            });
        });

        document.addEventListener('click', function (event) {
            if (!picker.contains(event.target)) {
                picker.classList.remove('is-open');
            }
        });
    })();
</script>

<?php
require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php');
