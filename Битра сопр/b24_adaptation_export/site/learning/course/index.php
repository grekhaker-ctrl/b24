<?
require($_SERVER["DOCUMENT_ROOT"]."/bitrix/header.php");

global $APPLICATION, $USER;

$APPLICATION->SetTitle("Курс");

$adaptationClass = $_SERVER["DOCUMENT_ROOT"]."/local/php_interface/classes/Custom/Hr/Adaptation.php";
if (is_file($adaptationClass))
{
    require_once($adaptationClass);
}

$courseId = (int)($_REQUEST["COURSE_ID"] ?? 0);
$checkPermissions = "Y";
$adaptationCourseIds = class_exists('\Custom\Hr\Adaptation')
    ? \Custom\Hr\Adaptation::getCourseIds()
    : array(6, 7, 5, 4, 8, 9, 10, 11);

if (in_array($courseId, $adaptationCourseIds, true))
{
    $checkPermissions = "N";

    if ($USER->IsAuthorized() && class_exists('\Custom\Hr\Adaptation'))
    {
        \Custom\Hr\Adaptation::ensureUser((int)$USER->GetID());
    }
}
?>
<?$APPLICATION->IncludeComponent("bitrix:learning.course", "modern", Array(
    "CACHE_TIME" => "0",
    "CACHE_TYPE" => "N",
    "CHECK_PERMISSIONS" => $checkPermissions,
    "COURSE_ID" => $courseId,
    "PAGE_NUMBER_VARIABLE" => "PAGE",
    "PAGE_WINDOW" => "10",
    "PATH_TO_USER_PROFILE" => "/company/personal/user/#USER_ID#/",
    "SEF_FOLDER" => "/learning/course/",
    "SEF_MODE" => "Y",
    "SEF_URL_TEMPLATES" => array(
        "chapter_detail" => "course/#COURSE_ID#/chapter#CHAPTER_ID#/",
        "course_contents" => "course/#COURSE_ID#/contents/",
        "course_detail" => "course/#COURSE_ID#/index",
        "gradebook" => "course/#COURSE_ID#/gradebook/",
        "lesson_detail" => "course/#COURSE_ID#/lesson#LESSON_ID#/",
        "test" => "course/#COURSE_ID#/test#TEST_ID#/",
        "test_list" => "course/#COURSE_ID#/examination/",
        "test_self" => "course/#COURSE_ID#/selftest#SELF_TEST_ID#/",
    ),
    "SET_TITLE" => "Y",
    "SHOW_TIME_LIMIT" => "Y",
    "TESTS_PER_PAGE" => "20",
),
false
);?>
<?require($_SERVER["DOCUMENT_ROOT"]."/bitrix/footer.php");?>
