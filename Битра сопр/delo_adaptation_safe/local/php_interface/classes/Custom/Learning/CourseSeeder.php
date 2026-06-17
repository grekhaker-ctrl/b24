<?php

namespace Custom\Learning;

use Bitrix\Main\Loader;

class CourseSeeder
{
    private const OPTION_MODULE = 'custom_adaptation';
    private const OPTION_SEEDED = 'courses_seeded';
    private const OPTION_COURSE_MAP = 'course_id_map';
    private const CODE_PREFIX = 'DELO_ADAPT_';

    private const COURSE_ORDER = [6, 7, 5, 4, 8, 9, 10, 11];

    private const LESSON_BY_TARGET = [
        4 => 8,
        5 => 9,
        6 => 10,
        7 => 11,
        8 => 12,
        9 => 13,
        10 => 14,
        11 => 15,
    ];

    public static function seedIfNeeded(): void
    {
        if (!Loader::includeModule('learning') || !\CModule::IncludeModule('main'))
        {
            return;
        }

        if (\COption::GetOptionString(self::OPTION_MODULE, self::OPTION_SEEDED, 'N') === 'Y')
        {
            return;
        }

        $data = self::loadExportData();
        if (!$data)
        {
            return;
        }

        self::ensureUploadFiles();

        $courseMap = [];
        $lessonMap = [];

        foreach (self::LESSON_BY_TARGET as $targetCourseId => $sourceLessonId)
        {
            $lessonData = self::findLesson($data, $sourceLessonId);
            if (!$lessonData)
            {
                continue;
            }

            $code = self::CODE_PREFIX . $targetCourseId;
            $courseId = self::findCourseIdByCode($code);

            if ($courseId <= 0)
            {
                $courseId = self::createCourse($lessonData, $code);
            }
            else
            {
                self::updateCourse($courseId, $lessonData);
            }

            if ($courseId <= 0)
            {
                continue;
            }

            $courseMap[$targetCourseId] = $courseId;
            $lessonMap[$sourceLessonId] = self::getLinkedLessonId($courseId);
        }

        if (!empty($lessonMap[11]))
        {
            $childLesson = self::findLesson($data, 16);
            if ($childLesson)
            {
                $childLessonId = self::ensureChildLesson((int)$lessonMap[11], $childLesson);
                if ($childLessonId > 0)
                {
                    $lessonMap[16] = $childLessonId;
                }
            }
        }

        self::importTests($data, $courseMap);
        self::importQuestions($data, $lessonMap);

        \COption::SetOptionString(self::OPTION_MODULE, self::OPTION_COURSE_MAP, json_encode($courseMap));
        \COption::SetOptionString(self::OPTION_MODULE, self::OPTION_SEEDED, 'Y');
    }

    public static function getOrderedCourseIds(): array
    {
        $mapJson = \COption::GetOptionString(self::OPTION_MODULE, self::OPTION_COURSE_MAP, '');
        $map = json_decode($mapJson, true);

        if (!is_array($map) || !$map)
        {
            return CourseAccess::getDefaultCourseIds();
        }

        $result = [];
        foreach (self::COURSE_ORDER as $targetId)
        {
            if (!empty($map[$targetId]))
            {
                $result[] = (int)$map[$targetId];
            }
            elseif (!empty($map[(string)$targetId]))
            {
                $result[] = (int)$map[(string)$targetId];
            }
        }

        return $result ?: CourseAccess::getDefaultCourseIds();
    }

    private static function loadExportData(): ?array
    {
        $path = $_SERVER['DOCUMENT_ROOT'] . '/local/php_interface/data/courses_export.json';
        if (!is_file($path))
        {
            return null;
        }

        $data = json_decode((string)file_get_contents($path), true);

        return is_array($data) ? $data : null;
    }

    private static function ensureUploadFiles(): void
    {
        $targetDir = $_SERVER['DOCUMENT_ROOT'] . '/upload/learning';
        $targetFile = $targetDir . '/prezentaciya_delo_2026_4.pdf';
        $sourceFile = $_SERVER['DOCUMENT_ROOT'] . '/upload/learning/prezentaciya_delo_2026_4.pdf';

        if (is_file($targetFile))
        {
            return;
        }

        if (!is_dir($targetDir))
        {
            mkdir($targetDir, 0755, true);
        }
    }

