<?php

namespace Custom\Hr;

use Bitrix\Main\Loader;

class Adaptation
{
    private const DEFAULT_DEPARTMENT_ID = 45;
    private const HR_DEPARTMENT_ID = 19;
    private const LEARNING_GROUP_ID = 1;
    private const COURSE_IDS = [6, 7, 5, 4, 8, 9, 10, 11];
    private const LEARNING_READ_TASK_NAME = 'learning_lesson_access_read';
    private const TASK_TITLE = 'Адаптация нового сотрудника: пройти главы и тесты';
    private const LEGACY_TASK_TITLE = 'Пройти адаптационный лист';
    private const TASK_DEADLINE_DAYS = 14;
    private const TASK_AUDITOR_IDS = [32, 197];

    public static function onAfterUserAdd(array &$fields): void
    {
        $userId = (int)($fields['ID'] ?? 0);
        if ($userId <= 0)
        {
            return;
        }

        self::ensureDepartment($userId, $fields);
        self::ensureLearningAccess($userId);
        self::createAdaptationTask($userId);
        self::notifyUser($userId);
    }

    public static function onBeforeProlog(): void
    {
        if (defined('ADMIN_SECTION') && ADMIN_SECTION === true)
        {
            return;
        }

        global $USER;

        if (!$USER || !$USER->IsAuthorized())
        {
            return;
        }

        $userId = (int)$USER->GetID();
        $requestUri = (string)($_SERVER['REQUEST_URI'] ?? '');

        if (strpos($requestUri, '/adaptation/') === 0)
        {
            self::ensureLearningAccess($userId);
        }
        elseif (strpos($requestUri, '/learning/') === 0 && self::isUserAssignedToAdaptation($userId))
        {
            self::ensureCourseReadAccess($userId);
            self::ensureStudent($userId);
        }

        self::syncProgressNotifications($userId);

        $courseId = self::getRequestedLearningCourseId();
        if ($courseId <= 0 || !in_array($courseId, self::COURSE_IDS, true))
        {
            return;
        }

        if (!self::isCourseAvailable($userId, $courseId))
        {
            LocalRedirect('/adaptation/?blocked=' . $courseId);
        }
    }

    public static function ensureUser(int $userId): void
    {
        if ($userId <= 0)
        {
            return;
        }

        self::ensureDepartment($userId);
        self::ensureLearningAccess($userId);
    }

    public static function getCourseIds(): array
    {
        return self::COURSE_IDS;
    }

    public static function getCoursesWithProgress(int $userId): array
    {
        if (!Loader::includeModule('learning'))
        {
            return [];
        }

        global $DB;

        $courseIds = self::COURSE_IDS;
        $courses = [];

        foreach ($courseIds as $courseId)
        {
            $course = \CCourse::GetByID($courseId)->GetNext();
            if (!$course || !self::isCourseCurrentlyActive($course))
            {
                continue;
            }

            $courses[$courseId] = [
                'ID' => (int)$course['ID'],
                'NAME' => $course['NAME'],
                'URL' => '/learning/course/index.php?COURSE_ID=' . (int)$course['ID'] . '&INDEX=Y',
                'TESTS' => [],
                'COMPLETED_TESTS' => 0,
                'TOTAL_TESTS' => 0,
            ];
        }

        if (!$courses)
        {
            return [];
        }

        $studentId = (int)$userId;
        $idsSql = implode(',', array_map('intval', array_keys($courses)));
        $tests = $DB->Query(
            'SELECT ID, COURSE_ID, NAME FROM b_learn_test ' .
            'WHERE ACTIVE = "Y" AND COURSE_ID IN (' . $idsSql . ') ORDER BY COURSE_ID, SORT, ID'
        );

        while ($test = $tests->Fetch())
        {
            $courseId = (int)$test['COURSE_ID'];
            if (!isset($courses[$courseId]))
            {
                continue;
            }

            $testId = (int)$test['ID'];
            $grade = $DB->Query(
                'SELECT COMPLETED, RESULT, MAX_RESULT FROM b_learn_gradebook ' .
                'WHERE STUDENT_ID = ' . $studentId . ' AND TEST_ID = ' . $testId . ' LIMIT 1'
            )->Fetch();

            $completed = isset($grade['COMPLETED']) && $grade['COMPLETED'] === 'Y';
            $courses[$courseId]['TESTS'][] = [
                'ID' => $testId,
                'NAME' => $test['NAME'],
                'URL' => '/learning/course/index.php?COURSE_ID=' . $courseId . '&TEST_ID=' . $testId,
                'COMPLETED' => $completed,
                'RESULT' => $grade['RESULT'] ?? null,
                'MAX_RESULT' => $grade['MAX_RESULT'] ?? null,
            ];
            $courses[$courseId]['TOTAL_TESTS']++;

            if ($completed)
            {
                $courses[$courseId]['COMPLETED_TESTS']++;
            }
        }

        $locked = false;
        foreach ($courses as &$course)
        {
            $course['LOCKED'] = $locked;
            $course['COMPLETE'] = $course['TOTAL_TESTS'] === 0
                || $course['COMPLETED_TESTS'] >= $course['TOTAL_TESTS'];

            if (!$course['COMPLETE'])
            {
                $locked = true;
            }
        }
        unset($course);

        return array_values($courses);
    }

