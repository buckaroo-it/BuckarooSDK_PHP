<?php
/*
 * NOTICE OF LICENSE
 *
 * This source file is subject to the MIT License
 * It is available through the world-wide-web at this URL:
 * https://tldrlegal.com/license/mit-license
 * If you are unable to obtain it through the world-wide-web, please send an email
 * to support@buckaroo.nl so we can send you a copy immediately.
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade this module to newer
 * versions in the future. If you wish to customize this module for your
 * needs please contact support@buckaroo.nl for more information.
 *
 * @copyright Copyright (c) Buckaroo B.V.
 * @license   https://tldrlegal.com/license/mit-license
 */

namespace Buckaroo\Handlers\Reply;

use Buckaroo\Config\Config;

class HttpPost implements ReplyStrategy
{
    /**
     * @var Config
     */
    private Config $config;
    /**
     * @var array
     */
    private array $data;

    /**
     * Validated fields, set once validation succeeds.
     *
     * @var array
     */
    private array $signedFields = [];

    /**
     * @param Config $config
     * @param array $data
     */
    public function __construct(Config $config, array $data)
    {
        $this->config = $config;
        $this->data = $data;
    }

    /**
     * Expected format of a field name.
     */
    private const SIGNED_NAME = '/^(?:brq|add|cust)_[^=]+$/i';

    /**
     * Field name prefixes.
     */
    private const FIELD_PREFIX = '/(?:brq|add|cust)_/i';

    /**
     * A field name followed by a value.
     */
    private const FIELD_PAIR = '/(?:brq|add|cust)_[^=]*=/i';

    /**
     * The payment link field of PayPerEmail and PayLink replies.
     */
    private const PAY_LINK_NAME = '/^brq_service_[a-z0-9]+_paylink\z/i';

    /**
     * The payment link itself: a URL whose only parameter is the transaction key.
     */
    private const PAY_LINK_VALUE = '~^https://[a-z0-9.-]+(?::[0-9]+)?/[^\s?#=]*\?brq_paydirect_trx=[a-f0-9]{32}\z~i';

    /**
     * The payment link field of Credit Management invoice pushes and payment pushes.
     */
    private const INVOICE_PAY_LINK_NAME = '/^brq_(?:service_[a-z0-9]+_)?invoicepaylink\z/i';

    /**
     * The invoice payment link itself: a URL whose only parameter is the invoice key.
     */
    private const INVOICE_PAY_LINK_VALUE =
        '~^https://[a-z0-9.-]+(?::[0-9]+)?/[^\s?#=]*\?brq_paydirect_inv=[a-f0-9]{32}\z~i';

    /**
     * The debtor file payment link field of Credit Management pushes.
     */
    private const DEBTOR_FILE_PAY_LINK_NAME = '/^brq_(?:service_[a-z0-9]+_)?debtorfilepaylink\z/i';

    /**
     * The debtor file payment link itself: a URL whose only parameter is the debtor file.
     */
    private const DEBTOR_FILE_PAY_LINK_VALUE =
        '~^https://[a-z0-9.-]+(?::[0-9]+)?/[^\s?#=]*\?brq_paydirect_debtor_file=[a-z0-9-]+\z~i';

    /**
     * @return bool
     */
    public function validate(): bool
    {
        $this->signedFields = [];

        $secret = trim($this->config->secretKey());
        if ($secret === '') {
            return false;
        }

        // Consumers ignore key casing. Reject ambiguous names before authenticating them.
        $normalized = array_change_key_case($this->data, CASE_LOWER);
        if (count($normalized) !== count($this->data)) {
            return false;
        }

        $signature = $normalized['brq_signature'] ?? null;
        if (!is_string($signature) || trim($signature) === '') {
            return false;
        }

        // Preserve original key names in the signed string, including mixed-case prefixes.
        $data = array_filter($this->data, function ($key) {
            $key = strtolower((string) $key);

            return $key !== 'brq_signature'
                && in_array(explode('_', $key)[0], ['brq', 'add', 'cust'], true);
        }, ARRAY_FILTER_USE_KEY);

        // Frameworks such as Laravel turn empty form fields into null.
        $data = array_map(static function ($value) {
            return $value ?? '';
        }, $data);

        foreach ($data as $key => $value) {
            if (!$this->isValidSignedField((string) $key, $value)) {
                return false;
            }
        }

        // The reply must name the configured website.
        $websiteKey = array_change_key_case($data, CASE_LOWER)['brq_websitekey'] ?? '';
        $configuredKey = strtolower(trim($this->config->websiteKey()));
        if ($configuredKey !== '' && !hash_equals($configuredKey, strtolower(trim($websiteKey)))) {
            return false;
        }

        $signedFields = array_map('html_entity_decode', $data);

        uksort($data, static function ($a, $b): int {
            return strcmp(strtolower((string) $a), strtolower((string) $b));
        });

        //Combine the array keys with value
        $data = array_map(function ($value, $key) {
            return $key . '=' . html_entity_decode($value);
        }, $data, array_keys($data));

        $dataString = implode('', $data) . $secret;

        if (!hash_equals(sha1($dataString), trim($signature))) {
            return false;
        }

        $this->signedFields = $signedFields;
        foreach ($this->data as $key => $value) {
            if (strtolower((string) $key) === 'brq_signature') {
                $this->signedFields[$key] = $value;
            }
        }

        return true;
    }

    /**
     * The validated fields with decoded values, plus the signature. Empty until validate() succeeds.
     *
     * @return array
     */
    public function signedFields(): array
    {
        return $this->signedFields;
    }

    /**
     * Checks that a field has the expected format.
     *
     * @param string $key
     * @param mixed  $value
     *
     * @return bool
     */
    private function isValidSignedField(string $key, $value): bool
    {
        if (!is_string($value) || !preg_match(self::SIGNED_NAME, $key)) {
            return false;
        }

        if (preg_match(self::FIELD_PREFIX, substr($key, strpos($key, '_') + 1))) {
            return false;
        }

        $value = html_entity_decode($value);
        if (!preg_match(self::FIELD_PAIR, $value)) {
            return true;
        }

        return $this->isPayLink($key, $value);
    }

    /**
     * Payment links are the only signed values that hold a field pair: the transaction, invoice
     * or debtor file to pay, as the only parameter of a Buckaroo URL.
     *
     * @param string $key
     * @param string $value
     *
     * @return bool
     */
    private function isPayLink(string $key, string $value): bool
    {
        if (preg_match(self::PAY_LINK_NAME, $key) === 1) {
            return preg_match(self::PAY_LINK_VALUE, $value) === 1;
        }

        if (preg_match(self::INVOICE_PAY_LINK_NAME, $key) === 1) {
            return preg_match(self::INVOICE_PAY_LINK_VALUE, $value) === 1;
        }

        if (preg_match(self::DEBTOR_FILE_PAY_LINK_NAME, $key) === 1) {
            return preg_match(self::DEBTOR_FILE_PAY_LINK_VALUE, $value) === 1;
        }

        return false;
    }
}
