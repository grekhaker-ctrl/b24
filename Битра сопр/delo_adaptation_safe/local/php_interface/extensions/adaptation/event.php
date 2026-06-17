<?php

use Bitrix\Main\EventManager;

EventManager::getInstance()->addEventHandler(
    'main',
    'OnAfterUserAdd',
    ['\Custom\Hr\Adaptation', 'onAfterUserAdd']
);

EventManager::getInstance()->addEventHandler(
    'main',
    'OnAfterUserRegister',
    ['\Custom\Hr\Adaptation', 'onAfterUserAdd']
);

EventManager::getInstance()->addEventHandler(
    'main',
    'OnBeforeProlog',
    ['\Custom\Hr\Adaptation', 'onBeforeProlog']
);
