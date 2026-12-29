<?php

declare(strict_types=1);

namespace nevue\craft;

use Craft;
use craft\helpers\Queue;
use craft\helpers\StringHelper;
use craft\helpers\UrlHelper;
use craft\web\Request;
use GuzzleHttp\Exception\GuzzleException;
use nevue\craft\jobs\SendEvent;
use Throwable;
use yii\base\Component;
use yii\web\Response;

/**
 * Sends events from the server, after the visitor has the answer.
 */
final class Sender extends Component
{
    public function send(Event $event, bool $visitor): void
    {
        $settings = Plugin::getInstance()->getSettings();

        if ($settings->key() === null) {
            return;
        }

        $request = Craft::$app->getRequest();
        $body = $event->forServer() + [
            'site_id' => $settings->currentSiteId(),
            'url' => $this->pageUrl(),
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        ];

        // With an order number the same sale counts once. Without one, this lets an event be sent again.
        if (!isset($body['order_id'])) {
            $body['event_id'] = StringHelper::UUID();
        }

        $who = $visitor && $request instanceof Request && $request->getUserIP() && $request->getUserAgent()
            ? ['ip' => $request->getUserIP(), 'user_agent' => mb_strcut($request->getUserAgent(), 0, 1024)]
            : [];

        $this->afterResponse(function () use ($body, $who): void {
            try {
                if (!$this->post($body + $who)) {
                    // Without the address and the browser of the visitor: they are not kept anywhere.
                    Queue::push(new SendEvent(['event' => $body]), null, SendEvent::WAIT[0]);
                }
            } catch (Throwable $e) {
                Craft::warning('An event for Nevue was lost: ' . $e->getMessage(), 'nevue');
            }
        });
    }

    /**
     * @param array<string, mixed> $body
     * @return bool False when it is worth trying again later.
     */
    public function post(array $body): bool
    {
        $settings = Plugin::getInstance()->getSettings();

        try {
            $answer = Craft::createGuzzleClient(['connect_timeout' => 2, 'timeout' => 4, 'http_errors' => false])
                ->post("$settings->service/api/v1/events", [
                    'headers' => ['Authorization' => 'Bearer ' . $settings->key()],
                    'json' => $body,
                ]);
        } catch (GuzzleException) {
            return false;
        }

        $status = $answer->getStatusCode();

        if ($status === 429 || $status >= 500) {
            return false;
        }

        if ($status >= 400) {
            // Sending the same thing again would not help.
            $code = json_decode((string)$answer->getBody(), true)['error']['code'] ?? '';
            Craft::warning("Nevue refused the event “{$body['name']}”: $status $code", 'nevue');
        }

        return true;
    }

    private function afterResponse(callable $send): void
    {
        $response = Craft::$app->getResponse();

        if (!$response instanceof Response || $response->isSent) {
            $send();

            return;
        }

        $response->on(Response::EVENT_AFTER_SEND, static function () use ($send): void {
            // So that the next page of the visitor does not wait for this one.
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }

            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }

            $send();
        });
    }

    /**
     * The page the visitor is on. Without the query string: it can hold tokens and addresses.
     */
    private function pageUrl(): string
    {
        $request = Craft::$app->getRequest();
        $home = (string)Craft::$app->getSites()->getCurrentSite()->getBaseUrl();

        if (!$request instanceof Request || !$request->getIsSiteRequest()) {
            return $home;
        }

        if (!$request->getIsActionRequest()) {
            return UrlHelper::stripQueryString($request->getAbsoluteUrl());
        }

        // A form goes to an address of its own. The page is the one it was on.
        $page = (string)$request->getReferrer();

        return parse_url($page, PHP_URL_HOST) === $request->getHostName() ? UrlHelper::stripQueryString($page) : $home;
    }
}
