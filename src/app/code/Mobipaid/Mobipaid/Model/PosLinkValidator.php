<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Model;

use Magento\Framework\Exception\ValidatorException;
use Magento\Framework\Phrase;
use Magento\Store\Model\StoreManagerInterface;
use Mobipaid\Mobipaid\Helper\Core;
use Mobipaid\Mobipaid\Helper\Security;

/**
 * Checks an access key with Mobipaid and makes the POS link fit the store.
 *
 * Creates the POS link when none exists and adds store currencies it does
 * not accept yet, the same way the WooCommerce and OpenCart plugins do.
 *
 * @since 1.1.0
 */
class PosLinkValidator
{
    /**
     * GET /pos codes that end the check: no response, bad key or suspended account.
     */
    private const FINAL_CODES = [0, 401, 403];

    /**
     * Currencies of a new POS link when the store has none that Mobipaid can use.
     */
    private const DEFAULT_CURRENCIES = ['ZAR', 'USD', 'EUR'];

    /**
     * Mobipaid API helper.
     *
     * @var Core
     */
    private Core $core;

    /**
     * Store manager, used to read the currencies of the saved scope.
     *
     * @var StoreManagerInterface
     */
    private StoreManagerInterface $storeManager;

    /**
     * Create the validator.
     *
     * Both dependencies are injected, so the validator never
     * uses the object manager directly.
     *
     * @param Core $core Mobipaid API helper.
     * @param StoreManagerInterface $storeManager Store manager.
     * @return void
     */
    public function __construct(Core $core, StoreManagerInterface $storeManager)
    {
        $this->core = $core;
        $this->storeManager = $storeManager;
    }

    /**
     * Check the access key and make the POS link accept the store currencies.
     *
     * Throws when Mobipaid refuses the key or the POS link cannot be fixed,
     * so the settings are not saved.
     *
     * @param string $accessKey Access key about to be saved.
     * @param string $scope Config scope: default, websites or stores.
     * @param int $scopeId Website or store ID of the scope.
     * @return void
     * @throws ValidatorException When the settings must not be saved.
     */
    public function validate(string $accessKey, string $scope, int $scopeId): void
    {
        $this->core->accessKey = $accessKey;
        $currencies = $this->storeCurrencies($scope, $scopeId);

        $check = $this->core->getPosLink();
        if (200 === $check['status']) {
            $this->addMissingCurrencies($check['body'], $currencies);
            return;
        }

        // No point creating a POS link for a key the API refused or could not check.
        if (in_array($check['status'], self::FINAL_CODES, true)) {
            throw new ValidatorException($this->keyError($check));
        }

        $result = $this->core->createPosLink($currencies ?: self::DEFAULT_CURRENCIES);
        if (200 !== $result['status']) {
            throw new ValidatorException($this->keyError($result));
        }
    }

    /**
     * Get the currencies customers can pay in for the saved config scope.
     *
     * Collects the allowed currencies of every store in the scope,
     * because orders are sent to Mobipaid in the customer's currency.
     *
     * @param string $scope Config scope: default, websites or stores.
     * @param int $scopeId Website or store ID of the scope.
     * @return string[] Upper-case currency codes.
     */
    private function storeCurrencies(string $scope, int $scopeId): array
    {
        $codes = [];

        foreach ($this->storeManager->getStores() as $store) {
            $outOfScope = ('websites' === $scope && (int)$store->getWebsiteId() !== $scopeId)
                || ('stores' === $scope && (int)$store->getId() !== $scopeId);

            if (!$outOfScope) {
                $codes[] = (array)$store->getAvailableCurrencyCodes(true);
            }
        }

        return PosLink::normalizeCurrencies(array_merge([], ...$codes));
    }

    /**
     * Add store currencies that the merchant's POS link does not accept yet.
     *
     * A POS link with custom checkout fields is left alone, because PUT /pos
     * could drop their settings; the merchant adds the currency in Mobipaid.
     *
     * @param array $posLink GET /pos response body.
     * @param string[] $currencies Store currencies.
     * @return void
     * @throws ValidatorException When the currencies cannot be added.
     */
    private function addMissingCurrencies(array $posLink, array $currencies): void
    {
        $missing = PosLink::missingCurrencies($posLink, $currencies);
        if (!$missing) {
            return;
        }

        $list = implode(', ', $missing);
        $askMerchant = __(
            'Your Mobipaid POS link does not accept %1. '
                . 'Add the currency to the POS link in your Mobipaid account, then save again.',
            $list
        );

        if (PosLink::hasCustomFields($posLink)) {
            throw new ValidatorException($askMerchant);
        }

        $result = $this->core->updatePosLink(PosLink::updateBody($posLink, $missing));
        if (200 === $result['status']) {
            return;
        }

        $message = Security::apiMessage($result['body']);
        throw new ValidatorException(
            '' === $message ? $askMerchant : __('Mobipaid could not add %1 to your POS link: %2', $list, $message)
        );
    }

    /**
     * Build the error for an access key Mobipaid refused or could not check.
     *
     * Shows the API's own message when there is one; a network error
     * or an empty message gets the generic "could not be checked" text.
     *
     * @param array $result Status and decoded body.
     * @return Phrase Error message.
     */
    private function keyError(array $result): Phrase
    {
        // Status 0: the request never completed (network error), so the key was not checked.
        $message = 0 === $result['status'] ? '' : Security::apiMessage($result['body']);

        return '' === $message
            ? __(
                'The access key could not be checked with Mobipaid. '
                    . 'Please try again later or contact Mobipaid support.'
            )
            : __('Mobipaid rejected the access key: %1', $message);
    }
}