    public static function isCourseAvailable(int $userId, int $courseId): bool
    {
        $courses = self::getCoursesWithProgress($userId);

        foreach ($courses as $course)
        {
            if ((int)$course['ID'] === $courseId)
            {
                return empty($course['LOCKED']);
            }
        }

        return true;
    }

    public static function canBypassLearningCoursePermissions(int $userId, int $courseId): bool
    {
        if (
            $userId <= 0
            || !in_array($courseId, self::COURSE_IDS, true)
            || !self::isUserAssignedToAdaptation($userId)
            || !self::isCourseAvailable($userId, $courseId)
        )
        {
            return false;
        }

        self::ensureCourseReadAccess($userId);
        self::ensureStudent($userId);

        return self::hasCourseReadRight($userId, $courseId);
    }

    public static function getEmployeesProgress(): array
    {
        $users = [];
        $memberRows = self::getLearningGroupMemberIds();

        foreach ($memberRows as $userId)
        {
            $user = \CUser::GetByID($userId)->Fetch();
            if (!$user || $user['ACTIVE'] !== 'Y')
            {
                continue;
            }

            $users[] = [
                'USER' => $user,
                'SUMMARY' => self::getProgressSummary($userId),
                'TASK' => self::getAdaptationTask($userId),
            ];
        }

        usort($users, static function (array $a, array $b): int {
            return strcmp((string)$a['USER']['LAST_NAME'], (string)$b['USER']['LAST_NAME']);
        });

        return $users;
    }

    public static function canViewHrDashboard(int $userId): bool
    {
        global $USER;

        if ($USER && $USER->IsAdmin())
        {
            return true;
        }

        return self::isUserInDepartment($userId, self::HR_DEPARTMENT_ID);
    }

    public static function syncMissingTasks(): int
    {
        // Массовое создание отключено: на основном сервере задачи должны
        // назначаться только новым зарегистрированным сотрудникам или вручную HR.
        return 0;
    }

    public static function repairLearningAccessForAssigned(): int
    {
        self::repairCourseActiveDates();

        $updated = 0;

        foreach (self::getLearningGroupMemberIds() as $userId)
        {
            self::ensureLearningAccess($userId);
            $updated++;
        }

        return $updated;
    }

    public static function repairCourseActiveDates(): int
    {
        global $DB;

        $courseIdsSql = implode(',', array_map('intval', self::COURSE_IDS));
        $DB->Query(
            'UPDATE b_learn_course SET ACTIVE_FROM = NULL, ACTIVE_TO = NULL ' .
            'WHERE ID IN (' . $courseIdsSql . ')'
        );

        return count(self::COURSE_IDS);
    }

    public static function assignUser(int $userId): bool
    {
        $user = \CUser::GetByID($userId)->Fetch();
        if (!$user || $user['ACTIVE'] !== 'Y')
        {
            return false;
        }

        self::ensureDepartment($userId);
        self::ensureLearningAccess($userId);
        self::createAdaptationTask($userId);
        self::notifyUser($userId);

        return true;
    }

