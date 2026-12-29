<?php

declare(strict_types=1);

namespace nevue\craft\tests;

use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

/**
 * Asks a real Craft site for pages, as a browser does. See run.sh.
 */
final class SiteTest extends TestCase
{
    private const ID = 'nv_0123456789abcd';
    private const SCRIPT = '<script src="https://api.nevue.io/js/sites/' . self::ID . '/tracker.js" defer data-site="' . self::ID . '" data-cfasync="false"></script>';
    private const MISSING = '<meta name="nevue:status" content="404">';
    private const KEY = 'only-a-test-key-1234567890';
    private const BROWSER = 'Mozilla/5.0 (Macintosh) Test/1.0';

    protected function setUp(): void
    {
        @unlink('/tmp/nevue.down');
        @unlink('/tmp/nevue.log');
        $this->env();
        $this->settings();
    }

    public function testEveryPageHasTheScriptOnce(): void
    {
        $page = $this->get('/');

        self::assertSame(1, substr_count($this->body($page), self::SCRIPT));
        self::assertSame(1, preg_match('~tracker\.js.*</head>~s', $this->body($page)));
        self::assertStringNotContainsString(self::MISSING, $this->body($page));
    }

    public function testThePluginAddsNoCookie(): void
    {
        $with = $this->get('/')->getHeader('Set-Cookie');
        $this->settings(['siteId' => '']);

        self::assertCount(count($this->get('/')->getHeader('Set-Cookie')), $with);
    }

    public function testWithoutASiteIdThereIsNothing(): void
    {
        $this->settings(['siteId' => '']);
        self::assertStringNotContainsString('nevue', $this->body($this->get('/')));

        $this->settings(['siteId' => '$NEVUE_SITE']);
        self::assertStringNotContainsString('nevue', $this->body($this->get('/')));
        self::assertStringNotContainsString('nevue', $this->body($this->get('/thanks')));
    }

    public function testTheSiteIdCanComeFromTheEnvironment(): void
    {
        $this->settings(['siteId' => '$NEVUE_SITE']);
        $this->env(['NEVUE_SITE' => self::ID]);

        self::assertStringContainsString(self::SCRIPT, $this->body($this->get('/')));
    }

    public function testTheWholeLineWorksAsSiteId(): void
    {
        $this->settings(['siteId' => self::SCRIPT]);

        self::assertStringContainsString(self::SCRIPT, $this->body($this->get('/')));
    }

    public function testEachCraftSiteCanHaveItsOwnId(): void
    {
        $this->settings(['siteIds' => ['default' => 'nv_zzzzzzzzzzzzzz']]);

        self::assertStringContainsString('data-site="nv_zzzzzzzzzzzzzz"', $this->body($this->get('/')));
    }

    public function testTheScriptCanStandOnTheOwnAddress(): void
    {
        $this->settings(['src' => '/abc/s.js']);

        self::assertStringContainsString('<script src="/abc/s.js" defer data-site="' . self::ID . '"', $this->body($this->get('/')));
    }

    public function testOnlyProductionCounts(): void
    {
        foreach (['production' => true, 'Prod' => true, 'live' => true, 'staging' => false, 'dev' => false] as $env => $counts) {
            $this->env(['CRAFT_ENVIRONMENT' => $env]);
            self::assertSame($counts, str_contains($this->body($this->get('/')), self::SCRIPT), $env);
            self::assertSame($counts, str_contains($this->body($this->get('/thanks')), 'nevue.track'), $env);
        }

        // Without a name for the environment, dev mode decides.
        $this->env(['CRAFT_ENVIRONMENT' => null]);
        self::assertStringContainsString(self::SCRIPT, $this->body($this->get('/')));
        $this->env(['CRAFT_ENVIRONMENT' => null, 'CRAFT_DEV_MODE' => 'true']);
        self::assertStringNotContainsString(self::SCRIPT, $this->body($this->get('/')));
    }

    public function testOtherEnvironmentsCountWhenSwitchedOn(): void
    {
        $this->settings(['everywhere' => '$NEVUE_EVERYWHERE']);
        $this->env(['CRAFT_ENVIRONMENT' => 'staging', 'NEVUE_EVERYWHERE' => 'true']);
        self::assertStringContainsString(self::SCRIPT, $this->body($this->get('/')));

        $this->env(['CRAFT_ENVIRONMENT' => 'staging', 'NEVUE_EVERYWHERE' => 'false']);
        self::assertStringNotContainsString(self::SCRIPT, $this->body($this->get('/')));
    }

