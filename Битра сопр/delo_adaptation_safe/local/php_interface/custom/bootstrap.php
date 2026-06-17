<?php

if (!defined('DELO_ADAPTATION_BOOTSTRAP_LOADED'))
{
    define('DELO_ADAPTATION_BOOTSTRAP_LOADED', true);

    $baseDir = dirname(__DIR__);

    require_once $baseDir . '/classes/Custom/Learning/CourseAccess.php';
    require_once $baseDir . '/classes/Custom/Learning/CourseSeeder.php';
    require_once $baseDir . '/classes/Custom/Learning/Installer.php';
    require_once $baseDir . '/classes/Custom/Hr/Adaptation.php';
}

if (!defined('DELO_ADAPTATION_EVENTS_REGISTERED') && class_exists('\Bitrix\Main\EventManager'))
{
    define('DELO_ADAPTATION_EVENTS_REGISTERED', true);

    require_once dirname(__DIR__) . '/extensions/learning_course/event.php';
    \Custom\Learning\Installer::registerEvents();
}