    public static function syncProgressNotifications(int $userId): int
    {
        if ($userId <= 0 || !Loader::includeModule('tasks'))
        {
            return 0;
        }

        $task = self::getAdaptationTask($userId);
        if (!$task)
        {
            return 0;
        }

        $notifiedCourseIds = self::getNotifiedCourseIds($userId);
        $courses = self::getCoursesWithProgress($userId);
        $added = 0;

        foreach ($courses as $course)
        {
            $courseId = (int)$course['ID'];
            if (
                (int)$course['TOTAL_TESTS'] <= 0
                || empty($course['COMPLETE'])
                || in_array($courseId, $notifiedCourseIds, true)
            )
            {
                continue;
            }

            if (self::addTaskProgressComment((int)$task['ID'], $userId, $course))
            {
                $notifiedCourseIds[] = $courseId;
                $added++;
            }
        }

        if ($added > 0)
        {
            \CUserOptions::SetOption(
                'custom_hr_adaptation',
                'notified_courses',
                array_values(array_unique($notifiedCourseIds)),
                false,
                $userId
            );
        }

        return $added;
    }

    public static function getUsersForAssignment(): array
    {
        $assignedUserIds = array_flip(self::getLearningGroupMemberIds());
        $users = [];
        $by = 'last_name';
        $order = 'asc';
        $result = \CUser::GetList(
            $by,
            $order,
            ['ACTIVE' => 'Y'],
            [
                'FIELDS' => ['ID', 'NAME', 'LAST_NAME', 'SECOND_NAME', 'LOGIN', 'EMAIL'],
                'SELECT' => ['UF_DEPARTMENT'],
            ]
        );

        while ($user = $result->Fetch())
        {
            $userId = (int)$user['ID'];
            $fullName = trim($user['LAST_NAME'] . ' ' . $user['NAME'] . ' ' . $user['SECOND_NAME']);
            if ($fullName === '')
            {
                $fullName = $user['LOGIN'];
            }

            if (!self::isRealEmployeeForAssignment($user, $fullName))
            {
                continue;
            }

            $users[] = [
                'ID' => $userId,
                'NAME' => $fullName,
                'EMAIL' => $user['EMAIL'],
                'ASSIGNED' => isset($assignedUserIds[$userId]),
            ];
        }

        return $users;
    }

    private static function isRealEmployeeForAssignment(array $user, string $fullName): bool
    {
        $login = (string)($user['LOGIN'] ?? '');
        $email = (string)($user['EMAIL'] ?? '');
        $search = mb_strtolower($fullName . ' ' . $login . ' ' . $email);

        if ((int)$user['ID'] <= 1)
        {
            return false;
        }

        if (trim($user['LAST_NAME'] . $user['NAME']) === '')
        {
            return false;
        }

        if ($email === '' || mb_stripos($email, '@delo.msk.ru') === false)
        {
            return false;
        }

        if (preg_match('/[А-Яа-яA-Za-z]{2,}/u', $fullName) !== 1)
        {
            return false;
        }

        $blockedWords = [
            'bot',
            'bitrixgpt',
            'wazzup',
            'opodlink',
            'call followup',
            'support_access',
            'telegram',
            'лаборатория',
            'поддержка',
        ];

        foreach ($blockedWords as $word)
        {
            if (mb_strpos($search, $word) !== false)
            {
                return false;
            }
        }

        return true;
    }

    private static function ensureDepartment(int $userId, array $fields = []): void
    {
        $department = $fields['UF_DEPARTMENT'] ?? null;
        if (is_array($department) && array_filter($department))
        {
            return;
        }

        $user = \CUser::GetByID($userId)->Fetch();
        if (!$user)
        {
            return;
        }

        $currentDepartment = $user['UF_DEPARTMENT'] ?? null;
        if (is_array($currentDepartment) && array_filter($currentDepartment))
        {
            return;
        }

        $updater = new \CUser();
        $updater->Update($userId, [
            'UF_DEPARTMENT' => [self::DEFAULT_DEPARTMENT_ID],
        ]);
    }

    private static function ensureLearningAccess(int $userId): void
    {
        if (!Loader::includeModule('learning'))
        {
            return;
        }

        self::ensureStudent($userId);
        self::ensureCourseReadAccess($userId);

        if (class_exists('\CLearnGroupMember'))
        {
            \CLearnGroupMember::Add(self::LEARNING_GROUP_ID, $userId);
            return;
        }

        global $DB;
        $exists = $DB->Query(
            'SELECT 1 FROM b_learn_groups_member ' .
            'WHERE LEARNING_GROUP_ID = ' . self::LEARNING_GROUP_ID . ' AND USER_ID = ' . $userId . ' LIMIT 1'
        )->Fetch();

        if (!$exists)
        {
            $DB->Query(
                'INSERT INTO b_learn_groups_member (LEARNING_GROUP_ID, USER_ID) ' .
                'VALUES (' . self::LEARNING_GROUP_ID . ', ' . $userId . ')'
            );
        }
    }

