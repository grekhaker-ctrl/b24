<?php

require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/local/php_interface/custom/bootstrap.php';

global $APPLICATION, $USER;

$APPLICATION->SetTitle('Курс');

$courseId = (int)($_REQUEST['COURSE_ID'] ?? 0);
if ($courseId <= 0)
{
    $requestUri = (string)($_SERVER['REQUEST_URI'] ?? '');
    if (preg_match('#/learning/course/course/(\d+)(/|$)#', $requestUri, $matches))
    {
        $courseId = (int)$matches[1];
    }
}

$checkPermissions = 'Y';
$managedCourseIds = class_exists('\Custom\Learning\CourseAccess')
    ? \Custom\Learning\CourseAccess::getCourseIds()
    : [6, 7, 5, 4, 8, 9, 10, 11];

if (in_array($courseId, $managedCourseIds, true))
{
    $checkPermissions = 'N';

    if ($USER->IsAuthorized())
    {
        $userId = (int)$USER->GetID();

        if (class_exists('\Custom\Learning\CourseAccess'))
        {
            \Custom\Learning\CourseAccess::ensureUserAccess($userId);
        }

        if (class_exists('\Custom\Hr\Adaptation'))
        {
            if (\Custom\Hr\Adaptation::isAssignedUser($userId))
            {
                \Custom\Hr\Adaptation::ensureUser($userId);
                \Custom\Hr\Adaptation::markCourseOpened($userId, $courseId);
            }
        }
    }
}
?>

<?php $APPLICATION->IncludeComponent('bitrix:learning.course', 'modern', [
    'CACHE_TIME' => '0',
    'CACHE_TYPE' => 'N',
    'CHECK_PERMISSIONS' => $checkPermissions,
    'COURSE_ID' => $courseId,
    'PAGE_NUMBER_VARIABLE' => 'PAGE',
    'PAGE_WINDOW' => '10',
    'PATH_TO_USER_PROFILE' => '/company/personal/user/#USER_ID#/',
    'SEF_FOLDER' => '/learning/course/',
    'SEF_MODE' => 'Y',
    'SEF_URL_TEMPLATES' => [
        'chapter_detail' => 'course/#COURSE_ID#/chapter#CHAPTER_ID#/',
        'course_contents' => 'course/#COURSE_ID#/contents/',
        'course_detail' => 'course/#COURSE_ID#/index',
        'gradebook' => 'course/#COURSE_ID#/gradebook/',
        'lesson_detail' => 'course/#COURSE_ID#/lesson#LESSON_ID#/',
        'test' => 'course/#COURSE_ID#/test#TEST_ID#/',
        'test_list' => 'course/#COURSE_ID#/examination/',
        'test_self' => 'course/#COURSE_ID#/selftest#SELF_TEST_ID#/',
    ],
    'SET_TITLE' => 'Y',
    'SHOW_TIME_LIMIT' => 'Y',
    'TESTS_PER_PAGE' => '20',
], false); ?>

<?php require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php'; ?>
