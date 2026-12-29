<?php

declare(strict_types=1);

namespace nevue\craft;

use Craft;
use craft\base\Model;
use craft\events\TemplateEvent;
use craft\helpers\Html;
use craft\web\Request;
use craft\web\Response;
use craft\web\View;
use nevue\craft\models\Settings;
use nevue\craft\twig\Extension;
use yii\base\Event as YiiEvent;

/**
 * Nevue web analytics.
 *
 * @method static Plugin getInstance()
 * @method Settings getSettings()
 * @property-read Sender $sender
 */
final class Plugin extends \craft\base\Plugin
{
    public string $schemaVersion = '1.0.0';
    public bool $hasCpSettings = true;
    public bool $hasReadOnlyCpSettings = true;

    /**
     * @return array<string, mixed>
     */
    public static function config(): array
    {
        return ['components' => ['sender' => Sender::class]];
    }

    public function init(): void
    {
        parent::init();

        Craft::$app->getView()->registerTwigExtension(new Extension());

        YiiEvent::on(View::class, View::EVENT_BEFORE_RENDER_PAGE_TEMPLATE, $this->addScript(...));

        // By name: Craft Commerce does not have to be there.
        YiiEvent::on('craft\commerce\elements\Order', 'afterCompleteOrder', $this->trackOrder(...));
    }

    /**
     * Sends an event from your server, such as a form that was sent. It never throws.
     *
     * @param array<string, mixed> $options order, revenue, currency and properties, as in nevueEvent().
     * @param bool $visitor False when the caller is not your visitor, as in a webhook.
     */
    public function track(string $name, array $options = [], bool $visitor = true): void
    {
        if (($event = Event::make($name, $options)) !== null && $this->counts()) {
            $this->sender->send($event, $visitor);
        }
    }

    /**
     * Whether the visit or event of this request counts: there is a site ID, and this is the right environment and not an editor.
     */
    public function counts(): bool
    {
        $settings = $this->getSettings();

        return $settings->currentSiteId() !== null
            && $settings->countsInEnvironment(Craft::$app->env)
            && !($settings->skipEditors && $this->isEditor());
    }

    /**
     * Whether the page that is being shown counts. A preview does not: nobody visits it.
     */
    public function countsPage(): bool
    {
        $request = Craft::$app->getRequest();

        return !$request->getIsConsoleRequest()
            && $request->getIsSiteRequest()
            && !$request->getIsPreview()
            && !$request->getIsLivePreview()
            // Shared links to drafts carry a token.
            && $request->getToken() === null
            && $this->counts();
    }

    /**
     * The line that counts the visits.
     *
     * @param array<string, mixed> $attributes More attributes for the script, such as a nonce.
     */
    public function script(array $attributes = []): string
    {
        $settings = $this->getSettings();
        $site = $settings->currentSiteId();

        $script = Html::tag('script', '', $attributes + [
            'defer' => true,
            'src' => $settings->ownAddress() ?? "$settings->service/js/sites/$site/tracker.js",
            'data-site' => $site,
            // Cloudflare can hold scripts back until the visitor moves. Then whoever only reads would never count.
            'data-cfasync' => 'false',
        ]);

        return ($this->status() === 404 ? '<meta name="nevue:status" content="404">' : '') . $script;
    }

    protected function createSettingsModel(): Model
    {
        return new Settings();
    }

    protected function settingsHtml(): string
    {
        return Craft::$app->getView()->renderTemplate('nevue/settings', [
            'settings' => $this->getSettings(),
            'overrides' => Settings::inFile(),
            'env' => Craft::$app->env,
            'hasCommerce' => Craft::$app->getPlugins()->isPluginEnabled('commerce'),
        ]);
    }

    private function addScript(TemplateEvent $event): void
    {
        $status = $this->status();
        $view = Craft::$app->getView();

        if ($status >= 500) {
            // The page broke. Craft would still print what it had registered before that.
            $view->registerHtml('', View::POS_HEAD, 'nevue');

            return;
        }

        // Craft shows its own page when the site has none for 404. That one is a control panel template.
        $isPage = $event->templateMode === View::TEMPLATE_MODE_SITE || $status === 404;

        if ($isPage && $this->getSettings()->autoload && $this->countsPage()) {
            $view->registerHtml($this->script(), View::POS_HEAD, 'nevue');
        }
    }

    private function trackOrder(YiiEvent $event): void
    {
        if (!$this->getSettings()->commerce) {
            return;
        }

        /** @var \craft\commerce\elements\Order $order */
        $order = $event->sender;
        $request = Craft::$app->getRequest();

        $this->track(
            'Purchase',
            [
                'order' => $order->reference ?: $order->number,
                'revenue' => $order->getTotalPrice(),
                'currency' => $order->currency,
            ],
            // A payment provider can complete the order too. It is not the visitor.
            $request instanceof Request && $order->lastIp !== null && $order->lastIp === $request->getUserIP(),
        );
    }

    private function status(): int
    {
        $response = Craft::$app->getResponse();

        return $response instanceof Response ? $response->getStatusCode() : 200;
    }

    /**
     * Somebody who may use the control panel. Members and customers of the site are visitors like all others.
     */
    private function isEditor(): bool
    {
        // Asking who is signed in starts no session and sets no cookie.
        return !Craft::$app->getRequest()->getIsConsoleRequest()
            && Craft::$app->getUser()->checkPermission('accessCp');
    }
}
