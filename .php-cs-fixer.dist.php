<?php

declare(strict_types=1);

use PhpCsFixer\Config;
use PhpCsFixer\Finder;

$finder = Finder::create()->in(__DIR__ . '/src');

return (new Config())
    ->setRules(['@PSR12' => true])
    ->setFinder($finder);
