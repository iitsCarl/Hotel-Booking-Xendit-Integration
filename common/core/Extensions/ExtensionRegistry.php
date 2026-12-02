<?php

namespace DevCarl\Common\Core\Extensions;

/**
 * Declarations collected from the register() method of the loaded extensions.
 *
 * Handlers are [class, method] pairs, instantiated with the database
 * connection like the core controllers. Core routes always take precedence;
 * between extensions, the first one loaded keeps a contested name.
 */
final class ExtensionRegistry
{
    public const MODEL_PATTERN = '/^[a-z0-9_-]{1,64}$/i';
    public const XHR_PATTERN = '/^[a-z0-9_]{1,64}$/';
    public const SYSTEM_PATH_PATTERN = '~^[a-z0-9][a-z0-9_-]*(?:[./][a-z0-9][a-z0-9_-]*)*$~i';

    public const ADMIN_NAME_PATTERN = '/^[a-z][a-z0-9_]{0,63}$/';
    public const HOOK_PATTERN = '/^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*){1,4}$/';
    public const PERMISSIONS = ['view', 'add', 'edit', 'delete', 'publish', 'upload', 'all'];

    private const FRONT_KEYS = ['GET', 'POST', 'resolve'];
    private const WIDGET_KEYS = ['label', 'capabilities', 'allowed_slots', 'css', 'js'];
    private const SYSTEM_METHODS = ['GET', 'HEAD', 'POST'];
    private const CORE_MODULE_VIEWS = ['list', 'form', 'preview'];

    /** @var string Extension owning the declarations of a scoped registry. */
    private $extension;
    /** @var array<string,array<string,array{0:string,1:string}>> */
    private $frontRoutes = [];
    /** @var array<string,array<string,array{0:string,1:string}>> */
    private $systemRoutes = [];
    /** @var array<string,array{0:string,1:string}> */
    private $xhrActions = [];
    /** @var array<string,array{0:string,1:string}> */
    private $xhrViews = [];
    /** @var array<string,array{handler:array{0:string,1:string},permission:string}> "module/view" => view. */
    private $adminViews = [];
    /** @var array<string,array{handler:array{0:string,1:string},module:string,permission:string}> */
    private $adminXhr = [];
    /** @var array<string,string> Role => label (plain text or "[TEXT_KEY]"). */
    private $adminRoles = [];
    /** @var array<string,array<int,array{handler:array{0:string,1:string},priority:int}>> Hook => listeners. */
    private $hooks = [];
    /** @var array<string,array{handler:array{0:string,1:string},interval:int}> Scheduled task => definition. */
    private $cronTasks = [];
    /** @var array<string,array{column:string,parent:string,several:bool}> Module => relation to the module owning its items. */
    private $ownerships = [];
    /** @var array<string,array{extension:string,label:string,capabilities:string[],allowed_slots:string[],css:string[],js:string[]}> Widget type => definition. */
    private $widgetTypes = [];
    /** @var array<string,array{schema:SettingsSchema,validator:?array}> Extension => settings. */
    private $settings = [];
    /** @var array<string,string> Declaration key => owning extension. */
    private $owners = [];

    public function __construct(string $extension = '')
    {
        $this->extension = $extension;
    }

    /**
     * Empty registry collecting the declarations of one extension, merged only
     * when its registration completes.
     */
    public function forExtension(string $name): self
    {
        return new self($name);
    }

    /**
     * Route a page model (page_model) or an article model (article_model).
     *
     * GET and POST receive ($myPage) for a page model. A route used as article
     * model may add "resolve": the alias following the page alias is then passed
     * to resolve($myPage, $alias), which returns a ContentItem or null, and GET
     * and POST receive ($myPage, $myItem) instead of an article.
     *
     * @param array<string,array{0:string,1:string}> $route
     */
    public function frontRoute(string $model, array $route): void
    {
        if (!preg_match(self::MODEL_PATTERN, $model)) {
            throw new \InvalidArgumentException("Invalid front route model \"{$model}\".");
        }
        $route = $this->normalizeRoute($route, self::FRONT_KEYS, "front route {$model}");
        if (!isset($route['GET']) && !isset($route['POST'])) {
            throw new \InvalidArgumentException("Front route {$model} declares no GET or POST handler.");
        }

        $this->frontRoutes[$model] = $route;
    }

