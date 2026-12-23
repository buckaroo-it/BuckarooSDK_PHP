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
use Buckaroo\Exceptions\ReplyValidationException;

class ReplyHandler
{
    /**
     * @var Config
     */
    private Config $config;
    /**
     * @var ReplyStrategy
     */
    private ReplyStrategy $strategy;

    /**
     * @var
     */
    private $data;

    /**
     * @var mixed Reply data as passed to the constructor
     */
    private $receivedData;

    /**
     * @var string|mixed|null
     */
    private ?string $auth_header;
    /**
     * @var string|mixed|null
     */
    private ?string $uri;

    /**
     * @var bool
     */
    private bool $isValid = false;

    /**
     * @param Config $config
     * @param $data
     * @param $auth_header
     * @param $uri
     */
    public function __construct(Config $config, $data, $auth_header = null, $uri = null)
    {
        $this->config = $config;
        $this->data = $data;
        $this->receivedData = $data;
        $this->auth_header = $auth_header;
        $this->uri = $uri;
    }

    /**
     * @return $this
     * @throws \Exception
     */
    public function validate()
    {
        $this->isValid = false;
        $this->data = $this->receivedData;
        $this->setStrategy();

        $this->isValid = $this->strategy->validate();

        // After validation, only return the validated fields.
        if ($this->isValid && $this->strategy instanceof HttpPost) {
            $this->data = $this->strategy->signedFields();
        }

        return $this;
    }

    /**
     * @return $this
     * @throws \Exception
     */
    private function setStrategy()
    {
        $data = $this->data;

        if (is_string($data)) {
            $data = json_decode($data, true);
        }

        if (!is_array($data)) {
            $exception = new ReplyValidationException("Reply data must be an array or a JSON object.");
            $this->config->getLogger()->error($exception->getMessage());

            throw $exception;
        }

        if ($this->contains('Transaction', $data, true) || $this->contains('DataRequest', $data, true)) {
            // Use the body as received.
            $signedBody = is_string($this->data) ? $this->data : $data;
            $this->strategy = new Json($this->config, $signedBody, $this->auth_header ?? '', $this->uri ?? '');

            return $this;
        }

        if ($this->contains('brq_', $data)) {
            $this->strategy = new HttpPost($this->config, $data);

            return $this;
        }

        $exception = new ReplyValidationException("No reply handler strategy applied.");
        $this->config->getLogger()->error($exception->getMessage());

        throw $exception;
    }

    /**
     * @param string $needle
     * @param array $data
     * @param bool $strict
     * @return bool
     */
    private function contains(string $needle, array $data, bool $strict = false): bool
    {
        foreach (array_keys($data) as $key) {
            if ($strict && $key === $needle) {
                return true;
            }

            if (!$strict && stripos((string) $key, $needle) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return bool
     */
    public function isValid()
    {
        return $this->isValid;
    }

    /**
     * @return mixed
     */
    public function data($key = null)
    {
        if ($key) {
            $value = $this->data[$key] ?? $this->data[strtolower($key)] ?? $this->data[strtoupper($key)] ?? null;

            // Buckaroo field names can be mixed case, such as brq_SERVICE_ideal_consumerIssuer.
            if ($value === null && is_array($this->data)) {
                $value = array_change_key_case($this->data, CASE_LOWER)[strtolower($key)] ?? null;
            }

            return $value;
        }

        return $this->data;
    }
}
