<?php

// Мост к HR-модулю адаптации.
// Сейчас ничего не делает. После установки HR автоматически подключит обработчики,
// если на сервере появится файл extensions/adaptation/event.php.

$adaptationEvent = __DIR__ . '/../adaptation/event.php';
if (is_file($adaptationEvent))
{
    require_once $adaptationEvent;
}