    private static function ensureCourseReadAccess(int $userId): void
    {
        global $DB;

        $taskId = self::getLearningReadTaskId();
        if ($userId <= 0 || $taskId <= 0)
        {
            return;
        }

        $subjectId = 'U' . $userId;
        foreach (self::getAdaptationLessonIds() as $lessonId)
        {
            $exists = $DB->Query(
                'SELECT 1 FROM b_learn_rights ' .
                'WHERE LESSON_ID = ' . $lessonId .
                ' AND SUBJECT_ID = "' . $DB->ForSql($subjectId) . '" LIMIT 1'
            )->Fetch();

            if (!$exists)
            {
                $DB->Query(
                    'INSERT INTO b_learn_rights (LESSON_ID, SUBJECT_ID, TASK_ID) ' .
                    'VALUES (' . $lessonId . ', "' . $DB->ForSql($subjectId) . '", ' . $taskId . ')'
                );
            }
        }
    }

    private static function getLearningReadTaskId(): int
    {
        static $taskId = null;
        if ($taskId !== null)
        {
            return $taskId;
        }

        global $DB;
        $row = $DB->Query(
            'SELECT ID FROM b_task WHERE MODULE_ID = "learning" ' .
            'AND NAME = "' . $DB->ForSql(self::LEARNING_READ_TASK_NAME) . '" LIMIT 1'
        )->Fetch();

        $taskId = (int)($row['ID'] ?? 0);
        return $taskId;
    }

    private static function getAdaptationLessonIds(): array
    {
        global $DB;

        $courseIdsSql = implode(',', array_map('intval', self::COURSE_IDS));
        $lessonIds = [];
        $rows = $DB->Query(
            'SELECT LINKED_LESSON_ID FROM b_learn_course ' .
            'WHERE ID IN (' . $courseIdsSql . ') AND LINKED_LESSON_ID > 0'
        );

        while ($row = $rows->Fetch())
        {
            $lessonIds[] = (int)$row['LINKED_LESSON_ID'];
        }

        $seen = [];
        $queue = array_values(array_unique($lessonIds));
        while ($queue)
        {
            $lessonId = (int)array_shift($queue);
            if ($lessonId <= 0 || isset($seen[$lessonId]))
            {
                continue;
            }

            $seen[$lessonId] = true;
            $children = $DB->Query(
                'SELECT TARGET_NODE FROM b_learn_lesson_edges ' .
                'WHERE SOURCE_NODE = ' . $lessonId
            );

            while ($child = $children->Fetch())
            {
                $queue[] = (int)$child['TARGET_NODE'];
            }
        }

        return array_keys($seen);
    }

    private static function createAdaptationTask(int $userId): void
    {
        if (!Loader::includeModule('tasks') || $userId <= 0)
        {
            return;
        }

        if (self::getAdaptationTask($userId))
        {
            return;
        }

        $hrUserIds = self::getHrUserIds();
        $createdBy = $hrUserIds[0] ?? 1;
        $deadline = ConvertTimeStamp(time() + self::TASK_DEADLINE_DAYS * 86400, 'FULL');

        $fields = [
            'TITLE' => self::TASK_TITLE,
            'DESCRIPTION' => self::getTaskDescription($userId),
            'RESPONSIBLE_ID' => $userId,
            'CREATED_BY' => $createdBy,
            'DEADLINE' => $deadline,
            'AUDITORS' => array_values(array_diff($hrUserIds, [$userId])),
        ];

        $task = new \CTasks();
        $task->Add($fields);
    }

    public static function refreshAdaptationTasks(): int
    {
        if (!Loader::includeModule('tasks'))
        {
            return 0;
        }

        $updated = 0;

        foreach (self::getLearningGroupMemberIds() as $userId)
        {
            $task = self::getAdaptationTask($userId);
            if (!$task)
            {
                continue;
            }

            $taskObject = new \CTasks();
            if ($taskObject->Update((int)$task['ID'], [
                'TITLE' => self::TASK_TITLE,
                'DESCRIPTION' => self::getTaskDescription($userId),
                'AUDITORS' => array_values(array_diff(self::getHrUserIds(), [$userId])),
            ]))
            {
                $updated++;
            }
        }

        return $updated;
    }

