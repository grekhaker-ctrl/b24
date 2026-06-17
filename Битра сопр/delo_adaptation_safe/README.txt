МОДУЛЬ АДАПТАЦИИ — БЕЗОПАСНАЯ УСТАНОВКА
========================================

1. Распакуйте архив в корень Bitrix:

   unzip -o delo_adaptation_safe.zip -d /home/bitrix/www/

2. Зайдите АДМИНИСТРАТОРОМ один раз:

   /adaptation/hr/

3. Проверка:

   /local/tools/check_adaptation_install.php


ЧТО УСТАНАВЛИВАЕТСЯ:
  adaptation/          — лист сотрудника и HR-контроль
  learning/course/     — исправление доступа к курсам
  local/               — PHP-классы, события, утилиты
  upload/learning/     — PDF для курсов


ЧТО НЕ ТРОГАЕТСЯ (гарантия):
  .top.menu_ext.php    — боковое меню портала (CRM, Задачи…)
  .top.menu.php, .left.menu.php в КОРНЕ сайта
  dbconn.php

МЕНЮ В РАЗДЕЛЕ ОБУЧЕНИЕ:
  learning/.left.menu.php — пункты «Адаптация» и «Контроль адаптации»
  (только при заходе в /learning/, не в главном меню портала)


СТРАНИЦЫ МОДУЛЯ (без пунктов в меню):
  /adaptation/
  /adaptation/hr/
