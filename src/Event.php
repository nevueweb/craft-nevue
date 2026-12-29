<?php

declare(strict_types=1);

namespace nevue\craft;

use Craft;
use craft\helpers\App;
use yii\base\InvalidArgumentException;

/**
 * An event with a name, such as a sale. The page and the server write it in different ways.
 */
final class Event
{
    private const OPTIONS = ['order', 'revenue', 'currency', 'properties'];

    /**
     * @param array{amount: string, currency: string}|null $revenue
     * @param array<string, string|int|float|bool> $properties
     */
    private function __construct(
        public readonly string $name,
        private readonly ?string $order,
        private readonly ?array $revenue,
        private readonly array $properties,
    ) {}

    /**
     * A mistake in a template shows in dev mode. On a live site it goes to the log and the page stays up.
     *
     * @param array<string, mixed> $options
     */
    public static function make(string $name, array $options): ?self
    {
        try {
            return self::read($name, $options);
        } catch (InvalidArgumentException $e) {
            if (App::devMode()) {
                throw $e;
            }

            Craft::error($e->getMessage(), 'nevue');

            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function forServer(): array
    {
        return array_filter([
            'name' => $this->name,
            'order_id' => $this->order,
            'revenue' => $this->revenue,
            'properties' => $this->properties,
        ]);
    }

    public function forPage(): string
    {
        $options = array_filter([
            'orderId' => $this->order,
            'revenue' => $this->revenue,
            'properties' => $this->properties,
        ]);

        $call = implode(',', array_map(
            // No sign that could end the script.
            static fn(mixed $part): string => json_encode($part, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_THROW_ON_ERROR),
            $options === [] ? [$this->name] : [$this->name, $options],
        ));

        // The script of Nevue loads later and takes over what is waiting in q.
        return "window.nevue??={q:[],track(...c){this.q.push([\"track\",c])}};window.nevue.track($call)";
    }

    /**
     * @param array<string, mixed> $options
     */
    private static function read(string $name, array $options): self
    {
        if (($unknown = array_diff(array_keys($options), self::OPTIONS)) !== []) {
            throw new InvalidArgumentException(sprintf(
                'Nevue does not know “%s” in an event. It knows: %s.',
                implode('”, “', $unknown),
                implode(', ', self::OPTIONS),
            ));
        }

        $order = $options['order'] ?? null;
        $revenue = $options['revenue'] ?? null;

        return new self(
            $name,
            $order === null || $order === '' ? null : (string)$order,
            $revenue === null ? null : [
                'amount' => self::amount($revenue),
                'currency' => strtoupper((string)($options['currency'] ?? 'USD')),
            ],
            $options['properties'] ?? [],
        );
    }

    private static function amount(mixed $value): string
    {
        if (is_int($value) || is_float($value)) {
            $value = rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');
        }

        if (!is_string($value) || !preg_match('/^-?\d{1,12}(\.\d{1,6})?$/', $value)) {
            throw new InvalidArgumentException('Nevue needs revenue as a number in whole units, such as 49.90, without a currency sign.');
        }

        return $value;
    }
}
