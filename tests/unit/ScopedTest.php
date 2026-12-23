<?php

declare(strict_types=1);

namespace InternetData\WordPress\Tests;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use InternetData\WordPress\Vendor\InternetData\Internal\Model\LookupResponse;
use InternetData\WordPress\Vendor\InternetData\Internal\Model\ModelInterface;

final class ScopedTest extends TestCase
{
    /**
     * The SDK reads an answer by the types its models hold as strings, and PHP-Scoper moves only some of those.
     * One left behind names no class here, so the first answer to fill that member would fail its lookup.
     */
    public function testEveryTypeTheSdksModelsNameIsInTheBuild(): void
    {
        $lookup = new ReflectionClass(LookupResponse::class);
        $named = [];
        foreach (glob(dirname($lookup->getFileName()) . '/*.php') as $file) {
            $model = $lookup->getNamespaceName() . '\\' . basename($file, '.php');
            if (!is_subclass_of($model, ModelInterface::class)) {
                continue;
            }
            foreach ($model::openAPITypes() as $member => $type) {
                $class = trim(str_replace('array<string,', '', $type), '[]>');
                if (str_contains($class, '\\')) {
                    $named[basename($file, '.php') . ".{$member}: {$type}"] = $class;
                }
            }
        }
        $this->assertNotEmpty($named);
        $this->assertSame([], array_filter($named, static fn (string $class): bool => !class_exists($class)));
    }
}
