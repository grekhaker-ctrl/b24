<?php

namespace Custom\Learning;

use Bitrix\Main\EventManager;

class Installer
{
    private const OPTION_MODULE = 'custom_adaptation';
    private const OPTION_INSTALLED = 'installed';
    private const BOOTSTRAP_MARKER = 'custom/bootstrap.php';

    public static function repairCoursesIfNeeded(): void
    {
        try
        {
            if (
                !defined('B_PROLOG_INCLUDED')
                || B_PROLOG_INCLUDED !== true
                || !\CModule::IncludeModule('main')
                || !\CModule::IncludeModule('learning')
            )
            {
                return;
            }

            if (\COption::GetOptionString(self::OPTION_MODULE, 'dates_repaired', 'N') === 'Y')
            {
                return;
            }

            CourseSeeder::seedIfNeeded();
            CourseAccess::repairCourseActiveDates();
            \COption::SetOptionString(self::OPTION_MODULE, 'dates_repaired', 'Y');
        }
        catch (\Throwable $exception)
        {
        }
    }

    public static function run(): void
    {
        if (!\CModule::IncludeModule('main'))
        {
            return;
        }

        if (\COption::GetOptionString(self::OPTION_MODULE, self::OPTION_INSTALLED, 'N') === 'Y')
        {
            return;
        }

        global $USER;

        if (!$USER || !$USER->IsAuthorized() || !$USER->IsAdmin())
        {
            return;
        }

        self::finishSetup();
    }

    public static function finishSetup(): void
    {
        self::ensureBootstrapInInit();
        self::repairCoursesIfNeeded();

        if (\CModule::IncludeModule('main'))
        {
            \COption::SetOptionString(self::OPTION_MODULE, self::OPTION_INSTALLED, 'Y');
        }
    }

    public static function registerEvents(): void
    {
        EventManager::getInstance()->addEventHandler(
            'main',
            'OnBeforeProlog',
            [self::class, 'run'],
            false,
            1
        );
    }

    public static function ensureBootstrapInInit(): void
    {
        $path = $_SERVER['DOCUMENT_ROOT'] . '/local/php_interface/init.php';
        $snippet = "require_once __DIR__ . '/custom/bootstrap.php';\n";

        if (!is_file($path))
        {
            return;
        }

        $content = (string)file_get_contents($path);
        if (strpos($content, self::BOOTSTRAP_MARKER) !== false)
        {
            return;
        }

        @copy($path, $path . '.bak.' . date('Ymd_His'));
        $content = rtrim($content);
        $content = preg_replace('/\?>\s*$/', '', $content);
        $content .= "\n\n// Auto-added by adaptation module\n" . $snippet;
        file_put_contents($path, $content);
    }
}