    public function testEditorsAreLeftOut(): void
    {
        $admin = $this->signIn('admin');
        self::assertStringNotContainsString('nevue', $this->body($this->get('/', $admin)));
        self::assertStringNotContainsString('nevue', $this->body($this->get('/thanks', $admin)));

        $this->settings(['skipEditors' => false]);
        self::assertStringContainsString(self::SCRIPT, $this->body($this->get('/', $admin)));
    }

    public function testTheCacheTagKeepsNobodysPage(): void
    {
        $saved = $this->body($this->get('/cached', $this->signIn('admin')));
        self::assertStringNotContainsString('nevue', $saved);
        self::assertSame(1, preg_match('#<h1>Saved \d+</h1>#', $saved, $title));

        $page = $this->body($this->get('/cached'));
        self::assertStringContainsString($title[0], $page);
        self::assertSame(1, substr_count($page, self::SCRIPT));
        self::assertStringNotContainsString('nevue', $this->body($this->get('/cached', $this->signIn('admin'))));
    }

    public function testMembersOfTheSiteCount(): void
    {
        self::assertStringContainsString(self::SCRIPT, $this->body($this->get('/', $this->signIn('member'))));
    }

    public function testTheControlPanelAndPreviewsStayClean(): void
    {
        self::assertStringNotContainsString('tracker.js', $this->body($this->get('/admin/login')));
        self::assertStringNotContainsString('tracker.js', $this->body($this->get('/admin/dashboard', $this->signIn('admin'))));

        $this->settings(['skipEditors' => false]);
        $token = trim((string)shell_exec('cd /app && php craft exec ' . escapeshellarg('echo Craft::$app->getTokens()->createToken(["templates/render", ["template" => "index"]])')));
        $token = preg_match('/[\w-]{32}/', $token, $match) ? $match[0] : self::fail("No token: $token");
        $shared = $this->get("/?token=$token");

        self::assertSame(200, $shared->getStatusCode());
        self::assertStringContainsString('<h1>Home</h1>', $this->body($shared));
        self::assertStringNotContainsString('tracker.js', $this->body($shared));
    }

    public function testPagesThatAreNotThereSaySo(): void
    {
        $page = $this->get('/not-here');
        self::assertSame(404, $page->getStatusCode());
        self::assertStringContainsString('<h1>Not here</h1>', $this->body($page));
        self::assertSame(1, substr_count($this->body($page), self::MISSING . self::SCRIPT));

        // The page that Craft shows when the site has none.
        rename('/app/templates/404.twig', '/app/templates/_404.twig');

        try {
            $page = $this->get('/not-here');
        } finally {
            rename('/app/templates/_404.twig', '/app/templates/404.twig');
        }

        self::assertSame(404, $page->getStatusCode());
        self::assertStringNotContainsString('<h1>Not here</h1>', $this->body($page));
        self::assertSame(1, substr_count($this->body($page), self::MISSING . self::SCRIPT));
    }

    public function testAPageThatBreaksDoesNotCount(): void
    {
        $page = $this->get('/broken');

        self::assertSame(500, $page->getStatusCode());
        self::assertStringNotContainsString('tracker.js', $this->body($page));
    }

    public function testTheThankYouPageCarriesTheSale(): void
    {
        self::assertStringContainsString(
            '<script>window.nevue??={q:[],track(...c){this.q.push(["track",c])}};window.nevue.track("Purchase",'
            . '{"orderId":"A-1001","revenue":{"amount":"49.9","currency":"EUR"},"properties":{"plan":"Pro \u003C\/script\u003E"}})</script>',
            $this->body($this->get('/thanks')),
        );
    }

    public function testAMistakeInATemplateShowsOnlyInDevMode(): void
    {
        $page = $this->get('/mistake');
        self::assertSame(200, $page->getStatusCode());
        self::assertStringNotContainsString('nevue.track', $this->body($page));

        $this->env(['CRAFT_ENVIRONMENT' => 'dev', 'CRAFT_DEV_MODE' => 'true']);
        $page = $this->get('/mistake');
        self::assertSame(500, $page->getStatusCode());
        self::assertStringContainsString('Nevue does not know', $this->body($page));
    }

