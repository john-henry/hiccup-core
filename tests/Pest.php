<?php

/**
 * Unit tests only. The core library never boots a Craft application, so nothing
 * here binds the craft-pest TestCase.
 *
 * Run from the parent Craft project:
 *
 *   ddev exec composer test:hcc
 */

/**
 * Returns an exception with a set throw site and stack trace.
 *
 * @param string $file The absolute file the exception claims it was thrown in.
 * @param int $line The line it was thrown on.
 * @param array<int, array<string, mixed>> $trace The stack frames, innermost first.
 * @param class-string<Exception> $class The exception class.
 * @return Exception
 */
function exceptionAt(string $file, int $line, array $trace, string $class = RuntimeException::class): Exception
{
    $e = new $class('x');

    (new ReflectionProperty(Exception::class, 'file'))->setValue($e, $file);
    (new ReflectionProperty(Exception::class, 'line'))->setValue($e, $line);
    (new ReflectionProperty(Exception::class, 'trace'))->setValue($e, $trace);

    return $e;
}