    private static function getLearningGroupMemberIds(): array
    {
        global $DB;

        $userIds = [];
        $rows = $DB->Query(
            'SELECT USER_ID FROM b_learn_groups_member ' .
            'WHERE LEARNING_GROUP_ID = ' . self::LEARNING_GROUP_ID . ' ORDER BY USER_ID DESC'
        );

        while ($row = $rows->Fetch())
        {
            $userIds[] = (int)$row['USER_ID'];
        }

        return array_values(array_unique($userIds));
    }

    private static function isUserAssignedToAdaptation(int $userId): bool
    {
        return in_array($userId, self::getLearningGroupMemberIds(), true) || self::getAdaptationTask($userId) !== null;
    }

    private static function hasCourseReadRight(int $userId, int $courseId): bool
    {
        global $DB;

        $course = \CCourse::GetByID($courseId)->Fetch();
        $lessonId = (int)($course['LINKED_LESSON_ID'] ?? 0);
        if ($lessonId <= 0)
        {
            return false;
        }

        $subjectId = 'U' . $userId;
        $row = $DB->Query(
            'SELECT 1 FROM b_learn_rights ' .
            'WHERE LESSON_ID = ' . $lessonId .
            ' AND SUBJECT_ID = "' . $DB->ForSql($subjectId) . '" LIMIT 1'
        )->Fetch();

        return (bool)$row;
    }

    private static function getProgressSummary(int $userId): array
    {
        $courses = self::getCoursesWithProgress($userId);
        $totalTests = 0;
        $completedTests = 0;
        $currentCourse = null;

        foreach ($courses as $course)
        {
            $totalTests += (int)$course['TOTAL_TESTS'];
            $completedTests += (int)$course['COMPLETED_TESTS'];

            if ($currentCourse === null && empty($course['COMPLETE']))
            {
                $currentCourse = $course;
            }
        }

        $percent = $totalTests > 0 ? (int)round($completedTests / $totalTests * 100) : 100;

        return [
            'COURSES' => $courses,
            'TOTAL_TESTS' => $totalTests,
            'COMPLETED_TESTS' => $completedTests,
            'PERCENT' => $percent,
            'CURRENT_COURSE' => $currentCourse,
            'COMPLETE' => $totalTests === 0 || $completedTests >= $totalTests,
        ];
    }

    private static function getAdaptationTask(int $userId): ?array
    {
        global $DB;

        $title = $DB->ForSql(self::TASK_TITLE);
        $legacyTitle = $DB->ForSql(self::LEGACY_TASK_TITLE);
        $row = $DB->Query(
            'SELECT ID, TITLE, STATUS, DEADLINE, RESPONSIBLE_ID FROM b_tasks ' .
            'WHERE RESPONSIBLE_ID = ' . $userId . ' AND TITLE IN ("' . $title . '", "' . $legacyTitle . '") ' .
            'ORDER BY ID DESC LIMIT 1'
        )->Fetch();

        if (!$row)
        {
            return null;
        }

        $row['STATUS_NAME'] = self::getTaskStatusName((int)$row['STATUS']);

        return $row;
    }

    private static function addTaskProgressComment(int $taskId, int $userId, array $course): bool
    {
        try
        {
            $task = new \CTaskItem($taskId, $userId);
            $message = '[B]Этап адаптации выполнен[/B]' . "\n\n" .
                'Сотрудник завершил блок: [B]' . $course['NAME'] . '[/B].' . "\n" .
                'Сдано тестов в блоке: ' . (int)$course['COMPLETED_TESTS'] . ' из ' . (int)$course['TOTAL_TESTS'] . '.';

            return \CTaskCommentItem::add($task, [
                'POST_MESSAGE' => $message,
                'AUTHOR_ID' => $userId,
            ]) > 0;
        }
        catch (\Throwable $exception)
        {
            return false;
        }
    }

    private static function getNotifiedCourseIds(int $userId): array
    {
        $value = \CUserOptions::GetOption(
            'custom_hr_adaptation',
            'notified_courses',
            [],
            $userId
        );

        if (!is_array($value))
        {
            return [];
        }

        return array_values(array_unique(array_map('intval', $value)));
    }

