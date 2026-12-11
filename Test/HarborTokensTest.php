<?php

require_once 'tests/units/Base.php';

use Kanboard\Core\Http\Request;
use Kanboard\Plugin\Kensho\Plugin;
use KanboardTests\units\Base;
use Symfony\Contracts\EventDispatcher\Event;

class HarborTokensTest extends Base
{
    private const KIT_TOKENS = ['background', 'border', 'card', 'foreground', 'muted', 'muted-foreground', 'primary', 'radius-sm', 'shadow-lg', 'warning'];

    public function testOwnCssHexOnlyAsTokenFallbacks(): void
    {
        $tokensFile = PLUGINS_DIR . '/Harbor/Assets/css/tokens.css';
        if (is_readable($tokensFile)) {
            $tokens = self::stripComments(file_get_contents($tokensFile));
            foreach (self::KIT_TOKENS as $token) {
                $this->assertMatchesRegularExpression('~(?:^|[;{])\s*--' . $token . '\s*:~', $tokens);
            }
        }

        $css = self::stripComments(file_get_contents(__DIR__ . '/../Assets/css/kensho.css'));
        // Match the entire var() so a nested kit token cannot hide a non-kit outer property.
        $outsideKitFallback = preg_replace_callback(
            '~\bvar\(\s*--([\w-]+)\s*,(?:[^()]++|(\((?:[^()]++|(?2))*\)))*\)~',
            static fn (array $match): string => in_array($match[1], self::KIT_TOKENS, true) ? 'var()' : $match[0],
            $css
        );
        $this->assertDoesNotMatchRegularExpression('~#[0-9a-f]{3,8}\b|\b(?:rgba?|hsla?|oklch)\(~i', $outsideKitFallback);
    }

    public static function assetRoutes(): array
    {
        return [
            'dashboard' => ['/', [], false],
            'login' => ['/login', [], false],
            'different plugin' => ['/index.php', ['controller' => 'KenshoController', 'plugin' => 'Other'], false],
            'different controller' => ['/index.php', ['controller' => 'DashboardController', 'plugin' => 'Kensho'], false],
            'Kensho' => ['/kensho', [], true],
        ];
    }

    /** @dataProvider assetRoutes */
    public function testAssetsLoadOnlyOnOwnRoutes(string $uri, array $query, bool $expectAssets): void
    {
        $this->container['request'] = new Request($this->container, [
            'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri, 'PHP_SELF' => '/index.php',
        ], $query, [], [], []);
        $route = $this->container['route'];
        $route->enable();
        $route->addRoute('login', 'AuthController', 'login');
        (new Plugin($this->container))->initialize();
        $this->container['router']->dispatch();
        $this->container['dispatcher']->dispatch(new Event(), 'app.bootstrap');

        $hook = $this->container['helper']->hook;
        foreach (['css', 'js'] as $type) {
            $html = $hook->asset($type, 'template:layout:' . $type);
            $path = 'plugins/Kensho/Assets/' . $type . '/kensho.' . $type;
            if ($expectAssets) {
                $this->assertStringContainsString($path, $html);
            } else {
                $this->assertStringNotContainsString($path, $html);
            }
        }
    }

    private static function stripComments(string $css): string
    {
        return preg_replace('~/\*.*?\*/~s', '', $css);
    }
}