    /**
     * Route an exact path outside the page tree, such as an export or a callback.
     * The path excludes the base folder and the language segment.
     *
     * @param array<string,array{0:string,1:string}> $route
     */
    public function systemRoute(string $path, array $route): void
    {
        if (!preg_match(self::SYSTEM_PATH_PATTERN, $path) || strlen($path) > 200) {
            throw new \InvalidArgumentException("Invalid system route path \"{$path}\".");
        }

        $this->systemRoutes[$path] = $this->normalizeRoute($route, self::SYSTEM_METHODS, "system route {$path}");
    }

    /**
     * Front XHR endpoint /xhr/action/{name}, answered only to POST requests
     * carrying a valid CSRF token.
     *
     * @param array{0:string,1:string} $handler
     */
    public function xhrAction(string $name, array $handler): void
    {
        $this->xhrActions[$this->xhrName($name)] = $this->normalizeHandler($handler, "XHR action {$name}");
    }

    /**
     * Front XHR endpoint /xhr/views/{name} for read-only fragments, answered to
     * POST requests.
     *
     * @param array{0:string,1:string} $handler
     */
    public function xhrView(string $name, array $handler): void
    {
        $this->xhrViews[$this->xhrName($name)] = $this->normalizeHandler($handler, "XHR view {$name}");
    }

    /**
     * Administration screen module={module}&view={view}, beside the list and
     * form screens. The router checks the permission on the module, then calls
     * the handler, instantiated with ($db, $modulePath), with ($action, $display).
     *
     * @param array{0:string,1:string} $handler
     */
    public function adminView(string $module, string $view, array $handler, string $permission = 'view'): void
    {
        if (!preg_match(self::ADMIN_NAME_PATTERN, $module) || !preg_match(self::ADMIN_NAME_PATTERN, $view)) {
            throw new \InvalidArgumentException("Invalid administration view \"{$module}/{$view}\".");
        }
        if (in_array($view, self::CORE_MODULE_VIEWS, true)) {
            throw new \InvalidArgumentException("The administration view \"{$view}\" is reserved.");
        }

        $this->adminViews[$module . '/' . $view] = [
            'handler' => $this->normalizeHandler($handler, "handler of the administration view {$module}/{$view}"),
            'permission' => $this->permission($permission)
        ];
    }

    /**
     * Administration XHR endpoint /{admin}/xhr/{name}, answered to POST
     * requests of authenticated users carrying a valid CSRF token and holding
     * the permission on the declared module. The handler is instantiated with
     * the database connection and writes its JSON response.
     *
     * @param array{0:string,1:string} $handler
     */
    public function adminXhr(string $name, array $handler, string $module, string $permission): void
    {
        if (!preg_match(self::ADMIN_NAME_PATTERN, $module)) {
            throw new \InvalidArgumentException("Invalid module \"{$module}\" for the administration XHR {$name}.");
        }

        $this->adminXhr[$this->xhrName($name)] = [
            'handler' => $this->normalizeHandler($handler, "administration XHR {$name}"),
            'module' => $module,
            'permission' => $this->permission($permission)
        ];
    }

    /**
     * Role of administration users, such as the owners of some items: the
     * users module offers it, its users sign in to the administration and see
     * only the modules whose config.xml grants the role permissions. The
     * label is plain text or a "[TEXT_KEY]" of the administration texts.
     */
    public function adminRole(string $name, string $label): void
    {
        if (!preg_match('/^[a-z][a-z0-9_]{1,30}$/', $name) || in_array($name, ['administrator', 'manager', 'editor', 'registered'], true)) {
            throw new \InvalidArgumentException("Invalid administration role \"{$name}\".");
        }
        $label = trim($label);
        if ($label === '' || mb_strlen($label) > 100) {
            throw new \InvalidArgumentException("Invalid label of the administration role \"{$name}\".");
        }

        $this->adminRoles[$name] = $label;
    }

