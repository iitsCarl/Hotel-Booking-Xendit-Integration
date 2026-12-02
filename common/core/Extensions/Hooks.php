<?php

namespace DevCarl\Common\Core\Extensions;

/**
 * Runs the hook listeners declared by the loaded extensions.
 *
 * Core hooks: front.head, front.footer, front.account and front.privacy
 * (actions writing HTML; front.privacy after the text of the privacy policy,
 * for the processing an extension does), account.deleting (action, with
 * the id of a customer account about to be deleted by its owner: the
 * extensions delete or unlink what they keep for it), admin.head, admin.footer and admin.dashboard (actions writing HTML),
 * admin.diagnostics (filter: sections of the diagnostic screen, see
 * DiagnosticService), sitemap.entries (filter). Extensions dispatch their own hooks the same way,
 * prefixed with their name (multiresorts.booking_created).
 *
 * A failing listener is logged and skipped: it never interrupts the request,
 * and a filter keeps the value it received.
 */
final class Hooks
{
    /** @var ExtensionRegistry|null */
    private static $registry;
    /** @var mixed Database connection handed to listener instances. */
    private static $db;
    /** @var array<string,object> Listener instances, by class. */
    private static $instances = [];

    /**
     * Use the declarations of the loaded extensions.
     *
     * @param mixed $db Database connection.
     */
    public static function attach(ExtensionRegistry $registry, $db): void
    {
        self::$registry = $registry;
        self::$db = $db;
        self::$instances = [];
    }

    /**
     * Run the listeners of an action with the given arguments.
     */
    public static function dispatch(string $hook, ...$arguments): void
    {
        foreach (self::listeners($hook) as $handler) {
            try {
                self::call($handler, $arguments);
            } catch (\Throwable $exception) {
                self::report($hook, $handler, $exception);
            }
        }
    }

    /**
     * Pass a value through the listeners of a filter, each receiving the value
     * returned by the previous one followed by the extra arguments.
     *
     * @param mixed $value
     * @return mixed
     */
    public static function filter(string $hook, $value, ...$arguments)
    {
        foreach (self::listeners($hook) as $handler) {
            try {
                $value = self::call($handler, array_merge([$value], $arguments));
            } catch (\Throwable $exception) {
                self::report($hook, $handler, $exception);
            }
        }

        return $value;
    }

    public static function has(string $hook): bool
    {
        return self::listeners($hook) !== [];
    }

    /**
     * @return array<int,array{0:string,1:string}>
     */
    private static function listeners(string $hook): array
    {
        return self::$registry ? self::$registry->getListeners($hook) : [];
    }

    /**
     * @param array{0:string,1:string} $handler
     * @return mixed
     */
    private static function call(array $handler, array $arguments)
    {
        [$class, $method] = $handler;
        $reflection = new \ReflectionMethod($class, $method);
        if (!$reflection->isPublic()) {
            throw new \LogicException("{$class}::{$method} is not public.");
        }
        if ($reflection->isStatic()) {
            return $reflection->invokeArgs(null, $arguments);
        }

        if (!isset(self::$instances[$class])) {
            self::$instances[$class] = new $class(self::$db);
        }

        return $reflection->invokeArgs(self::$instances[$class], $arguments);
    }

    private static function report(string $hook, array $handler, \Throwable $exception): void
    {
        error_log(sprintf(
            'Hook %s: listener %s::%s failed: %s',
            $hook,
            $handler[0],
            $handler[1],
            $exception->getMessage()
        ));
    }
}