    private static function findLesson(array $data, int $lessonId): ?array
    {
        foreach ($data['lessons'] as $lesson)
        {
            $currentId = (int)($lesson['LESSON_ID'] ?? $lesson['ID'] ?? 0);
            if ($currentId === $lessonId)
            {
                return $lesson;
            }
        }

        return null;
    }

    private static function findCourseIdByCode(string $code): int
    {
        $result = \CCourse::GetList([], ['CODE' => $code, 'CHECK_PERMISSIONS' => 'N']);
        if ($row = $result->GetNext())
        {
            return (int)$row['ID'];
        }

        return 0;
    }

    private static function createCourse(array $lesson, string $code): int
    {
        $course = new \CCourse();
        $siteId = defined('SITE_ID') && SITE_ID ? SITE_ID : 's1';

        $fields = [
            'ACTIVE' => 'Y',
            'NAME' => (string)$lesson['NAME'],
            'CODE' => $code,
            'PREVIEW_TEXT' => (string)($lesson['PREVIEW_TEXT'] ?? ''),
            'PREVIEW_TEXT_TYPE' => (string)($lesson['PREVIEW_TEXT_TYPE'] ?? 'text'),
            'DETAIL_TEXT' => (string)($lesson['DETAIL_TEXT'] ?? ''),
            'DETAIL_TEXT_TYPE' => (string)($lesson['DETAIL_TEXT_TYPE'] ?? 'text'),
            'SITE_ID' => [$siteId],
        ];

        $courseId = (int)$course->Add($fields);

        return $courseId;
    }

    private static function updateCourse(int $courseId, array $lesson): void
    {
        $course = new \CCourse();
        $course->Update($courseId, [
            'ACTIVE' => 'Y',
            'NAME' => (string)$lesson['NAME'],
            'PREVIEW_TEXT' => (string)($lesson['PREVIEW_TEXT'] ?? ''),
            'PREVIEW_TEXT_TYPE' => (string)($lesson['PREVIEW_TEXT_TYPE'] ?? 'text'),
            'DETAIL_TEXT' => (string)($lesson['DETAIL_TEXT'] ?? ''),
            'DETAIL_TEXT_TYPE' => (string)($lesson['DETAIL_TEXT_TYPE'] ?? 'text'),
            'ACTIVE_FROM' => false,
            'ACTIVE_TO' => false,
        ]);
    }

    private static function getLinkedLessonId(int $courseId): int
    {
        $course = \CCourse::GetByID($courseId)->Fetch();

        return (int)($course['LINKED_LESSON_ID'] ?? 0);
    }

    private static function ensureChildLesson(int $parentLessonId, array $lesson): int
    {
        global $DB;

        if ($parentLessonId <= 0)
        {
            return 0;
        }

        $children = $DB->Query('SELECT TARGET_NODE FROM b_learn_lesson_edges WHERE SOURCE_NODE = ' . $parentLessonId);
        while ($row = $children->Fetch())
        {
            $childId = (int)$row['TARGET_NODE'];
            $child = \CLearnLesson::GetByID($childId);
            if ($child && ($childRow = $child->GetNext()) && $childRow['NAME'] === $lesson['NAME'])
            {
                $updater = new \CLearnLesson();
                $updater->Update($childId, [
                    'DETAIL_TEXT' => (string)($lesson['DETAIL_TEXT'] ?? ''),
                    'DETAIL_TEXT_TYPE' => 'html',
                    'PREVIEW_TEXT' => (string)($lesson['PREVIEW_TEXT'] ?? ''),
                    'ACTIVE' => 'Y',
                ]);

                return $childId;
            }
        }

        $creator = new \CLearnLesson();
        $childId = (int)$creator->Add([
            'ACTIVE' => 'Y',
            'NAME' => (string)$lesson['NAME'],
            'PREVIEW_TEXT' => (string)($lesson['PREVIEW_TEXT'] ?? ''),
            'DETAIL_TEXT' => (string)($lesson['DETAIL_TEXT'] ?? ''),
            'DETAIL_TEXT_TYPE' => 'html',
        ], $parentLessonId);

        return $childId;
    }

