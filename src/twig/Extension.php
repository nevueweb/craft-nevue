<?php

declare(strict_types=1);

namespace nevue\craft\twig;

use Craft;
use craft\helpers\Html;
use craft\web\View;
use nevue\craft\Event;
use nevue\craft\Plugin;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class Extension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [
            new TwigFunction('nevue', $this->script(...), ['is_safe' => ['html']]),
            new TwigFunction('nevueEvent', $this->event(...), ['is_safe' => ['html']]),
        ];
    }

    /**
     * {{ nevue() }}: the script, for sites that do not want it on every page or that give it more attributes.
     *
     * @param array<string, mixed> $attributes
     */
    private function script(array $attributes = []): string
    {
        $plugin = Plugin::getInstance();

        if (!$plugin->countsPage()) {
            return '';
        }

        if ($plugin->getSettings()->autoload) {
            // Takes the place of the one that is already waiting for the end of the head, so there is never a second one.
            Craft::$app->getView()->registerHtml($plugin->script($attributes), View::POS_HEAD, 'nevue');

            return '';
        }

        return $plugin->script($attributes);
    }

    /**
     * {{ nevueEvent('Purchase', { order: order.reference, revenue: order.totalPrice, currency: order.currency }) }}
     *
     * @param array<string, mixed> $options
     */
    private function event(string $name, array $options = []): string
    {
        $nonce = $options['nonce'] ?? null;
        unset($options['nonce']);

        // Read first: a mistake then shows on the computer of whoever writes the template, where nothing is counted.
        $event = Event::make($name, $options);

        return $event !== null && Plugin::getInstance()->countsPage()
            ? Html::script($event->forPage(), ['nonce' => $nonce])
            : '';
    }
}
