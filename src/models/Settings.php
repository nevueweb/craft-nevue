<?php

declare(strict_types=1);

namespace nevue\craft\models;

use Craft;
use craft\base\Model;
use craft\helpers\App;

final class Settings extends Model
{
    /** The ID of your site in Nevue, or an environment variable that holds it. */
    public string $siteId = '';

    /** @var array<string, string> Other IDs, by the handle of the Craft site. For Craft with more than one site. */
    public array $siteIds = [];

    /** Whether the script goes on every page by itself. */
    public bool $autoload = true;

    /** Whether people who may use the control panel are left out. */
    public bool $skipEditors = true;

    /** Whether visits count outside production too. */
    public bool|string $everywhere = false;

    /** The environment variable that holds the key for events from your server. */
    public string $apiKey = '';

    /** Whether completed orders of Craft Commerce count as sales. Needs the key. */
    public bool $commerce = true;

    /** Only in config/nevue.php: the script on your own address, such as /YOUR-PATH/s.js. */
    public string $src = '';

    /** @internal For tests. */
    public string $service = 'https://api.nevue.io';

    /**
     * The ID for the Craft site of this request. The whole line from Nevue works too.
     */
    public function currentSiteId(): ?string
    {
        $handle = (string)Craft::$app->getSites()->getCurrentSite()->handle;

        return self::readSiteId(($this->siteIds[$handle] ?? '') ?: $this->siteId);
    }

    public function key(): ?string
    {
        return self::parse($this->apiKey);
    }

    public function ownAddress(): ?string
    {
        return self::parse($this->src);
    }

    public function countsInEnvironment(?string $env): bool
    {
        if (App::parseBooleanEnv($this->everywhere)) {
            return true;
        }

        // Without a name in the environment Craft takes the name of the server.
        return App::env('CRAFT_ENVIRONMENT') === null && App::env('ENVIRONMENT') === null
            ? !App::devMode()
            : in_array(strtolower((string)$env), ['production', 'prod', 'live'], true);
    }

    public function attributeLabels(): array
    {
        return ['siteId' => 'Site ID', 'siteIds' => 'Site ID', 'apiKey' => 'API key'];
    }

    /**
     * The settings that config/nevue.php sets. They cannot be changed in the control panel.
     *
     * @return string[]
     */
    public static function inFile(): array
    {
        $config = Craft::$app->getConfig()->getConfigFromFile('nevue');

        return is_array($config) ? array_keys($config) : [];
    }

    /**
     * @return array<mixed>
     */
    protected function defineRules(): array
    {
        return [
            [['siteId', 'siteIds'], 'checkSiteId'],
            ['apiKey', 'checkKey'],
        ];
    }

    public function checkSiteId(string $attribute): void
    {
        foreach ((array)$this->$attribute as $handle => $value) {
            // A variable without a value is fine: it can have one in another environment.
            if (self::parse($value) !== null && self::readSiteId($value) === null) {
                $this->addError(
                    $attribute === 'siteIds' ? "siteIds.$handle" : $attribute,
                    'This is not a site ID. It starts with nv_ and stands in the line you get in Nevue.',
                );
            }
        }
    }

    public function checkKey(): void
    {
        if ($this->apiKey !== '' && !str_starts_with($this->apiKey, '$') && !in_array('apiKey', self::inFile(), true)) {
            $this->addError('apiKey', 'The key is a secret. Write it in your .env file as NEVUE_KEY, and write $NEVUE_KEY here.');
        }
    }

    private static function readSiteId(string $value): ?string
    {
        return preg_match('/\bnv_[0-9a-z]{10,24}\b/', self::parse($value) ?? '', $match) ? $match[0] : null;
    }

    /**
     * The value itself, or that of its environment variable. Null when there is none.
     */
    private static function parse(string $value): ?string
    {
        $value = App::parseEnv(trim($value));

        return is_string($value) && $value !== '' ? $value : null;
    }
}
