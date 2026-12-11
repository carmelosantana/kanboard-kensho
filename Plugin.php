<?php

namespace Kanboard\Plugin\Kensho;

use Kanboard\Core\Plugin\Base;
use Kanboard\Core\Translator;

/**
 * Kensho — a private, per-user reflection companion.
 *
 * Registers the dashboard route + mutation/AI routes, an entry-point link in
 * the header user dropdown, and the plugin's static CSS/JS assets. All actions operate
 * on the current user's own data (personal scope; login required).
 */
class Plugin extends Base
{
    public function initialize()
    {
        // ── Routes (query-string form works over curl; clean routes for UI) ──
        $this->route->addRoute('kensho', 'KenshoController', 'show', 'Kensho');
        $this->route->addRoute('kensho/analyze', 'KenshoController', 'analyze', 'Kensho');
        $this->route->addRoute('kensho/areas', 'KenshoController', 'areas', 'Kensho');
        $this->route->addRoute('kensho/goals', 'KenshoController', 'goals', 'Kensho');
        $this->route->addRoute('kensho/reflection', 'KenshoController', 'reflection', 'Kensho');
        $this->route->addRoute('kensho/propose', 'KenshoController', 'propose', 'Kensho');
        $this->route->addRoute('kensho/clarify', 'KenshoController', 'clarify', 'Kensho');
        $this->route->addRoute('kensho/reflect', 'KenshoController', 'reflect', 'Kensho');

        // ── AI features for AiConnector's model routing (the hook is core, so this is safe without it) ──
        $this->hook->on('aiconnector:features', fn () => [
            ['id' => 'kensho.propose', 'label' => t('Propose life areas'), 'plugin' => 'Kensho'],
            ['id' => 'kensho.clarify', 'label' => t('Clarify goals'), 'plugin' => 'Kensho'],
            ['id' => 'kensho.reflect', 'label' => t('Reflect on alignment'), 'plugin' => 'Kensho'],
        ]);

        // ── Entry-point link in the header user dropdown ──
        $this->template->hook->attach('template:header:dropdown', 'Kensho:header_dropdown');
        // Harbor's launcher and command palette list the page from this entry.
        $this->hook->on('kit:apps', static fn (): array => [[
            'id' => 'kensho.page',
            'label' => t('Kensho'),
            'icon' => 'compass',
            'route' => ['KenshoController', 'show', 'plugin' => 'Kensho'],
            'keywords' => ['goals', 'life areas', 'reflection', 'alignment', 'focus'],
        ]]);

        // Static asset paths bypass authentication, so a fetch after session expiry
        // cannot overwrite the user's redirectAfterLogin destination.
        $this->on('app.bootstrap', function (): void {
            if ($this->router->getController() === 'KenshoController' && $this->router->getPlugin() === 'Kensho') {
                $this->hook->on('template:layout:css', ['template' => 'plugins/Kensho/Assets/css/kensho.css']);
                $this->hook->on('template:layout:js', ['template' => 'plugins/Kensho/Assets/js/kensho.js']);
            }
        });
    }

    public function onStartup()
    {
        Translator::load($this->languageModel->getCurrentLanguage(), __DIR__ . '/Locale');
    }

    public function getPluginName()
    {
        return 'Kensho';
    }

    public function getPluginDescription()
    {
        return t('A private, per-user reflection companion: mine your own activity, record who you want to be, and reflect on whether the two align.');
    }

    public function getPluginAuthor()
    {
        return 'Carmelo Santana';
    }

    public function getPluginVersion()
    {
        return '1.4.0';
    }

    public function getPluginHomepage()
    {
        return 'https://github.com/carmelosantana/kanboard-kensho';
    }

    public function getCompatibleVersion()
    {
        return '>=1.2.47';
    }
}
