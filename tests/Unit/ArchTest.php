<?php

declare(strict_types=1);

arch('every source file declares strict types')
    ->expect('Beziworld\OrlenPaczka')
    ->toUseStrictTypes();

arch('no debugging statements are left behind')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r', 'die'])
    ->not->toBeUsed();

arch('data objects are immutable')
    ->expect('Beziworld\OrlenPaczka\Data')
    ->toBeReadonly();

arch('exceptions share the package base exception')
    ->expect('Beziworld\OrlenPaczka\Exceptions')
    ->toExtend('Beziworld\OrlenPaczka\Exceptions\OrlenPaczkaException')
    ->ignoring('Beziworld\OrlenPaczka\Exceptions\OrlenPaczkaException');