    private static function importTests(array $data, array $courseMap): void
    {
        foreach ($data['tests'] as $test)
        {
            $targetCourseId = (int)$test['COURSE_ID'];
            if (empty($courseMap[$targetCourseId]))
            {
                continue;
            }

            $courseId = (int)$courseMap[$targetCourseId];
            $name = (string)$test['NAME'];

            if (self::findTestId($courseId, $name) > 0)
            {
                continue;
            }

            $creator = new \CTest();
            $creator->Add([
                'ACTIVE' => 'Y',
                'COURSE_ID' => $courseId,
                'NAME' => $name,
                'DESCRIPTION' => (string)($test['DESCRIPTION'] ?? ''),
                'SORT' => (int)($test['SORT'] ?? 500),
                'ATTEMPT_LIMIT' => (int)($test['ATTEMPT_LIMIT'] ?? 0),
                'TIME_LIMIT' => (int)($test['TIME_LIMIT'] ?? 0),
                'COMPLETED_SCORE' => (int)($test['COMPLETED_SCORE'] ?? 0),
                'APPROVED' => (string)($test['APPROVED'] ?? 'N'),
            ]);
        }
    }

    private static function findTestId(int $courseId, string $name): int
    {
        $result = \CTest::GetList([], ['COURSE_ID' => $courseId, 'NAME' => $name, 'CHECK_PERMISSIONS' => 'N']);
        if ($row = $result->GetNext())
        {
            return (int)$row['ID'];
        }

        return 0;
    }

    private static function importQuestions(array $data, array $lessonMap): void
    {
        $questionMap = [];

        foreach ($data['questions'] as $question)
        {
            $sourceLessonId = (int)$question['LESSON_ID'];
            if (empty($lessonMap[$sourceLessonId]))
            {
                continue;
            }

            $lessonId = (int)$lessonMap[$sourceLessonId];
            $name = (string)$question['NAME'];

            $existingId = self::findQuestionId($lessonId, $name);
            if ($existingId > 0)
            {
                $questionMap[(int)$question['ID']] = $existingId;
                continue;
            }

            $creator = new \CLQuestion();
            $newId = (int)$creator->Add([
                'ACTIVE' => 'Y',
                'LESSON_ID' => $lessonId,
                'NAME' => $name,
                'QUESTION_TYPE' => (string)$question['QUESTION_TYPE'],
                'SORT' => (int)($question['SORT'] ?? 500),
                'DESCRIPTION' => (string)($question['DESCRIPTION'] ?? ''),
                'DESCRIPTION_TYPE' => (string)($question['DESCRIPTION_TYPE'] ?? 'text'),
                'COMMENT_TEXT' => (string)($question['COMMENT_TEXT'] ?? ''),
                'SELF' => (string)($question['SELF'] ?? 'N'),
                'POINT' => (int)($question['POINT'] ?? 10),
                'DIRECTION' => (string)($question['DIRECTION'] ?? 'V'),
                'CORRECT_REQUIRED' => (string)($question['CORRECT_REQUIRED'] ?? 'N'),
            ]);

            if ($newId > 0)
            {
                $questionMap[(int)$question['ID']] = $newId;
            }
        }

        foreach ($data['answers'] as $answer)
        {
            $sourceQuestionId = (int)$answer['QUESTION_ID'];
            if (empty($questionMap[$sourceQuestionId]))
            {
                continue;
            }

            $questionId = (int)$questionMap[$sourceQuestionId];
            $answerText = (string)($answer['ANSWER'] ?? '');

            if (self::findAnswerId($questionId, $answerText) > 0)
            {
                continue;
            }

            $creator = new \CLAnswer();
            $creator->Add([
                'QUESTION_ID' => $questionId,
                'ANSWER' => $answerText,
                'CORRECT' => (string)($answer['CORRECT'] ?? 'N'),
                'SORT' => (int)($answer['SORT'] ?? 500),
            ]);
        }
    }

    private static function findQuestionId(int $lessonId, string $name): int
    {
        global $DB;

        $row = $DB->Query(
            'SELECT ID FROM b_learn_question WHERE LESSON_ID = ' . $lessonId .
            ' AND NAME = "' . $DB->ForSql($name) . '" LIMIT 1'
        )->Fetch();

        return (int)($row['ID'] ?? 0);
    }

    private static function findAnswerId(int $questionId, string $answer): int
    {
        global $DB;

        $row = $DB->Query(
            'SELECT ID FROM b_learn_answer WHERE QUESTION_ID = ' . $questionId .
            ' AND ANSWER = "' . $DB->ForSql($answer) . '" LIMIT 1'
        )->Fetch();

        return (int)($row['ID'] ?? 0);
    }
}