    /**
     * Items of a module owned through a parent module that has a "users"
     * column: the roles limited to their own items (adminRole()) see and
     * change the items whose parent they own, choose among their own parents
     * only, and cannot save an item without one. With $several, the column
     * holds comma-separated parents, all of which the user must own, such as
     * a tax applying to some hotels. Relations may follow each other.
     */
    public function adminOwnership(string $module, string $column, string $parentModule, bool $several = false): void
    {
        foreach ([$module, $column, $parentModule] as $name) {
            if (!preg_match(self::ADMIN_NAME_PATTERN, $name)) {
                throw new \InvalidArgumentException("Invalid name \"{$name}\" in the ownership of the module {$module}.");
            }
        }
        if ($module === $parentModule) {
            throw new \InvalidArgumentException("The module {$module} cannot be owned through itself.");
        }

        $this->ownerships[$module] = ['column' => $column, 'parent' => $parentModule, 'several' => $several];
    }

    /**
     * Widget type offered by the Widgets module of the administration. The
     * extension renders it with its template widgets/{type}.php, which a theme
     * may replace like any template; the template receives $widget,
     * $siteContext and $db. Metadata, all optional:
     * - label: plain text or "[TEXT_KEY]" of the administration texts;
     * - capabilities: fields of the widget form used by the type (content,
     *   main_image, images, main_file, dynamic_content, external_content);
     * - allowed_slots: positions where the widget may be placed, empty for any;
     * - css, js: files of the public/ directory of the extension, loaded on the
     *   pages showing the widget.
     *
     * @param array<string,mixed> $metadata
     */
    public function widget(string $type, array $metadata = []): void
    {
        if ($this->extension === '') {
            throw new \LogicException('Widget types are declared by an extension.');
        }
        if (!preg_match(self::ADMIN_NAME_PATTERN, $type)) {
            throw new \InvalidArgumentException("Invalid widget type \"{$type}\".");
        }
        foreach (array_keys($metadata) as $key) {
            if (!in_array($key, self::WIDGET_KEYS, true)) {
                throw new \InvalidArgumentException("Unsupported key \"{$key}\" for the widget type {$type}.");
            }
        }

        $label = $metadata['label'] ?? '';
        if (!is_string($label) || mb_strlen(trim($label)) > 100) {
            throw new \InvalidArgumentException("Invalid label of the widget type {$type}.");
        }
        $definition = ['extension' => $this->extension, 'label' => trim($label)];
        foreach (['capabilities', 'allowed_slots'] as $key) {
            $definition[$key] = $this->identifiers($metadata[$key] ?? [], "{$key} of the widget type {$type}");
        }
        foreach (['css', 'js'] as $key) {
            $files = $metadata[$key] ?? [];
            if (!is_array($files)) {
                throw new \InvalidArgumentException("The {$key} files of the widget type {$type} must be a list.");
            }
            $definition[$key] = [];
            foreach ($files as $file) {
                $segments = is_string($file) && preg_match('~^[a-z0-9_./-]+$~i', $file) ? explode('/', trim($file, '/')) : [''];
                if (array_intersect($segments, ['', '.', '..']) !== []) {
                    throw new \InvalidArgumentException("Invalid {$key} file of the widget type {$type}.");
                }
                $definition[$key][] = implode('/', $segments);
            }
        }

        $this->widgetTypes[$type] = $definition;
    }