    public function testTheScriptTakesANonceAndStaysAlone(): void
    {
        foreach ([true, false] as $autoload) {
            $this->settings(['autoload' => $autoload]);
            $page = $this->body($this->get('/nonce'));

            self::assertSame(1, substr_count($page, 'tracker.js'));
            self::assertMatchesRegularExpression('~<script[^>]*nonce="abc"[^>]*tracker\.js|<script[^>]*tracker\.js[^>]*nonce="abc"~', $page);
            self::assertStringContainsString('<script nonce="abc">window.nevue', $page);
        }

        self::assertStringNotContainsString('tracker.js', $this->body($this->get('/')));
    }

    public function testTheServerSendsAnEventWithTheKey(): void
    {
        $this->withKey();
        $page = $this->get('/signup?email=secret@example.com');
        [$sent] = $this->received();

        self::assertStringNotContainsString(self::KEY, $this->body($page));
        self::assertSame('/api/v1/events', $sent['path']);
        self::assertSame('Bearer ' . self::KEY, $sent['key']);
        self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $sent['event']['event_id']);
        self::assertEqualsWithDelta(time(), strtotime($sent['event']['timestamp']), 5);
        unset($sent['event']['event_id'], $sent['event']['timestamp']);
        self::assertSame([
            'name' => 'Signup',
            'properties' => ['plan' => 'Pro'],
            'site_id' => self::ID,
            'url' => 'http://localhost/signup',
            'ip' => '127.0.0.1',
            'user_agent' => self::BROWSER,
        ], $sent['event']);
    }

    public function testACallerThatIsNotTheVisitorIsNotSent(): void
    {
        $this->withKey();
        $this->get('/webhook');

        $sent = $this->received();
        self::assertCount(1, $sent);
        self::assertSame(['amount' => '-49.90', 'currency' => 'EUR'], $sent[0]['event']['revenue']);
        self::assertArrayNotHasKey('ip', $sent[0]['event']);
        self::assertArrayNotHasKey('user_agent', $sent[0]['event']);
    }

    public function testWithoutAKeyTheServerSendsNothing(): void
    {
        self::assertSame(200, $this->get('/signup')->getStatusCode());
        self::assertSame([], $this->received());
    }

    public function testEditorsSendNoEventsFromTheServer(): void
    {
        $this->withKey();
        $this->get('/signup', $this->signIn('admin'));

        self::assertSame([], $this->received());
    }

    public function testAnEventWaitsWhenNevueIsAway(): void
    {
        $this->withKey();
        touch('/tmp/nevue.down');
        self::assertSame(200, $this->get('/signup')->getStatusCode());

        $waiting = $this->database('select job from queue where description like "%Nevue%"');
        self::assertStringContainsString('Signup', $waiting);
        self::assertStringNotContainsString('127.0.0.1', $waiting);
        self::assertStringNotContainsString(self::BROWSER, $waiting);
        self::assertStringNotContainsString(self::KEY, $waiting);

        // Still away: it waits again, longer.
        $this->runQueue();
        self::assertSame('600', $this->database('select delay from queue where description like "%Nevue%"'));

        unlink('/tmp/nevue.down');
        $this->runQueue();
        self::assertSame('', $this->database('select id from queue where description like "%Nevue%"'));
        [$sent] = $this->received();
        self::assertSame('Signup', $sent['event']['name']);
        self::assertArrayNotHasKey('ip', $sent['event']);
    }

    public function testTheSettingsScreen(): void
    {
        // Without the file, so that the screen can be saved.
        unlink('/app/storage/nevue-settings.json');
        $this->env(['NEVUE_KEY' => self::KEY]);
        $admin = $this->signIn('admin');

        $save = fn(array $settings): ResponseInterface => $this->post('/admin/settings/plugins/nevue', $admin, [
            'action' => 'plugins/save-plugin-settings',
            'pluginHandle' => 'nevue',
            'settings' => $settings,
        ]);

        self::assertSame(302, $save(['siteId' => self::SCRIPT, 'apiKey' => '$NEVUE_KEY'])->getStatusCode());
        $screen = $this->body($this->get('/admin/settings/plugins/nevue', $admin));
        self::assertStringContainsString('Visits are counted in this environment', $screen);
        self::assertStringContainsString('$NEVUE_KEY', $screen);
        self::assertStringNotContainsString(self::KEY, $screen);
        self::assertStringContainsString(self::SCRIPT, $this->body($this->get('/')));

        // A secret does not go into the project files of the site.
        $answer = $this->body($save(['apiKey' => 'raw-secret-1234567890']));
        self::assertStringContainsString('The key is a secret', $answer);
        self::assertStringNotContainsString('raw-secret-1234567890', $answer);
        self::assertStringContainsString('This is not a site ID', $this->body($save(['siteId' => 'example.com'])));

        self::assertSame(302, $save(['siteId' => '', 'apiKey' => ''])->getStatusCode());
        self::assertStringContainsString('Nothing is counted yet', $this->body($this->get('/admin/settings/plugins/nevue', $admin)));
    }

    public function testAnOrderOfCraftCommerceCountsOnce(): void
    {
        if (!is_file('/app/storage/donation')) {
            self::markTestSkipped('Craft Commerce is not installed.');
        }

        $this->withKey();
        $visitor = new CookieJar();
        $this->post('/', $visitor, [
            'action' => 'commerce/cart/update-cart',
            'email' => 'buyer@example.com',
            'purchasables[0][id]' => trim((string)file_get_contents('/app/storage/donation')),
            'purchasables[0][qty]' => 1,
            'purchasables[0][options][donationAmount]' => '49.90',
        ]);
        self::assertSame([], $this->received());

        $done = $this->post('/', $visitor, ['action' => 'commerce/cart/complete']);
        self::assertLessThan(400, $done->getStatusCode(), $this->body($done));
        $this->post('/', $visitor, ['action' => 'commerce/cart/complete']);

        $sent = $this->received();
        self::assertCount(1, $sent);
        self::assertSame('Purchase', $sent[0]['event']['name']);
        self::assertSame(['amount' => '49.9', 'currency' => 'USD'], $sent[0]['event']['revenue']);
        self::assertNotEmpty($sent[0]['event']['order_id']);
        self::assertSame('127.0.0.1', $sent[0]['event']['ip']);
        self::assertStringNotContainsString('buyer@example.com', (string)json_encode($sent));
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function settings(array $settings = []): void
    {
        file_put_contents('/app/storage/nevue-settings.json', json_encode($settings + ['siteId' => self::ID]));
    }

    private function withKey(): void
    {
        $this->settings(['apiKey' => '$NEVUE_KEY', 'service' => 'http://127.0.0.1:8001']);
        $this->env(['NEVUE_KEY' => self::KEY]);
    }

    /**
     * @param array<string, string|null> $changes
     */
    private function env(array $changes = []): void
    {
        $env = (string)file_get_contents('/app/.env.start');

        foreach ($changes as $name => $value) {
            $env = preg_replace("/^$name=.*\n/m", '', $env) . ($value === null ? '' : "$name=$value\n");
        }

        file_put_contents('/app/.env', $env);
    }

    private function get(string $path, ?CookieJar $cookies = null): ResponseInterface
    {
        return $this->client()->get($path, ['cookies' => $cookies ?? new CookieJar()]);
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function post(string $path, CookieJar $cookies, array $fields): ResponseInterface
    {
        $session = json_decode($this->body($this->client()->get('/actions/users/session-info', [
            'cookies' => $cookies,
            'headers' => ['Accept' => 'application/json'],
        ])), true);

        return $this->client()->post($path, [
            'cookies' => $cookies,
            'form_params' => $fields + [$session['csrfTokenName'] => $session['csrfTokenValue']],
        ]);
    }

    private function signIn(string $name): CookieJar
    {
        $cookies = new CookieJar();
        $answer = $this->post('/', $cookies, ['action' => 'users/login', 'loginName' => $name, 'password' => 'only-a-test']);
        self::assertSame(302, $answer->getStatusCode(), $this->body($answer));

        return $cookies;
    }

    private function client(): Client
    {
        return new Client([
            'base_uri' => 'http://localhost',
            'http_errors' => false,
            'allow_redirects' => false,
            'headers' => ['User-Agent' => self::BROWSER],
        ]);
    }

    private function body(ResponseInterface $answer): string
    {
        return (string)$answer->getBody();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function received(): array
    {
        $lines = is_file('/tmp/nevue.log') ? file('/tmp/nevue.log', FILE_IGNORE_NEW_LINES) ?: [] : [];

        return array_map(static fn(string $line): array => json_decode($line, true), $lines);
    }

    private function database(string $query): string
    {
        return trim((string)shell_exec('mariadb -N craft -e ' . escapeshellarg($query)));
    }

    private function runQueue(): void
    {
        $this->database('update queue set timePushed = 0');
        shell_exec('cd /app && php craft queue/run 2>&1');
    }
}
