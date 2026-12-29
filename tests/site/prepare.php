<?php

declare(strict_types=1);

// What the test site needs: the plugin, a member who may not use the control panel, and a shop if Craft Commerce is there.

use craft\commerce\elements\Donation;
use craft\commerce\Plugin as Commerce;
use craft\elements\User;
use craft\enums\CmsEdition;

$must = static function (mixed $element): void {
    if (!Craft::$app->getElements()->saveElement($element)) {
        throw new RuntimeException(json_encode($element->getErrors()) ?: 'Not saved');
    }
};

Craft::$app->setEdition(CmsEdition::Pro);
Craft::$app->getPlugins()->installPlugin('nevue');

$member = new User(['username' => 'member', 'email' => 'member@example.com', 'newPassword' => 'only-a-test', 'active' => true]);
$must($member);

if (Craft::$app->getPlugins()->getComposerPluginInfo('commerce') !== null) {
    Craft::$app->getPlugins()->installPlugin('commerce');

    $store = Commerce::getInstance()->getStores()->getPrimaryStore();
    $store->setAllowCheckoutWithoutPayment(true);
    Commerce::getInstance()->getStores()->saveStore($store) || throw new RuntimeException('Store not saved');

    $donation = Donation::find()->status(null)->one() ?? new Donation();
    $donation->sku = 'gift';
    $donation->availableForPurchase = true;
    $must($donation);
    file_put_contents(CRAFT_BASE_PATH . '/storage/donation', (string)$donation->id);
}

echo "Site is ready\n";