    /**
     * Listen to a hook: an action dispatched by the core or by an extension
     * (front.head, booking.created...), or a filter whose value the listener
     * returns (sitemap.entries). Listeners run by ascending priority, then in
     * declaration order; the handler is instantiated once with the database
     * connection, unless the method is static.
     *
     * @param array{0:string,1:string} $handler
     */
    public function on(string $hook, array $handler, int $priority = 10): void
    {
        if (!preg_match(self::HOOK_PATTERN, $hook)) {
            throw new \InvalidArgumentException("Invalid hook name \"{$hook}\".");
        }

        $this->hooks[$hook][] = [
            'handler' => $this->normalizeHandler($handler, "listener of the hook {$hook}"),
            'priority' => $priority
        ];
    }

    /**
     * Task run by "php bin/devcarl cron" at most every $intervalMinutes. The
     * handler is instantiated with the database connection and called without
     * arguments. The label names the task on the diagnostic screen, in the
     * words of the users (plain text or "[TEXT_KEY]" of the admin texts).
     *
     * @param array{0:string,1:string} $handler
     */
    public function cron(string $name, array $handler, int $intervalMinutes, string $label = ''): void
    {
        if ($intervalMinutes < 1 || $intervalMinutes > 527040) {
            throw new \InvalidArgumentException("Invalid interval for the scheduled task {$name}.");
        }

        $this->cronTasks[$this->xhrName($name)] = [
            'handler' => $this->normalizeHandler($handler, "scheduled task {$name}"),
            'interval' => $intervalMinutes,
            'label' => $label
        ];
    }

    /**
     * Settings of the extension, edited in the administration (Extensions >
     * Settings) and kept in pm_option under the scope of the extension. The
     * optional validator [class, method] is instantiated with the database
     * connection and called with the values read; it returns the errors by
     * field name (plain text or "[TEXT_KEY]"), empty when the values are valid.
     *
     * @param array<string,array> $tabs See SettingsSchema.
     * @param array{0:string,1:string}|null $validator
     */
    public function settings(array $tabs, ?array $validator = null): void
    {
        if ($this->extension === '') {
            throw new \LogicException('Settings are declared by an extension.');
        }

        $this->settings[$this->extension] = [
            'schema' => new SettingsSchema($tabs),
            'validator' => $validator !== null ? $this->normalizeHandler($validator, 'settings validator') : null
        ];
    }

    /**
     * Add the declarations of a scoped registry. A name already declared by
     * another extension is kept and the conflict is logged.
     */
    public function merge(self $scoped): void
    {
        foreach ([
            'front' => 'frontRoutes',
            'system' => 'systemRoutes',
            'xhr_action' => 'xhrActions',
            'xhr_view' => 'xhrViews',
            'admin_view' => 'adminViews',
            'admin_xhr' => 'adminXhr',
            'admin_role' => 'adminRoles',
            'widget' => 'widgetTypes',
            'ownership' => 'ownerships',
            'cron' => 'cronTasks',
            'settings' => 'settings'
        ] as $kind => $property) {
            foreach ($scoped->{$property} as $name => $declaration) {
                $key = $kind . ':' . $name;
                if (isset($this->owners[$key])) {
                    error_log(sprintf(
                        'Extension %s cannot declare %s "%s", already declared by extension %s.',
                        $scoped->extension,
                        str_replace('_', ' ', $kind),
                        $name,
                        $this->owners[$key]
                    ));
                    continue;
                }
                $this->{$property}[$name] = $declaration;
                $this->owners[$key] = $scoped->extension;
            }
        }

        // Hooks are shared: every listener is kept.
        foreach ($scoped->hooks as $hook => $listeners) {
            foreach ($listeners as $listener) {
                $this->hooks[$hook][] = $listener;
            }
        }
    }

    /**
     * @return array<int,array{0:string,1:string}> Handlers of a hook, in call order.
     */
    public function getListeners(string $hook): array
    {
        $listeners = $this->hooks[$hook] ?? [];
        $order = array_keys($listeners);
        array_multisort(array_column($listeners, 'priority'), SORT_ASC, SORT_NUMERIC, $order, SORT_ASC, $listeners);

        return array_column($listeners, 'handler');
    }

