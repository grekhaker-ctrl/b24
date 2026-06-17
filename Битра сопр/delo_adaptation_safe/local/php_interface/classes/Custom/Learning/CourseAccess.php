<?php

namespace Custom\Learning;

use Bitrix\Main\Loader;

class CourseAccess
{
    private const DEFAULT_COURSE_IDS = [6, 7, 5, 4, 8, 9, 10, 11];
    private const LEARNING_READ_TASK_NAME = 'learning_lesson_access_read';

    public static function getDefaultCourseIds(): array
    {
        return self::DEFAULT_COURSE_IDS;
    }

    public static function getCourseIds(): array
    {
        if (class_exists('\Custom\Learning\CourseSeeder'))
        {
            $seeded = \Custom\Learning\CourseSeeder::getOrderedCourseIds();
            if ($seeded)
            {
                return $seeded;
            }
        }

        return self::DEFAULT_COURSE_IDS;
    }

    public static function repairCourseActiveDates(): int
    {
        global $DB;

        $courseIdsSql = implode(',', array_map('intval', self::getCourseIds()));
        $DB->Query(
            'UPDATE b_learn_course SET ACTIVE_FROM = NULL, ACTIVE_TO = NULL ' .
            'WHERE ID IN (' . $courseIdsSql . ')'
        );

        return count(self::getCourseIds());
    }

    public static function isCourseCurrentlyActive(array $course): bool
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

    public static function ensureUserAccess(int $userId): void
    {
        if ($userId <= 0 || !Loader::includeModule('learning'))
        {
            return;
        }

        self::ensureStudent($userId);
        self::ensureCourseReadAccess($userId);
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

    private static function ensureCourseReadAccess(int $userId): void
    {
        global $DB;

        $taskId = self::getLearningReadTaskId();
        if ($taskId <= 0)
        {
            return;
        }

        $subjectId = 'U' . $userId;
        foreach (self::getLessonIdsForCourses() as $lessonId)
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

    private static function getLessonIdsForCourses(): array
    {
        global $DB;

        $courseIdsSql = implode(',', array_map('intval', self::getCourseIds()));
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
}
