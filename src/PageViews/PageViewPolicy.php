<?php

namespace Piiizzzaaa\Glance\PageViews;

use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Str;
use Piiizzzaaa\Glance\Http\RecordPageView;

final class PageViewPolicy
{
    public const EXPLICIT = 'explicit';

    public const AUTOMATIC = 'automatic';

    public const CONFIGURED = 'configured';

    private const INTERNAL = [
        'account', 'admin', 'api', 'auth', 'cms', 'dashboard', 'filament', 'glance', 'health',
        'horizon', 'livewire', 'login', 'logout', 'nova', 'password', 'pulse', 'register',
        'profile', 'sanctum', 'settings', 'telescope', 'up', 'verification', 'verify-email', 'password-reset',
        'forgot-password', 'reset-password', 'two-factor', '_debugbar', '_ignition',
    ];

    private const ACCESS_MIDDLEWARE = [
        'auth', 'auth.basic', 'auth.session', 'can', 'guest', 'password.confirm', 'signed', 'verified',
    ];

    /** @var array<string, list<string>>|null */
    private ?array $groupPatterns = null;

    public function __construct(
        private readonly Router $router,
        private readonly RouteGroups $routeGroups,
    ) {}

    public function mode(Route $route): ?string
    {
        $middleware = $this->router->gatherRouteMiddleware($route);

        return match (true) {
            in_array(RecordPageView::class, $middleware, true) => self::EXPLICIT,
            in_array(RecordPageView::class.':'.self::AUTOMATIC, $middleware, true) => self::AUTOMATIC,
            $this->hasIncludeRules() => self::CONFIGURED,
            default => null,
        };
    }

    public function skipReason(Route $route, string $mode = self::AUTOMATIC, bool $requireEnabled = true): ?string
    {
        if ($requireEnabled && ! config('glance.enabled', false)) {
            return 'Collection disabled';
        }

        if (! in_array('GET', $route->methods(), true)) {
            return 'No GET method';
        }

        $name = $this->routeName($route);

        if ($name === null) {
            return 'Unnamed route';
        }

        $path = trim($route->uri(), '/');
        $exclusion = $this->matchingRule($name, $path, 'exclude');

        if ($exclusion !== null) {
            return 'Host exclusion ('.$exclusion.')';
        }

        if ($mode === self::EXPLICIT) {
            return null;
        }

        if ($this->hasIncludeRules()) {
            return $this->matchingRule($name, $path, 'include') === null ? 'Not on inclusion list' : null;
        }

        if ($mode === self::CONFIGURED) {
            return 'Outside Glance middleware';
        }

        if (config('glance.page_view_mode', self::AUTOMATIC) !== self::AUTOMATIC) {
            return 'Manual mode without opt-in';
        }

        if ($this->isInternal($name, '.') || $this->isInternal($path, '/')) {
            return 'Internal route';
        }

        $accessMiddleware = array_intersect_key($this->router->getMiddleware(), array_flip(self::ACCESS_MIDDLEWARE));

        foreach ($this->router->gatherRouteMiddleware($route) as $middleware) {
            if (is_string($middleware) && in_array(Str::before($middleware, ':'), $accessMiddleware, true)) {
                return 'Authentication or restricted access';
            }
        }

        return null;
    }

    public function hasIncludeRules(): bool
    {
        return config('glance.page_view_include_routes', []) !== []
            || config('glance.page_view_include_paths', []) !== []
            || config('glance.page_view_include_groups', []) !== [];
    }

    public function routeName(Route $route): ?string
    {
        $name = $route->getName();

        return $name === null || str_starts_with($name, 'generated::') ? null : $name;
    }

    private function matchingRule(string $name, string $path, string $list): ?string
    {
        if (Str::is(config('glance.page_view_'.$list.'_routes', []), $name)) {
            return 'route name';
        }

        $paths = config('glance.page_view_'.$list.'_paths', []);
        $patterns = array_map(fn (string $pattern): string => trim($pattern, '/'), $paths);

        if (Str::is($patterns, $path)) {
            return 'path';
        }

        $groupIds = config('glance.page_view_'.$list.'_groups', []);

        if ($groupIds !== []) {
            $this->groupPatterns ??= $this->routeGroups->patterns();
            $groups = array_intersect_key($this->groupPatterns, array_flip($groupIds));

            if (($group = RouteGroups::matchGroup($name, $groups)) !== null) {
                return 'group '.$group;
            }
        }

        return null;
    }

    private function isInternal(string $value, string $separator): bool
    {
        $prefix = Str::before($value, $separator);

        return in_array($prefix, self::INTERNAL, true);
    }
}
