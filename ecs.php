<?php

declare(strict_types=1);

use PhpCsFixer\Fixer\Operator\BinaryOperatorSpacesFixer;
use PhpCsFixer\Fixer\Phpdoc\GeneralPhpdocAnnotationRemoveFixer;
use PhpCsFixer\Fixer\PhpUnit\PhpUnitTestAnnotationFixer;
use PhpCsFixer\Fixer\Strict\DeclareStrictTypesFixer;
use Symplify\EasyCodingStandard\Config\ECSConfig;

return ECSConfig::configure()
    ->withSets([
        __DIR__ . '/vendor/umbrellio/code-style-php/umbrellio-cs.php',
    ])
    ->withRules([
        DeclareStrictTypesFixer::class,
    ])
    ->withConfiguredRule(PhpUnitTestAnnotationFixer::class, [
        'style' => 'annotation',
    ])
    ->withConfiguredRule(BinaryOperatorSpacesFixer::class, [
        'default' => 'single_space',
    ])
    ->withCache(__DIR__ . '/.ecs_cache')
    ->withSkip([
        GeneralPhpdocAnnotationRemoveFixer::class,
        __DIR__ . '/vendor',
        __DIR__ . '/database',
        __DIR__ . '/build',
        __DIR__ . '/.ecs_cache',
        __DIR__ . '/src/.meta.php',
    ]);
