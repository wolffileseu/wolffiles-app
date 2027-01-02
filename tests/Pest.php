<?php

// Unit-Tests laufen ohne Laravel, Feature-Tests mit.
uses(PHPUnit\Framework\TestCase::class)->in('Unit');
uses(Tests\TestCase::class)->in('Feature');
