<?php

declare(strict_types=1);

use Rector\CodeQuality\Rector\Isset_\IssetOnPropertyObjectToPropertyExistsRector;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\For_\RemoveDeadIfForeachForRector;
use Rector\DeadCode\Rector\For_\RemoveDeadLoopRector;
use Rector\DeadCode\Rector\If_\ReduceAlwaysFalseIfOrRector;
use Rector\Php80\Rector\Class_\ClassPropertyAssignToConstructorPromotionRector;
use Rector\Php81\Rector\Property\ReadOnlyPropertyRector;
use Rector\TypeDeclaration\Rector\ArrowFunction\AddArrowFunctionReturnTypeRector;
use Rector\TypeDeclaration\Rector\ClassMethod\StrictArrayParamDimFetchRector;
use Rector\TypeDeclaration\Rector\FuncCall\AddArrayFunctionClosureParamTypeRector;
use Rector\TypeDeclaration\Rector\FunctionLike\AddClosureParamTypeForArrayMapRector;
use Rector\TypeDeclaration\Rector\FunctionLike\AddClosureParamTypeForArrayReduceRector;
use Rector\TypeDeclaration\Rector\StmtsAwareInterface\SafeDeclareStrictTypesRector;
use RectorLaravel\Rector\Class_\AppendsPropertyToAppendsAttributeRector;
use RectorLaravel\Rector\Class_\DescriptionPropertyToDescriptionAttributeRector;
use RectorLaravel\Rector\Class_\EmptyGuardedPropertyToUnguardedAttributeRector;
use RectorLaravel\Rector\Class_\ModelCastsPropertyToCastsMethodRector;
use RectorLaravel\Rector\Class_\SignaturePropertyToSignatureAttributeRector;
use RectorLaravel\Rector\Class_\TablePropertyToTableAttributeRector;
use RectorLaravel\Rector\Class_\WithoutIncrementingPropertyToWithoutIncrementingAttributeRector;

return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/src',
        __DIR__.'/tests',
    ])
    ->withSkip([
        ReadOnlyPropertyRector::class,
        // Renames public constructor parameters (e.g. mimeType -> mime), breaking named-argument callers.
        ClassPropertyAssignToConstructorPromotionRector::class,
        // Infers closure param types too narrowly for polymorphic tool lists (Tool|Agent), causing TypeErrors.
        AddClosureParamTypeForArrayMapRector::class,
        AddClosureParamTypeForArrayReduceRector::class,
        AddArrayFunctionClosureParamTypeRector::class,
        // Deletes empty-bodied loops, but iterating a generator (e.g. draining a stream) has side effects and must be kept.
        RemoveDeadLoopRector::class,
        RemoveDeadIfForeachForRector::class,
        // Skipped for now to keep the diff focused (no declare(strict_types=1) churn).
        SafeDeclareStrictTypesRector::class,
        TablePropertyToTableAttributeRector::class,
        // The WithoutIncrementing attribute requires Laravel 13.2, but Laravel 12 is still supported.
        WithoutIncrementingPropertyToWithoutIncrementingAttributeRector::class,
        // The console command attributes require Laravel 13, but Laravel 12 is still supported.
        DescriptionPropertyToDescriptionAttributeRector::class,
        SignaturePropertyToSignatureAttributeRector::class,
        // The Appends and Unguarded model attributes require Laravel 13, but Laravel 12 is still supported.
        AppendsPropertyToAppendsAttributeRector::class,
        EmptyGuardedPropertyToUnguardedAttributeRector::class,
        // Drops runtime checks that rely on docblock types, such as array_is_list() on user input.
        ReduceAlwaysFalseIfOrRector::class,
        // property_exists() is not isset(): it ignores magic properties.
        IssetOnPropertyObjectToPropertyExistsRector::class,
        // Moving $casts into casts() changes how subclasses that redeclare $casts merge them.
        ModelCastsPropertyToCastsMethodRector::class,
        // Narrows closure parameters to array, so ArrayAccess values now throw a TypeError.
        StrictArrayParamDimFetchRector::class,
        // Types a Pest toThrow() callback as Pest\Mixins\Expectation, but Pest returns Pest\Expectation.
        AddArrowFunctionReturnTypeRector::class => [__DIR__.'/tests/Unit/Gateway/InvokesToolsTest.php'],
    ])
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        codingStyle: true,
        typeDeclarations: true,
    )
    ->withPhpSets(php81: true)
    ->withComposerBased(laravel: true);