    private static function getTaskDescription(int $userId): string
    {
        $adaptationUrl = self::getPortalUrl() . '/adaptation/';
        $learningUrl = self::getPortalUrl() . '/learning/';
        $deadlineDays = self::TASK_DEADLINE_DAYS;

        return <<<TEXT
[B]Вам назначена адаптация нового сотрудника[/B]

Вам нужно пройти адаптационный лист: изучить материалы по порядку и выполнить тесты после доступных глав.

[B]Что сделать:[/B]
1. Откройте адаптационный лист: [URL={$adaptationUrl}]перейти к адаптационному листу[/URL].
2. Открывайте только доступные главы.
3. Изучайте материал и проходите тест, если он есть в главе.
4. Если следующая глава закрыта, значит сначала нужно сдать тесты предыдущей главы.
5. Когда все главы будут пройдены, нажмите в задаче "Завершить".

[B]Срок прохождения:[/B] {$deadlineDays} дней с момента назначения адаптации.
TEXT;
    }

    private static function getTaskStatusName(int $status): string
    {
        $statuses = [
            1 => 'Новая',
            2 => 'Ждет выполнения',
            3 => 'В работе',
            4 => 'Ждет контроля',
            5 => 'Завершена',
            6 => 'Отложена',
        ];

        return $statuses[$status] ?? 'Неизвестно';
    }

    private static function getPortalUrl(): string
    {
        if (defined('BX_PORTAL_URL') && BX_PORTAL_URL)
        {
            return rtrim((string)BX_PORTAL_URL, '/');
        }

        return 'https://crm.delo.msk.ru';
    }

    private static function getHrUserIds(): array
    {
        $userIds = [];

        foreach (self::TASK_AUDITOR_IDS as $userId)
        {
            $user = \CUser::GetByID($userId)->Fetch();
            if ($user && $user['ACTIVE'] === 'Y')
            {
                $userIds[] = (int)$userId;
            }
        }

        return $userIds;
    }

    private static function ensureStudent(int $userId): void
    {
        global $DB;

        $exists = $DB->Query('SELECT 1 FROM b_learn_student WHERE USER_ID = ' . $userId . ' LIMIT 1')->Fetch();
        if (!$exists)
        {
            $DB->Query(
                'INSERT INTO b_learn_student (USER_ID, TRANSCRIPT, PUBLIC_PROFILE, RESUME) ' .
                'VALUES (' . $userId . ', "", "N", "")'
            );
        }
    }

    private static function getRequestedLearningCourseId(): int
    {
        $requestUri = (string)($_SERVER['REQUEST_URI'] ?? '');
        $scriptName = (string)($_SERVER['SCRIPT_NAME'] ?? '');

        if (strpos($requestUri, '/learning/course/') !== 0 && strpos($scriptName, '/learning/course/') !== 0)
        {
            return 0;
        }

        if (isset($_REQUEST['COURSE_ID']))
        {
            return (int)$_REQUEST['COURSE_ID'];
        }

        if (preg_match('#/learning/course/course/(\d+)/#', $requestUri, $matches))
        {
            return (int)$matches[1];
        }

        return 0;
    }

    private static function isCourseCurrentlyActive(array $course): bool
    {
        if (($course['ACTIVE'] ?? 'N') !== 'Y')
        {
            return false;
        }

        $now = time();
        $activeFrom = trim((string)($course['ACTIVE_FROM'] ?? ''));
        $activeTo = trim((string)($course['ACTIVE_TO'] ?? ''));

        if ($activeFrom !== '' && MakeTimeStamp($activeFrom) > $now)
        {
            return false;
        }

        if ($activeTo !== '' && MakeTimeStamp($activeTo) < $now)
        {
            return false;
        }

        return true;
    }

    private static function isUserInDepartment(int $userId, int $departmentId): bool
    {
        $user = \CUser::GetByID($userId)->Fetch();
        if (!$user)
        {
            return false;
        }

        $departments = $user['UF_DEPARTMENT'] ?? [];
        if (!is_array($departments))
        {
            $departments = [$departments];
        }

        return in_array($departmentId, array_map('intval', $departments), true);
    }

    private static function notifyUser(int $userId): void
    {
        if (!Loader::includeModule('im') || !class_exists('\CIMNotify'))
        {
            return;
        }

        \CIMNotify::Add([
            'TO_USER_ID' => $userId,
            'FROM_USER_ID' => 0,
            'NOTIFY_TYPE' => IM_NOTIFY_SYSTEM,
            'NOTIFY_MODULE' => 'main',
            'NOTIFY_EVENT' => 'adaptation',
            'NOTIFY_MESSAGE' => 'Вам назначен адаптационный лист. <a href="/adaptation/">Открыть адаптационный лист</a>',
            'NOTIFY_MESSAGE_OUT' => 'Вам назначен адаптационный лист: /adaptation/',
        ]);
    }
}