    /**
     * @return array<string,array{handler:array{0:string,1:string},interval:int}>
     */
    public function getCronTasks(): array
    {
        return $this->cronTasks;
    }

    /**
     * @return array<string,array<string,array{0:string,1:string}>>
     */
    public function getFrontRoutes(): array
    {
        return $this->frontRoutes;
    }

    /**
     * @return array<string,array<string,array{0:string,1:string}>>
     */
    public function getSystemRoutes(): array
    {
        return $this->systemRoutes;
    }

    /**
     * @return array<string,array{0:string,1:string}>
     */
    public function getXhrActions(): array
    {
        return $this->xhrActions;
    }

    /**
     * @return array<string,array{0:string,1:string}>
     */
    public function getXhrViews(): array
    {
        return $this->xhrViews;
    }

    /**
     * @return array<string,array{handler:array{0:string,1:string},permission:string}> "module/view" => view.
     */
    public function getAdminViews(): array
    {
        return $this->adminViews;
    }

    /**
     * @return array<string,array{handler:array{0:string,1:string},module:string,permission:string}>
     */
    public function getAdminXhr(): array
    {
        return $this->adminXhr;
    }

    /**
     * @return array<string,string> Role => label.
     */
    public function getAdminRoles(): array
    {
        return $this->adminRoles;
    }

    /**
     * @return array<string,array{column:string,parent:string,several:bool}> Module => relation.
     */
    public function getOwnerships(): array
    {
        return $this->ownerships;
    }

    /**
     * @return array<string,array{extension:string,label:string,capabilities:string[],allowed_slots:string[],css:string[],js:string[]}>
     */
    public function getWidgetTypes(): array
    {
        return $this->widgetTypes;
    }

    /**
     * @return array{schema:SettingsSchema,validator:?array}|null Settings of an extension.
     */
    public function getSettings(string $extension): ?array
    {
        return $this->settings[$extension] ?? null;
    }

    private function permission(string $permission): string
    {
        if (!in_array($permission, self::PERMISSIONS, true)) {
            throw new \InvalidArgumentException("Unknown permission \"{$permission}\".");
        }

        return $permission;
    }

    /**
     * @param mixed $values
     * @return string[]
     */
    private function identifiers($values, string $label): array
    {
        if (!is_array($values)) {
            throw new \InvalidArgumentException("The {$label} must be a list.");
        }
        foreach ($values as $value) {
            if (!is_string($value) || !preg_match('/^[a-z0-9_-]{1,64}$/i', $value)) {
                throw new \InvalidArgumentException("Invalid value in the {$label}.");
            }
        }

        return array_values(array_unique($values));
    }

    private function xhrName(string $name): string
    {
        if (!preg_match(self::XHR_PATTERN, $name)) {
            throw new \InvalidArgumentException("Invalid XHR name \"{$name}\".");
        }

        return $name;
    }

    /**
     * @param string[] $allowedKeys
     * @return array<string,array{0:string,1:string}>
     */
    private function normalizeRoute(array $route, array $allowedKeys, string $label): array
    {
        if ($route === []) {
            throw new \InvalidArgumentException("The {$label} is empty.");
        }

        $normalized = [];
        foreach ($route as $key => $handler) {
            if (!in_array($key, $allowedKeys, true)) {
                throw new \InvalidArgumentException("Unsupported key \"{$key}\" in the {$label}.");
            }
            $normalized[$key] = $this->normalizeHandler($handler, "{$key} handler of the {$label}");
        }

        return $normalized;
    }

    /**
     * @return array{0:string,1:string}
     */
    private function normalizeHandler($handler, string $label): array
    {
        if (
            !is_array($handler)
            || array_keys($handler) !== [0, 1]
            || !is_string($handler[0])
            || !is_string($handler[1])
            || !preg_match('/^\\\\?[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $handler[0])
            || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $handler[1])
        ) {
            throw new \InvalidArgumentException("The {$label} must be a [class, method] pair.");
        }

        return [ltrim($handler[0], '\\'), $handler[1]];
    }
}
