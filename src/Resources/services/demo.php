<?php

/*
 * The group "demo" (Base\Services::definitions()): omnibridge/demo's since omnibase 7.4 - the demonstration moved out
 * of the core, its classes still Base\Demo\*. Its list where it is installed (its src/Resources/services/demo.php,
 * beside Base\Demo\DemoMode), none otherwise: a host reads the group alike, and registers nothing of a demonstration
 * without the package.
 */

return class_exists('Base\Demo\DemoMode')
    ? require \dirname((string) (new ReflectionClass('Base\Demo\DemoMode'))->getFileName(), 2).'/Resources/services/demo.php'
    : [];
